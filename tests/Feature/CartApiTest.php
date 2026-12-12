<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\CartApiController;
use App\Controllers\Api\ShopApiController;
use App\Helpers\Auth;
use App\Models\Cart;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Sepet API'si (/api/v1/cart) ve ürün satıcıları (/api/v1/products/{id}/stores): mağaza sayfası sepeti
 * bu uçlarla sayfa yenilenmeden değiştirir. Her sepet yanıtı kırtasiyeye göre gruplu sepetin son hâlini,
 * teslimat tutarlarını ve sipariş verilebilirliği döner.
 */
final class CartApiTest extends TestCase
{
    private const STUDENT = ['id' => '3', 'email' => 'ali.kaya@itu.edu.tr', 'role_slug' => 'uye', 'university_id' => 1];
    private const MANAGER = ['id' => '2', 'email' => 'kadmin@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [1]];

    protected function setUp(): void
    {
        parent::setUp();
        // Aynı üniversitede 2 numaralı kırtasiye 1 numaralı ürünü daha ucuza satıyor; 3 numaralı kırtasiye başka üniversitede.
        $this->data->stocks['1:2'] = ['product_id' => 1, 'store_id' => 2, 'price' => 170.0, 'quantity' => 10];
        $this->data->stocks['1:3'] = ['product_id' => 1, 'store_id' => 3, 'price' => 99.0, 'quantity' => 50];
    }

    /**
     * API controller'ını exit etmeden çağırır.
     *
     * @param class-string $controller
     * @param array<string, mixed> $body
     * @param array<string, mixed> $query
     * @return array{0: int, 1: array<string, mixed>} durum kodu ve yanıt
     */
    private static function call(string $method, array $args = [], array $body = [], array $query = [], string $controller = CartApiController::class): array
    {
        if ($controller === CartApiController::class) {
            $api = new class () extends CartApiController {
                protected function json(mixed $data, int $statusCode = 200): never
                {
                    throw new CapturedApiResponse($data, $statusCode);
                }
            };
        } else {
            $api = new class () extends ShopApiController {
                protected function json(mixed $data, int $statusCode = 200): never
                {
                    throw new CapturedApiResponse($data, $statusCode);
                }
            };
        }
        $_POST = $body;
        $_GET = $query;
        try {
            $api->$method(...$args);
            return [0, []];
        } catch (CapturedApiResponse $r) {
            return [$r->status, is_array($r->data) ? $r->data : []];
        } finally {
            $_POST = [];
            $_GET = [];
        }
    }

    /** @param array<string, mixed> $response */
    private static function quantityOf(array $response, int $productId, int $storeId = 1): int
    {
        foreach ($response['data']['groups'] ?? [] as $group) {
            foreach ($group['items'] as $item) {
                if ((int)$item['product_id'] === $productId && (int)$item['store_id'] === $storeId) {
                    return (int)$item['quantity'];
                }
            }
        }
        return 0;
    }

    #[TestDox('Ekleme 201, aynı ürünü tekrar ekleme adedi artırır; adet değiştirme ve çıkarma 200; her yanıt sepetin son hâlini ve teslimat tutarlarını döner')]
    public function testStudentChangesCartWithoutReload(): void
    {
        Auth::login(self::STUDENT);
        [$addStatus, $added] = self::call('store', [], ['store_id' => '1', 'product_id' => '1', 'quantity' => '1']);
        [, $addedAgain] = self::call('store', [], ['store_id' => '1', 'product_id' => '1', 'quantity' => '1']);
        [$updateStatus, $updated] = self::call('update', ['1'], ['store_id' => '1', 'quantity' => '5']);
        [, $zeroed] = self::call('update', ['1'], ['store_id' => '1', 'quantity' => '0']);
        self::call('store', [], ['store_id' => '1', 'product_id' => '3', 'quantity' => '2']);
        [$deleteStatus, $deleted] = self::call('destroy', ['3'], [], ['store_id' => '1']);
        [$showStatus, $shown] = self::call('index');

        $this->assertSame([201, 200, 200, 200], [$addStatus, $updateStatus, $deleteStatus, $showStatus]);
        $this->assertSame([1, 2, 5, 0], [
            self::quantityOf($added, 1), self::quantityOf($addedAgain, 1), self::quantityOf($updated, 1), self::quantityOf($zeroed, 1),
        ]);
        $this->assertTrue($updated['data']['can_checkout']);
        $this->assertSame(5, $updated['data']['quantity']);
        $this->assertSame(185.0 * 5, $updated['data']['total']);
        $this->assertCount(2, $updated['data']['delivery_options']);
        $this->assertSame('Ürün sepetten çıkarıldı.', $zeroed['message']);
        $this->assertSame([], $deleted['data']['groups']);
        $this->assertFalse($shown['data']['can_checkout']);
    }

    #[TestDox('İki kırtasiyeden ürün: yanıt kırtasiyeye göre iki grup, grup ara toplamları ve kırtasiye adı; kargo ücreti kırtasiye başına toplanır')]
    public function testCartIsGroupedByStore(): void
    {
        Auth::login(self::STUDENT);
        self::call('store', [], ['store_id' => '1', 'product_id' => '1', 'quantity' => '1']);
        [, $cart] = self::call('store', [], ['store_id' => '2', 'product_id' => '1', 'quantity' => '1']);
        $groups = $cart['data']['groups'];
        $shipping = array_values(array_filter($cart['data']['delivery_options'], fn (array $o): bool => $o['type'] === 'shipping'))[0];

        $this->assertSame([1, 2], array_column($groups, 'store_id'));
        $this->assertSame('İTÜ Maçka Kampüs Kırtasiyesi', $groups[1]['store_name']);
        $this->assertSame([185.0, 170.0], array_column($groups, 'total'));
        $this->assertSame(355.0, $cart['data']['total']);
        $this->assertSame(round(49.90 * 2, 2), $shipping['fee']);
        $this->assertSame(round(355.0 + 49.90 * 2, 2), $shipping['total']);
    }

    #[TestDox('Stok üstü adet 422 ve stok mesajı; başka üniversitenin kırtasiyesi 403; hatalı gövde 422 ve alan hataları; hiçbiri sepete yazılmaz')]
    public function testInvalidCartRequestsAreRejected(): void
    {
        Auth::login(self::STUDENT);
        [$overStatus, $over] = self::call('store', [], ['store_id' => '1', 'product_id' => '9', 'quantity' => '4']);
        [$foreignStatus] = self::call('store', [], ['store_id' => '3', 'product_id' => '1', 'quantity' => '1']);
        [$badStatus, $bad] = self::call('store', [], ['store_id' => '1', 'quantity' => 'iki']);
        [$negativeStatus] = self::call('update', ['1'], ['store_id' => '1', 'quantity' => '-1']);
        [$pathStatus] = self::call('update', ['abc'], ['store_id' => '1', 'quantity' => '1']);
        [$missingStoreStatus] = self::call('destroy', ['1']);

        $this->assertSame([422, 403, 422, 422, 400, 422], [$overStatus, $foreignStatus, $badStatus, $negativeStatus, $pathStatus, $missingStoreStatus]);
        $this->assertStringContainsString('Yetersiz stok', (string)$over['message']);
        $this->assertSame(['product_id', 'quantity'], array_keys($bad['errors'] ?? []));
        $this->assertSame([], (new Cart())->getAll('3')['groups']);
    }

    #[TestDox('POST /api/v1/cart/checkout: iki kırtasiyeli sepetten 201 ve iki sipariş, sepet boşalır; boş sepet 422; geçersiz teslimat/ödeme 422')]
    public function testCheckoutCreatesOneOrderPerStore(): void
    {
        Auth::login(self::STUDENT);
        [$emptyStatus] = self::call('checkout', [], ['delivery_type' => 'pickup', 'payment_method' => 'pay_on_delivery']);
        self::call('store', [], ['store_id' => '1', 'product_id' => '3', 'quantity' => '1']);
        self::call('store', [], ['store_id' => '2', 'product_id' => '1', 'quantity' => '2']);
        [$badStatus] = self::call('checkout', [], ['delivery_type' => 'drone', 'payment_method' => 'pay_on_delivery']);
        [$status, $response] = self::call('checkout', [], ['delivery_type' => 'pickup', 'payment_method' => 'pay_on_delivery']);
        $orders = $response['data']['orders'] ?? [];

        $this->assertSame([422, 422, 201], [$emptyStatus, $badStatus, $status]);
        $this->assertSame([1, 2], array_column($orders, 'store_id'));
        $this->assertSame([115.0, 340.0], array_column($orders, 'final_amount'));
        $this->assertNotNull($orders[0]['pickup_code']);
        $this->assertSame('Her kırtasiye için ayrı sipariş oluşturuldu.', $response['message']);
        $this->assertSame([], (new Cart())->getAll('3')['groups']);
    }

    #[TestDox('GET /api/v1/products/{id}/stores: kampüsteki satıcılar fiyata göre artan; başka üniversite görünmez; yok ürün 404, hatalı kimlik 400, yönetici 403, oturumsuz 401')]
    public function testProductStoresEndpoint(): void
    {
        [$guestStatus] = self::call('productStores', ['1'], [], [], ShopApiController::class);
        Auth::login(self::STUDENT);
        [$status, $response] = self::call('productStores', ['1'], [], [], ShopApiController::class);
        [$missingStatus] = self::call('productStores', ['999'], [], [], ShopApiController::class);
        [$badIdStatus] = self::call('productStores', ['abc'], [], [], ShopApiController::class);
        Auth::logout();
        Auth::login(self::MANAGER);
        [$managerStatus] = self::call('productStores', ['1'], [], [], ShopApiController::class);

        $this->assertSame([401, 200, 404, 400, 403], [$guestStatus, $status, $missingStatus, $badIdStatus, $managerStatus]);
        $this->assertSame([2, 1], array_column($response['data']['stores'], 'store_id'));
        $this->assertSame([170.0, 185.0], array_column($response['data']['stores'], 'price'));
        $this->assertSame([10, 45], array_column($response['data']['stores'], 'stock'));
        $this->assertSame(1, $response['data']['product']['id']);
    }

    #[TestDox('Oturumsuz istek 401; KAdmin ve Genel Admin öğrenci sepetine erişemez (403)')]
    public function testOnlyStudentsUseTheCart(): void
    {
        [$guestStatus] = self::call('index');
        Auth::login(self::MANAGER);
        [$managerStatus] = self::call('store', [], ['store_id' => '1', 'product_id' => '1', 'quantity' => '1']);
        [$managerCheckoutStatus] = self::call('checkout', [], ['delivery_type' => 'pickup', 'payment_method' => 'pay_on_delivery']);
        Auth::logout();
        Auth::login(['id' => '1', 'email' => 'admin@kampus.test', 'role_slug' => 'admin']);
        [$adminStatus] = self::call('index');

        $this->assertSame([401, 403, 403, 403], [$guestStatus, $managerStatus, $managerCheckoutStatus, $adminStatus]);
    }

    #[TestDox('Sepet ve satıcı uçları kayıtlı; mağaza betiği sepeti yalnızca api.js ile bu uçlardan değiştirir; eski tek kırtasiyeli sipariş formu kaldırıldı')]
    public function testRoutesAndScriptUseCartApi(): void
    {
        $routeKeys = self::routeKeys();
        $shopJs = self::source('public/assets/js/shop.js');

        $this->assertSame([], array_diff([
            'GET /api/v1/cart', 'POST /api/v1/cart/items', 'PUT /api/v1/cart/items/{productId}', 'DELETE /api/v1/cart/items/{productId}',
            'POST /api/v1/cart/checkout', 'GET /api/v1/products/{id}/stores', 'GET /shop/products/{id}',
        ], $routeKeys));
        $this->assertNotContains('POST /shop/orders', $routeKeys);
        $this->assertStringContainsString('"api/v1/cart/items"', $shopJs);
        $this->assertStringContainsString('api("api/v1/cart",', $shopJs);
        $this->assertStringNotContainsString('fetch(', $shopJs);
        $this->assertStringNotContainsString('location.reload', $shopJs);
    }
}

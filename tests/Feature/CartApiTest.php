<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\CartApiController;
use App\Helpers\Auth;
use App\Models\Cart;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Sepet API'si (/api/v1/cart): mağaza sayfası sepeti bu uçlarla sayfa yenilenmeden değiştirir.
 * Her yanıt sepetin son hâlini, teslimat tutarlarını ve sipariş verilebilirliği döner.
 */
final class CartApiTest extends TestCase
{
    private const STUDENT = ['id' => '3', 'email' => 'ali.kaya@itu.edu.tr', 'role_slug' => 'uye', 'university_id' => 1];
    private const MANAGER = ['id' => '2', 'email' => 'kadmin@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [1]];

    /**
     * Sepet API controller'ını exit etmeden çağırır.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $query
     * @return array{0: int, 1: array<string, mixed>} durum kodu ve yanıt
     */
    private static function call(string $method, array $args = [], array $body = [], array $query = []): array
    {
        $api = new class () extends CartApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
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
    private static function quantityOf(array $response, int $productId): int
    {
        foreach ($response['data']['items'] ?? [] as $item) {
            if ((int)$item['product_id'] === $productId) {
                return (int)$item['quantity'];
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
        [$showStatus, $shown] = self::call('index', [], [], ['store_id' => '1']);

        $this->assertSame([201, 200, 200, 200], [$addStatus, $updateStatus, $deleteStatus, $showStatus]);
        $this->assertSame([1, 2, 5, 0], [
            self::quantityOf($added, 1), self::quantityOf($addedAgain, 1), self::quantityOf($updated, 1), self::quantityOf($zeroed, 1),
        ]);
        $this->assertTrue($updated['data']['can_checkout']);
        $this->assertSame(5, $updated['data']['quantity']);
        $this->assertSame(185.0 * 5, $updated['data']['total']);
        $this->assertCount(2, $updated['data']['delivery_options']);
        $this->assertSame('Ürün sepetten çıkarıldı.', $zeroed['message']);
        $this->assertSame([], $deleted['data']['items']);
        $this->assertFalse($shown['data']['can_checkout']);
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
        [$missingStoreStatus] = self::call('index');

        $this->assertSame([422, 403, 422, 422, 400, 422], [$overStatus, $foreignStatus, $badStatus, $negativeStatus, $pathStatus, $missingStoreStatus]);
        $this->assertStringContainsString('Yetersiz stok', (string)$over['message']);
        $this->assertSame(['product_id', 'quantity'], array_keys($bad['errors'] ?? []));
        $this->assertSame([], (new Cart())->getForStore('3', 1)['items']);
    }

    #[TestDox('Oturumsuz istek 401; KAdmin ve Genel Admin öğrenci sepetine erişemez (403)')]
    public function testOnlyStudentsUseTheCart(): void
    {
        [$guestStatus] = self::call('index', [], [], ['store_id' => '1']);
        Auth::login(self::MANAGER);
        [$managerStatus] = self::call('store', [], ['store_id' => '1', 'product_id' => '1', 'quantity' => '1']);
        Auth::logout();
        Auth::login(['id' => '1', 'email' => 'admin@kampus.test', 'role_slug' => 'admin']);
        [$adminStatus] = self::call('index', [], [], ['store_id' => '1']);

        $this->assertSame([401, 403, 403], [$guestStatus, $managerStatus, $adminStatus]);
    }

    #[TestDox('Sepet uçları kayıtlı (GET, POST, PUT, DELETE); mağaza betiği sepeti yalnızca api.js ile bu uçlardan değiştirir')]
    public function testRoutesAndScriptUseCartApi(): void
    {
        $routeKeys = self::routeKeys();
        $shopJs = self::source('public/assets/js/shop.js');

        $this->assertSame([], array_diff([
            'GET /api/v1/cart', 'POST /api/v1/cart/items', 'PUT /api/v1/cart/items/{productId}', 'DELETE /api/v1/cart/items/{productId}',
        ], $routeKeys));
        $this->assertStringContainsString('"api/v1/cart/items"', $shopJs);
        $this->assertStringNotContainsString('fetch(', $shopJs);
        $this->assertStringNotContainsString('location.reload', $shopJs);
    }
}

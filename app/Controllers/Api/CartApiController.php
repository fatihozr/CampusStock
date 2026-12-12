<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Validator;
use App\Services\ShopService;
use DomainException;
use Throwable;

/**
 * Öğrenci sepeti (kırtasiye başına ayrı). Mağaza sayfası sepeti bu uçlarla, sayfa yenilenmeden
 * değiştirir. Her yanıt sepetin son hâlini döner: kalemler, toplam, teslimat seçenekleri ve
 * sipariş verilebilir mi. Kurallar (kırtasiye yetkisi, stok, fiyat) ShopService ve Cart'tadır.
 *
 * GET    /api/v1/cart?store_id=                     sepet
 * POST   /api/v1/cart/items                         ürün ekle (aynı ürün varsa adet artar) → 201
 * PUT    /api/v1/cart/items/{productId}             adedi değiştir (0 çıkarır)
 * DELETE /api/v1/cart/items/{productId}?store_id=   ürünü çıkar
 */
class CartApiController extends BaseApiController
{
    private const LABELS = ['store_id' => 'Kırtasiye', 'product_id' => 'Ürün', 'quantity' => 'Adet'];

    public function index(): void
    {
        [$userId, $universityId] = $this->student();
        $storeId = $this->validStoreId($_GET);
        $this->respond(fn (ShopService $shop): array => $shop->cartState($userId, $universityId, $storeId), 'Sepet getirildi.');
    }

    public function store(): void
    {
        [$userId, $universityId] = $this->student();
        $body = $this->validBody(['store_id' => 'required|int', 'product_id' => 'required|int', 'quantity' => 'required|int|max:6']);
        $storeId = (int)$body['store_id'];
        $this->respond(function (ShopService $shop) use ($userId, $universityId, $storeId, $body): array {
            $shop->addToCart($userId, $universityId, $storeId, (int)$body['product_id'], (int)$body['quantity']);
            return $shop->cartState($userId, $universityId, $storeId);
        }, 'Ürün sepete eklendi.', 201);
    }

    public function update(mixed $productId = null): void
    {
        [$userId, $universityId] = $this->student();
        $id = $this->requirePathId($productId, 'Geçersiz ürün kimliği.');
        $body = $this->validBody(['store_id' => 'required|int', 'quantity' => 'required|count']);
        $storeId = (int)$body['store_id'];
        $quantity = (int)$body['quantity'];
        $this->respond(function (ShopService $shop) use ($userId, $universityId, $storeId, $id, $quantity): array {
            $shop->updateCart($userId, $universityId, $storeId, $id, $quantity);
            return $shop->cartState($userId, $universityId, $storeId);
        }, $quantity === 0 ? 'Ürün sepetten çıkarıldı.' : 'Sepet güncellendi.');
    }

    public function destroy(mixed $productId = null): void
    {
        [$userId, $universityId] = $this->student();
        $id = $this->requirePathId($productId, 'Geçersiz ürün kimliği.');
        $storeId = $this->validStoreId($_GET);
        $this->respond(function (ShopService $shop) use ($userId, $universityId, $storeId, $id): array {
            $shop->removeFromCart($userId, $universityId, $storeId, $id);
            return $shop->cartState($userId, $universityId, $storeId);
        }, 'Ürün sepetten çıkarıldı.');
    }

    /**
     * İşlemi çalıştırır, sepeti API biçimine çevirir. Kırtasiye yetkisi 403, stok ve girdi hataları
     * 422 döner; beklenmeyen hata loglanır ve ayrıntısı gösterilmez.
     *
     * @param callable(ShopService): array{cart: array, deliveryOptions: list<array>, canCheckout: bool} $action
     */
    private function respond(callable $action, string $message, int $status = 200): never
    {
        try {
            $state = $action(new ShopService());
        } catch (DomainException $e) {
            $this->error($e->getMessage(), $e->getCode() === 403 ? 403 : 422);
        } catch (Throwable $e) {
            error_log('Sepet işlemi yapılamadı: ' . $e->getMessage());
            $this->error('Sepet şu anda güncellenemiyor. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success(self::toApiCart($state), $message, $status);
    }

    /** @return array{0: string, 1: int} öğrenci kimliği ve üniversitesi */
    private function student(): array
    {
        $user = $this->requireRoleUser('uye');
        $universityId = (int)($user['university_id'] ?? 0);
        if ($universityId <= 0) {
            $this->error('Sepeti kullanmak için önce üniversitenizi seçin.', 422);
        }
        return [(string)$user['id'], $universityId];
    }

    /**
     * @param array<string, string> $rules
     * @return array<string, mixed>
     */
    private function validBody(array $rules): array
    {
        $body = $this->getJsonBody();
        $validator = Validator::make($body, $rules, self::LABELS);
        if ($validator->fails()) {
            $this->error('Lütfen işaretli alanları düzeltin.', 422, $validator->errors());
        }
        return $body;
    }

    private function validStoreId(array $query): int
    {
        $validator = Validator::make($query, ['store_id' => 'required|int'], self::LABELS);
        if ($validator->fails()) {
            $this->error('Geçerli bir kırtasiye seçin.', 422, $validator->errors());
        }
        return (int)$query['store_id'];
    }

    /**
     * @param array{cart: array, deliveryOptions: list<array>, canCheckout: bool} $state
     * @return array<string, mixed>
     */
    private static function toApiCart(array $state): array
    {
        $items = [];
        foreach ($state['cart']['items'] as $item) {
            $items[] = [
                'product_id' => (int)$item['id'],
                'name'       => $item['name'],
                'image_url'  => (string)$item['image_url'],
                'unit_price' => (float)$item['sale_price'],
                'quantity'   => (int)$item['quantity'],
                'line_total' => (float)$item['line_total'],
                'stock'      => (int)$item['current_stock'],
                'available'  => (bool)$item['available'],
            ];
        }

        return [
            'items'            => $items,
            'quantity'         => (int)$state['cart']['quantity'],
            'total'            => (float)$state['cart']['total'],
            'can_checkout'     => $state['canCheckout'],
            'delivery_options' => $state['deliveryOptions'],
        ];
    }
}

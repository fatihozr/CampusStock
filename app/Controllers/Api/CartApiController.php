<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Helpers\Validator;
use App\Services\ShopService;
use DomainException;
use Throwable;

/**
 * Öğrenci sepeti: öğrenci başına tek sepet, kırtasiyeye göre gruplu. Mağaza sayfası sepeti bu
 * uçlarla, sayfa yenilenmeden değiştirir. Sepet uçları sepetin son hâlini döner: gruplar
 * (kırtasiye, kalemler, ara toplam), genel toplam, teslimat seçenekleri ve sipariş verilebilir mi.
 * Kurallar (kırtasiye yetkisi, stok, fiyat, kargo ücreti) ShopService, Cart ve OrderService'tedir.
 *
 * GET    /api/v1/cart                               sepet
 * POST   /api/v1/cart/items                         ürün ekle (aynı ürün varsa adet artar) → 201
 * PUT    /api/v1/cart/items/{productId}             adedi değiştir (0 çıkarır)
 * DELETE /api/v1/cart/items/{productId}?store_id=   ürünü çıkar
 * POST   /api/v1/cart/checkout                      her kırtasiyeye ayrı sipariş, hepsi ya da hiçbiri → 201
 */
class CartApiController extends BaseApiController
{
    private const LABELS = [
        'store_id'       => 'Kırtasiye',
        'product_id'     => 'Ürün',
        'quantity'       => 'Adet',
        'delivery_type'  => 'Teslimat türü',
        'payment_method' => 'Ödeme yöntemi',
    ];

    public function index(): void
    {
        [$userId, $universityId] = $this->student();
        $this->respond(fn (ShopService $shop): array => $shop->cartState($userId, $universityId), 'Sepet getirildi.');
    }

    public function store(): void
    {
        [$userId, $universityId] = $this->student();
        $body = $this->validBody(['store_id' => 'required|int', 'product_id' => 'required|int', 'quantity' => 'required|int|max:6']);
        $this->respond(function (ShopService $shop) use ($userId, $universityId, $body): array {
            $shop->addToCart($userId, $universityId, (int)$body['store_id'], (int)$body['product_id'], (int)$body['quantity']);
            return $shop->cartState($userId, $universityId);
        }, 'Ürün sepete eklendi.', 201);
    }

    public function update(mixed $productId = null): void
    {
        [$userId, $universityId] = $this->student();
        $id = $this->requirePathId($productId, 'Geçersiz ürün kimliği.');
        $body = $this->validBody(['store_id' => 'required|int', 'quantity' => 'required|count']);
        $quantity = (int)$body['quantity'];
        $this->respond(function (ShopService $shop) use ($userId, $universityId, $body, $id, $quantity): array {
            $shop->updateCart($userId, $universityId, (int)$body['store_id'], $id, $quantity);
            return $shop->cartState($userId, $universityId);
        }, $quantity === 0 ? 'Ürün sepetten çıkarıldı.' : 'Sepet güncellendi.');
    }

    public function destroy(mixed $productId = null): void
    {
        [$userId, $universityId] = $this->student();
        $id = $this->requirePathId($productId, 'Geçersiz ürün kimliği.');
        $storeId = $this->validStoreId($_GET);
        $this->respond(function (ShopService $shop) use ($userId, $universityId, $storeId, $id): array {
            $shop->removeFromCart($userId, $universityId, $storeId, $id);
            return $shop->cartState($userId, $universityId);
        }, 'Ürün sepetten çıkarıldı.');
    }

    /**
     * Gövde: {"delivery_type": "pickup"|"shipping", "payment_method": "pay_on_delivery"|"online_card_demo",
     *         "card_holder"?: string, "card_last4"?: "1234"}. Tam kart numarası ve CVV kabul edilmez.
     * Fiyat değiştiyse 409, sepet boş veya stok yetersizse 422 döner ve hiçbir sipariş oluşmaz.
     */
    public function checkout(): void
    {
        [$userId, $universityId] = $this->student();
        $body = $this->validBody(['delivery_type' => 'required', 'payment_method' => 'required']);
        $delivery = is_string($body['delivery_type']) ? DeliveryType::tryFrom($body['delivery_type']) : null;
        $payment = is_string($body['payment_method']) ? PaymentMethod::tryFrom($body['payment_method']) : null;
        if ($delivery === null || $payment === null) {
            $this->error('Geçerli bir teslimat türü ve ödeme yöntemi seçin.', 422);
        }

        try {
            $orders = (new ShopService())->checkout(
                $userId,
                $universityId,
                $delivery,
                $payment,
                is_string($body['card_holder'] ?? null) ? $body['card_holder'] : null,
                is_string($body['card_last4'] ?? null) ? $body['card_last4'] : null
            );
        } catch (DomainException $e) {
            $this->error($e->getMessage(), in_array($e->getCode(), [403, 409], true) ? $e->getCode() : 422);
        } catch (Throwable $e) {
            error_log('Sepetten sipariş oluşturulamadı: ' . $e->getMessage());
            $this->error('Sipariş şu anda oluşturulamıyor. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success(['orders' => array_map(static fn (array $order): array => [
            'id'           => (int)$order['id'],
            'order_no'     => $order['order_no'] ?? null,
            'store_id'     => isset($order['store_id']) ? (int)$order['store_id'] : null,
            'store_name'   => $order['store_name'] ?? null,
            'final_amount' => isset($order['final_amount']) ? (float)$order['final_amount'] : null,
            'pickup_code'  => $order['pickup_code'] ?? null,
        ], $orders)], count($orders) > 1 ? 'Her kırtasiye için ayrı sipariş oluşturuldu.' : 'Sipariş oluşturuldu.', 201);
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
     * @param array{cart: array{groups: list<array>, total: float, quantity: int}, deliveryOptions: list<array>, canCheckout: bool} $state
     * @return array<string, mixed>
     */
    private static function toApiCart(array $state): array
    {
        $groups = [];
        foreach ($state['cart']['groups'] as $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                $items[] = [
                    'product_id' => (int)$item['id'],
                    'store_id'   => (int)$group['store_id'],
                    'name'       => $item['name'],
                    'image_url'  => (string)$item['image_url'],
                    'unit_price' => (float)$item['sale_price'],
                    'quantity'   => (int)$item['quantity'],
                    'line_total' => (float)$item['line_total'],
                    'stock'      => (int)$item['current_stock'],
                    'available'  => (bool)$item['available'],
                ];
            }
            $groups[] = [
                'store_id'   => (int)$group['store_id'],
                'store_name' => $group['store_name'],
                'items'      => $items,
                'quantity'   => (int)$group['quantity'],
                'total'      => (float)$group['total'],
            ];
        }

        return [
            'groups'           => $groups,
            'quantity'         => (int)$state['cart']['quantity'],
            'total'            => (float)$state['cart']['total'],
            'can_checkout'     => $state['canCheckout'],
            'delivery_options' => $state['deliveryOptions'],
        ];
    }
}

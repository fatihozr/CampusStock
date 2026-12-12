<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Store;
use DomainException;

/**
 * Öğrenci mağazası (/shop) iş kuralları. Öğrenci yalnızca kendi üniversitesindeki aktif
 * kırtasiyelerle işlem yapar ve yalnızca kendi sepetini değiştirir: sepet her zaman parametre
 * olarak gelen öğrenci kimliğiyle açılır, istekten gelen bir sepet veya kullanıcı kimliği kullanılmaz.
 *
 * İstek ve oturum süper globalleri okunmaz; her şey parametreyle gelir. DomainException mesajları kullanıcıya gösterilebilir;
 * kod 403 kırtasiye yetkisi, 422 geçersiz girdi veya sepet durumudur.
 */
final class ShopService
{
    public const STORE_FORBIDDEN = 'Bu kırtasiyeye erişim yetkiniz bulunmuyor.';

    private Store $stores;
    private Product $products;
    private Cart $cart;
    private OrderService $orders;

    public function __construct(?Store $stores = null, ?Product $products = null, ?Cart $cart = null, ?OrderService $orders = null)
    {
        $this->stores = $stores ?? new Store();
        $this->products = $products ?? new Product();
        $this->cart = $cart ?? new Cart();
        $this->orders = $orders ?? new OrderService();
    }

    /** Öğrencinin üniversitesindeki aktif kırtasiye; değilse null. */
    public function authorizedStore(int $universityId, int $storeId): ?array
    {
        if ($universityId <= 0 || $storeId <= 0) {
            return null;
        }
        $store = $this->stores->find($storeId);
        if (
            !$store ||
            (int)($store['university_id'] ?? 0) !== $universityId
        ) {
            return null;
        }
        return $store;
    }

    /**
     * Mağaza sayfasının verisi: üniversitedeki kırtasiyeler, seçili kırtasiyenin stoktaki ürünleri
     * ve öğrencinin o kırtasiyedeki sepeti.
     *
     * @return array{stores: list<array>, selectedStore: ?array, products: list<array>, cart: array, deliveryOptions: list<array>, canCheckout: bool}
     */
    public function storefront(string $userId, int $universityId, int $requestedStoreId): array
    {
        $stores = $universityId > 0 ? $this->stores->getAll($universityId) : [];
        $selectedStore = null;
        foreach ($stores as $store) {
            if ((int)$store['id'] === $requestedStoreId) {
                $selectedStore = $store;
                break;
            }
        }
        if ($requestedStoreId > 0 && $selectedStore === null) {
            throw new DomainException(self::STORE_FORBIDDEN, 403);
        }

        $products = [];
        $cart = ['cart_id' => null, 'items' => [], 'total' => 0.0, 'quantity' => 0];
        if ($selectedStore !== null) {
            $storeId = (int)$selectedStore['id'];
            $products = array_values(array_filter(
                $this->products->getAll(['store_id' => $storeId]),
                static fn (array $product): bool => (float)($product['current_stock'] ?? 0) > 0
            ));
            $cart = $this->cart->getForStore($userId, $storeId);
        }

        return [
            'stores'          => $stores,
            'selectedStore'   => $selectedStore,
            'products'        => $products,
            'cart'            => $cart,
            'deliveryOptions' => $this->deliveryOptions((float)$cart['total']),
            'canCheckout'     => self::canCheckout($cart),
        ];
    }

    /**
     * Öğrencinin bu kırtasiyedeki sepeti, teslimat seçenekleri ve sipariş verilebilir olup olmadığı.
     * Sepet her değiştiğinde tarayıcıya bu döner; sayfa yenilenmeden sepet ve tutarlar güncellenir.
     *
     * @return array{cart: array, deliveryOptions: list<array>, canCheckout: bool}
     */
    public function cartState(string $userId, int $universityId, int $storeId): array
    {
        $this->requireStore($universityId, $storeId);
        $cart = $this->cart->getForStore($userId, $storeId);

        return [
            'cart'            => $cart,
            'deliveryOptions' => $this->deliveryOptions((float)$cart['total']),
            'canCheckout'     => self::canCheckout($cart),
        ];
    }

    /** Sepet boş değilse ve her kalem satışta ve stokta yeterliyse sipariş verilebilir. */
    public static function canCheckout(array $cart): bool
    {
        if (empty($cart['items'])) {
            return false;
        }
        foreach ($cart['items'] as $item) {
            if (empty($item['available']) || (int)$item['quantity'] > (int)$item['current_stock']) {
                return false;
            }
        }
        return true;
    }

    /**
     * Teslimat seçenekleri ve sepet toplamına göre ücretleri. Tutarlar burada (sunucuda) hesaplanır;
     * tarayıcı yalnızca gösterir. Sipariş anında OrderService aynı kuralla yeniden hesaplar.
     *
     * @return list<array{type: string, label: string, fee: float, total: float}>
     */
    public function deliveryOptions(float $subtotal): array
    {
        return array_map(static fn (DeliveryType $type): array => [
            'type'  => $type->value,
            'label' => $type->label(),
            'fee'   => $type->feeFor($subtotal),
            'total' => round($subtotal + $type->feeFor($subtotal), 2),
        ], DeliveryType::cases());
    }

    /** @return list<array{id: int, stock: int}> */
    public function stockSnapshot(int $universityId, int $storeId): array
    {
        $this->requireStore($universityId, $storeId);
        $snapshot = [];
        foreach ($this->products->getStoreStockSnapshot($storeId) as $productId => $stock) {
            $snapshot[] = ['id' => (int)$productId, 'stock' => (int)$stock];
        }
        return $snapshot;
    }

    public function addToCart(string $userId, int $universityId, int $storeId, int $productId, int $quantity): void
    {
        $this->requireStore($universityId, $storeId);
        if ($productId <= 0 || $quantity <= 0) {
            throw new DomainException('Ürün, kırtasiye veya miktar bilgisi geçersiz.', 422);
        }
        $this->cart->addItem($userId, $storeId, $productId, $quantity);
    }

    /** Miktar 0 ise ürün sepetten çıkarılır. */
    public function updateCart(string $userId, int $universityId, int $storeId, int $productId, int $quantity): void
    {
        $this->requireStore($universityId, $storeId);
        if ($productId <= 0 || $quantity < 0) {
            throw new DomainException('Sepet veya miktar bilgisi geçersiz.', 422);
        }
        $this->cart->setQuantity($userId, $storeId, $productId, $quantity);
    }

    public function removeFromCart(string $userId, int $universityId, int $storeId, int $productId): void
    {
        $this->requireStore($universityId, $storeId);
        if ($productId <= 0) {
            throw new DomainException('Sepetten çıkarılacak ürün geçersiz.', 422);
        }
        $this->cart->removeItem($userId, $storeId, $productId);
    }

    /**
     * Öğrencinin bu kırtasiyedeki sepetinden sipariş oluşturur. Fiyat ve stok sunucuda stok
     * tablosundan okunur; sipariş edilen ürünler sepetten aynı işlemde silinir.
     */
    public function checkout(
        string $userId,
        int $universityId,
        int $storeId,
        DeliveryType $delivery,
        PaymentMethod $payment,
        ?string $cardHolder = null,
        ?string $cardLast4 = null
    ): array {
        $this->requireStore($universityId, $storeId);

        $cartSummary = $this->cart->getForStore($userId, $storeId);
        if (empty($cartSummary['items'])) {
            throw new DomainException('Sepetiniz boş. Önce ürün ekleyin.', 422);
        }

        if (!self::canCheckout($cartSummary)) {
            throw new DomainException('Sepetinizde stokta olmayan veya miktarı yetersiz bir ürün var. Sepeti güncelleyip tekrar deneyin.', 422);
        }
        $items = [];
        foreach ($cartSummary['items'] as $item) {
            $items[] = ['product_id' => (int)$item['id'], 'quantity' => (int)$item['quantity']];
        }

        return $this->orders->createOrder($userId, $storeId, $items, $delivery, $payment, true, $cardHolder, $cardLast4);
    }

    /**
     * Eski sipariş formu (/shop/orders): sepeti gönderilen miktarlarla eşitler (0 = çıkar),
     * sonra Gel-Al ve teslimde ödemeyle sipariş verir.
     *
     * @param array<int, int> $quantities ürün kimliği => adet
     */
    public function replaceCartAndCheckout(string $userId, int $universityId, int $storeId, array $quantities): array
    {
        $this->requireStore($universityId, $storeId);
        $existing = $this->cart->getForStore($userId, $storeId);
        foreach ($quantities as $productId => $quantity) {
            if ($quantity === 0) {
                $this->cart->removeItem($userId, $storeId, $productId);
            } elseif (isset($existing['items'][$productId])) {
                $this->cart->setQuantity($userId, $storeId, $productId, $quantity);
            } else {
                $this->cart->addItem($userId, $storeId, $productId, $quantity);
            }
        }

        return $this->checkout($userId, $universityId, $storeId, DeliveryType::Pickup, PaymentMethod::PayOnDelivery);
    }

    private function requireStore(int $universityId, int $storeId): array
    {
        return $this->authorizedStore($universityId, $storeId) ?? throw new DomainException(self::STORE_FORBIDDEN, 403);
    }
}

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
 * Öğrenci mağazası (/shop) iş kuralları. Mağaza ürün merkezlidir: öğrenci kendi üniversitesindeki
 * bütün kırtasiyelerin ürünlerini tek listede görür. Kartta stokta olan en düşük fiyat, ürün
 * detayında o ürünü stokta tutan kırtasiyeler fiyata göre artan sırada gösterilir. Fiyat ve stok
 * yalnızca stok tablosundan (kırtasiye × ürün) okunur; en düşük fiyat burada, sunucuda hesaplanır.
 *
 * Sepet öğrenci başına tektir ve kırtasiyeye göre gruplanır; tek onayla her kırtasiyeye ayrı
 * sipariş oluşur, ya hepsi ya hiçbiri (OrderService::createOrders).
 *
 * Öğrenci yalnızca kendi üniversitesindeki kırtasiyelerle işlem yapar ve yalnızca kendi sepetini
 * değiştirir: sepet her zaman parametre olarak gelen öğrenci kimliğiyle açılır. İstek ve oturum
 * süper globalleri okunmaz. DomainException mesajları kullanıcıya gösterilebilir; kod 403 kırtasiye
 * yetkisi, 404 bulunamayan ürün, 422 geçersiz girdi veya sepet durumudur.
 */
final class ShopService
{
    public const STORE_FORBIDDEN = 'Bu kırtasiyeye erişim yetkiniz bulunmuyor.';
    public const PRODUCT_NOT_FOUND = 'Ürün bulunamadı.';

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

    /** Öğrencinin üniversitesindeki kırtasiye; değilse null. */
    public function authorizedStore(int $universityId, int $storeId): ?array
    {
        if ($universityId <= 0 || $storeId <= 0) {
            return null;
        }
        return $this->universityStores($universityId)[$storeId] ?? null;
    }

    /**
     * Mağaza sayfasının verisi: kampüsteki ürünler en düşük fiyatlarıyla ve öğrencinin sepeti.
     * $storeFilter verilirse yalnızca o kırtasiyenin stoktaki ürünleri, o kırtasiyenin fiyatıyla listelenir.
     *
     * @return array{stores: list<array>, selectedStore: ?array, products: list<array>, cart: array, deliveryOptions: list<array>, canCheckout: bool}
     */
    public function catalog(string $userId, int $universityId, int $storeFilter = 0): array
    {
        $stores = $this->universityStores($universityId);
        $selectedStore = null;
        if ($storeFilter > 0) {
            $selectedStore = $stores[$storeFilter] ?? throw new DomainException(self::STORE_FORBIDDEN, 403);
        }

        $offersByProduct = $this->offersByProduct($stores);
        $products = [];
        foreach ($this->products->getAll() as $product) {
            $offers = $offersByProduct[(int)$product['id']] ?? [];
            $shown = self::shownOffer($offers, $storeFilter);
            if ($shown !== null) {
                $products[] = self::catalogEntry($product, $shown, count($offers));
            }
        }

        return [
            'stores'        => array_values($stores),
            'selectedStore' => $selectedStore,
            'products'      => $products,
        ] + $this->cartState($userId, $universityId);
    }

    /**
     * Ürün detayı: ürün bilgisi ve ürünü stokta tutan kampüs kırtasiyeleri; fiyata göre artan,
     * fiyat eşitse stoğu çok olan önce. Stoğu 0 olan kırtasiye listelenmez.
     *
     * @return array{product: array, offers: list<array{store_id: int, store_name: string, store_address: ?string, price: float, stock: int}>}
     */
    public function productOffers(int $universityId, int $productId): array
    {
        $product = $productId > 0 ? $this->products->find($productId) : null;
        if ($product === null) {
            throw new DomainException(self::PRODUCT_NOT_FOUND, 404);
        }

        return [
            'product' => [
                'id'            => (int)$product['id'],
                'name'          => $product['name'],
                'description'   => $product['description'] ?? null,
                'category_name' => $product['category_name'] ?? null,
                'image_url'     => (string)($product['image_url'] ?? ''),
            ],
            'offers'  => $this->offersByProduct($this->universityStores($universityId))[$productId] ?? [],
        ];
    }

    /**
     * Ürün detay sayfasının verisi: productOffers() ve öğrencinin sepeti.
     *
     * @return array{product: array, offers: list<array>, cart: array, deliveryOptions: list<array>, canCheckout: bool}
     */
    public function productDetail(string $userId, int $universityId, int $productId): array
    {
        return $this->productOffers($universityId, $productId) + $this->cartState($userId, $universityId);
    }

    /**
     * Öğrencinin sepeti (kırtasiyeye göre gruplu), teslimat seçenekleri ve sipariş verilebilir olup olmadığı.
     * Yalnızca öğrencinin üniversitesindeki kırtasiyelerin grupları döner.
     *
     * @return array{cart: array{groups: list<array>, total: float, quantity: int}, deliveryOptions: list<array>, canCheckout: bool}
     */
    public function cartState(string $userId, int $universityId): array
    {
        $stores = $this->universityStores($universityId);
        $groups = [];
        $total = 0.0;
        $quantity = 0;
        foreach ($this->cart->getAll($userId)['groups'] as $storeId => $group) {
            if (!isset($stores[$storeId]) || $group['items'] === []) {
                continue;
            }
            $group['store_name'] = (string)$stores[$storeId]['name'];
            $groups[] = $group;
            $total += $group['total'];
            $quantity += $group['quantity'];
        }
        $cart = ['groups' => $groups, 'total' => round($total, 2), 'quantity' => $quantity];

        return [
            'cart'            => $cart,
            'deliveryOptions' => $this->deliveryOptions($cart),
            'canCheckout'     => self::canCheckout($cart),
        ];
    }

    /** Sepet boş değilse ve her gruptaki her kalem satışta ve stokta yeterliyse sipariş verilebilir. */
    public static function canCheckout(array $cart): bool
    {
        if (empty($cart['groups'])) {
            return false;
        }
        foreach ($cart['groups'] as $group) {
            foreach ($group['items'] as $item) {
                if (empty($item['available']) || (int)$item['quantity'] > (int)$item['current_stock']) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Teslimat seçenekleri ve ücretleri. Her kırtasiye ayrı sipariş olduğu için kargo ücreti
     * her grubun kendi ara toplamıyla hesaplanıp toplanır. Tutarlar burada (sunucuda) hesaplanır;
     * tarayıcı yalnızca gösterir. Sipariş anında OrderService aynı kuralla yeniden hesaplar.
     *
     * @param array{groups: list<array{total: float}>, total: float} $cart
     * @return list<array{type: string, label: string, fee: float, total: float}>
     */
    public function deliveryOptions(array $cart): array
    {
        return array_map(static function (DeliveryType $type) use ($cart): array {
            $fee = 0.0;
            foreach ($cart['groups'] as $group) {
                $fee += $type->feeFor((float)$group['total']);
            }
            return [
                'type'  => $type->value,
                'label' => $type->label(),
                'fee'   => round($fee, 2),
                'total' => round((float)$cart['total'] + $fee, 2),
            ];
        }, DeliveryType::cases());
    }

    /**
     * Kartlardaki fiyat ve stok için: her ürünün kampüsteki en uygun teklifi (süzgeç verildiyse o
     * kırtasiyenin teklifi). Stoğu biten ürün listede yer almaz; kart "Tükendi" gösterir.
     *
     * @return list<array{id: int, price: float, store_id: int, store_name: string, stock: int, seller_count: int}>
     */
    public function stockSnapshot(int $universityId, int $storeFilter = 0): array
    {
        $stores = $this->universityStores($universityId);
        if ($storeFilter > 0 && !isset($stores[$storeFilter])) {
            throw new DomainException(self::STORE_FORBIDDEN, 403);
        }

        $snapshot = [];
        foreach ($this->offersByProduct($stores) as $productId => $offers) {
            $shown = self::shownOffer($offers, $storeFilter);
            if ($shown !== null) {
                $snapshot[] = ['id' => $productId] + $shown + ['seller_count' => count($offers)];
            }
        }
        return $snapshot;
    }

    /**
     * Kartta gösterilecek teklif: süzgeç yoksa en ucuzu, varsa o kırtasiyeninki.
     *
     * @param list<array{store_id: int, store_name: string, price: float, stock: int}> $offers fiyata göre sıralı
     * @return array{price: float, store_id: int, store_name: string, stock: int}|null
     */
    private static function shownOffer(array $offers, int $storeFilter): ?array
    {
        foreach ($offers as $offer) {
            if ($storeFilter === 0 || $offer['store_id'] === $storeFilter) {
                return ['price' => $offer['price'], 'store_id' => $offer['store_id'], 'store_name' => $offer['store_name'], 'stock' => $offer['stock']];
            }
        }
        return null;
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
     * Sepetin tamamından, her kırtasiye için ayrı sipariş oluşturur (tek işlem). Fiyat ve stok
     * sunucuda stok tablosundan okunur; sipariş edilen ürünler sepetten aynı işlemde silinir.
     *
     * @return list<array<string, mixed>> oluşan siparişler
     */
    public function checkout(
        string $userId,
        int $universityId,
        DeliveryType $delivery,
        PaymentMethod $payment,
        ?string $cardHolder = null,
        ?string $cardLast4 = null
    ): array {
        $cart = $this->cartState($userId, $universityId)['cart'];
        if ($cart['groups'] === []) {
            throw new DomainException('Sepetiniz boş. Önce ürün ekleyin.', 422);
        }
        if (!self::canCheckout($cart)) {
            throw new DomainException('Sepetinizde stokta olmayan veya miktarı yetersiz bir ürün var. Sepeti güncelleyip tekrar deneyin.', 422);
        }

        $itemsByStore = [];
        foreach ($cart['groups'] as $group) {
            foreach ($group['items'] as $item) {
                $itemsByStore[(int)$group['store_id']][] = ['product_id' => (int)$item['id'], 'quantity' => (int)$item['quantity']];
            }
        }

        return $this->orders->createOrders($userId, $itemsByStore, $delivery, $payment, $cardHolder, $cardLast4);
    }

    /** @return array<int, array> kırtasiye kimliği => kırtasiye (öğrencinin üniversitesindekiler) */
    private function universityStores(int $universityId): array
    {
        $stores = [];
        foreach ($universityId > 0 ? $this->stores->getAll($universityId) : [] as $store) {
            if ((int)($store['university_id'] ?? 0) === $universityId) {
                $stores[(int)$store['id']] = $store;
            }
        }
        return $stores;
    }

    /**
     * Kırtasiyelerin stokta olan satırları ürüne göre gruplu; her grupta fiyata göre artan,
     * fiyat eşitse stoğu çok olan, o da eşitse kırtasiye adı önce.
     *
     * @param array<int, array> $stores kırtasiye kimliği => kırtasiye
     * @return array<int, list<array{store_id: int, store_name: string, store_address: ?string, price: float, stock: int}>>
     */
    private function offersByProduct(array $stores): array
    {
        $offers = [];
        foreach ($this->products->stockRows(array_keys($stores)) as $row) {
            if ($row['quantity'] <= 0 || !isset($stores[$row['store_id']])) {
                continue;
            }
            $store = $stores[$row['store_id']];
            $offers[$row['product_id']][] = [
                'store_id'      => $row['store_id'],
                'store_name'    => (string)$store['name'],
                'store_address' => $store['address'] ?? null,
                'price'         => $row['price'],
                'stock'         => $row['quantity'],
            ];
        }
        foreach ($offers as &$productOffers) {
            usort($productOffers, static fn (array $a, array $b): int => [$a['price'], $b['stock'], $a['store_name']] <=> [$b['price'], $a['stock'], $b['store_name']]);
        }
        unset($productOffers);
        return $offers;
    }

    /**
     * Ürün kartı: ürün bilgisi ve gösterilen teklif (kırtasiye, fiyat, stok).
     *
     * @param array{price: float, store_id: int, store_name: string, stock: int} $offer
     */
    private static function catalogEntry(array $product, array $offer, int $sellerCount): array
    {
        return [
            'id'            => (int)$product['id'],
            'name'          => $product['name'],
            'description'   => $product['description'] ?? null,
            'category_name' => $product['category_name'] ?? null,
            'image_url'     => (string)($product['image_url'] ?? ''),
            'price'         => $offer['price'],
            'store_id'      => $offer['store_id'],
            'store_name'    => $offer['store_name'],
            'stock'         => $offer['stock'],
            'seller_count'  => $sellerCount,
        ];
    }

    private function requireStore(int $universityId, int $storeId): array
    {
        return $this->authorizedStore($universityId, $storeId) ?? throw new DomainException(self::STORE_FORBIDDEN, 403);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Services\ShopService;
use DomainException;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Ürün merkezli mağaza: kartta kampüsteki en düşük fiyat, ürün detayında satıcılar fiyata göre
 * artan sırada, kırtasiyeye göre gruplu sepet ve tek onayla her kırtasiyeye ayrı sipariş (hepsi ya da hiçbiri).
 *
 * Tohum veriye ek stok satırları: 1 ve 2 numaralı kırtasiye üniversite 1'de, 3 numaralı üniversite 2'de.
 */
final class MultiStoreShopTest extends TestCase
{
    private const STUDENT = '3';
    private const UNI = 1;

    private ShopService $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->data->carts = [];
        // Ürün 1: 1'de 185 (45 adet), 2'de 170 (10 adet), 3'te (başka üniversite) 99.
        $this->data->stocks['1:2'] = ['product_id' => 1, 'store_id' => 2, 'price' => 170.0, 'quantity' => 10];
        $this->data->stocks['1:3'] = ['product_id' => 1, 'store_id' => 3, 'price' => 99.0, 'quantity' => 50];
        // Ürün 3: 2'de daha ucuz ama stoğu 0; en düşük fiyat 1'deki 115 kalır.
        $this->data->stocks['3:2'] = ['product_id' => 3, 'store_id' => 2, 'price' => 90.0, 'quantity' => 0];
        // Ürün 6: iki kırtasiyede aynı fiyat; stoğu çok olan (2: 300 > 1: 230) önce.
        $this->data->stocks['6:2'] = ['product_id' => 6, 'store_id' => 2, 'price' => 22.5, 'quantity' => 300];
        // Ürün 7 yalnızca başka üniversitede satılıyor; bu kampüste görünmez.
        unset($this->data->stocks['7:1']);
        $this->data->stocks['7:3'] = ['product_id' => 7, 'store_id' => 3, 'price' => 345.0, 'quantity' => 18];
        $this->shop = new ShopService();
    }

    /** @return array<int, array<string, mixed>> ürün kimliği => kart kaydı */
    private function catalogById(int $storeFilter = 0): array
    {
        $products = [];
        foreach ($this->shop->catalog(self::STUDENT, self::UNI, $storeFilter)['products'] as $product) {
            $products[$product['id']] = $product;
        }
        return $products;
    }

    #[TestDox('Kartta stokta olan en düşük fiyat ve onu veren kırtasiye; stoğu 0 olan ve başka üniversitedeki kırtasiye hesaba girmez; satıcı sayısı kampüstekiler')]
    public function testCatalogShowsLowestInStockPrice(): void
    {
        $products = $this->catalogById();

        $this->assertSame([170.0, 2, 'İTÜ Maçka Kampüs Kırtasiyesi', 10, 2], [
            $products[1]['price'], $products[1]['store_id'], $products[1]['store_name'], $products[1]['stock'], $products[1]['seller_count'],
        ]);
        $this->assertSame([115.0, 1, 1], [$products[3]['price'], $products[3]['store_id'], $products[3]['seller_count']]);
        $this->assertArrayNotHasKey(7, $products);
    }

    #[TestDox('Fiyat eşitse stoğu çok olan kırtasiye önce gelir')]
    public function testTieBreaksOnStock(): void
    {
        $this->assertSame(2, $this->catalogById()[6]['store_id']);
        $this->assertSame([2, 1], array_column($this->shop->productOffers(self::UNI, 6)['offers'], 'store_id'));
    }

    #[TestDox('Ürün detayı: kampüsteki satıcılar fiyata göre artan, fiyat ve stokla; stoğu 0 olan listede yok; bilinmeyen ürün 404')]
    public function testProductOffersAreSortedByPrice(): void
    {
        $offers = $this->shop->productOffers(self::UNI, 1)['offers'];
        $outOfStock = $this->shop->productOffers(self::UNI, 3)['offers'];

        $this->assertSame([2, 1], array_column($offers, 'store_id'));
        $this->assertSame([170.0, 185.0], array_column($offers, 'price'));
        $this->assertSame([10, 45], array_column($offers, 'stock'));
        $this->assertSame([1], array_column($outOfStock, 'store_id'));
        $this->assertSame([], $this->shop->productOffers(self::UNI, 7)['offers']);
        $this->assertTrue(self::expectDomainError(fn () => $this->shop->productOffers(self::UNI, 999), 404, ShopService::PRODUCT_NOT_FOUND));
        $this->assertTrue(self::expectDomainError(fn () => $this->shop->productOffers(self::UNI, 0), 404));
    }

    #[TestDox('Kırtasiye süzgeci: yalnızca o kırtasiyenin stoktaki ürünleri, o kırtasiyenin fiyatıyla; stok yenilemesi de aynı süzgeçle')]
    public function testStoreFilterShowsThatStoresPrice(): void
    {
        $filtered = $this->catalogById(1);
        $snapshot = array_column($this->shop->stockSnapshot(self::UNI, 1), null, 'id');
        $lowest = array_column($this->shop->stockSnapshot(self::UNI), null, 'id');

        $this->assertSame([185.0, 1, 2], [$filtered[1]['price'], $filtered[1]['store_id'], $filtered[1]['seller_count']]);
        $this->assertSame(185.0, $snapshot[1]['price']);
        $this->assertSame([170.0, 2], [$lowest[1]['price'], $lowest[1]['store_id']]);
        $this->assertArrayNotHasKey(7, $lowest);
    }

    #[TestDox('Tek onayla iki kırtasiyeye ayrı sipariş: her biri kendi fiyatı ve kargo ücretiyle; sepet boşalır, iki kırtasiyenin stoğu düşer')]
    public function testCheckoutCreatesOneOrderPerStore(): void
    {
        $this->shop->addToCart(self::STUDENT, self::UNI, 1, 3, 1);
        $this->shop->addToCart(self::STUDENT, self::UNI, 2, 1, 2);
        $state = $this->shop->cartState(self::STUDENT, self::UNI);
        $orders = $this->shop->checkout(self::STUDENT, self::UNI, DeliveryType::Shipping, PaymentMethod::CardDemo, 'Ali Kaya', '4242');

        $this->assertSame([1, 2], array_column($state['cart']['groups'], 'store_id'));
        $this->assertSame(round(49.90 * 2, 2), $state['deliveryOptions'][1]['fee']);
        $this->assertCount(2, $orders);
        $this->assertSame([1, 2], array_map(fn (array $o): int => (int)$o['store_id'], $orders));
        $this->assertSame([115.0, 340.0], array_map(fn (array $o): float => (float)$o['total_amount'], $orders));
        $this->assertSame([49.90, 49.90], array_map(fn (array $o): float => (float)$o['shipping_fee'], $orders));
        $this->assertSame(['Kart (Demo)', 'Kart (Demo)'], array_column($orders, 'payment_method'));
        $this->assertSame([], (new Cart())->getAll(self::STUDENT)['groups']);
        $this->assertSame(83, (int)(new Product())->find(3, 1)['current_stock']);
        $this->assertSame(8, (int)(new Product())->find(1, 2)['current_stock']);
    }

    #[TestDox('Hepsi ya da hiçbiri: ikinci kırtasiyenin siparişi reddedilirse (fiyat değişti) ilk sipariş, stok düşüşü ve sepet temizliği de geri alınır (409)')]
    public function testFailedStoreRollsBackAllOrders(): void
    {
        $this->shop->addToCart(self::STUDENT, self::UNI, 1, 3, 1);
        $this->shop->addToCart(self::STUDENT, self::UNI, 2, 1, 1);
        $ordersBefore = count($this->data->orders);
        $payload = static fn (int $storeId, float $subtotal): array => [
            'student_id' => self::STUDENT, 'store_id' => $storeId, 'subtotal' => $subtotal, 'shipping_fee' => 0.0,
            'delivery_type' => DeliveryType::Pickup, 'payment_method' => PaymentMethod::PayOnDelivery, 'clear_cart' => true,
            'card_holder' => null, 'card_last4' => null,
        ];

        try {
            (new Order())->createOrders([
                ['order' => $payload(1, 115.0), 'items' => [['product_id' => 3, 'quantity' => 1]]],
                ['order' => $payload(2, 1.0), 'items' => [['product_id' => 1, 'quantity' => 1]]],
            ]);
            $code = 0;
        } catch (DomainException $e) {
            $code = $e->getCode();
        }

        $this->assertSame(409, $code);
        $this->assertCount($ordersBefore, $this->data->orders);
        $this->assertSame(84, (int)(new Product())->find(3, 1)['current_stock']);
        $this->assertCount(2, (new Cart())->getAll(self::STUDENT)['groups']);
    }

    #[TestDox('Sepette bir kırtasiyenin kalemi stok üstündeyse hiçbir sipariş verilmez (422); sepet olduğu gibi kalır')]
    public function testCheckoutBlockedWhenOneGroupIsShort(): void
    {
        $this->shop->addToCart(self::STUDENT, self::UNI, 1, 3, 1);
        $this->shop->addToCart(self::STUDENT, self::UNI, 2, 1, 5);
        $this->data->stocks['1:2']['quantity'] = 2;
        $ordersBefore = count($this->data->orders);

        $this->assertFalse($this->shop->cartState(self::STUDENT, self::UNI)['canCheckout']);
        $this->assertTrue(self::expectDomainError(
            fn () => $this->shop->checkout(self::STUDENT, self::UNI, DeliveryType::Pickup, PaymentMethod::PayOnDelivery),
            422
        ));
        $this->assertCount($ordersBefore, $this->data->orders);
        $this->assertCount(2, (new Cart())->getAll(self::STUDENT)['groups']);
    }

    #[TestDox('Başka üniversitenin kırtasiyesinden kalan sepet satırı gösterilmez ve siparişe girmez')]
    public function testForeignStoreLinesAreIgnored(): void
    {
        (new Cart())->addItem(self::STUDENT, 3, 1, 1);
        $this->shop->addToCart(self::STUDENT, self::UNI, 1, 3, 1);
        $orders = $this->shop->checkout(self::STUDENT, self::UNI, DeliveryType::Pickup, PaymentMethod::PayOnDelivery);

        $this->assertSame([1], array_map(fn (array $o): int => (int)$o['store_id'], $orders));
        $this->assertSame(50, (int)(new Product())->find(1, 3)['current_stock']);
    }

    #[TestDox("017: çok kırtasiyeli sipariş tek fonksiyonda; her kırtasiye için 009'daki fonksiyonu çağırır, üniversite denetler, yalnızca service_role çalıştırır")]
    public function testSql017IsAtomicAndRestricted(): void
    {
        $sql = self::source('database/supabase/017_multi_store_checkout.sql');
        $repository = self::source('app/Repositories/SupabaseOrderRepository.php');

        $this->assertStringContainsString('create or replace function public.campusstock_create_student_orders(', $sql);
        $this->assertStringContainsString('public.campusstock_create_student_order(', $sql);
        $this->assertStringContainsString('CS_STORE_OUTSIDE_UNIVERSITY', $sql);
        $this->assertStringContainsString('CS_DUPLICATE_STORE', $sql);
        $this->assertStringContainsString('from public, anon, authenticated;', $sql);
        $this->assertStringContainsString('to service_role;', $sql);
        $this->assertStringNotContainsString('create table', strtolower($sql));
        $this->assertStringNotContainsString('alter table', strtolower($sql));
        $this->assertStringContainsString("rpc('campusstock_create_student_orders'", $repository);
        $this->assertStringContainsString('017_multi_store_checkout.sql', self::source('README.md'));
    }

    #[TestDox('ShopController ince: model veya OrderService kullanmaz; ürün detayı ve tek onaylı sipariş ShopService üzerinden')]
    public function testControllerDelegatesToService(): void
    {
        $controller = self::source('app/Controllers/ShopController.php');

        $this->assertDoesNotMatchRegularExpression('/use App\\\\Models\\\\|new (Cart|Product|Store|OrderService)\(/', $controller);
        $this->assertStringContainsString('$this->shop->productDetail(', $controller);
        $this->assertStringContainsString('$this->shop->checkout(', $controller);
        $this->assertStringNotContainsString('placeOrder', $controller);
        $this->assertStringNotContainsString('replaceCartAndCheckout', self::source('app/Services/ShopService.php'));
    }
}

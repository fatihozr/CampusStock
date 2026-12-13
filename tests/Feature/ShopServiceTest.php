<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Helpers\Actor;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\PickupCode;
use App\Services\OrderService;
use App\Services\OrderStatusService;
use App\Services\ReturnService;
use App\Services\ShopService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\FakeOrderModel;
use Tests\TestCase;

/** Mağaza sunucu tarafı: teslimat türü, fiyatın sunucuda belirlenmesi, sepet yalıtımı ve yetki. */
final class ShopServiceTest extends TestCase
{
    private const STUDENT_A = '3';
    private const STUDENT_B = '99';
    private const UNI_1 = 1;
    private const UNI_2 = 2;

    private ShopService $shop;
    private float $price1;
    private int $stock1;
    private Actor $kadmin;
    private Actor $otherKadmin;
    private Actor $admin;
    private Actor $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->data->carts = [];
        $this->shop = new ShopService();
        $this->price1 = (float)(new Product())->find(1, 1)['sale_price'];
        $this->stock1 = (int)(new Product())->find(1, 1)['current_stock'];
        $this->kadmin = new Actor('2', 'kadmin', [1]);
        $this->otherKadmin = new Actor('7', 'kadmin', [2]);
        $this->admin = new Actor('1', 'admin');
        $this->student = new Actor('3', 'uye');
    }

    /** @return array<string, mixed> A öğrencisinin sepetindeki 2 kalemle verdiği kargolu, kapıda ödemeli sipariş. */
    private function shippingOrder(): array
    {
        $this->shop->addToCart(self::STUDENT_A, self::UNI_1, 1, 1, 2);
        return $this->shop->checkout(self::STUDENT_A, self::UNI_1, DeliveryType::Shipping, PaymentMethod::PayOnDelivery)[0];
    }

    /** @return array<string, mixed> A öğrencisinin 1 kalemle verdiği Gel-Al, demo kartlı sipariş. */
    private function pickupCardOrder(): array
    {
        $this->shop->addToCart(self::STUDENT_A, self::UNI_1, 1, 1, 1);
        return $this->shop->checkout(self::STUDENT_A, self::UNI_1, DeliveryType::Pickup, PaymentMethod::CardDemo, '  Ali Kaya ', '1111')[0];
    }

    #[TestDox('Kargo ücreti sunucuda: Gel-Al ücretsiz, kargo 49,90 TL, 500 TL ve üstü ücretsiz')]
    public function testShippingFee(): void
    {
        $this->assertTrue(
            DeliveryType::Pickup->feeFor(100.0) === 0.0 && DeliveryType::Shipping->feeFor(100.0) === 49.90 &&
            DeliveryType::Shipping->feeFor(499.99) === 49.90 && DeliveryType::Shipping->feeFor(500.0) === 0.0 &&
            DeliveryType::Shipping->feeFor(750.0) === 0.0
        );
    }

    #[TestDox('Ödeme yöntemi adları ve başlangıç durumları tek yerde (PaymentMethod) ve 008 ile aynı')]
    public function testPaymentMethodNames(): void
    {
        $this->assertTrue(
            PaymentMethod::PayOnDelivery->recordedName(DeliveryType::Pickup) === 'Gel-Al (Teslimde)' &&
            PaymentMethod::PayOnDelivery->recordedName(DeliveryType::Shipping) === 'Kapıda Ödeme' &&
            PaymentMethod::CardDemo->recordedName(DeliveryType::Shipping) === 'Kart (Demo)' &&
            PaymentMethod::PayOnDelivery->initialStatus() === 'Bekliyor' && PaymentMethod::CardDemo->initialStatus() === 'Ödendi' &&
            PaymentMethod::tryFrom('cash_pickup') === null
        );
    }

    // Kırtasiye yetkisi: başka üniversitenin kırtasiyesi (3, üniversite 2) ve var olmayan kırtasiye
    #[TestDox('Öğrenci başka üniversitenin kırtasiyesinde sepete ekleyemez, stok göremez, o kırtasiyeye süzülmüş mağazayı açamaz')]
    public function testStudentLimitedToOwnUniversity(): void
    {
        $shop = $this->shop;
        $this->assertTrue(
            self::expectDomainError(fn () => $shop->addToCart(self::STUDENT_A, self::UNI_2, 1, 1, 1), 403) &&
            self::expectDomainError(fn () => $shop->addToCart(self::STUDENT_A, self::UNI_1, 3, 1, 1), 403) &&
            self::expectDomainError(fn () => $shop->stockSnapshot(self::UNI_1, 3), 403) &&
            self::expectDomainError(fn () => $shop->stockSnapshot(self::UNI_1, 999), 403) &&
            self::expectDomainError(fn () => $shop->catalog(self::STUDENT_A, self::UNI_1, 3), 403) &&
            self::expectDomainError(fn () => $shop->updateCart(self::STUDENT_A, self::UNI_1, 3, 1, 1), 403) &&
            $shop->authorizedStore(0, 1) === null && $shop->authorizedStore(self::UNI_1, 1) !== null
        );
    }

    // Sepet yalıtımı: her işlem parametredeki öğrencinin kendi sepetinde yapılır
    #[TestDox('Öğrenci başkasının sepetini göremez ve değiştiremez (çıkarma/güncelleme yalnızca kendi sepetine uygulanır)')]
    public function testCartIsolation(): void
    {
        $this->shop->addToCart(self::STUDENT_A, self::UNI_1, 1, 1, 2);
        $this->shop->removeFromCart(self::STUDENT_B, self::UNI_1, 1, 1);
        $this->shop->updateCart(self::STUDENT_B, self::UNI_1, 1, 1, 1);
        $cartA = (new Cart())->getForStore(self::STUDENT_A, 1);
        $cartB = (new Cart())->getForStore(self::STUDENT_B, 1);
        $this->assertTrue(
            (int)($cartA['items'][1]['quantity'] ?? 0) === 2 && (int)($cartB['items'][1]['quantity'] ?? 0) === 1 &&
            (int)($this->shop->cartState(self::STUDENT_B, self::UNI_1)['cart']['groups'][0]['items'][1]['quantity'] ?? 0) === 1
        );
    }

    #[TestDox("Başka öğrencinin boş sepetiyle sipariş verilemez; A'nın sepeti etkilenmez")]
    public function testEmptyCartCheckoutIsRejected(): void
    {
        $this->shop->addToCart(self::STUDENT_A, self::UNI_1, 1, 1, 2);
        $this->shop->updateCart(self::STUDENT_B, self::UNI_1, 1, 1, 1);
        $this->shop->removeFromCart(self::STUDENT_B, self::UNI_1, 1, 1);
        $this->assertTrue(
            self::expectDomainError(fn () => $this->shop->checkout(self::STUDENT_B, self::UNI_1, DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
            (int)((new Cart())->getForStore(self::STUDENT_A, 1)['items'][1]['quantity'] ?? 0) === 2
        );
    }

    // Sepetten kargolu sipariş: ücret sunucuda, sepet temizlenir, sipariş öğrencinin kendisine yazılır
    #[TestDox("Kargolu sipariş: ücret sunucuda eklenir, Gel-Al kodu yoktur, ödeme 'Kapıda Ödeme', sepet temizlenir, stok düşer")]
    public function testShippingOrder(): void
    {
        $shippingOrder = $this->shippingOrder();
        $expectedSubtotal = round($this->price1 * 2, 2);
        $expectedFee = DeliveryType::Shipping->feeFor($expectedSubtotal);
        $this->assertTrue(
            $shippingOrder['delivery_type'] === 'shipping' && $shippingOrder['pickup_code'] === null &&
            (float)$shippingOrder['shipping_fee'] === $expectedFee && (float)$shippingOrder['total_amount'] === $expectedSubtotal &&
            (float)$shippingOrder['final_amount'] === round($expectedSubtotal + $expectedFee, 2) &&
            $shippingOrder['payment_method'] === 'Kapıda Ödeme' && $shippingOrder['student_id'] === self::STUDENT_A &&
            empty((new Cart())->getForStore(self::STUDENT_A, 1)['items']) &&
            (int)(new Product())->find(1, 1)['current_stock'] === $this->stock1 - 2 &&
            (new Order())->findByPickupCode(PickupCode::for((int)$shippingOrder['id'])) === null
        );
    }

    #[TestDox("Öğrenci başkasının siparişini göremez: liste yalnızca kendi siparişleri, iade talebi 'bulunamadı'")]
    public function testStudentCannotSeeOthersOrder(): void
    {
        $shippingOrder = $this->shippingOrder();
        $this->assertTrue(
            !in_array($shippingOrder['id'], array_column((new Order())->getAll(['student_id' => self::STUDENT_B]), 'id'), true) &&
            in_array($shippingOrder['id'], array_column((new Order())->getAll(['student_id' => self::STUDENT_A]), 'id'), true) &&
            self::expectDomainError(fn () => (new ReturnService())->createRequest(new Actor(self::STUDENT_B, 'uye'), (int)$shippingOrder['id'], 1, 'Deneme'), 404)
        );
    }

    #[TestDox("Gel-Al siparişi ücretsizdir, Gel-Al kodu vardır; demo kart 'Kart (Demo)' / 'Ödendi' yazılır")]
    public function testPickupCardOrder(): void
    {
        $pickupOrder = $this->pickupCardOrder();
        $this->assertTrue(
            $pickupOrder['delivery_type'] === 'pickup' && (float)$pickupOrder['shipping_fee'] === 0.0 &&
            $pickupOrder['pickup_code'] === PickupCode::for((int)$pickupOrder['id']) &&
            (float)$pickupOrder['final_amount'] === round($this->price1, 2) &&
            $pickupOrder['payment_method'] === 'Kart (Demo)' && $pickupOrder['payment_status'] === 'Ödendi'
        );
    }

    // İstekte fiyat/tutar değiştirilirse sunucu kabul etmez
    #[TestDox('İstekte fiyat, tutar veya kargo değiştirilemez: birim fiyat stoktan, aynı ürün tek kalemde birleşir')]
    public function testTamperedPricesAreIgnored(): void
    {
        $tampered = (new OrderService())->createOrder('3', 1, [
            ['product_id' => 1, 'quantity' => 1, 'unit_price' => 0.01, 'line_total' => 0.01, 'sale_price' => 0.01],
            ['product_id' => 1, 'quantity' => 1, 'unit_price' => 0],
        ], DeliveryType::Shipping, PaymentMethod::PayOnDelivery);
        $this->assertTrue(
            count($tampered['items']) === 1 && (int)$tampered['items'][0]['quantity'] === 2 &&
            (float)$tampered['items'][0]['unit_price'] === $this->price1 &&
            (float)$tampered['final_amount'] === round($this->price1 * 2 + DeliveryType::Shipping->feeFor($this->price1 * 2), 2)
        );
    }

    #[TestDox('Sipariş girdisi sunucuda doğrulanır: boş, sıfır/negatif/ondalık miktar, bilinmeyen ürün, stok üstü, başka kırtasiye, boş öğrenci')]
    public function testOrderInputIsValidated(): void
    {
        $orderService = new OrderService();
        $pickup = DeliveryType::Pickup;
        $pay = PaymentMethod::PayOnDelivery;
        $this->assertTrue(
            self::expectDomainError(fn () => $orderService->createOrder('3', 1, [], $pickup, $pay), 422) &&
            self::expectDomainError(fn () => $orderService->createOrder('3', 1, [['product_id' => 1, 'quantity' => 0]], $pickup, $pay), 422) &&
            self::expectDomainError(fn () => $orderService->createOrder('3', 1, [['product_id' => 1, 'quantity' => -2]], $pickup, $pay), 422) &&
            self::expectDomainError(fn () => $orderService->createOrder('3', 1, [['product_id' => 1, 'quantity' => 1.5]], $pickup, $pay), 422) &&
            self::expectDomainError(fn () => $orderService->createOrder('3', 1, [['product_id' => 9999, 'quantity' => 1]], $pickup, $pay), 422) &&
            self::expectDomainError(fn () => $orderService->createOrder('3', 1, [['product_id' => 1, 'quantity' => 100000]], $pickup, $pay), 422) &&
            self::expectDomainError(fn () => $orderService->createOrder('3', 2, [['product_id' => 1, 'quantity' => 1]], $pickup, $pay), 422) &&
            self::expectDomainError(fn () => $orderService->createOrder(' ', 1, [['product_id' => 1, 'quantity' => 1]], $pickup, $pay), 403)
        );
    }

    // Sipariş durumu ve iade kararı yetkisi tek yerde (Actor::canManageOrders: rol yetkisi + kırtasiye ataması)
    #[TestDox('Sipariş/iade yönetimi: Genel Admin her kırtasiye, KAdmin yalnızca atandığı; öğrenci hiçbiri')]
    public function testCanManageOrders(): void
    {
        $this->assertTrue(
            $this->admin->canManageOrders(1) && $this->admin->canManageOrders(3) &&
            $this->kadmin->canManageOrders(1) && !$this->kadmin->canManageOrders(2) && !$this->kadmin->canManageOrders(null) &&
            !$this->student->canManageOrders(1) && !(new Actor('5', 'kadmin', []))->canManageOrders(1)
        );
    }

    #[TestDox('KAdmin başka kırtasiyenin siparişini değiştiremez; öğrenci hiçbir siparişi değiştiremez (kendi siparişi dahil)')]
    public function testOtherManagerAndStudentCannotChangeOrder(): void
    {
        $statusService = new OrderStatusService();
        $ownOrderId = (int)$this->pickupCardOrder()['id'];
        $this->assertTrue(
            self::expectDomainError(fn () => $statusService->changeStatus($this->otherKadmin, $ownOrderId, 'İptal edildi'), 404) &&
            self::expectDomainError(fn () => $statusService->changeStatus(new Actor(self::STUDENT_A, 'uye'), $ownOrderId, 'İptal edildi'), 403) &&
            (new Order())->findById($ownOrderId)['order_status'] === 'Hazırlanıyor'
        );
    }

    #[TestDox("KAdmin kendi kırtasiyesinin siparişini günceller; başka kırtasiyenin KAdmin'i ve öğrenci iade kararı veremez")]
    public function testManagerUpdatesOwnOrderAndReturnDecisionIsGuarded(): void
    {
        $ownOrderId = (int)$this->pickupCardOrder()['id'];
        (new OrderStatusService())->deliverPickup($this->kadmin, PickupCode::for($ownOrderId));
        $panelReturnId = (new ReturnService())->createRequest(new Actor(self::STUDENT_A, 'uye'), $ownOrderId, 1, 'Ucu kırık');
        $this->assertTrue(
            (new Order())->findById($ownOrderId)['order_status'] === 'Teslim edildi' &&
            self::expectDomainError(fn () => (new ReturnService())->decide($this->otherKadmin, $panelReturnId, 'Onaylandı'), 404) &&
            self::expectDomainError(fn () => (new ReturnService())->decide(new Actor(self::STUDENT_A, 'uye'), $panelReturnId, 'Onaylandı'), 403) &&
            (new ReturnRequest())->findById($panelReturnId)['status'] === 'Talep edildi'
        );
    }

    #[TestDox("Yetki Role.php'de tanımlı: 'order_management' Genel Admin ve KAdmin'de var, Üye'de yok; panel ve API herkese kapalı kontrolü kullanmaz")]
    public function testOrderManagementPermission(): void
    {
        $roleModel = new Role();
        $this->assertTrue(
            in_array('order_management', $roleModel->findBySlug('admin')['permissions'], true) &&
            in_array('order_management', $roleModel->findBySlug('kadmin')['permissions'], true) &&
            !in_array('order_management', $roleModel->findBySlug('uye')['permissions'], true) &&
            !str_contains(self::source('app/Controllers/OrderController.php'), 'canWriteManagementData') &&
            !str_contains(self::source('app/Views/returns/index.php'), 'canWriteManagementData')
        );
    }

    #[TestDox("PUT /api/v1/orders/{id}/status OrderStatusService ile açıldı; POST /api/v1/orders teslimat türünü alır, kırtasiye yetkisi ShopService'te")]
    public function testOrderApiUsesServices(): void
    {
        $orderApiSrc = self::source('app/Controllers/Api/OrderApiController.php');
        preg_match('/public function updateStatus\(.*?\n    \}\n/s', $orderApiSrc, $updateStatusBody);
        preg_match('/public function store\(\).*?\n    \}\n/s', $orderApiSrc, $storeBody);
        $this->assertTrue(
            isset($updateStatusBody[0]) && str_contains($updateStatusBody[0], "requireRoleUser(['admin', 'kadmin'])") &&
            str_contains($updateStatusBody[0], 'OrderStatusService') && !str_contains($updateStatusBody[0], 'denyManagementWrite') &&
            isset($storeBody[0]) && str_contains($storeBody[0], 'DeliveryType::tryFrom') && str_contains($storeBody[0], 'authorizedStore(') &&
            !str_contains($storeBody[0], '$e->getMessage(), 400')
        );
    }

    #[TestDox("ShopController ince: model veya OrderService'e doğrudan erişmez; servisler oturum okumaz; dağınık ödeme metinleri kalmadı")]
    public function testShopControllerIsThin(): void
    {
        $shopControllerSrc = self::source('app/Controllers/ShopController.php');
        $orderModelSrc = self::source('app/Models/Order.php');
        $orderServiceSrc = self::source('app/Services/OrderService.php');
        $this->assertTrue(
            !preg_match('/use App\\\\Models\\\\|new (Cart|Product|Store|OrderService)\(/', $shopControllerSrc) &&
            !str_contains($orderServiceSrc, '$_SESSION') && !str_contains(self::source('app/Services/ShopService.php'), '$_SESSION') &&
            !str_contains($orderModelSrc, "'cash_pickup'") && !str_contains($orderServiceSrc, "'cash_pickup'") &&
            !str_contains($shopControllerSrc, "'cash_pickup'")
        );
    }

    #[TestDox('Supabase siparişi geçersiz öğrenci kimliğiyle yazılmaz (ilk kullanıcıya düşme kalktı); öğrenci süzgeci UUID değilse liste boş')]
    public function testSupabaseOrderNeedsValidStudent(): void
    {
        $supabaseOrderSrc = self::source('app/Repositories/SupabaseOrderRepository.php');
        $this->assertTrue(
            str_contains($supabaseOrderSrc, 'requireUuid($order[\'student_id\'])') && !str_contains($supabaseOrderSrc, 'resolveKullaniciUuid') &&
            !str_contains($supabaseOrderSrc, "select('kullanici', ['select' => 'kullanici_id', 'limit' => 1])") &&
            str_contains($supabaseOrderSrc, "if (!self::isUuid(\$filters['student_id'])) {") &&
            (new Order())->getAll(['student_id' => 'yok']) === []
        );
    }

    #[TestDox("Gel-Al siparişi (veya teslimat türü bilinmeyen sipariş) 'Kargoya verildi' yapılamaz; durum formundan değil, teslim koduyla teslim edilir")]
    public function testPickupOrderCannotBeShipped(): void
    {
        $orders = new FakeOrderModel([
            15 => ['id' => 15, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'Hazırlanıyor', 'delivery_type' => 'pickup', 'items' => []],
            16 => ['id' => 16, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'Hazırlanıyor', 'items' => []],
        ]);
        $pickupStatusService = new OrderStatusService($orders);
        $this->assertTrue(
            self::expectDomainError(fn () => $pickupStatusService->changeStatus($this->kadmin, 15, 'Kargoya verildi'), 422) &&
            self::expectDomainError(fn () => $pickupStatusService->changeStatus($this->kadmin, 16, 'Kargoya verildi'), 422) &&
            self::expectDomainError(fn () => $pickupStatusService->changeStatus($this->kadmin, 15, 'Teslim edildi'), 422, 'Gel-Al siparişi öğrencinin teslim koduyla teslim edilir (Siparişler > Teslim kodu).') &&
            $orders->changes === []
        );
    }

    #[TestDox('Atanmamış yönetici (genel_admin kaydı ve kırtasiye ataması yok) Genel Admin olmaz, hiçbir kırtasiyeyi yönetemez')]
    public function testUnassignedManagerManagesNothing(): void
    {
        $this->assertTrue(
            User::managerRole(true, [])[1] === 'admin' &&
            User::managerRole(false, [1])[1] === 'kadmin' &&
            User::managerRole(false, [])[1] === 'kadmin' &&
            !Actor::fromUser(['id' => 'm1', 'role_slug' => User::managerRole(false, [])[1], 'store_ids' => []])->canManageOrders(1)
        );
    }

    #[TestDox("POST /api/v1/orders: metin olmayan delivery_type Gel-Al'a düşmez (422); sipariş yazıldıktan sonraki okuma hatası başarısızlık sayılmaz")]
    public function testOrderApiDeliveryTypeParsing(): void
    {
        preg_match('/public function store\(\).*?\n    \}\n/s', self::source('app/Controllers/Api/OrderApiController.php'), $storeBody);
        $this->assertTrue(
            isset($storeBody[0]) && str_contains($storeBody[0], '$delivery = is_string($rawDelivery) ? DeliveryType::tryFrom($rawDelivery) : null;') &&
            str_contains(self::source('app/Models/Order.php'), 'oluşturuldu ama okunamadı')
        );
    }

    #[TestDox("008: fiyat RPC'de kilitli stok satırından okunur, ara toplam doğrulanır, kargo ve sepet temizliği aynı işlemde")]
    public function testSql008LocksPriceAndClearsCart(): void
    {
        $sql008 = self::source('database/supabase/008_order_delivery_and_cart.sql');
        $supabaseOrderSrc = self::source('app/Repositories/SupabaseOrderRepository.php');
        $this->assertTrue(
            str_contains($sql008, 'drop function if exists public.campusstock_create_student_order(uuid, bigint, jsonb, text, numeric)') &&
            preg_match('/select fiyat\s+into v_fiyat\s+from public\.stok.*?for update/s', $sql008) === 1 &&
            str_contains($sql008, 'CS_PRICE_CHANGED') && str_contains($sql008, 'is distinct from') && str_contains($sql008, 'if v_fiyat is null') &&
            str_contains($sql008, 'insert into public.kargo') &&
            str_contains($sql008, 'delete from public.sepet_urun') && !str_contains($sql008, "'unit_price'") &&
            preg_match('/public function create\(.*?\n    \}\n/s', $supabaseOrderSrc, $orderCreateBody) === 1 &&
            str_contains($orderCreateBody[0], "'p_expected_subtotal'") && !str_contains($orderCreateBody[0], 'unit_price')
        );
    }
}

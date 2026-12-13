<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Helpers\Actor;
use App\Models\Order;
use App\Models\OrderSummary;
use App\Models\Product;
use App\Services\PickupCode;
use App\Services\OrderService;
use App\Services\OrderStatusService;
use App\Services\ReturnService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/** Siparişler tek kaynaktan (repository) okunur ve yazılır; panel, hesap ve raporlar aynı siparişleri görür. */
final class OrderRepositoryTest extends TestCase
{
    /**
     * Ürün 1'den 2 adetlik Gel-Al siparişi; istekteki fiyat (0,01) yok sayılır.
     *
     * @return array<string, mixed>
     */
    private static function createPickupOrder(): array
    {
        return (new OrderService())->createOrder(
            '3',
            1,
            [['product_id' => 1, 'quantity' => 2, 'unit_price' => 0.01, 'line_total' => 0.02]],
            DeliveryType::Pickup,
            PaymentMethod::PayOnDelivery
        );
    }

    private static function stockOfPen(): float
    {
        return (float)(new Product())->find(1, 1)['current_stock'];
    }

    #[TestDox('/orders, /account/orders ve raporlar aynı siparişleri gösterir')]
    public function testAllScreensShowSameOrders(): void
    {
        $orders = new Order();
        $listed = $orders->getAll();
        $summaryIds = array_column((new OrderSummary())->getAll(), 'id');
        $firstOrder = $orders->findById(1);
        $this->assertTrue(
            array_column($listed, 'id') === $summaryIds && $summaryIds === [2, 1] &&
            $listed[0]['order_no'] === 'SIP-00002' && $listed[0]['pickup_code'] === PickupCode::for(2) && str_starts_with($listed[0]['pickup_code'], 'CS-0002-') &&
            is_array($firstOrder) && count($firstOrder['items']) === 2 && $firstOrder['student_full_name'] === 'Ali Kaya' &&
            $firstOrder['student_email'] === 'ali.kaya@itu.edu.tr' && $firstOrder['order_status'] === 'Teslim edildi' &&
            $orders->findByOrderNo('SIP-00001')['id'] === 1 && $orders->findByPickupCode(PickupCode::for(2))['id'] === 2 && $orders->findByPickupCode('CS-0002') === null &&
            $orders->findById(999) === null && $orders->getOrderItems(999) === []
        );
    }

    #[TestDox('Öğrenci yalnızca kendi siparişlerini görür; boş öğrenci kimliği hiçbir sipariş döndürmez')]
    public function testStudentSeesOnlyOwnOrders(): void
    {
        $orders = new Order();
        $this->assertTrue(
            array_column($orders->getAll(['student_id' => 3]), 'id') === [1] &&
            array_column($orders->getAll(['student_id' => '3']), 'id') === [1] &&
            $orders->getAll(['student_id' => '']) === [] &&
            array_column($orders->getAll(['order_status' => 'Hazırlanıyor']), 'id') === [2] &&
            $orders->getAll(['store_id' => 2]) === []
        );
    }

    #[TestDox('KAdmin yalnızca atandığı kırtasiyelerin siparişlerini görür: çoklu atama süzülür, boş atama hiçbir sipariş döndürmez')]
    public function testManagerSeesOnlyAssignedStores(): void
    {
        $orders = new Order();
        $orderApiSrc = self::source('app/Controllers/Api/OrderApiController.php');
        $this->assertTrue(
            array_column($orders->getAll(['store_ids' => [1, 2]]), 'id') === [2, 1] &&
            $orders->getAll(['store_ids' => [2]]) === [] && $orders->getAll(['store_ids' => []]) === [] &&
            $orders->getAll(['store_ids' => [0]]) === [] &&
            str_contains($orderApiSrc, "\$filters['store_ids'] = \$requestedStore !== null ? [\$requestedStore] : \$actor->storeIds;") &&
            str_contains($orderApiSrc, '$actor->storeIds === [] || ($requestedStore !== null && !$actor->canManageStore($requestedStore))') &&
            str_contains($orderApiSrc, '$managesStore = $actor->canManageStore(') &&
            !str_contains($orderApiSrc, "'search'")
        );
    }

    #[TestDox("Yeni sipariş repository'ye yazılır, 'Hazırlanıyor' ile başlar, stok düşer, fiyat istekten değil stoktan gelir; her ekranda görünür")]
    public function testNewOrderIsWrittenAndPricedFromStock(): void
    {
        $stockBefore = self::stockOfPen();
        $created = self::createPickupOrder();
        $stockAfterOrder = self::stockOfPen();
        $createdId = (int)$created['id'];
        $catalogPrice = (float)(new Product())->find(1, 1)['sale_price'];
        $this->assertTrue(
            $created['order_status'] === 'Hazırlanıyor' && $created['payment_method'] === 'Gel-Al (Teslimde)' &&
            $created['payment_status'] === 'Bekliyor' && $stockAfterOrder === $stockBefore - 2 &&
            (float)$created['items'][0]['unit_price'] === $catalogPrice && (float)$created['final_amount'] === round($catalogPrice * 2, 2) &&
            in_array($createdId, array_column((new Order())->getAll(['student_id' => 3]), 'id'), true) &&
            in_array($createdId, array_column((new OrderSummary())->getAll(), 'id'), true)
        );
    }

    #[TestDox('Sipariş kaleminde ürün kimliği tek anahtarda (product_id; tekrar eden id yok)')]
    public function testOrderItemHasSingleProductKey(): void
    {
        $created = self::createPickupOrder();
        $this->assertTrue(!array_key_exists('id', $created['items'][0]) && (int)$created['items'][0]['product_id'] === 1);
    }

    #[TestDox("Siparişte uydurma varsayılan yok; tanınmayan durum 'son durumda' değil ayrı belirtilir, bilinmeyen alan '—'")]
    public function testNoFabricatedOrderDefaults(): void
    {
        $created = self::createPickupOrder();
        $unknownStatusOrder = ['order_status' => 'Kayıp Durum', 'payment_method' => null, 'payment_status' => null, 'store_name' => null] + $created;
        [$unknownStatusHtml, $unknownStatusWarnings] = self::renderPanelView('orders/detail', [
            'order' => $unknownStatusOrder, 'nextStatuses' => [], 'statusKnown' => false, 'canWrite' => true, 'awaitsPickup' => false, 'canShip' => false, 'carriers' => [], 'shipInput' => [], 'shipErrors' => [],
        ]);
        [$finalStatusHtml] = self::renderPanelView('orders/detail', [
            'order' => ['order_status' => 'Teslim edildi'] + $created, 'nextStatuses' => [], 'statusKnown' => true, 'canWrite' => true, 'awaitsPickup' => false, 'canShip' => false, 'carriers' => [], 'shipInput' => [], 'shipErrors' => [],
        ]);
        $supabaseRepoSources = implode("\n", array_map(
            fn (string $f): string => self::source('app/Repositories/' . $f . '.php'),
            ['SupabaseOrderRepository', 'SupabaseProductRepository', 'SupabaseStoreRepository', 'SupabaseUniversityRepository', 'SupabaseCategoryRepository', 'SupabaseStockMovementRepository', '../Models/Cart']
        ));
        $fabricatedLiterals = ['Misafir Kullanıcı', "?? 'Nakit'", "?? 'Bekliyor'", "?? 'Hazırlanıyor'", '?? date(', '?? 1)', 'Şube #', 'Genel Kırtasiye', "'08:30'", 'Bağımsız Şube', "'is_active'", "'status'        => 'active'", 'Ürün #'];
        $foundLiterals = array_values(array_filter($fabricatedLiterals, fn (string $l): bool => str_contains($supabaseRepoSources, $l)));
        $this->assertTrue(
            $foundLiterals === [] && $unknownStatusWarnings === [] &&
            str_contains($unknownStatusHtml, 'Sipariş durumu tanınmıyor') && !str_contains($unknownStatusHtml, 'son durumunda') &&
            str_contains($unknownStatusHtml, '— · —') &&
            str_contains($finalStatusHtml, 'son durumunda') && !str_contains($finalStatusHtml, 'tanınmıyor'),
            implode(', ', $foundLiterals) . implode(' | ', $unknownStatusWarnings)
        );
    }

    #[TestDox("Sipariş durum değişikliği kalıcıdır ve iptalde stok geri eklenir (önceki SQLite 'received' sorunu yok)")]
    public function testCancellationPersistsAndRestoresStock(): void
    {
        $kadmin = new Actor('2', 'kadmin', [1]);
        $stockBefore = self::stockOfPen();
        $createdId = (int)self::createPickupOrder()['id'];
        (new OrderStatusService())->changeStatus($kadmin, $createdId, 'İptal edildi');
        $cancelledSummary = array_values(array_filter((new OrderSummary())->getAll(), fn (array $o): bool => $o['id'] === $createdId))[0] ?? [];
        $this->assertTrue(
            (new Order())->findById($createdId)['order_status'] === 'İptal edildi' &&
            ($cancelledSummary['order_status'] ?? null) === 'İptal edildi' &&
            self::stockOfPen() === $stockBefore &&
            self::expectDomainError(fn () => (new OrderStatusService())->changeStatus($kadmin, $createdId, 'Hazırlanıyor'), 422)
        );
    }

    #[TestDox('Teslim edilmiş siparişte iade açılır; başkasının siparişi bulunamaz')]
    public function testReturnOnDeliveredOrder(): void
    {
        $localReturnId = (new ReturnService())->createRequest(new Actor('3', 'uye'), 1, 1, 'Ucu kırık geldi');
        $this->assertTrue(
            $localReturnId > 0 &&
            self::expectDomainError(fn () => (new ReturnService())->createRequest(new Actor('99', 'uye'), 1, 3, 'Deneme'), 404)
        );
    }

    #[TestDox('Order yerel veritabanı kullanmaz (PDO, Database, ensureTableExists yok)')]
    public function testOrderUsesNoLocalDatabase(): void
    {
        $orderSrc = self::source('app/Models/Order.php');
        $this->assertTrue(
            !str_contains($orderSrc, 'PDO') && !str_contains($orderSrc, 'Database') && !str_contains($orderSrc, 'ensureTableExists')
        );
    }
}

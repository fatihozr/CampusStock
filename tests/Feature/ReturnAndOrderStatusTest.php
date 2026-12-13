<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\OrderController;
use App\Controllers\Api\PosApiController;
use App\Controllers\PosController;
use App\Controllers\SaleController;
use App\Enums\OrderStatus;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Services\OrderStatusService;
use App\Services\PosService;
use App\Services\ReturnService;
use App\Services\SupabaseClient;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionClass;
use ReflectionClassConstant;
use Tests\Support\FakeOrderModel;
use Tests\TestCase;

/** Sipariş bazlı iade talebi ve kararı, sipariş durum geçişleri; POS kaldırıldı. */
final class ReturnAndOrderStatusTest extends TestCase
{
    private FakeOrderModel $orders;
    private ReturnService $returnService;
    private Actor $student;
    private Actor $otherStudent;
    private Actor $kadmin;
    private Actor $otherKadmin;
    private Actor $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = new FakeOrderModel([
            10 => ['id' => 10, 'student_id' => '3', 'student_full_name' => 'Ali Kaya', 'store_id' => 1, 'order_status' => 'Teslim edildi',
                   'items' => [['product_id' => 1, 'quantity' => 2, 'unit_price' => 185.0, 'product_name' => 'Kalem'],
                               ['product_id' => 3, 'quantity' => 1, 'unit_price' => 115.0, 'product_name' => 'Defter']]],
            11 => ['id' => 11, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'Kargoya verildi', 'delivery_type' => 'shipping',
                   'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 185.0]]],
            12 => ['id' => 12, 'student_id' => '99', 'store_id' => 1, 'order_status' => 'Teslim edildi',
                   'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 185.0]]],
            13 => ['id' => 13, 'student_id' => '3', 'store_id' => 2, 'order_status' => 'Teslim edildi',
                   'items' => [['product_id' => 4, 'quantity' => 1, 'unit_price' => 175.0]]],
        ]);
        // İade deposu tutarı ve kırtasiyeyi veritabanındaki siparişten okur: sahte siparişler bellek içi veriye de yazılır.
        foreach ($this->orders->orders as $fakeOrderId => $fakeOrder) {
            $this->data->orders[$fakeOrderId] = [
                'id' => $fakeOrderId, 'student_id' => $fakeOrder['student_id'], 'store_id' => $fakeOrder['store_id'],
                'order_status' => $fakeOrder['order_status'], 'payment_method' => 'Gel-Al (Teslimde)', 'payment_status' => 'Bekliyor',
                'card_holder' => null, 'card_last4' => null, 'shipping_fee' => null, 'shipment_status' => null,
                'total_amount' => array_sum(array_map(fn (array $i): float => $i['quantity'] * $i['unit_price'], $fakeOrder['items'])),
                'created_at' => date('Y-m-d H:i:s'),
                'items' => array_map(fn (array $i): array => ['product_id' => $i['product_id'], 'quantity' => $i['quantity'], 'unit_price' => $i['unit_price']], $fakeOrder['items']),
            ];
        }
        $this->returnService = new ReturnService(new ReturnRequest(), $this->orders);
        $this->student = new Actor('3', 'uye');
        $this->otherStudent = new Actor('99', 'uye');
        $this->kadmin = new Actor('2', 'kadmin', [1]);
        $this->otherKadmin = new Actor('7', 'kadmin', [2]);
        $this->admin = new Actor('1', 'admin');
    }

    /** Öğrencinin 10 numaralı siparişteki kalem (ürün 1, 2 adet) için açtığı iade. */
    private function createPenReturn(): int
    {
        return $this->returnService->createRequest($this->student, 10, 1, '  Kalem ucu kırık geldi  ');
    }

    private static function stockOf(int $productId): float
    {
        return (float)(new Product())->find($productId)['current_stock'];
    }

    private function statusService(): OrderStatusService
    {
        return new OrderStatusService($this->orders);
    }

    #[TestDox('Öğrenci kendi teslim edilmiş siparişindeki satır için iade talebi açar (satırın tamamı)')]
    public function testStudentOpensReturnForWholeLine(): void
    {
        $newReturnId = $this->createPenReturn();
        $createdReturn = (new ReturnRequest())->findById($newReturnId);
        $createdRow = array_values(array_filter((new ReturnRequest())->getAll(), fn (array $r): bool => $r['id'] === $newReturnId))[0] ?? [];
        $this->assertTrue(
            $createdReturn !== null && $createdReturn['status'] === 'Talep edildi' && $createdReturn['store_id'] === 1 &&
            abs((float)($createdRow['return_amount'] ?? 0) - 370.0) < 0.001 && ($createdRow['reason'] ?? '') === 'Kalem ucu kırık geldi'
        );
    }

    #[TestDox('Öğrenci başkasının siparişine iade açamaz (sipariş bulunamadı, 404)')]
    public function testStudentCannotReturnOthersOrder(): void
    {
        $this->assertTrue(
            self::expectDomainError(fn () => $this->returnService->createRequest($this->student, 12, 1, 'Deneme'), 404) &&
            self::expectDomainError(fn () => $this->returnService->createRequest($this->otherStudent, 10, 3, 'Deneme'), 404)
        );
    }

    #[TestDox('Teslim edilmemiş siparişe iade açılamaz')]
    public function testUndeliveredOrderCannotBeReturned(): void
    {
        $this->assertTrue(self::expectDomainError(fn () => $this->returnService->createRequest($this->student, 11, 1, 'Deneme'), 422));
    }

    #[TestDox('Siparişte olmayan ürüne ve olmayan siparişe iade açılamaz')]
    public function testUnknownLineOrOrderCannotBeReturned(): void
    {
        $this->assertTrue(
            self::expectDomainError(fn () => $this->returnService->createRequest($this->student, 10, 9, 'Deneme'), 404) &&
            self::expectDomainError(fn () => $this->returnService->createRequest($this->student, 999, 1, 'Deneme'), 404)
        );
    }

    #[TestDox('Aynı satır için ikinci iade talebi açılamaz')]
    public function testSecondReturnForSameLineIsRejected(): void
    {
        $this->createPenReturn();
        $this->assertTrue(self::expectDomainError(fn () => $this->returnService->createRequest($this->student, 10, 1, 'Tekrar'), 422));
    }

    #[TestDox('İade nedeni boş veya 500 karakterden uzun olamaz')]
    public function testReasonLength(): void
    {
        $this->assertTrue(
            self::expectDomainError(fn () => $this->returnService->createRequest($this->student, 10, 3, '   '), 422) &&
            self::expectDomainError(fn () => $this->returnService->createRequest($this->student, 10, 3, str_repeat('a', 501)), 422)
        );
    }

    #[TestDox('Yönetici hesabı öğrenci adına iade talebi açamaz')]
    public function testManagerCannotOpenReturn(): void
    {
        $this->assertTrue(self::expectDomainError(fn () => $this->returnService->createRequest($this->kadmin, 10, 3, 'Deneme'), 403));
    }

    #[TestDox('Öğrencinin siparişlerindeki iade durumları sipariş ve ürün bazında döner')]
    public function testReturnStatusesPerOrderAndProduct(): void
    {
        $this->createPenReturn();
        $this->assertTrue(
            ($this->returnService->statusesForOrders([['id' => 10], ['id' => 11]])[10][1] ?? null) === 'Talep edildi' &&
            !isset($this->returnService->statusesForOrders([['id' => 11]])[11])
        );
    }

    #[TestDox("Başka kırtasiyenin KAdmin'i ve öğrenci iadeyi onaylayamaz")]
    public function testOnlyOwnManagerApproves(): void
    {
        $newReturnId = $this->createPenReturn();
        $stockBefore = self::stockOf(1);
        $this->assertTrue(
            self::expectDomainError(fn () => $this->returnService->approve($this->otherKadmin, $newReturnId), 404) &&
            self::expectDomainError(fn () => $this->returnService->approve($this->student, $newReturnId), 403) &&
            self::stockOf(1) === $stockBefore
        );
    }

    #[TestDox('KAdmin kendi kırtasiyesinin iadesini onaylar; satırın tamamı stoğa eklenir')]
    public function testManagerApprovesAndStockIncreases(): void
    {
        $newReturnId = $this->createPenReturn();
        $stockBefore = self::stockOf(1);
        $this->returnService->decide($this->kadmin, $newReturnId, 'Onaylandı');
        $stockAfter = self::stockOf(1);
        $this->assertTrue(
            (new ReturnRequest())->findById($newReturnId)['status'] === 'Onaylandı' && $stockAfter === $stockBefore + 2,
            "Stok: {$stockBefore} → {$stockAfter}"
        );
    }

    #[TestDox('Onaylanmış iade ikinci kez onaylanamaz veya reddedilemez; stok bir kez artar')]
    public function testApprovedReturnIsFinal(): void
    {
        $newReturnId = $this->createPenReturn();
        $this->returnService->decide($this->kadmin, $newReturnId, 'Onaylandı');
        $stockAfter = self::stockOf(1);
        $this->assertTrue(
            self::expectDomainError(fn () => $this->returnService->approve($this->kadmin, $newReturnId), 422) &&
            self::expectDomainError(fn () => $this->returnService->reject($this->admin, $newReturnId), 422) &&
            self::stockOf(1) === $stockAfter
        );
    }

    #[TestDox('Reddedilen iade stoğu değiştirmez ve aynı satıra yeniden talep açılamaz')]
    public function testRejectedReturnKeepsStock(): void
    {
        $rejectId = $this->returnService->createRequest($this->student, 10, 3, 'Vazgeçtim');
        $defterStock = self::stockOf(3);
        $this->returnService->decide($this->admin, $rejectId, 'Reddedildi');
        $this->assertTrue(
            (new ReturnRequest())->findById($rejectId)['status'] === 'Reddedildi' &&
            self::stockOf(3) === $defterStock &&
            self::expectDomainError(fn () => $this->returnService->createRequest($this->student, 10, 3, 'Tekrar'), 422)
        );
    }

    #[TestDox('Panelden yalnızca Onaylandı veya Reddedildi kararı verilebilir')]
    public function testOnlyApproveOrRejectDecisions(): void
    {
        $rejectId = $this->returnService->createRequest($this->student, 10, 3, 'Vazgeçtim');
        $this->returnService->decide($this->admin, $rejectId, 'Reddedildi');
        $this->assertTrue(
            self::expectDomainError(fn () => $this->returnService->decide($this->admin, $rejectId, 'Tamamlandı'), 422) &&
            self::expectDomainError(fn () => $this->returnService->decide($this->admin, $rejectId, 'Beklemede'), 422)
        );
    }

    #[TestDox('KAdmin kendi kırtasiyesinin kargodaki siparişini Kargoya verildi → Teslim edildi yapar')]
    public function testManagerDeliversOwnOrder(): void
    {
        $this->statusService()->changeStatus($this->kadmin, 11, 'Teslim edildi');
        $this->assertTrue(
            $this->orders->orders[11]['order_status'] === 'Teslim edildi' &&
            end($this->orders->changes) == [11, OrderStatus::Delivered, '2']
        );
    }

    #[TestDox('Geçersiz geçiş reddedilir (Teslim edildi → Hazırlanıyor, Teslim edildi → İptal edildi)')]
    public function testInvalidTransitionsAreRejected(): void
    {
        $statusService = $this->statusService();
        $statusService->changeStatus($this->kadmin, 11, 'Teslim edildi');
        $changesBefore = count($this->orders->changes);
        $this->assertTrue(
            self::expectDomainError(fn () => $statusService->changeStatus($this->kadmin, 11, 'Hazırlanıyor'), 422) &&
            self::expectDomainError(fn () => $statusService->changeStatus($this->kadmin, 11, 'İptal edildi'), 422) &&
            count($this->orders->changes) === $changesBefore
        );
    }

    #[TestDox('KAdmin başka kırtasiyenin siparişini değiştiremez; öğrenci hiç değiştiremez')]
    public function testOtherStoreAndStudentCannotChangeStatus(): void
    {
        $statusService = $this->statusService();
        $statusService->changeStatus($this->kadmin, 11, 'Teslim edildi');
        $changesBefore = count($this->orders->changes);
        $this->assertTrue(
            self::expectDomainError(fn () => $statusService->changeStatus($this->kadmin, 13, 'İptal edildi'), 404) &&
            self::expectDomainError(fn () => $statusService->changeStatus($this->student, 11, 'Teslim edildi'), 403) &&
            count($this->orders->changes) === $changesBefore
        );
    }

    #[TestDox("Tanımsız durum metni reddedilir (eski 'delivered' / 'Teslim Edildi' dahil)")]
    public function testUnknownStatusTextIsRejected(): void
    {
        $statusService = $this->statusService();
        $this->assertTrue(
            self::expectDomainError(fn () => $statusService->changeStatus($this->admin, 12, 'delivered'), 422) &&
            self::expectDomainError(fn () => $statusService->changeStatus($this->admin, 12, 'Teslim Edildi'), 422)
        );
    }

    #[TestDox("Genel Admin her kırtasiyenin siparişini değiştirir; RPC'ye yönetici kimliği gönderilmez")]
    public function testAdminChangesAnyStoreWithoutManagerId(): void
    {
        $this->orders->orders[14] = ['id' => 14, 'student_id' => '3', 'store_id' => 2, 'order_status' => 'Hazırlanıyor', 'delivery_type' => 'shipping', 'items' => []];
        $this->statusService()->ship($this->admin, 14, ['carrier' => 'Aras Kargo', 'tracking_no' => 'ar-12345']);
        $this->assertTrue(end($this->orders->changes) == [14, OrderStatus::Shipped, null] && ($this->orders->findById(14)['tracking_no'] ?? null) === 'AR-12345');
    }

    #[TestDox("PHP'deki sipariş geçişleri 007 betiğindeki SQL fonksiyonuyla aynı")]
    public function testTransitionsMatchSql007(): void
    {
        $sqlFile = self::source('database/supabase/007_order_status_and_returns.sql');
        preg_match_all("/when '([^']+)'\s+then p_yeni_durum (?:in \(([^)]*)\)|= '([^']+)')/u", $sqlFile, $sqlRules, PREG_SET_ORDER);
        $sqlTransitions = [];
        foreach ($sqlRules as $rule) {
            $targets = isset($rule[3]) ? [$rule[3]] : array_map(fn (string $t): string => trim($t, " '"), explode(',', $rule[2]));
            sort($targets);
            $sqlTransitions[$rule[1]] = $targets;
        }
        $phpTransitions = [];
        foreach (OrderStatus::cases() as $case) {
            if (!$case->isFinal()) {
                $targets = array_map(fn (OrderStatus $c): string => $c->value, $case->allowedNext());
                sort($targets);
                $phpTransitions[$case->value] = $targets;
            }
        }
        ksort($sqlTransitions);
        ksort($phpTransitions);
        $this->assertTrue($sqlTransitions !== [] && $sqlTransitions === $phpTransitions);
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $item
     */
    private static function renderReturnItem(array $order, array $item, ?string $returnStatus): string
    {
        ob_start();
        include self::root() . '/app/Views/account/partials/return-item.php';
        return (string)ob_get_clean();
    }

    #[TestDox('İade talebi formu CSRF alanı, ürün kimliği ve etiketli neden alanı içerir')]
    public function testReturnFormHasTokenAndLabel(): void
    {
        $csrfToken = Csrf::token();
        $formHtml = self::renderReturnItem(['id' => 10, 'order_status' => 'Teslim edildi'], ['product_id' => 1, 'product_name' => 'Kalem', 'quantity' => 2, 'line_total' => 370], null);
        $this->assertTrue(
            str_contains($formHtml, 'name="_csrf_token" value="' . $csrfToken . '"') &&
            str_contains($formHtml, 'account/orders/10/returns') &&
            str_contains($formHtml, 'name="product_id" value="1"') &&
            str_contains($formHtml, '<label for="return-reason-10-1"') && str_contains($formHtml, 'id="return-reason-10-1"')
        );
    }

    #[TestDox('İade talebi açılmış satırda buton yerine iade durumu gösterilir')]
    public function testOpenReturnShowsStatusInsteadOfForm(): void
    {
        $statusHtml = self::renderReturnItem(['id' => 10, 'order_status' => 'Teslim edildi'], ['product_id' => 1, 'product_name' => 'Kalem', 'quantity' => 2, 'line_total' => 370], 'Talep edildi');
        $this->assertTrue(
            str_contains($statusHtml, 'İade: Talep edildi') && !str_contains($statusHtml, 'account/orders/10/returns') && !str_contains($statusHtml, 'İade talebi</summary>')
        );
    }

    #[TestDox('İade talebi rotaları kayıtlı (web formu ve API)')]
    public function testReturnRoutesAreRegistered(): void
    {
        $routes = self::routeKeys();
        $this->assertTrue(
            in_array('POST /account/orders/{id}/returns', $routes, true) &&
            in_array('POST /api/v1/orders/{id}/returns', $routes, true) &&
            in_array('POST /returns/status', $routes, true)
        );
    }

    #[TestDox('POS kaldırıldı: sınıflar ve rotalar yok, Siparişler ekranı rotaları kayıtlı')]
    public function testPosIsRemoved(): void
    {
        $routes = self::routeKeys();
        $this->assertTrue(
            !class_exists(PosService::class) && !class_exists(PosController::class) &&
            !class_exists(SaleController::class) && !class_exists(PosApiController::class) &&
            array_filter($routes, fn (string $r): bool => str_contains($r, '/pos') || str_contains($r, ' /sales')) === [] &&
            in_array('GET /orders', $routes, true) && in_array('GET /orders/detail', $routes, true) &&
            in_array('POST /orders/status', $routes, true)
        );
    }

    #[TestDox('Genel Admin /orders?store_id=2 bağlantısında yalnızca o kırtasiyeye süzülür, parametresizse hepsini görür')]
    public function testAdminOrderListStoreFilter(): void
    {
        $authVersion = (new ReflectionClassConstant(Auth::class, 'SESSION_VERSION'))->getValue();
        $_SESSION['user'] = ['id' => 'admin-test', 'role_slug' => 'admin', 'auth_version' => $authVersion];
        $_GET = ['store_id' => '2'];
        $orderControllerRef = new ReflectionClass(OrderController::class);
        $resolveStore = $orderControllerRef->getMethod('resolveStoreId');
        $adminFiltered = $resolveStore->invoke($orderControllerRef->newInstanceWithoutConstructor());
        $_GET = [];
        $adminUnfiltered = $resolveStore->invoke($orderControllerRef->newInstanceWithoutConstructor());
        $this->assertTrue($adminFiltered === 2 && $adminUnfiltered === null);
    }

    #[TestDox("İade kararı yetkisi serviste (Actor::canManageOrders) aranır, controller'da herkese kapalı kontrol yok; in.() sorguları parçalanır")]
    public function testReturnDecisionPermissionIsInService(): void
    {
        $this->assertTrue(
            !str_contains(self::source('app/Controllers/ReturnController.php'), 'canWriteManagementData') &&
            str_contains(self::source('app/Services/ReturnService.php'), '$actor->canManageOrders(') &&
            method_exists(SupabaseClient::class, 'selectIn') && SupabaseClient::IN_CHUNK_SIZE <= 100
        );
    }
}

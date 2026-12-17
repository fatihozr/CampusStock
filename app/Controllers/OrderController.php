<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\OrderStatus;
use App\Enums\ShippingCarrier;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Helpers\Validator;
use App\Models\Order;
use App\Models\Store;
use App\Services\InvalidInput;
use App\Services\OrderStatusService;
use DomainException;
use Throwable;

/**
 * Panel: öğrenci siparişleri (eski /sales ekranının yerini alır).
 * KAdmin yalnızca atandığı kırtasiyenin siparişlerini görür ve durumunu değiştirir.
 */
final class OrderController
{
    public function __construct()
    {
        Auth::requireRole(['admin', 'kadmin']);
    }

    public function index(): void
    {
        $storeId = $this->resolveStoreId();
        $rawStatus = $_GET['status'] ?? null;
        $status = is_string($rawStatus) ? OrderStatus::tryFrom($rawStatus) : null;

        $filters = ['per_page' => 100];
        if ($storeId !== null) {
            $filters['store_id'] = $storeId;
        }
        if ($status !== null) {
            $filters['order_status'] = $status->value;
        }

        view('orders.index', [
            'pageTitle'      => 'Siparişler',
            'orders'         => (new Order())->getAll($filters),
            'statuses'       => OrderStatus::cases(),
            'selectedStatus' => $status?->value,
            'selectedStore'  => $storeId,
            'assignedStores' => $this->assignedStores(),
        ]);
    }

    public function detail(): void
    {
        $v = Validator::make(['id' => $_GET['id'] ?? null], ['id' => 'required|int']);
        $order = $v->fails() ? null : (new Order())->findById((int)$_GET['id']);
        $actor = Actor::fromAuth();
        if (!$order || $actor === null || !$actor->canManageStore(isset($order['store_id']) ? (int)$order['store_id'] : null)) {
            $this->flash('danger', 'Sipariş bulunamadı.', '/orders');
        }

        $shipForm = $_SESSION['ship_form'] ?? null;
        unset($_SESSION['ship_form']);
        // Hangi geçişin formdan, hangisinin teslim kodu veya kargo formuyla yapıldığı OrderStatusService'tedir.
        view('orders.detail', (new OrderStatusService())->panelOptions($order) + [
            'pageTitle'    => 'Sipariş ' . ($order['order_no'] ?? ''),
            'order'        => $order,
            'carriers'     => ShippingCarrier::cases(),
            'shipInput'    => is_array($shipForm) ? ($shipForm['input'] ?? []) : [],
            'shipErrors'   => is_array($shipForm) ? ($shipForm['errors'] ?? []) : [],
            'statusKnown'  => OrderStatus::tryFrom((string)($order['order_status'] ?? '')) !== null,
            'canWrite'     => $actor->canManageOrders(isset($order['store_id']) ? (int)$order['store_id'] : null),
            'canPickup'    => $actor->isStoreManager(),
        ]);
    }

    /** POST /orders/status: izinli bir sonraki duruma geçirir; iptalde stok geri eklenir. */
    public function updateStatus(): void
    {
        $input = ['id' => $_POST['id'] ?? null, 'status' => $_POST['status'] ?? null];
        $v = Validator::make($input, ['id' => 'required|int', 'status' => 'required|max:30'], ['id' => 'Sipariş', 'status' => 'Durum']);
        $back = $v->fails() ? '/orders' : '/orders/detail?id=' . (int)$input['id'];

        $actor = Actor::fromAuth();
        if ($v->fails() || $actor === null) {
            $this->flash('danger', 'Geçersiz sipariş işlemi.', $back);
        }

        try {
            $next = (new OrderStatusService())->changeStatus($actor, (int)$input['id'], (string)$input['status']);
            $this->flash('success', 'Sipariş durumu "' . $next->value . '" olarak güncellendi.', $back);
        } catch (DomainException $e) {
            $this->flash('danger', $e->getMessage(), $back);
        } catch (Throwable $e) {
            error_log('Sipariş durumu güncellenemedi: ' . $e->getMessage());
            $this->flash('danger', 'Sipariş durumu güncellenemedi. Lütfen daha sonra tekrar deneyin.', $back);
        }
    }

    /**
     * POST /orders/ship: kargolu siparişi kargo firması, takip numarası ve isteğe bağlı tahmini teslimle
     * "Kargoya verildi" yapar. Alan hatasında form girilen değerlerle ve hatalarla yeniden gösterilir.
     */
    public function ship(): void
    {
        $v = Validator::make(['id' => $_POST['id'] ?? null], ['id' => 'required|int']);
        $actor = Actor::fromAuth();
        if ($v->fails() || $actor === null) {
            $this->flash('danger', 'Geçersiz sipariş işlemi.', '/orders');
        }
        $orderId = (int)$_POST['id'];
        $back = '/orders/detail?id=' . $orderId;
        $input = [];
        foreach (array_keys(OrderStatusService::SHIPMENT_RULES) as $key) {
            $input[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
        }
        $check = Validator::make($_POST, OrderStatusService::SHIPMENT_RULES, OrderStatusService::SHIPMENT_LABELS);
        if ($check->fails()) {
            $_SESSION['ship_form'] = ['input' => array_map(static fn (string $v): string => mb_substr($v, 0, 60), $input), 'errors' => $check->errors()];
            $this->flash('danger', 'Formdaki işaretli alanları düzeltin.', $back . '#ship-form');
        }

        try {
            $shipment = (new OrderStatusService())->ship($actor, $orderId, $input);
            $this->flash('success', 'Sipariş kargoya verildi: ' . $shipment['carrier'] . ', takip no ' . $shipment['tracking_no'] . '.', $back);
        } catch (InvalidInput $e) {
            $_SESSION['ship_form'] = ['input' => $input, 'errors' => $e->fieldErrors];
            $this->flash('danger', $e->getMessage(), $back . '#ship-form');
        } catch (DomainException $e) {
            $this->flash('danger', $e->getMessage(), $back);
        } catch (Throwable $e) {
            error_log('Sipariş kargoya verilemedi: ' . $e->getMessage());
            $this->flash('danger', 'Sipariş kargoya verilemedi. Lütfen daha sonra tekrar deneyin.', $back);
        }
    }

    /**
     * GET /orders/pickup: teslim kodu formu. Kod adrese hiç yazılmaz (tarayıcı geçmişi ve sunucu logları);
     * arama da teslim de POST'tur.
     */
    public function pickup(): void
    {
        $flashSuccess = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_success']);
        $this->renderPickup('', false, null, is_string($flashSuccess) ? $flashSuccess : null);
    }

    /** POST /orders/pickup/find: kasada öğrencinin söylediği koda ait Gel-Al siparişini gösterir. */
    public function findPickup(): void
    {
        $this->renderPickup(self::postedCode(), true);
    }

    /** POST /orders/pickup: koddaki Gel-Al siparişini "Teslim edildi" yapar. */
    public function deliverPickup(): void
    {
        $actor = Actor::fromAuth();
        if ($actor === null) {
            redirect('/login');
        }
        $code = self::postedCode();

        try {
            $order = (new OrderStatusService())->deliverPickup($actor, $code);
            $_SESSION['flash_success'] = ($order['order_no'] ?? 'Sipariş') . ' teslim edildi.';
            redirect('/orders/pickup');
        } catch (DomainException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Gel-Al siparişi teslim edilemedi: ' . $e->getMessage());
            $error = 'Sipariş teslim edilemedi. Lütfen daha sonra tekrar deneyin.';
        }
        // Hata: yönlendirmeden aynı sayfa kodla yeniden çizilir (kod adrese yazılmaz).
        $this->renderPickup($code, true, $error);
    }

    /** Formdan gelen teslim kodu; metin değilse ya da uzunsa boş (servis "kodu girin" der). */
    private static function postedCode(): string
    {
        $v = Validator::make(['code' => $_POST['code'] ?? null], ['code' => 'max:' . OrderStatusService::PICKUP_CODE_MAX_LENGTH], ['code' => 'Teslim kodu']);
        return $v->fails() ? '' : trim((string)($_POST['code'] ?? ''));
    }

    private function renderPickup(string $code, bool $searched, ?string $flashError = null, ?string $flashSuccess = null): void
    {
        $actor = Actor::fromAuth();
        if ($actor === null) {
            redirect('/login');
        }
        try {
            (new OrderStatusService())->requirePickupAccess($actor);
        } catch (DomainException $e) {
            $this->flash('danger', $e->getMessage(), '/orders');
        }
        $order = null;
        $lookupError = null;
        if ($code !== '') {
            try {
                $order = (new OrderStatusService())->findPickup($actor, $code);
            } catch (DomainException $e) {
                $lookupError = $e->getMessage();
            }
        } elseif ($searched) {
            $lookupError = 'Teslim kodunu girin (en fazla ' . OrderStatusService::PICKUP_CODE_MAX_LENGTH . ' karakter).';
        }

        $current = $order !== null ? OrderStatus::tryFrom((string)($order['order_status'] ?? '')) : null;
        view('orders.pickup', [
            'pageTitle'    => 'Teslim kodu',
            'code'         => $code,
            'order'        => $order,
            'lookupError'  => $lookupError,
            'canDeliver'   => $current?->canTransitionTo(OrderStatus::Delivered) ?? false,
            'flashSuccess' => $flashSuccess,
            'flashError'   => $flashError,
        ]);
    }

    private function resolveStoreId(): ?int
    {
        $requested = isset($_GET['store_id']) && is_scalar($_GET['store_id']) && (int)$_GET['store_id'] > 0
            ? (int)$_GET['store_id']
            : null;
        if (!Auth::hasRole('kadmin')) {
            // Genel Admin: store_id verilmişse (dashboard/rapor bağlantıları) o kırtasiyeye süzülür.
            return $requested;
        }
        return Auth::requireAssignedStoreId($requested);
    }

    /** @return list<array<string, mixed>> */
    private function assignedStores(): array
    {
        if (!Auth::hasRole('kadmin')) {
            return [];
        }
        return array_values(array_filter(
            (new Store())->getAll(),
            fn (array $store): bool => in_array((int)$store['id'], Auth::storeIds(), true)
        ));
    }

    private function flash(string $type, string $message, string $to): never
    {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
        redirect($to);
    }
}

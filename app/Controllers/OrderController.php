<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Helpers\Validator;
use App\Models\Order;
use App\Models\Store;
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

        $current = OrderStatus::tryFrom((string)($order['order_status'] ?? ''));
        $isPickup = ($order['delivery_type'] ?? null) !== DeliveryType::Shipping->value;
        // Gel-Al siparişi bu formdan değil, teslim koduyla teslim edilir (OrderStatusService).
        $nextStatuses = array_values(array_filter(
            $current?->allowedNext() ?? [],
            static fn (OrderStatus $next): bool => !($isPickup && $next === OrderStatus::Delivered)
        ));
        view('orders.detail', [
            'pageTitle'    => 'Sipariş ' . ($order['order_no'] ?? ''),
            'order'        => $order,
            'nextStatuses' => $nextStatuses,
            'awaitsPickup' => $isPickup && ($current?->canTransitionTo(OrderStatus::Delivered) ?? false),
            'statusKnown'  => $current !== null,
            'canWrite'     => $actor->canManageOrders(isset($order['store_id']) ? (int)$order['store_id'] : null),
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
     * GET /orders/pickup: kasada öğrencinin söylediği teslim koduyla Gel-Al siparişini bulur.
     * Kod yoksa yalnızca form; kod yanlışsa veya başka kırtasiyenin siparişiyse "bulunamadı".
     */
    public function pickup(): void
    {
        $actor = Actor::fromAuth();
        if ($actor === null) {
            redirect('/login');
        }
        $code = is_string($_GET['code'] ?? null) ? trim($_GET['code']) : '';
        $order = null;
        $error = null;
        if ($code !== '') {
            try {
                $order = (new OrderStatusService())->findPickup($actor, $code);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }

        $current = $order !== null ? OrderStatus::tryFrom((string)($order['order_status'] ?? '')) : null;
        $flashSuccess = $_SESSION['flash_success'] ?? null;
        $flashError = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);

        view('orders.pickup', [
            'pageTitle'    => 'Teslim kodu',
            'code'         => $code,
            'order'        => $order,
            'lookupError'  => $error,
            'canDeliver'   => $current?->canTransitionTo(OrderStatus::Delivered) ?? false,
            'flashSuccess' => $flashSuccess,
            'flashError'   => $flashError,
        ]);
    }

    /** POST /orders/pickup: koddaki Gel-Al siparişini "Teslim edildi" yapar. */
    public function deliverPickup(): void
    {
        $actor = Actor::fromAuth();
        if ($actor === null) {
            redirect('/login');
        }
        $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';

        try {
            $order = (new OrderStatusService())->deliverPickup($actor, $code);
            $_SESSION['flash_success'] = ($order['order_no'] ?? 'Sipariş') . ' teslim edildi.';
            redirect('/orders/pickup');
        } catch (DomainException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Gel-Al siparişi teslim edilemedi: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'Sipariş teslim edilemedi. Lütfen daha sonra tekrar deneyin.';
        }
        redirect('/orders/pickup' . ($code !== '' && mb_strlen($code) <= OrderStatusService::PICKUP_CODE_MAX_LENGTH ? '?code=' . rawurlencode($code) : ''));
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

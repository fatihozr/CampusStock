<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\OrderStatus;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Helpers\Csrf;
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
        view('orders.detail', [
            'pageTitle'    => 'Sipariş ' . ($order['order_no'] ?? ''),
            'order'        => $order,
            'nextStatuses' => $current?->allowedNext() ?? [],
            'canWrite'     => Auth::canWriteManagementData(),
        ]);
    }

    /** POST /orders/status: izinli bir sonraki duruma geçirir; iptalde stok geri eklenir. */
    public function updateStatus(): void
    {
        $input = ['id' => $_POST['id'] ?? null, 'status' => $_POST['status'] ?? null];
        $v = Validator::make($input, ['id' => 'required|int', 'status' => 'required|max:30'], ['id' => 'Sipariş', 'status' => 'Durum']);
        $back = $v->fails() ? '/orders' : '/orders/detail?id=' . (int)$input['id'];

        if (!Csrf::verify(is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : null)) {
            $this->flash('danger', 'Güvenlik doğrulaması geçersiz. Sayfayı yenileyip tekrar deneyin.', $back);
        }
        $actor = Actor::fromAuth();
        if ($v->fails() || $actor === null || !Auth::canWriteManagementData()) {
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
            fn(array $store): bool => in_array((int)$store['id'], Auth::storeIds(), true)
        ));
    }

    private function flash(string $type, string $message, string $to): never
    {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
        redirect($to);
        exit;
    }
}

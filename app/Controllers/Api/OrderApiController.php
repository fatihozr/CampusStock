<?php

namespace App\Controllers\Api;

use App\Enums\ReturnStatus;
use App\Helpers\Actor;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Services\OrderService;
use App\Services\ReturnService;
use App\Models\Order;
use App\Models\Store;
use DomainException;
use Throwable;

class OrderApiController extends BaseApiController
{
    private OrderService $orderService;
    private Order $orderModel;

    public function __construct()
    {
        $this->orderService = new OrderService();
        $this->orderModel = new Order();
    }

    /**
     * GET /api/v1/orders
     */
    public function index(): void
    {
        $authUser = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $role = strtolower((string)($authUser['role_slug'] ?? ''));
        if (in_array($role, ['student', 'customer'], true)) $role = 'uye';

        $filters = [
            'store_id'     => !empty($_GET['store_id']) ? (int)$_GET['store_id'] : null,
            'order_status' => $_GET['status'] ?? null,
            'search'       => $_GET['search'] ?? null,
            'page'         => max(1, (int)($_GET['page'] ?? 1)),
            'per_page'     => min(100, max(1, (int)($_GET['per_page'] ?? 30)))
        ];

        if ($role === 'uye') {
            $filters['student_id'] = $authUser['id'];
            unset($filters['store_id']);
        } elseif ($role === 'kadmin') {
            $filters['store_id'] = (int)($authUser['kirtasiye_id'] ?? 0);
            unset($filters['student_id']);
        } elseif (!empty($_GET['student_id'])) {
            $filters['student_id'] = $_GET['student_id'];
        }

        $orders = $this->orderModel->getAll($filters);

        $this->success($orders, 'Siparişler başarıyla listelendi.');
    }

    /**
     * POST /api/v1/orders
     */
    public function store(): void
    {
        $authUser = $this->requireRoleUser('uye');
        $studentId = $authUser['id'];

        $body = $this->getJsonBody();

        if (empty($body['items']) || !is_array($body['items'])) {
            $this->error('Siparişte en az bir ürün bulunmalıdır.', 422);
        }

        $storeId = (int)($body['store_id'] ?? 0);
        $universityId = (int)($authUser['universite_id'] ?? 0);
        $store = $storeId > 0 ? (new Store())->find($storeId) : null;
        if (!$store || $universityId <= 0 || (int)($store['university_id'] ?? 0) !== $universityId) {
            $this->error('Yalnızca kendi üniversitendeki kırtasiyeden sipariş verebilirsin.', 403);
        }

        try {
            $order = $this->orderService->createOrder($studentId, [
                'store_id'       => $storeId,
                'items'          => $body['items'],
                'payment_method' => 'cash_pickup',
            ]);

            $this->success($order, 'Siparişiniz başarıyla alındı. Kampüs kırtasiyesinden Gel-Al koduyla teslim alabilirsiniz.', 201);
        } catch (Throwable $e) {
            $this->error($e->getMessage(), 400);
        }
    }

    /**
     * GET /api/v1/orders/{id}
     */
    public function show(mixed $id = null): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $orderId = $this->getParamInt($id, 'id');
        if ($orderId <= 0) {
            $this->error('Geçersiz sipariş kimliği.', 400);
        }

        $order = $this->orderModel->findById($orderId);
        if (!$order) {
            $this->error('Sipariş bulunamadı.', 404);
        }
        $role = strtolower((string)($user['role_slug'] ?? ''));
        if (in_array($role, ['student', 'customer'], true)) $role = 'uye';
        $ownsOrder = $role === 'uye' && (string)($order['student_id'] ?? '') === (string)$user['id'];
        $ownsStore = $role === 'kadmin' && (int)($order['store_id'] ?? 0) === (int)($user['kirtasiye_id'] ?? 0);
        if ($role !== 'admin' && !$ownsOrder && !$ownsStore) {
            $this->error('Sipariş bulunamadı.', 404);
        }

        $this->success($order, 'Sipariş detayları.');
    }

    /**
     * POST /api/v1/orders/{id}/returns
     * Gövde: {"product_id": int, "reason": string}. Öğrenci kendi teslim edilmiş siparişindeki
     * bir ürün satırının tamamı için iade talebi açar. Oturumla (Bearer token olmadan) gelen
     * isteklerde (geçersiz token ile oturuma düşenler dahil) X-CSRF-Token başlığı zorunludur.
     */
    public function createReturn(mixed $id = null): void
    {
        $authUser = $this->requireRoleUser('uye');
        if (!$this->isTokenAuthenticated()) {
            $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
            if (!Csrf::verify(is_string($header) ? $header : null)) {
                $this->error('Güvenlik doğrulaması geçersiz.', 403);
            }
        }

        $body = $this->getJsonBody();
        $input = ['order_id' => $id, 'product_id' => $body['product_id'] ?? null, 'reason' => $body['reason'] ?? null];
        $v = Validator::make($input, [
            'order_id'   => 'required|int',
            'product_id' => 'required|int',
            'reason'     => 'required|max:' . ReturnService::REASON_MAX_LENGTH,
        ], ['order_id' => 'Sipariş', 'product_id' => 'Ürün', 'reason' => 'İade nedeni']);
        if ($v->fails()) {
            $this->error('İade talebi geçersiz.', 422, $v->errors());
        }

        try {
            $returnId = (new ReturnService())->createRequest(
                Actor::fromUser($authUser),
                (int)$input['order_id'],
                (int)$input['product_id'],
                (string)$input['reason']
            );
        } catch (DomainException $e) {
            $status = in_array($e->getCode(), [403, 404, 422], true) ? $e->getCode() : 422;
            $this->error($e->getMessage(), $status);
        } catch (Throwable $e) {
            error_log('API iade talebi oluşturulamadı: ' . $e->getMessage());
            $this->error('İade talebi kaydedilemedi. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success(
            ['id' => $returnId, 'order_id' => (int)$input['order_id'], 'product_id' => (int)$input['product_id'], 'status' => ReturnStatus::Requested->value],
            'İade talebin alındı.',
            201
        );
    }

    /**
     * POST /api/v1/orders/verify-pickup
     */
    public function verifyPickup(): void
    {
        $this->denyManagementWrite();
    }

    /**
     * PUT /api/v1/orders/{id}/status
     */
    public function updateStatus(mixed $id = null): void
    {
        $this->denyManagementWrite();
    }
}

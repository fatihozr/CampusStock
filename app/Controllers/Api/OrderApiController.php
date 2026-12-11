<?php

namespace App\Controllers\Api;

use App\Enums\ReturnStatus;
use App\Helpers\Actor;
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
        $actor = Actor::fromUser($authUser);
        $requestedStore = !empty($_GET['store_id']) ? (int)$_GET['store_id'] : null;

        $filters = [
            'store_id'     => $requestedStore,
            'order_status' => $_GET['status'] ?? null,
            'page'         => max(1, (int)($_GET['page'] ?? 1)),
            'per_page'     => min(100, max(1, (int)($_GET['per_page'] ?? 30)))
        ];

        if ($actor->isStudent()) {
            $filters['student_id'] = $actor->id;
            unset($filters['store_id']);
        } elseif ($actor->isStoreManager()) {
            // KAdmin yalnızca atandığı kırtasiyeleri görür; ataması yoksa ya da başka kırtasiye isterse boş liste.
            if ($actor->storeIds === [] || ($requestedStore !== null && !$actor->canManageStore($requestedStore))) {
                $this->success([], 'Siparişler başarıyla listelendi.');
            }
            unset($filters['store_id']);
            $filters['store_ids'] = $requestedStore !== null ? [$requestedStore] : $actor->storeIds;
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
        $actor = Actor::fromUser($user);
        $ownsOrder = $actor->isStudent() && (string)($order['student_id'] ?? '') === $actor->id;
        $managesStore = $actor->canManageStore(isset($order['store_id']) ? (int)$order['store_id'] : null);
        if (!$ownsOrder && !$managesStore) {
            $this->error('Sipariş bulunamadı.', 404);
        }

        $this->success($order, 'Sipariş detayları.');
    }

    /**
     * POST /api/v1/orders/{id}/returns
     * Gövde: {"product_id": int, "reason": string}. Öğrenci kendi teslim edilmiş siparişindeki
     * bir ürün satırının tamamı için iade talebi açar. Oturumla (Bearer token olmadan) gelen
     * isteklerde X-CSRF-Token başlığı zorunludur (Router'daki merkezi CSRF kontrolü).
     */
    public function createReturn(mixed $id = null): void
    {
        $authUser = $this->requireRoleUser('uye');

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

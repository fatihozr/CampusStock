<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ReturnStatus;
use App\Helpers\Validator;
use App\Services\InvalidInput;
use App\Services\OrderService;
use App\Services\OrderStatusService;
use App\Services\ReturnService;
use App\Services\ShopService;
use App\Models\Order;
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
        $actor = $this->actor($authUser);
        $requestedStore = !empty($_GET['store_id']) ? (int)$_GET['store_id'] : null;

        $filters = [
            'store_id'     => $requestedStore,
            'order_status' => is_string($_GET['status'] ?? null) ? $_GET['status'] : null,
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
        } elseif (is_string($_GET['student_id'] ?? null) && $_GET['student_id'] !== '') {
            $filters['student_id'] = $_GET['student_id'];
        }

        $orders = $this->orderModel->getAll($filters);
        if (!$actor->isStudent()) {
            $orders = array_map(self::withoutPickupCode(...), $orders);
        }

        $this->success($orders, 'Siparişler başarıyla listelendi.');
    }

    /**
     * POST /api/v1/orders
     * Gövde: {"store_id": int, "items": [{"product_id": int, "quantity": int}], "delivery_type": "pickup"|"shipping"}.
     * Fiyat ve kargo ücreti sunucuda stok tablosundan ve DeliveryType kuralından belirlenir; gövdedeki
     * fiyat/tutar alanları yok sayılır. API'de ödeme teslimde yapılır (Gel-Al'da kırtasiyede, kargoda kapıda).
     */
    public function store(): void
    {
        $authUser = $this->requireRoleUser('uye');
        $body = $this->getJsonBody();

        if (empty($body['items']) || !is_array($body['items'])) {
            $this->error('Siparişte en az bir ürün bulunmalıdır.', 422);
        }
        $rawDelivery = $body['delivery_type'] ?? DeliveryType::Pickup->value;
        $delivery = is_string($rawDelivery) ? DeliveryType::tryFrom($rawDelivery) : null;
        if ($delivery === null) {
            $this->error('Teslimat türü "pickup" veya "shipping" olmalıdır.', 422);
        }

        $storeId = filter_var($body['store_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if ((new ShopService())->authorizedStore((int)($authUser['university_id'] ?? 0), $storeId) === null) {
            $this->error('Yalnızca kendi üniversitendeki aktif kırtasiyeden sipariş verebilirsin.', 403);
        }

        try {
            $order = $this->orderService->createOrder(
                (string)$authUser['id'],
                $storeId,
                array_values($body['items']),
                $delivery,
                PaymentMethod::PayOnDelivery
            );
        } catch (DomainException $e) {
            $status = in_array($e->getCode(), [403, 409, 422], true) ? $e->getCode() : 422;
            $this->error($e->getMessage(), $status);
        } catch (Throwable $e) {
            error_log('API siparişi oluşturulamadı: ' . $e->getMessage());
            $this->error('Sipariş oluşturulamadı. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $message = $delivery === DeliveryType::Shipping
            ? 'Siparişiniz alındı. Kargoyla gönderilecek; ödeme kapıda yapılacak.'
            : 'Siparişiniz alındı. Kampüs kırtasiyesinden Gel-Al koduyla teslim alabilirsiniz.';
        $this->success($order, $message, 201);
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
        $actor = $this->actor($user);
        $ownsOrder = $actor->isStudent() && (string)($order['student_id'] ?? '') === $actor->id;
        $managesStore = $actor->canManageStore(isset($order['store_id']) ? (int)$order['store_id'] : null);
        if (!$ownsOrder && !$managesStore) {
            $this->error('Sipariş bulunamadı.', 404);
        }

        $this->success($ownsOrder ? $order : self::withoutPickupCode($order), 'Sipariş detayları.');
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
                $this->actor($authUser),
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
     * POST /api/v1/orders/pickup/lookup
     * Gövde: {"pickup_code": "CS-0012-7K3P-M4QX"}. Teslim koduna ait Gel-Al siparişini döndürür, durum değiştirmez.
     * Kod adreste (URL) taşınmaz; sunucu loglarına ve geçmişe düşmesin diye gövdede gelir.
     * KAdmin yalnızca atandığı kırtasiyenin siparişini bulur; kod yanlışsa veya sipariş başka kırtasiyenin ise 404.
     */
    public function findPickup(): void
    {
        $authUser = $this->requireRoleUser(['admin', 'kadmin']);
        $code = $this->pickupCodeFromBody();
        try {
            $order = (new OrderStatusService())->findPickup($this->actor($authUser), $code);
        } catch (DomainException $e) {
            $this->error($e->getMessage(), in_array($e->getCode(), [403, 404, 422], true) ? $e->getCode() : 422);
        }
        $this->success($order, 'Sipariş bulundu.');
    }

    /**
     * POST /api/v1/orders/verify-pickup
     * Gövde: {"pickup_code": "CS-0012-7K3P-M4QX"}. Kodu doğrular ve Gel-Al siparişini "Teslim edildi" yapar.
     * Oturumla (Bearer token olmadan) gelen isteklerde X-CSRF-Token zorunludur.
     */
    public function verifyPickup(): void
    {
        $authUser = $this->requireRoleUser(['admin', 'kadmin']);
        $code = $this->pickupCodeFromBody();

        try {
            $order = (new OrderStatusService())->deliverPickup($this->actor($authUser), $code);
        } catch (DomainException $e) {
            $this->error($e->getMessage(), in_array($e->getCode(), [403, 404, 422], true) ? $e->getCode() : 422);
        } catch (Throwable $e) {
            error_log('API Gel-Al teslimi yapılamadı: ' . $e->getMessage());
            $this->error('Sipariş teslim edilemedi. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success(
            ['id' => (int)$order['id'], 'order_no' => $order['order_no'] ?? null, 'order_status' => OrderStatus::Delivered->value],
            ($order['order_no'] ?? 'Sipariş') . ' teslim edildi.'
        );
    }

    /** Gövdedeki pickup_code; yoksa, metin değilse veya uzunsa 422. */
    private function pickupCodeFromBody(): string
    {
        $body = $this->getJsonBody();
        $v = Validator::make(
            ['pickup_code' => $body['pickup_code'] ?? null],
            ['pickup_code' => 'required|max:' . OrderStatusService::PICKUP_CODE_MAX_LENGTH],
            ['pickup_code' => 'Teslim kodu']
        );
        if ($v->fails() || !is_string($body['pickup_code'])) {
            $this->error('Teslim kodu (pickup_code) gerekli.', 422, $v->fails() ? $v->errors() : ['pickup_code' => 'Teslim kodunu girin.']);
        }
        return trim($body['pickup_code']);
    }

    /**
     * PUT /api/v1/orders/{id}/status
     * Gövde: {"status": "Kargoya verildi"}. Kurallar panelle aynıdır (OrderStatusService): KAdmin yalnızca
     * atandığı kırtasiyenin siparişini, Genel Admin hepsini değiştirir; öğrenci 403 alır. İptalde stok geri eklenir.
     * "Kargoya verildi" için gövdede carrier, tracking_no ve isteğe bağlı estimated_delivery de gelir (OrderStatusService::ship).
     * Oturumla (Bearer token olmadan) gelen isteklerde X-CSRF-Token zorunludur (merkezi CSRF kontrolü).
     */
    public function updateStatus(mixed $id = null): void
    {
        $authUser = $this->requireRoleUser(['admin', 'kadmin']);
        $orderId = $this->getParamInt($id, 'id');
        $body = $this->getJsonBody();
        $status = $body['status'] ?? null;
        if ($orderId <= 0 || !is_string($status) || $status === '') {
            $this->error('Sipariş kimliği ve yeni durum (status) gerekli.', 422);
        }

        $shipment = null;
        try {
            if ($status === OrderStatus::Shipped->value) {
                $check = Validator::make($body, OrderStatusService::SHIPMENT_RULES, OrderStatusService::SHIPMENT_LABELS);
                if ($check->fails()) {
                    throw new InvalidInput($check->errors());
                }
                $shipment = (new OrderStatusService())->ship($this->actor($authUser), $orderId, $body);
                $next = OrderStatus::Shipped;
            } else {
                $next = (new OrderStatusService())->changeStatus($this->actor($authUser), $orderId, $status);
            }
        } catch (InvalidInput $e) {
            $this->error($e->getMessage(), 422, $e->fieldErrors);
        } catch (DomainException $e) {
            $code = in_array($e->getCode(), [403, 404, 422], true) ? $e->getCode() : 422;
            $this->error($e->getMessage(), $code);
        } catch (Throwable $e) {
            error_log('API sipariş durumu güncellenemedi: ' . $e->getMessage());
            $this->error('Sipariş durumu güncellenemedi. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success(['id' => $orderId, 'order_status' => $next->value] + ($shipment ?? []), 'Sipariş durumu "' . $next->value . '" olarak güncellendi.');
    }

    /**
     * Teslim kodu öğrencinin teslim alırken söylediği kanıttır; yöneticiye dönmez, yoksa kasada
     * sormadan girilebilirdi. Kırtasiye kodu yalnızca öğrenciden duyar (POST .../pickup/lookup).
     *
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    private static function withoutPickupCode(array $order): array
    {
        unset($order['pickup_code']);
        return $order;
    }
}

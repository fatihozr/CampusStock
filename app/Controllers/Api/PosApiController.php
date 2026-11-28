<?php

namespace App\Controllers\Api;

use App\Services\PosService;
use App\Models\Sale;
use Exception;

class PosApiController extends BaseApiController
{
    private PosService $posService;
    private Sale $saleModel;

    public function __construct()
    {
        $this->posService = new PosService();
        $this->saleModel = new Sale();
    }

    /**
     * POST /api/v1/pos/calculate
     * Realtime cart calculation using current product prices and stock
     */
    public function calculate(): void
    {
        $body = $this->getJsonBody();
        $items = $body['items'] ?? [];
        if (!is_array($items) || empty($items)) {
            $this->error('Sepette en az bir ürün bulunmalıdır.', 422);
            return;
        }
        $storeId = !empty($body['store_id'])
            ? (int)$body['store_id']
            : (!empty($_SESSION['user']['kirtasiye_id']) ? (int)$_SESSION['user']['kirtasiye_id'] : 1);

        try {
            $calculation = $this->posService->calculateCart($items, $storeId);
            $this->success($calculation, 'Sepet başarıyla hesaplandı');
        } catch (Exception $e) {
            $this->error('Sepet hesaplama hatası: ' . $e->getMessage(), 400);
        }
    }

    /**
     * POST /api/v1/pos/checkout
     * Finalizes the sale, deducts stock, produces receipt
     */
    public function checkout(): void
    {
        $body = $this->getJsonBody();
        $items = $body['items'] ?? [];

        if (!is_array($items) || empty($items)) {
            $this->error('Sepette en az bir ürün bulunmalıdır.', 422);
            return;
        }

        // Active cashier ID or default to 1
        $userId = !empty($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : 1;

        try {
            $result = $this->posService->checkout($body, $userId);
            $this->success($result, 'Satış başarıyla tamamlandı ve fiş oluşturuldu', 201);
        } catch (Exception $e) {
            $this->error('Satış tamamlanamadı: ' . $e->getMessage(), 400);
        }
    }

    /**
     * GET /api/v1/pos/sales
     * Sales history list with filters
     */
    public function sales(): void
    {
        $filters = [
            'status'         => $_GET['status'] ?? null,
            'payment_method' => $_GET['payment_method'] ?? null,
            'customer_id'    => !empty($_GET['customer_id']) ? (int)$_GET['customer_id'] : null,
            'date_start'     => $_GET['date_start'] ?? null,
            'date_end'       => $_GET['date_end'] ?? null,
            'limit'          => !empty($_GET['limit']) ? (int)$_GET['limit'] : 50,
            'offset'         => !empty($_GET['offset']) ? (int)$_GET['offset'] : 0
        ];

        $sales = $this->saleModel->getAll($filters);
        $this->success(array_map(fn(array $sale): array => $this->toApiSale($sale), $sales), 'Satışlar listelendi');
    }

    /**
     * GET /api/v1/pos/sales/{id}
     * Full sale receipt details
     */
    public function saleDetail(?string $id = null): void
    {
        $saleId = $this->getParamInt($id, 'id');
        if (!$saleId) {
            $this->error('Geçersiz satış ID', 400);
        }

        $sale = $this->saleModel->find($saleId);
        if (!$sale) {
            $this->error('Satış fişi bulunamadı', 404);
        }

        $this->success($this->toApiSale($sale), 'Satış detayları getirildi');
    }

    /**
     * POST /api/v1/pos/sales/{id}/return
     * Process return of an item
     */
    public function returnItem(?string $id = null): void
    {
        $saleId = $this->getParamInt($id, 'id');
        $body = $this->getJsonBody();

        $saleItemId = (int)($body['sale_item_id'] ?? 0);
        $quantity = (float)($body['quantity'] ?? 0);
        $reason = trim($body['reason'] ?? 'Müşteri talebi / İade');
        $userId = !empty($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : 1;

        if (!$saleId || !$saleItemId || $quantity <= 0) {
            $this->error('Satış ID, Satış Kalem ID ve geçerli miktar zorunludur', 422);
        }

        try {
            $result = $this->posService->processReturn($saleId, $saleItemId, $quantity, $reason, $userId);
            $this->success($result, 'İade işlemi başarıyla tamamlandı ve stok güncellendi');
        } catch (Exception $e) {
            $this->error('İade işlemi yapılamadı: ' . $e->getMessage(), 400);
        }
    }

    private function toApiSale(array $sale): array
    {
        $result = [
            'id'             => (int)$sale['id'],
            'receipt_no'     => (string)($sale['receipt_no'] ?? ''),
            'customer_id'    => $sale['customer_id'] ?? null,
            'customer_name'  => (string)($sale['customer_name'] ?? 'Genel müşteri'),
            'store_id'       => (int)($sale['store_id'] ?? 0),
            'store_name'     => (string)($sale['store_name'] ?? ''),
            'payment_method' => (string)($sale['payment_method'] ?? ''),
            'payment_status' => (string)($sale['payment_status'] ?? ''),
            'order_status'   => (string)($sale['order_status'] ?? ''),
            'grand_total'    => (float)($sale['grand_total'] ?? 0),
            'created_at'     => (string)($sale['created_at'] ?? ''),
        ];

        if (isset($sale['items']) && is_array($sale['items'])) {
            $result['items'] = array_map(static fn(array $item): array => [
                'id'           => (int)($item['id'] ?? $item['product_id'] ?? 0),
                'product_id'   => (int)($item['product_id'] ?? 0),
                'product_name' => (string)($item['product_name'] ?? ''),
                'quantity'     => (float)($item['quantity'] ?? 0),
                'unit_price'   => (float)($item['unit_price'] ?? 0),
                'line_total'   => (float)($item['line_total'] ?? 0),
            ], $sale['items']);
        }

        return $result;
    }
}


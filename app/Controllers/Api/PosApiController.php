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
        $this->denyManagementWrite();
    }

    /**
     * POST /api/v1/pos/checkout
     * Finalizes the sale, deducts stock, produces receipt
     */
    public function checkout(): void
    {
        $this->denyManagementWrite();
    }

    /**
     * GET /api/v1/pos/sales
     * Sales history list with filters
     */
    public function sales(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin']);
        $filters = [
            'status'         => $_GET['status'] ?? null,
            'payment_method' => $_GET['payment_method'] ?? null,
            'customer_id'    => !empty($_GET['customer_id']) ? (int)$_GET['customer_id'] : null,
            'date_start'     => $_GET['date_start'] ?? null,
            'date_end'       => $_GET['date_end'] ?? null,
            'limit'          => !empty($_GET['limit']) ? (int)$_GET['limit'] : 50,
            'offset'         => !empty($_GET['offset']) ? (int)$_GET['offset'] : 0
        ];
        if (($user['role_slug'] ?? '') === 'kadmin') {
            $filters['store_id'] = (int)($user['kirtasiye_id'] ?? 0);
        }

        $sales = $this->saleModel->getAll($filters);
        $this->success(array_map(fn(array $sale): array => $this->toApiSale($sale), $sales), 'Satışlar listelendi');
    }

    /**
     * GET /api/v1/pos/sales/{id}
     * Full sale receipt details
     */
    public function saleDetail(?string $id = null): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin']);
        $saleId = $this->getParamInt($id, 'id');
        if (!$saleId) {
            $this->error('Geçersiz satış ID', 400);
        }

        $storeId = ($user['role_slug'] ?? '') === 'kadmin'
            ? (int)($user['kirtasiye_id'] ?? 0)
            : null;
        $sale = $this->saleModel->find($saleId, $storeId);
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
        $this->denyManagementWrite();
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


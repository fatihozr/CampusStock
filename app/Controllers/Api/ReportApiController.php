<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Validator;
use App\Models\OrderSummary;
use App\Models\Product;
use InvalidArgumentException;

/** Rapor API'si. Sipariş rakamları OrderSummary'den gelir; iptal edilen siparişler hariçtir. */
class ReportApiController extends BaseApiController
{
    private OrderSummary $orderSummary;
    private Product $productModel;

    public function __construct()
    {
        $this->orderSummary = new OrderSummary();
        $this->productModel = new Product();
    }

    /** GET /api/v1/reports/daily-z-report?date=YYYY-MM-DD: günlük sipariş sayısı ve tutarı. */
    public function dailyZReport(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin']);
        $date = $_GET['date'] ?? date('Y-m-d');
        $v = Validator::make(['date' => $date], ['date' => 'required|max:10']);
        $storeId = ($user['role_slug'] ?? '') === 'kadmin' ? (int)($user['store_id'] ?? 0) : null;
        try {
            if ($v->fails()) {
                throw new InvalidArgumentException('Geçersiz tarih.');
            }
            $summary = $this->orderSummary->getDailySummary((string)$date, $storeId);
        } catch (InvalidArgumentException $e) {
            $this->error('Tarih YYYY-AA-GG biçiminde olmalıdır.', 422);
        }

        $this->success($summary, 'Günlük sipariş raporu getirildi');
    }

    /** GET /api/v1/reports/top-selling?limit=10 */
    public function topSelling(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin']);
        $limit = min(100, max(1, (int)($_GET['limit'] ?? 10)));
        $storeId = ($user['role_slug'] ?? '') === 'kadmin' ? (int)($user['store_id'] ?? 0) : null;

        $productNames = [];
        foreach ($this->productModel->getAll($storeId !== null ? ['store_id' => $storeId] : []) as $product) {
            $productNames[(int)$product['id']] = $product['name'];
        }

        $rows = array_map(fn(array $row): array => [
            'product_id'     => $row['product_id'],
            'product_name'   => $productNames[$row['product_id']] ?? null,
            'total_sold_qty' => $row['total_sold_qty'],
            'total_revenue'  => $row['total_revenue'],
        ], $this->orderSummary->getProductTotals($storeId));

        $this->success(array_slice($rows, 0, $limit), 'En çok satılan ürünler listelendi');
    }

    public function inventoryValuation(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin']);
        $storeId = ($user['role_slug'] ?? '') === 'kadmin' ? (int)($user['store_id'] ?? 0) : null;
        $products = $this->productModel->getAll($storeId !== null ? ['store_id' => $storeId] : []);
        $data = [
            'total_product_count'  => count($products),
            'total_physical_pieces' => 0.0,
            'estimated_retail_value' => 0.0,
        ];

        foreach ($products as $product) {
            $data['total_physical_pieces'] += (float)$product['current_stock'];
        }
        // Her stok satırı kendi fiyatıyla çarpılır (şube seçilmediğinde de doğru)
        $data['estimated_retail_value'] = round($this->productModel->getInventoryValue($storeId), 2);

        $this->success($data, 'Tahmini stok satış değeri hesaplandı');
    }
}

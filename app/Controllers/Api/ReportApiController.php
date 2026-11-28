<?php

namespace App\Controllers\Api;

use App\Models\Product;
use App\Models\Sale;
use App\Services\SupabaseClient;

class ReportApiController extends BaseApiController
{
    private Sale $saleModel;
    private Product $productModel;

    public function __construct()
    {
        $this->saleModel = new Sale();
        $this->productModel = new Product();
    }

    public function dailyZReport(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin']);
        $date = $_GET['date'] ?? date('Y-m-d');
        $storeId = ($user['role_slug'] ?? '') === 'kadmin' ? (int)($user['kirtasiye_id'] ?? 0) : null;
        $summary = $this->saleModel->getDailySummary($date, $storeId);
        $summary['report_date'] = $date;

        $this->success($summary, 'Günlük satış raporu getirildi');
    }

    public function topSelling(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin']);
        $limit = min(100, max(1, (int)($_GET['limit'] ?? 10)));
        $storeId = ($user['role_slug'] ?? '') === 'kadmin' ? (int)($user['kirtasiye_id'] ?? 0) : null;
        $sales = $this->saleModel->getAll($storeId !== null ? ['store_id' => $storeId] : []);
        $productNames = [];

        foreach ($this->productModel->getAll($storeId !== null ? ['store_id' => $storeId] : []) as $product) {
            $productNames[(int)$product['id']] = $product['name'];
        }

        $salesById = [];
        foreach ($sales as $sale) {
            $status = mb_strtolower((string)($sale['order_status'] ?? ''), 'UTF-8');
            if (str_contains($status, 'cancel') || str_contains($status, 'iptal')) {
                continue;
            }
            $salesById[(int)$sale['id']] = true;
        }

        $totals = [];
        if (SupabaseClient::isEnabled()) {
            $details = SupabaseClient::getInstance()->select('siparis_detay', [
                'select' => 'siparis_id,urun_id,adet,birim_fiyat',
            ], false);
            foreach ($details as $detail) {
                $saleId = (int)($detail['siparis_id'] ?? 0);
                $productId = (int)($detail['urun_id'] ?? 0);
                if (!isset($salesById[$saleId]) || $productId <= 0) {
                    continue;
                }

                $quantity = (float)($detail['adet'] ?? 0);
                $unitPrice = (float)($detail['birim_fiyat'] ?? 0);
                $totals[$productId]['total_sold_qty'] = ($totals[$productId]['total_sold_qty'] ?? 0) + $quantity;
                $totals[$productId]['total_revenue'] = ($totals[$productId]['total_revenue'] ?? 0) + ($quantity * $unitPrice);
            }
        } else {
            foreach ($sales as $sale) {
                if (!isset($salesById[(int)$sale['id']])) {
                    continue;
                }
                foreach ($sale['items'] ?? [] as $item) {
                    $productId = (int)($item['product_id'] ?? 0);
                    if ($productId <= 0) {
                        continue;
                    }
                    $quantity = (float)($item['quantity'] ?? 0);
                    $lineTotal = (float)($item['line_total'] ?? ($quantity * (float)($item['unit_price'] ?? 0)));
                    $totals[$productId]['total_sold_qty'] = ($totals[$productId]['total_sold_qty'] ?? 0) + $quantity;
                    $totals[$productId]['total_revenue'] = ($totals[$productId]['total_revenue'] ?? 0) + $lineTotal;
                }
            }
        }

        $rows = [];
        foreach ($totals as $productId => $total) {
            $rows[] = [
                'product_id'      => (int)$productId,
                'product_name'    => $productNames[$productId] ?? 'Ürün #' . $productId,
                'total_sold_qty'  => (float)$total['total_sold_qty'],
                'total_revenue'   => round((float)$total['total_revenue'], 2),
            ];
        }
        usort($rows, fn(array $a, array $b): int => $b['total_sold_qty'] <=> $a['total_sold_qty']);

        $this->success(array_slice($rows, 0, $limit), 'En çok satılan ürünler listelendi');
    }

    public function inventoryValuation(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin']);
        $storeId = ($user['role_slug'] ?? '') === 'kadmin' ? (int)($user['kirtasiye_id'] ?? 0) : null;
        $products = $this->productModel->getAll($storeId !== null ? ['store_id' => $storeId] : []);
        $data = [
            'total_product_count'  => count($products),
            'total_physical_pieces' => 0.0,
            'estimated_retail_value' => 0.0,
        ];

        foreach ($products as $product) {
            $quantity = (float)$product['current_stock'];
            $data['total_physical_pieces'] += $quantity;
            $data['estimated_retail_value'] += $quantity * (float)$product['sale_price'];
        }
        $data['estimated_retail_value'] = round($data['estimated_retail_value'], 2);

        $this->success($data, 'Tahmini stok satış değeri hesaplandı');
    }
}

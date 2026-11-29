<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\ReturnRequest;
use App\Models\Store;

class ReportController
{
    public function __construct()
    {
        Auth::requireRole(['admin', 'kadmin']);
    }

    public function index(): void
    {
        $requestedStoreId = array_key_exists('store_id', $_GET) ? (int)$_GET['store_id'] : null;
        $storeId = Auth::hasRole('kadmin')
            ? Auth::requireAssignedStoreId($requestedStoreId)
            : null;
        $productModel  = new Product();
        $saleModel     = new Sale();
        $movementModel = new StockMovement();
        $returnModel   = new ReturnRequest();

        $scope = $storeId !== null ? ['store_id' => $storeId] : [];
        $allProducts = $productModel->getAll($scope);
        $sales = $saleModel->getAll($scope + ['limit' => 50]);
        $movements = $movementModel->getAll($scope);

        $totalInventoryValue = 0.0;
        foreach ($allProducts as $p) {
            $totalInventoryValue += (float)$p['current_stock'] * (float)$p['sale_price'];
        }

        view('report.index', [
            'pageTitle'           => 'Kırtasiye Raporları',
            'currentUser'         => Auth::user(),
            'storeId'             => $storeId,
            'assignedStores'      => Auth::hasRole('kadmin')
                ? array_values(array_filter(
                    (new Store())->getAll(),
                    fn(array $store): bool => in_array((int)$store['id'], Auth::storeIds(), true)
                ))
                : [],
            'products'            => $allProducts,
            'sales'               => $sales,
            'movements'           => $movements,
            'returns'             => $returnModel->getAll($storeId),
            'dailySummary'        => $saleModel->getDailySummary(null, $storeId),
            'totalInventoryValue' => $totalInventoryValue,
        ]);
    }

    public function export(): void
    {
        $requestedStoreId = array_key_exists('store_id', $_GET) ? (int)$_GET['store_id'] : null;
        $storeId = Auth::hasRole('kadmin')
            ? Auth::requireAssignedStoreId($requestedStoreId)
            : null;
        $productModel = new Product();
        $products = $productModel->getAll($storeId !== null ? ['store_id' => $storeId] : []);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kirtasiye_stok_raporu_' . date('Y-m-d') . '.csv"');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
        fputcsv($output, ['Ürün Adı', 'Açıklama', 'Kategori', 'Mevcut Stok', 'Satış Fiyatı (TL)', 'Tahmini Stok Değeri (TL)']);

        foreach ($products as $p) {
            fputcsv($output, [
                $p['name'],
                $p['description'],
                $p['category_name'],
                $p['current_stock'],
                $p['sale_price'],
                (float)$p['current_stock'] * (float)$p['sale_price']
            ]);
        }

        fclose($output);
        exit;
    }

    public function pdf(): void
    {
        $requestedStoreId = array_key_exists('store_id', $_GET) ? (int)$_GET['store_id'] : null;
        $storeId = Auth::hasRole('kadmin')
            ? Auth::requireAssignedStoreId($requestedStoreId)
            : null;
        $productModel = new Product();
        $saleModel = new Sale();
        $returnModel = new ReturnRequest();
        $scope = $storeId !== null ? ['store_id' => $storeId] : [];
        $products = $productModel->getAll($scope);
        $totalInventoryValue = array_sum(array_map(
            fn($product) => (float)$product['current_stock'] * (float)$product['sale_price'],
            $products
        ));

        view('report.print', [
            'pageTitle'    => 'Kırtasiye Yazdırılabilir Rapor',
            'currentUser'  => Auth::user(),
            'products'     => $products,
            'sales'        => $saleModel->getAll($scope + ['limit' => 50]),
            'returns'      => $returnModel->getAll($storeId),
            'dailySummary' => $saleModel->getDailySummary(null, $storeId),
            'totalInventoryValue' => $totalInventoryValue
        ]);
    }
}

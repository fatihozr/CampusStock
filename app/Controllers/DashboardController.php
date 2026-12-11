<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Category;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\University;
use App\Models\Store;
use App\Models\ReturnRequest;
use App\Models\Order;

class DashboardController
{
    public function index(): void
    {
        Auth::requireRole(['admin', 'kadmin', 'uye']);

        $currentUser   = Auth::user();
        if (Auth::hasRole('uye')) {
            $universityId = (int)($currentUser['universite_id'] ?? 0);
            if ($universityId <= 0) {
                redirect('/account/university');
            }

            $university = (new University())->find($universityId);
            if (!$university) {
                redirect('/account/university');
            }

            $stores = (new Store())->getAll($universityId);
            $orders = (new Order())->getAll([
                'student_id' => $currentUser['id'],
                'per_page'   => 5,
            ]);

            view('dashboard.student', [
                'pageTitle'   => 'Öğrenci Paneli | CampusStock',
                'currentUser' => $currentUser,
                'university'  => $university,
                'stores'      => $stores,
                'orders'      => $orders,
            ]);
            return;
        }

        if (Auth::hasRole('kadmin')) {
            $this->storeDashboard($currentUser);
            return;
        }

        $productModel  = new Product();
        $memberModel   = new Customer();
        $categoryModel = new Category();
        $saleModel     = new Sale();
        $movementModel = new StockMovement();
        $univModel     = new University();
        $storeModel    = new Store();
        $returnModel   = new ReturnRequest();

        $productFilters     = [];
        $allProducts        = $productModel->getAll($productFilters);
        $totalStockCount    = count($allProducts);
        $criticalStocks     = $productModel->getCriticalStock(10);
        // Liste 10 satırla sınırlı; sayı tüm kritik ürünlerden hesaplanır.
        $criticalStockCount = $productModel->getCriticalStockCount();
        $memberCount        = count($memberModel->getAll());
        $dailySummary       = $saleModel->getDailySummary();

        $universities = $univModel->getAll();
        $stores       = $storeModel->getAll();
        $returns      = $returnModel->getAll();
        $recentSales  = $saleModel->getAll(['limit' => 5]);

        $stats = [
            'total_stock_items'  => $totalStockCount,
            'critical_stock'     => $criticalStockCount,
            'member_count'       => $memberCount,
            'daily_sales_count'  => (int)($dailySummary['total_sales_count'] ?? 0),
            'daily_revenue'      => (float)($dailySummary['total_revenue'] ?? 0),
            'university_count'   => count($universities),
            'store_count'        => count($stores),
            'return_count'       => count($returns)
        ];

        $rawMovements = $movementModel->getRecent(6);
        $recentActivities = [];
        foreach ($rawMovements as $m) {
            $isIncome = (float)($m['quantity'] ?? 0) >= 0;
            $recentActivities[] = [
                'type'            => $isIncome ? 'in' : 'out',
                'product_name'    => $m['product_name'] ?? 'Kırtasiye Ürünü',
                'description'     => !empty($m['notes']) ? $m['notes'] : ($isIncome ? 'Depo Girişi' : 'POS Satışı'),
                'quantity'        => abs((float)($m['quantity'] ?? 0)),
                'created_at'      => $m['created_at'] ?? date('Y-m-d H:i:s')
            ];
        }

        // Product count by category
        $categories = $categoryModel->getAll();
        $dLabels = [];
        $dData = [];
        foreach ($categories as $cat) {
            if ((int)($cat['product_count'] ?? 0) > 0) {
                $dLabels[] = $cat['name'];
                $dData[]   = (int)$cat['product_count'];
            }
        }

        $monthlyMovementCounts = [];
        for ($offset = 2; $offset >= 0; $offset--) {
            $month = date('Y-m', strtotime("-{$offset} months"));
            $monthlyMovementCounts[$month] = 0;
        }
        foreach ($movementModel->getAll() as $movement) {
            $month = substr((string)($movement['created_at'] ?? ''), 0, 7);
            if (array_key_exists($month, $monthlyMovementCounts)) {
                $monthlyMovementCounts[$month]++;
            }
        }
        $chartTrendLabels = json_encode(array_keys($monthlyMovementCounts));
        $chartTrendData   = json_encode(array_values($monthlyMovementCounts));
        $chartCategoryLabels = json_encode($dLabels);
        $chartCategoryData   = json_encode($dData);

        view('dashboard.index', [
            'pageTitle'        => 'Kırtasiye Kontrol Paneli',
            'currentUser'      => $currentUser,
            'stats'            => $stats,
            'recentActivities' => $recentActivities,
            'recentSales'      => $recentSales,
            'criticalStocks'   => $criticalStocks,
            'criticalThreshold'=> Product::CRITICAL_STOCK_THRESHOLD,
            'stores'           => $stores,
            'chartTrendLabels' => $chartTrendLabels,
            'chartTrendData'   => $chartTrendData,
            'chartCategoryLabels' => $chartCategoryLabels,
            'chartCategoryData'   => $chartCategoryData,
            'allStocks'           => $allProducts
        ]);
    }

    private function storeDashboard(array $currentUser): void
    {
        $storeModel = new Store();
        $assignedIds = Auth::storeIds();
        $assignedStores = [];
        if ($assignedIds !== []) {
            $assignedStores = array_values(array_filter(
                $storeModel->getAll(),
                fn(array $store): bool => in_array((int)$store['id'], $assignedIds, true)
            ));
        }

        $requestedStoreId = array_key_exists('store_id', $_GET) ? (int)$_GET['store_id'] : null;
        $storeId = Auth::resolveStoreId($requestedStoreId);
        $store = $storeId !== null ? $storeModel->find($storeId) : null;
        if (!$store) {
            view('dashboard.store', [
                'pageTitle'        => 'Kırtasiye Yönetici Paneli',
                'currentUser'      => $currentUser,
                'store'            => null,
                'assignedStores'   => $assignedStores,
                'selectedStoreId'  => null,
                'assignmentMissing'=> true,
                'stats'            => ['total_stock_items' => 0, 'critical_stock' => 0],
                'monthlySummary'   => ['month' => date('Y-m'), 'total_orders_count' => 0, 'total_revenue' => 0],
                'recentActivities' => [],
                'criticalStocks'   => [],
                'criticalThreshold'=> Product::CRITICAL_STOCK_THRESHOLD,
            ]);
            return;
        }

        $productModel = new Product();
        $saleModel = new Sale();
        $movementModel = new StockMovement();
        $allProducts = $productModel->getAll(['store_id' => $storeId]);
        $criticalStocks = $productModel->getCriticalStock(10, $storeId);
        $dailySummary = $saleModel->getDailySummary(null, $storeId);
        $requestedMonth = $_GET['month'] ?? null;
        if ($requestedMonth !== null && !is_string($requestedMonth)) {
            throw new \InvalidArgumentException('Aylık sipariş özeti için geçerli bir ay seçilmelidir.');
        }
        $monthlySummary = $saleModel->getMonthlySummary(
            $requestedMonth !== null && $requestedMonth !== '' ? $requestedMonth : null,
            $storeId
        );

        $recentActivities = [];
        foreach ($movementModel->getRecent(6, $storeId) as $movement) {
            $isIncome = (float)($movement['quantity'] ?? 0) >= 0;
            $recentActivities[] = [
                'type'         => $isIncome ? 'in' : 'out',
                'product_name' => $movement['product_name'] ?? 'Kırtasiye Ürünü',
                'quantity'     => abs((float)($movement['quantity'] ?? 0)),
                'created_at'   => $movement['created_at'] ?? date('Y-m-d H:i:s'),
            ];
        }

        view('dashboard.store', [
            'pageTitle'         => 'Kırtasiye Yönetici Paneli',
            'currentUser'       => $currentUser,
            'store'             => $store,
            'assignedStores'    => $assignedStores,
            'selectedStoreId'   => $storeId,
            'assignmentMissing' => false,
            'stats'             => [
                'total_stock_items' => count($allProducts),
                'critical_stock'    => $productModel->getCriticalStockCount($storeId),
            ],
            'monthlySummary'    => $monthlySummary,
            'recentActivities'  => $recentActivities,
            'criticalStocks'    => $criticalStocks,
            'criticalThreshold' => Product::CRITICAL_STOCK_THRESHOLD,
        ]);
    }

    public function globalSearch(): void
    {
        Auth::requireRole(['admin', 'kadmin']);
        header('Content-Type: application/json; charset=utf-8');

        $query = trim($_GET['q'] ?? '');
        if (mb_strlen($query) < 2) {
            echo json_encode(['results' => []]);
            exit;
        }

        $productModel = new Product();
        $filters = ['search' => $query, 'limit' => 8];
        if (Auth::hasRole('kadmin')) {
            $filters['store_id'] = Auth::resolveStoreId();
            if ($filters['store_id'] === null) {
                echo json_encode(['results' => []]);
                exit;
            }
        }
        $products = $productModel->getAll($filters);
        $results = [];
        foreach ($products as $p) {
            $results[] = [
                'type'     => 'product',
                'title'    => $p['name'],
                'subtitle' => "Stok: {$p['current_stock']} | {$p['sale_price']} ₺",
                'url'      => base_url('products/detail?id=' . $p['id'])
            ];
        }

        echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

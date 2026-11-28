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

        $isStoreAdmin = Auth::hasRole('kadmin');
        $storeId = $isStoreAdmin ? (int)($currentUser['kirtasiye_id'] ?? 0) : null;
        $productModel  = new Product();
        $customerModel = new Customer();
        $categoryModel = new Category();
        $saleModel     = new Sale();
        $movementModel = new StockMovement();
        $univModel     = new University();
        $storeModel    = new Store();
        $returnModel   = new ReturnRequest();

        $productFilters     = $storeId !== null ? ['store_id' => $storeId] : [];
        $allProducts        = $productModel->getAll($productFilters);
        $totalStockCount    = count($allProducts);
        $criticalStocks     = $productModel->getCriticalStock(10, $storeId);
        $criticalStockCount = count($criticalStocks);
        $customerCount      = count($customerModel->getAll());
        $dailySummary       = $saleModel->getDailySummary(null, $storeId);

        $universities = $isStoreAdmin ? [] : $univModel->getAll();
        $stores       = $isStoreAdmin ? [] : $storeModel->getAll();
        $returns      = $returnModel->getAll($storeId);
        $recentSales  = $saleModel->getAll(array_filter([
            'store_id' => $storeId,
            'limit'    => 5,
        ], fn($value) => $value !== null));

        $stats = [
            'total_stock_items'  => $totalStockCount,
            'critical_stock'     => $criticalStockCount,
            'active_departments' => $customerCount,
            'pending_requests'   => (int)($dailySummary['total_sales_count'] ?? 0),
            'daily_revenue'      => (float)($dailySummary['total_revenue'] ?? 0),
            'university_count'   => count($universities),
            'store_count'        => count($stores),
            'return_count'       => count($returns)
        ];

        $rawMovements = $movementModel->getRecent(6, $storeId);
        $recentActivities = [];
        foreach ($rawMovements as $m) {
            $isIncome = in_array($m['movement_type'] ?? '', ['purchase', 'sale_return', 'in']);
            $recentActivities[] = [
                'type'            => $isIncome ? 'in' : 'out',
                'product_name'    => $m['product_name'] ?? 'Kırtasiye Ürünü',
                'department_name' => !empty($m['notes']) ? $m['notes'] : ($isIncome ? 'Depo Girişi' : 'POS Satışı'),
                'quantity'        => abs((float)($m['quantity'] ?? 0)),
                'created_at'      => $m['created_at'] ?? date('Y-m-d H:i:s')
            ];
        }

        // Category product distribution for pie chart
        $categories = $categoryModel->getAll();
        $dLabels = [];
        $dData = [];
        foreach ($categories as $cat) {
            if ((int)($cat['product_count'] ?? 0) > 0) {
                $dLabels[] = $cat['name'];
                $dData[]   = (int)$cat['product_count'];
            }
        }

        // Monthly trend mock chart
        $chartTrendLabels = json_encode([date('Y-m', strtotime('-2 months')), date('Y-m', strtotime('-1 month')), date('Y-m')]);
        $movementFilters = $storeId !== null ? ['store_id' => $storeId] : [];
        $chartTrendData   = json_encode([14, 28, count($movementModel->getAll($movementFilters)) + 12]);
        $chartDeptLabels  = json_encode($dLabels);
        $chartDeptData    = json_encode($dData);

        if ($isStoreAdmin) {
            view('dashboard.store', [
                'pageTitle'        => 'Kırtasiye Yönetici Paneli',
                'currentUser'      => $currentUser,
                'store'            => $storeId > 0 ? $storeModel->find($storeId) : null,
                'stats'            => $stats,
                'recentActivities' => $recentActivities,
                'recentSales'      => $recentSales,
                'criticalStocks'   => $criticalStocks,
            ]);
            return;
        }

        view('dashboard.index', [
            'pageTitle'        => 'Kırtasiye Kontrol Paneli',
            'currentUser'      => $currentUser,
            'stats'            => $stats,
            'recentActivities' => $recentActivities,
            'recentSales'      => $recentSales,
            'criticalStocks'   => $criticalStocks,
            'stores'           => $stores,
            'pendingRequests'  => [],
            'chartTrendLabels' => $chartTrendLabels,
            'chartTrendData'   => $chartTrendData,
            'chartDeptLabels'  => $chartDeptLabels,
            'chartDeptData'    => $chartDeptData,
            'allStocks'        => $allProducts,
            'departments'      => []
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
            $filters['store_id'] = (int)(Auth::user()['kirtasiye_id'] ?? 0);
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

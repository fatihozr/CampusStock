<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\University;
use App\Services\DashboardService;

class DashboardController
{
    public function index(): void
    {
        Auth::requireRole(['admin', 'kadmin', 'uye']);

        $currentUser = Auth::user();
        if (Auth::hasRole('uye')) {
            $this->studentDashboard($currentUser);
            return;
        }

        if (Auth::hasRole('kadmin')) {
            $this->storeDashboard($currentUser);
            return;
        }

        view('dashboard.index', [
            'pageTitle'         => 'Kırtasiye Kontrol Paneli',
            'currentUser'       => $currentUser,
            'criticalThreshold' => Product::CRITICAL_STOCK_THRESHOLD,
        ] + (new DashboardService())->adminOverview());
    }

    private function studentDashboard(array $currentUser): void
    {
        $universityId = (int)($currentUser['university_id'] ?? 0);
        $university = $universityId > 0 ? (new University())->find($universityId) : null;
        if (!$university) {
            redirect('/account/university');
        }

        view('dashboard.student', [
            'pageTitle'   => 'Öğrenci Paneli | CampusStock',
            'currentUser' => $currentUser,
            'university'  => $university,
            'stores'      => (new Store())->getAll($universityId),
            'orders'      => (new Order())->getAll(['student_id' => $currentUser['id'], 'per_page' => 5]),
        ]);
    }

    private function storeDashboard(array $currentUser): void
    {
        $storeModel = new Store();
        $assignedIds = Auth::storeIds();
        $assignedStores = $assignedIds === [] ? [] : array_values(array_filter(
            $storeModel->getAll(),
            fn (array $store): bool => in_array((int)$store['id'], $assignedIds, true)
        ));

        $requestedStoreId = array_key_exists('store_id', $_GET) ? (int)$_GET['store_id'] : null;
        $storeId = Auth::resolveStoreId($requestedStoreId);
        $store = $storeId !== null ? $storeModel->find($storeId) : null;
        $page = [
            'pageTitle'         => 'Kırtasiye Yönetici Paneli',
            'currentUser'       => $currentUser,
            'assignedStores'    => $assignedStores,
            'criticalThreshold' => Product::CRITICAL_STOCK_THRESHOLD,
        ];

        if (!$store) {
            view('dashboard.store', $page + [
                'store'             => null,
                'selectedStoreId'   => null,
                'assignmentMissing' => true,
                'stats'             => ['total_stock_items' => 0, 'critical_stock' => 0],
                'monthlySummary'    => ['month' => date('Y-m'), 'total_orders_count' => 0, 'total_revenue' => 0],
                'recentActivities'  => [],
                'criticalStocks'    => [],
            ]);
            return;
        }

        $requestedMonth = $_GET['month'] ?? null;
        if ($requestedMonth !== null && !is_string($requestedMonth)) {
            throw new \InvalidArgumentException('Aylık sipariş özeti için geçerli bir ay seçilmelidir.');
        }

        view('dashboard.store', $page + [
            'store'             => $store,
            'selectedStoreId'   => $storeId,
            'assignmentMissing' => false,
        ] + (new DashboardService())->storeOverview($storeId, $requestedMonth !== '' ? $requestedMonth : null));
    }

    public function globalSearch(): void
    {
        Auth::requireRole(['admin', 'kadmin']);
        header('Content-Type: application/json; charset=utf-8');

        $query = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        $storeId = null;
        if (Auth::hasRole('kadmin')) {
            $storeId = Auth::resolveStoreId();
            if ($storeId === null) {
                echo json_encode(['results' => []]);
                exit;
            }
        }

        echo json_encode(['results' => (new DashboardService())->searchProducts($query, $storeId)], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

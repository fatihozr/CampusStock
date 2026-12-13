<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Product;
use App\Models\Store;
use App\Models\University;
use App\Services\DashboardService;
use App\Services\InvalidFilter;

class DashboardController
{
    public function index(): void
    {
        Auth::requireRole(['admin', 'kadmin', 'uye']);

        // Öğrencinin panosu yok: başlangıç sayfası mağazadır. Eski yer imleri de oraya gider.
        if (Auth::hasRole('uye')) {
            redirect('/shop');
        }

        $currentUser = Auth::user();

        if (Auth::hasRole('kadmin')) {
            $this->storeDashboard($currentUser);
            return;
        }

        $service = new DashboardService();
        view('dashboard.index', [
            'pageTitle'         => 'Kırtasiye Kontrol Paneli',
            'currentUser'       => $currentUser,
            'criticalThreshold' => Product::CRITICAL_STOCK_THRESHOLD,
            'universities'      => (new University())->getAll(),
        ] + $this->comparison($service) + $service->adminOverview());
    }

    /**
     * Kırtasiye karşılaştırması (?month=YYYY-MM&university_id=); geçersiz alan atılır (ay yerine
     * bu ay, üniversite yerine hepsi), doğru olan alan korunur ve uyarı gösterilir.
     *
     * @return array{comparison: array<string, mixed>, comparisonErrors: array<string, string>}
     */
    private function comparison(DashboardService $service): array
    {
        $month = is_string($_GET['month'] ?? null) ? trim($_GET['month']) : null;
        $universityId = is_string($_GET['university_id'] ?? null) ? trim($_GET['university_id']) : null;
        try {
            return ['comparison' => $service->storeComparison($month, $universityId), 'comparisonErrors' => []];
        } catch (InvalidFilter $e) {
            return [
                'comparison'       => $service->storeComparison(
                    isset($e->fieldErrors['month']) ? null : $month,
                    isset($e->fieldErrors['university_id']) ? null : $universityId
                ),
                'comparisonErrors' => $e->fieldErrors,
            ];
        }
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
                'todayOrders'       => [],
                'topProducts'       => [],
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

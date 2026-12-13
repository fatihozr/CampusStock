<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\OrderSummary;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\StockMovement;
use App\Models\Store;

/**
 * Pano verileri: Genel Admin özeti, kırtasiye özeti ve paneldeki genel ürün araması.
 * Kırtasiye seçimi ve yetki kontrolü çağıranda yapılır; buraya yalnızca izin verilen kırtasiye gelir.
 */
final class DashboardService
{
    public const RECENT_MOVEMENT_LIMIT = 6;
    public const CRITICAL_LIST_LIMIT = 10;
    public const TREND_MONTHS = 3;
    public const SEARCH_LIMIT = 8;
    public const SEARCH_MIN_LENGTH = 2;
    public const TOP_PRODUCT_LIMIT = 5;

    public function __construct(
        private readonly Product $products = new Product(),
        private readonly Customer $members = new Customer(),
        private readonly Category $categories = new Category(),
        private readonly OrderSummary $orderSummary = new OrderSummary(),
        private readonly StockMovement $movements = new StockMovement(),
        private readonly Store $stores = new Store(),
        private readonly ReturnRequest $returns = new ReturnRequest(),
    ) {
    }

    /**
     * Genel Admin için kırtasiye karşılaştırması: her kırtasiyenin satıştaki ürün sayısı, kritik
     * stoğu, seçilen aydaki sipariş sayısı ve cirosu (iptaller hariç) ve bekleyen iade talepleri.
     * Ciroya göre çoktan aza sıralıdır. Stok, sipariş ve iadeler birer kez okunur.
     *
     * @param string|null $month YYYY-MM; null ise içinde bulunulan ay
     * @return array{month: string, university_id: ?int, rows: list<array{store_id: int, store_name: string, university_name: ?string,
     *               product_count: int, critical_stock: int, order_count: int, revenue: float, pending_returns: int}>}
     * @throws InvalidFilter ay veya üniversite geçersizse
     */
    public function storeComparison(?string $month, ?string $universityId): array
    {
        $errors = [];
        $month = $month !== null && $month !== '' ? $month : date('Y-m');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            $errors['month'] = 'Ay YYYY-AA biçiminde olmalıdır.';
        }
        if ($universityId !== null && $universityId !== '' && preg_match('/^[1-9]\d{0,9}$/', $universityId) !== 1) {
            $errors['university_id'] = 'Geçerli bir üniversite seçin.';
        }
        if ($errors !== []) {
            throw new InvalidFilter($errors);
        }
        $universityFilter = $universityId !== null && $universityId !== '' ? (int)$universityId : null;

        $stores = $this->stores->getAll($universityFilter);
        $storeIds = array_map(static fn (array $s): int => (int)$s['id'], $stores);
        $productCounts = [];
        $criticalCounts = [];
        foreach ($this->products->stockRows($storeIds) as $row) {
            $productCounts[$row['store_id']] = ($productCounts[$row['store_id']] ?? 0) + 1;
            if ($row['quantity'] <= Product::CRITICAL_STOCK_THRESHOLD) {
                $criticalCounts[$row['store_id']] = ($criticalCounts[$row['store_id']] ?? 0) + 1;
            }
        }
        $orderTotals = $this->orderSummary->getMonthlyTotalsByStore($month);
        $pendingReturns = [];
        foreach ($this->returns->getAll() as $return) {
            if (($return['status'] ?? null) === ReturnStatus::Requested->value && isset($return['store_id'])) {
                $pendingReturns[(int)$return['store_id']] = ($pendingReturns[(int)$return['store_id']] ?? 0) + 1;
            }
        }

        $rows = [];
        foreach ($stores as $store) {
            $id = (int)$store['id'];
            $rows[] = [
                'store_id'        => $id,
                'store_name'      => (string)$store['name'],
                'university_name' => $store['university_name'] ?? null,
                'product_count'   => $productCounts[$id] ?? 0,
                'critical_stock'  => $criticalCounts[$id] ?? 0,
                'order_count'     => $orderTotals[$id]['total_orders_count'] ?? 0,
                'revenue'         => $orderTotals[$id]['total_revenue'] ?? 0.0,
                'pending_returns' => $pendingReturns[$id] ?? 0,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['revenue'], $b['order_count']] <=> [$a['revenue'], $a['order_count']]);

        return ['month' => $month, 'university_id' => $universityFilter, 'rows' => $rows];
    }

    /**
     * @return array{stats: array<string, int|float>, recentActivities: list<array<string, mixed>>, criticalStocks: array,
     *               chartTrendLabels: list<string>, chartTrendData: list<int>, chartCategoryLabels: list<string>, chartCategoryData: list<int>}
     */
    public function adminOverview(): array
    {
        $dailySummary = $this->orderSummary->getDailySummary();
        $trend = $this->monthlyMovementCounts(self::TREND_MONTHS);
        $categoryCounts = $this->categoryProductCounts();

        return [
            'stats' => [
                'total_stock_items' => count($this->products->getAll()),
                // Liste sınırlı; sayı tüm kritik ürünlerden hesaplanır.
                'critical_stock'    => $this->products->getCriticalStockCount(),
                'member_count'      => count($this->members->getAll()),
                'daily_order_count' => $dailySummary['total_orders_count'],
                'daily_revenue'     => $dailySummary['total_revenue'],
            ],
            'recentActivities'    => $this->recentActivities(null),
            'criticalStocks'      => $this->products->getCriticalStock(self::CRITICAL_LIST_LIMIT),
            'chartTrendLabels'    => array_keys($trend),
            'chartTrendData'      => array_values($trend),
            'chartCategoryLabels' => array_column($categoryCounts, 'name'),
            'chartCategoryData'   => array_column($categoryCounts, 'count'),
        ];
    }

    /**
     * @param string|null $month "YYYY-MM"; null ise içinde bulunulan ay
     * @return array{stats: array<string, int>, monthlySummary: array, recentActivities: list<array<string, mixed>>, criticalStocks: array,
     *               todayOrders: list<array<string, mixed>>, topProducts: list<array{product_id: int, name: ?string, total_sold_qty: float, total_revenue: float}>}
     */
    public function storeOverview(int $storeId, ?string $month): array
    {
        $storeProducts = $this->products->getAll(['store_id' => $storeId]);
        $monthlySummary = $this->orderSummary->getMonthlySummary($month, $storeId);

        return [
            'stats' => [
                'total_stock_items' => count($storeProducts),
                'critical_stock'    => $this->products->getCriticalStockCount($storeId),
            ],
            'monthlySummary'   => $monthlySummary,
            'recentActivities' => $this->recentActivities($storeId),
            'criticalStocks'   => $this->products->getCriticalStock(self::CRITICAL_LIST_LIMIT, $storeId),
            'todayOrders'      => $this->todayOrders($storeId),
            'topProducts'      => $this->topProducts($storeId, $monthlySummary['month'], $storeProducts),
        ];
    }

    /**
     * Kırtasiyenin bugünkü (İstanbul günü) siparişleri: hazırlanması gerekenler önce, sonra en yeni.
     *
     * @return list<array<string, mixed>>
     */
    private function todayOrders(int $storeId): array
    {
        $orders = $this->orderSummary->getAll([
            'store_id'           => $storeId,
            'date_start'         => date('Y-m-d'),
            'date_end_exclusive' => date('Y-m-d', strtotime('+1 day')),
        ]);
        $waiting = OrderStatus::Preparing->value;
        usort($orders, static fn (array $a, array $b): int
            => [$b['order_status'] === $waiting, $b['created_at']] <=> [$a['order_status'] === $waiting, $a['created_at']]);
        return $orders;
    }

    /**
     * Ayın en çok satan ürünleri (adede göre; iptaller hariç). Ürün adı kırtasiyenin ürün listesinden;
     * artık satılmayan ürünün adı null olur.
     *
     * @param list<array<string, mixed>> $storeProducts
     * @return list<array{product_id: int, name: ?string, total_sold_qty: float, total_revenue: float}>
     */
    private function topProducts(int $storeId, string $month, array $storeProducts): array
    {
        $names = array_column($storeProducts, 'name', 'id');
        return array_map(static fn (array $row): array => [
            'product_id'     => $row['product_id'],
            'name'           => isset($names[$row['product_id']]) ? (string)$names[$row['product_id']] : null,
            'total_sold_qty' => $row['total_sold_qty'],
            'total_revenue'  => $row['total_revenue'],
        ], array_slice($this->orderSummary->getProductTotals($storeId, $month), 0, self::TOP_PRODUCT_LIMIT));
    }

    /**
     * Üst çubuktaki genel arama. KAdmin için çağıran izin verilen kırtasiyeyi verir.
     *
     * @return list<array{type: string, title: string, subtitle: string, url: string}>
     */
    public function searchProducts(string $query, ?int $storeId): array
    {
        $query = trim($query);
        if (mb_strlen($query) < self::SEARCH_MIN_LENGTH) {
            return [];
        }

        $filters = ['search' => $query, 'limit' => self::SEARCH_LIMIT];
        if ($storeId !== null) {
            $filters['store_id'] = $storeId;
        }

        $results = [];
        foreach ($this->products->getAll($filters) as $product) {
            $stock = $product['current_stock'] ?? null;
            $price = $product['sale_price'] ?? null;
            $results[] = [
                'type'     => 'product',
                'title'    => (string)($product['name'] ?? ''),
                'subtitle' => 'Stok: ' . ($stock ?? '—') . ' | ' . ($price !== null ? $price . ' ₺' : '—'),
                'url'      => base_url('products/detail?id=' . (int)$product['id']),
            ];
        }

        return $results;
    }

    /** @return list<array{type: string, product_name: ?string, description: string, quantity: float, created_at: ?string}> */
    private function recentActivities(?int $storeId): array
    {
        $activities = [];
        foreach ($this->movements->getRecent(self::RECENT_MOVEMENT_LIMIT, $storeId) as $movement) {
            $isIncome = (float)($movement['quantity'] ?? 0) >= 0;
            $activities[] = [
                'type'         => $isIncome ? 'in' : 'out',
                'product_name' => $movement['product_name'] ?? null,
                'description'  => !empty($movement['notes']) ? (string)$movement['notes'] : ($isIncome ? 'Stok girişi' : 'Stok çıkışı'),
                'quantity'     => abs((float)($movement['quantity'] ?? 0)),
                'created_at'   => $movement['created_at'] ?? null,
            ];
        }

        return $activities;
    }

    /**
     * Son $months ayın ("YYYY-MM") stok hareketi sayıları, eskiden yeniye.
     * Ay başından sayılır; ayın 31'inde "-1 month" bir ayı atlamaz.
     *
     * @return array<string, int>
     */
    private function monthlyMovementCounts(int $months): array
    {
        $counts = [];
        $firstOfMonth = new \DateTimeImmutable('first day of this month');
        for ($offset = $months - 1; $offset >= 0; $offset--) {
            $counts[$firstOfMonth->modify("-{$offset} months")->format('Y-m')] = 0;
        }

        foreach ($this->movements->getAll() as $movement) {
            $month = substr((string)($movement['created_at'] ?? ''), 0, 7);
            if (array_key_exists($month, $counts)) {
                $counts[$month]++;
            }
        }

        return $counts;
    }

    /** @return list<array{name: string, count: int}> ürünü olan kategoriler (aynı adlı iki kategori ayrı kalır) */
    private function categoryProductCounts(): array
    {
        $counts = [];
        foreach ($this->categories->getAll() as $category) {
            $productCount = (int)($category['product_count'] ?? 0);
            if ($productCount > 0) {
                $counts[] = ['name' => (string)$category['name'], 'count' => $productCount];
            }
        }

        return $counts;
    }
}

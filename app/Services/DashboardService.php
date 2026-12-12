<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Category;
use App\Models\Customer;
use App\Models\OrderSummary;
use App\Models\Product;
use App\Models\StockMovement;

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

    public function __construct(
        private readonly Product $products = new Product(),
        private readonly Customer $members = new Customer(),
        private readonly Category $categories = new Category(),
        private readonly OrderSummary $orderSummary = new OrderSummary(),
        private readonly StockMovement $movements = new StockMovement(),
    ) {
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
     * @return array{stats: array<string, int>, monthlySummary: array, recentActivities: list<array<string, mixed>>, criticalStocks: array}
     */
    public function storeOverview(int $storeId, ?string $month): array
    {
        return [
            'stats' => [
                'total_stock_items' => count($this->products->getAll(['store_id' => $storeId])),
                'critical_stock'    => $this->products->getCriticalStockCount($storeId),
            ],
            'monthlySummary'   => $this->orderSummary->getMonthlySummary($month, $storeId),
            'recentActivities' => $this->recentActivities($storeId),
            'criticalStocks'   => $this->products->getCriticalStock(self::CRITICAL_LIST_LIMIT, $storeId),
        ];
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

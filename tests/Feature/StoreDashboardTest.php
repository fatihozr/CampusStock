<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\Auth;
use App\Models\OrderSummary;
use App\Models\Product;
use App\Services\DashboardService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * KAdmin panosu (DashboardService::storeOverview): bugünkü siparişler, ayın en çok satanları ve
 * kritik stoktan stok girişine bağlantı. Tohum veri: 1 numaralı kırtasiyede bugün iki sipariş
 * (#1 Teslim edildi 300 ₺, #2 Hazırlanıyor 750 ₺).
 */
final class StoreDashboardTest extends TestCase
{
    #[TestDox('Bugünkü siparişler: yalnızca kırtasiyenin bugünkü siparişleri, hazırlanacaklar önce')]
    public function testTodayOrders(): void
    {
        $this->data->orders[3] = ['id' => 3, 'store_id' => 3, 'created_at' => date('Y-m-d 12:00:00')] + $this->data->orders[1];
        $this->data->orders[4] = ['id' => 4, 'created_at' => date('Y-m-d 12:00:00', strtotime('-1 day'))] + $this->data->orders[2];
        $overview = (new DashboardService())->storeOverview(1, null);

        $this->assertSame([2, 1], array_column($overview['todayOrders'], 'id'));
        $this->assertSame('Hazırlanıyor', $overview['todayOrders'][0]['order_status']);
    }

    #[TestDox('En çok satanlar: seçilen ayın iptal edilmemiş siparişleri, adede göre, en fazla 5 ürün, adıyla')]
    public function testTopProducts(): void
    {
        $this->data->orders[1]['items'][0]['quantity'] = 4; // ürün 1: 4 adet
        $this->data->orders[3] = ['id' => 3, 'order_status' => 'İptal edildi', 'items' => [['product_id' => 2, 'quantity' => 50, 'unit_price' => 160.0]]]
            + $this->data->orders[1];
        $this->data->orders[4] = ['id' => 4, 'created_at' => '2025-01-10 10:00:00', 'items' => [['product_id' => 5, 'quantity' => 9, 'unit_price' => 10.0]]]
            + $this->data->orders[1];
        $service = new DashboardService();
        $thisMonth = $service->storeOverview(1, null)['topProducts'];
        $january = $service->storeOverview(1, '2025-01')['topProducts'];

        // Bu ay: ürün 1 (4 adet) başta; iptal edilen siparişteki ürün 2 ve geçen yılki ürün 5 yok.
        $this->assertSame(
            ['product_id' => 1, 'name' => $this->data->products[1]['name'], 'total_sold_qty' => 4.0, 'total_revenue' => 740.0],
            $thisMonth[0]
        );
        $this->assertSame([1, 3, 9], self::sortedIds($thisMonth));
        $this->assertSame([5], array_column($january, 'product_id'));
        $this->assertLessThanOrEqual(DashboardService::TOP_PRODUCT_LIMIT, count($thisMonth));
    }

    #[TestDox('Ürün satış toplamı geçersiz ayda hata verir')]
    public function testProductTotalsRejectInvalidMonth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OrderSummary())->getProductTotals(1, '2026-13');
    }

    #[TestDox('Pano: bugünkü siparişler, en çok satanlar ve kritik stokta "Stok gir" bağlantısı çizilir; boş listede boş durum')]
    public function testStoreDashboardRenders(): void
    {
        Auth::login(['id' => '2', 'email' => 'kadmin@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [1]]);
        $base = [
            'store' => ['id' => 1, 'name' => 'İTÜ'], 'selectedStoreId' => 1, 'assignedStores' => [['id' => 1, 'name' => 'İTÜ']],
            'assignmentMissing' => false, 'criticalThreshold' => Product::CRITICAL_STOCK_THRESHOLD,
        ];
        [$html, $warnings] = self::renderPanelView('dashboard/store', $base + (new DashboardService())->storeOverview(1, null));
        $this->data->orders = [];
        [$emptyHtml, $emptyWarnings] = self::renderPanelView('dashboard/store', $base + (new DashboardService())->storeOverview(1, null));
        Auth::logout();

        $checks = [
            'uyarı yok' => $warnings === [] && $emptyWarnings === [],
            'bugünkü siparişler' => str_contains($html, 'Bugünkü siparişler') && str_contains($html, 'orders/detail?id=2&amp;store_id=1')
                && str_contains($html, '1</strong> sipariş hazırlanmayı bekliyor'),
            'en çok satanlar' => str_contains($html, 'En çok satanlar (' . date('Y-m') . ')') && str_contains($html, '750,00 ₺'),
            'stok gir bağlantısı' => str_contains($html, '#stockInModal') && str_contains($html, 'için stok girişi yap'),
            'boş durumlar' => str_contains($emptyHtml, 'Bugün sipariş gelmedi') && str_contains($emptyHtml, 'Bu ay satış yok'),
        ];
        $this->assertSame([], array_keys(array_filter($checks, fn (bool $ok): bool => !$ok)));
    }

    /**
     * @param list<array{product_id: int}> $rows
     * @return list<int>
     */
    private static function sortedIds(array $rows): array
    {
        $ids = array_column($rows, 'product_id');
        sort($ids);
        return $ids;
    }
}

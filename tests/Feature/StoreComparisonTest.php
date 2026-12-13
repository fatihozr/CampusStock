<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\Auth;
use App\Models\University;
use App\Services\DashboardService;
use App\Services\InvalidFilter;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Genel Admin panosundaki kırtasiye karşılaştırması (DashboardService::storeComparison).
 * Tohum veri: 1 numaralı kırtasiyede 10 ürün (2'si kritik), bu ay iki sipariş (300 + 750 ₺);
 * diğer kırtasiyelerde stok ve sipariş yok.
 */
final class StoreComparisonTest extends TestCase
{
    /** @return array<int, array<string, mixed>> kırtasiye kimliği => satır */
    private static function byStore(array $comparison): array
    {
        return array_column($comparison['rows'], null, 'store_id');
    }

    #[TestDox('Her kırtasiye için ürün, kritik stok, aylık sipariş ve ciro, bekleyen iade; ciroya göre sıralı')]
    public function testComparisonRows(): void
    {
        $this->data->returns[2] = [
            'id' => 2, 'order_id' => 2, 'product_id' => 9, 'reason' => 'Ekran çizik', 'return_amount' => 750.00,
            'status' => 'Talep edildi', 'created_at' => date('Y-m-d H:i:s'),
        ];
        $comparison = (new DashboardService())->storeComparison(null, null);
        $rows = self::byStore($comparison);
        $critical = count(array_filter($this->data->stocks, static fn (array $s): bool => $s['quantity'] <= 5));

        $this->assertSame(
            [date('Y-m'), 3, 1, count($this->data->stocks), $critical, 2, 1050.0, 1, 0, 0.0],
            [
                $comparison['month'], count($comparison['rows']), $comparison['rows'][0]['store_id'],
                $rows[1]['product_count'], $rows[1]['critical_stock'], $rows[1]['order_count'], $rows[1]['revenue'],
                $rows[1]['pending_returns'], $rows[2]['product_count'], $rows[2]['revenue'],
            ]
        );
    }

    #[TestDox('İptal edilen sipariş ciroya girmez; başka aydaki sipariş seçilen aya sayılmaz; üniversite süzgeci yalnızca o üniversitenin kırtasiyelerini verir')]
    public function testMonthUniversityAndCancelledOrders(): void
    {
        $this->data->orders[2]['order_status'] = 'İptal edildi';
        $this->data->orders[1]['store_id'] = 3;
        $this->data->orders[3] = ['store_id' => 3, 'order_status' => 'Teslim edildi', 'total_amount' => 99.0, 'created_at' => '2025-01-15 10:00:00'] + $this->data->orders[1];
        $this->data->orders[3]['id'] = 3;
        $service = new DashboardService();
        $thisMonth = self::byStore($service->storeComparison(null, null));
        $january = self::byStore($service->storeComparison('2025-01', null));
        $odtu = $service->storeComparison(null, '2');

        $this->assertSame(
            [0, 1, 300.0, 1, 99.0, [3]],
            [
                $thisMonth[1]['order_count'], $thisMonth[3]['order_count'], $thisMonth[3]['revenue'],
                $january[3]['order_count'], $january[3]['revenue'], array_column($odtu['rows'], 'store_id'),
            ]
        );
    }

    #[TestDox('Hatalı süzgeç: geçersiz ay ve üniversite 422 alan hatası; kırtasiyesi olmayan üniversitede boş liste')]
    public function testInvalidFilters(): void
    {
        $service = new DashboardService();
        $fields = [];
        foreach ([['2026-13', null], ['13.2026', null], [null, 'abc'], ['2026-1', '0']] as [$month, $university]) {
            try {
                $service->storeComparison($month, $university);
                $fields[] = [];
            } catch (InvalidFilter $e) {
                $fields[] = array_keys($e->fieldErrors);
            }
        }
        $this->assertSame([['month'], ['month'], ['university_id'], ['month', 'university_id']], $fields);
        $this->assertSame([], $service->storeComparison(null, '4')['rows']);
    }

    #[TestDox('Pano: geçersiz ay atılır ama seçilen üniversite korunur ve uyarı gösterilir')]
    public function testInvalidMonthKeepsUniversity(): void
    {
        Auth::login(['id' => '1', 'email' => 'admin@kampus.test', 'role_slug' => 'admin']);
        $_GET = ['month' => '2026-13', 'university_id' => '2'];
        ob_start();
        try {
            (new \App\Controllers\DashboardController())->index();
        } finally {
            $html = (string)ob_get_clean();
            $_GET = [];
            Auth::logout();
        }

        $this->assertSame(
            [true, true, true],
            [
                str_contains($html, 'Süzgeç uygulanmadı.'),
                str_contains($html, 'id="comparison-month" name="month" value="' . date('Y-m') . '"'),
                str_contains($html, '<option value="2" selected>'),
            ]
        );
    }

    #[TestDox('Pano: karşılaştırma tablosu, etiketli süzgeç ve grafik çizilir; hatalı süzgeçte uyarı, boş üniversitede boş durum')]
    public function testDashboardRendersComparison(): void
    {
        Auth::login(['id' => '1', 'email' => 'admin@kampus.test', 'role_slug' => 'admin']);
        $service = new DashboardService();
        $base = ['criticalThreshold' => 5, 'universities' => (new University())->getAll(), 'comparisonErrors' => []] + $service->adminOverview();
        [$html, $warnings] = self::renderPanelView('dashboard/index', ['comparison' => $service->storeComparison(null, null)] + $base);
        [$emptyHtml, $emptyWarnings] = self::renderPanelView('dashboard/index', [
            'comparison' => $service->storeComparison(null, '4'), 'comparisonErrors' => ['month' => 'Ay YYYY-AA biçiminde olmalıdır.'],
        ] + $base);
        Auth::logout();

        $checks = [
            'uyarı yok' => $warnings === [] && $emptyWarnings === [],
            'başlık' => str_contains($html, 'Kırtasiye karşılaştırması'),
            'etiketler' => str_contains($html, '<label for="comparison-month"') && str_contains($html, '<label for="comparison-university"'),
            'tablo satırı' => str_contains($html, 'İTÜ Ayazağa Merkez Kırtasiye') && str_contains($html, '1.050,00 ₺'),
            'grafik' => str_contains($html, 'id="comparisonChart"') && str_contains($html, 'role="img"'),
            'hata uyarısı' => str_contains($emptyHtml, 'Süzgeç uygulanmadı.'),
            'boş durum' => str_contains($emptyHtml, 'Bu üniversitede kırtasiye yok') && !str_contains($emptyHtml, 'id="comparisonChart"'),
        ];
        $this->assertSame([], array_keys(array_filter($checks, fn (bool $ok): bool => !$ok)));
    }
}

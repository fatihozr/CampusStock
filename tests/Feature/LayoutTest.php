<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Tek iskelet ve dış kaynaklar: bütün sayfalar <head>'i partials/header.php'den, betikleri
 * partials/scripts.php'den alır; CDN dosyaları sabit sürümlü ve SRI bütünlük kontrollüdür.
 */
final class LayoutTest extends TestCase
{
    /** @return array<string, string> görünüm yolu => içerik */
    private static function views(): array
    {
        $views = [];
        foreach (self::filesIn('app/Views') as $file) {
            if ($file->getExtension() === 'php') {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen(self::root()) + 1));
                $views[$path] = (string)file_get_contents($file->getPathname());
            }
        }
        return $views;
    }

    #[TestDox('<!DOCTYPE> yalnızca ortak iskelette ve bilerek bağımsız hata sayfalarında var; giriş, kayıt ve rapor ortak iskeleti kullanır')]
    public function testEveryPageUsesTheSharedSkeleton(): void
    {
        $withDoctype = array_keys(array_filter(self::views(), static fn (string $src): bool => stripos($src, '<!DOCTYPE') !== false));
        sort($withDoctype);

        $this->assertSame(['app/Views/errors/500.php', 'app/Views/errors/csrf.php', 'app/Views/partials/header.php'], $withDoctype);
        foreach (['app/Views/auth/login.php', 'app/Views/auth/register.php', 'app/Views/report/print.php'] as $page) {
            $src = self::source($page);
            $this->assertStringContainsString("/partials/header.php'", $src, $page);
            $this->assertStringContainsString("/partials/scripts.php'", $src, $page);
        }
        $this->assertStringContainsString("include __DIR__ . '/scripts.php'", self::source('app/Views/partials/footer.php'));
    }

    #[TestDox('Her CDN dosyası sabit sürümle, sha384 bütünlük değeri ve crossorigin ile yüklenir; SweetAlert2 kaldırıldı; Chart.js yalnızca panoda')]
    public function testCdnAssetsArePinnedWithIntegrity(): void
    {
        $tags = [];
        foreach (self::views() as $path => $src) {
            preg_match_all('/<(?:link|script)\b[^>]*cdn\.jsdelivr\.net[^>]*>/i', $src, $m);
            foreach ($m[0] as $tag) {
                $tags[] = [$path, $tag];
            }
        }

        $this->assertNotEmpty($tags);
        foreach ($tags as [$path, $tag]) {
            $this->assertMatchesRegularExpression('#cdn\.jsdelivr\.net/npm/[a-z.-]+@\d+\.\d+\.\d+/#', $tag, $path);
            $this->assertMatchesRegularExpression('/integrity="sha384-[A-Za-z0-9+\/=]{64}"/', $tag, $path);
            $this->assertStringContainsString('crossorigin="anonymous"', $tag, $path);
        }

        $all = implode("\n", self::views()) . self::source('public/assets/js/app.js');
        $this->assertStringNotContainsStringIgnoringCase('sweetalert', $all);
        $this->assertStringNotContainsString('Swal', $all);
        $this->assertSame(['app/Views/partials/scripts.php'], array_keys(array_filter(self::views(), static fn (string $src): bool => str_contains($src, 'chart.js@'))));
        $this->assertStringContainsString('$pageNeedsCharts = true;', self::source('app/Views/dashboard/index.php'));
    }

    #[TestDox('Adresler e() ile basılır: hiçbir görünümde kaçırılmamış <?= base_url( veya <?= asset( yok')]
    public function testUrlsAreEscaped(): void
    {
        $raw = array_keys(array_filter(self::views(), static fn (string $src): bool => preg_match('/<\?=\s*(base_url|asset)\(/', $src) === 1));
        $this->assertSame([], $raw);
    }

    #[TestDox('Panel arama kutusu ve stok süzgeçlerinin ekran okuyucu etiketi var')]
    public function testSearchAndFilterFieldsHaveLabels(): void
    {
        $this->assertStringContainsString('<label class="visually-hidden" for="globalSearchInput">', self::source('app/Views/partials/navbar.php'));
        $stock = self::source('app/Views/stock/index.php');
        foreach (['stock-search', 'stock-category', 'stock-tab'] as $id) {
            $this->assertStringContainsString('for="' . $id . '"', $stock);
            $this->assertStringContainsString('id="' . $id . '"', $stock);
        }
    }
}

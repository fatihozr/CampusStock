<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Satış sitesi (Defter teması) dış bağlantı ve hazır kütüphane kullanmaz: stiller base.css ve icons.css,
 * davranış ui.js, yazı tipleri public/assets/fonts altındaki dosyalardır. Yönetim paneli bu testin dışındadır.
 */
final class SalesHandwrittenAssetsTest extends TestCase
{
    /** Yalnızca satış sitesine ait view ve betikler. */
    private const SALES_PATHS = [
        'app/Views/shop',
        'app/Views/home',
        'app/Views/auth',
        'app/Views/account',
        'app/Views/store-applications/apply.php',
        'app/Views/partials/student-topbar.php',
        'app/Views/partials/sesli-oku.php',
        'public/assets/js/login.js',
        'public/assets/js/register.js',
        'public/assets/js/shop.js',
        'public/assets/js/ui.js',
    ];

    /** @return array<string, string> dosya yolu => içerik */
    private static function salesFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];
        foreach (self::SALES_PATHS as $path) {
            $full = $root . '/' . $path;
            if (is_file($full)) {
                $files[$path] = (string)file_get_contents($full);
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                    $files[$path . '/' . $iterator->getSubPathname()] = (string)file_get_contents($file->getPathname());
                }
            }
        }
        return $files;
    }

    private static function render(string $partial, bool $defterTheme): string
    {
        ob_start();
        try {
            (static function (string $file, bool $defterTheme): void {
                include $file;
            })(dirname(__DIR__, 2) . '/app/Views/partials/' . $partial, $defterTheme);
        } finally {
            $html = (string)ob_get_clean();
        }
        return $html;
    }

    #[TestDox('Satış view ve betiklerinde Bootstrap sınıfı, data-bs özelliği veya CDN adresi yok')]
    public function testSalesFilesHaveNoLibraryReferences(): void
    {
        $found = [];
        foreach (self::salesFiles() as $path => $content) {
            if (preg_match('#\bbi bi-|[\'"`]bi-|data-bs-|cdn\.jsdelivr|fonts\.googleapis|fonts\.gstatic#', $content, $m) === 1) {
                $found[] = $path . ': ' . $m[0];
            }
        }
        $this->assertSame([], $found);
    }

    #[TestDox('Satış sayfalarında kullanılan her ikon icons.css içinde elle çizilmiş')]
    public function testEveryUsedIconIsDefined(): void
    {
        $css = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/icons.css');
        $used = [];
        $partials = ['partials/flash.php', 'partials/empty-state.php', 'partials/logout-form.php', 'partials/page-header.php', 'partials/footer.php'];
        $contents = self::salesFiles();
        foreach ($partials as $partial) {
            $contents[$partial] = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/' . $partial);
        }
        foreach ($contents as $content) {
            preg_match_all('#(?<![\w-])icon-([a-z0-9]+(?:-[a-z0-9]+)*)#', $content, $m);
            $used = array_merge($used, $m[1]);
        }
        $missing = array_values(array_filter(
            array_unique($used),
            static fn (string $name): bool => !str_contains($css, '.icon-' . $name . ' ') && !str_contains($css, '.icon-' . $name . ',') && !str_contains($css, '.icon-' . $name . '{'),
        ));
        $this->assertNotSame([], $used);
        $this->assertSame([], $missing);
    }

    #[TestDox('Defter temasında başlık ve betikler yalnızca yerel dosyaları yükler; panel Bootstrap ile kalır')]
    public function testDefterLayoutLoadsOnlyLocalAssets(): void
    {
        $head = self::render('header.php', true);
        $scripts = self::render('scripts.php', true);

        foreach (['assets/css/fonts.css', 'assets/css/base.css', 'assets/css/icons.css'] as $file) {
            $this->assertStringContainsString($file, $head);
        }
        $this->assertStringContainsString('js/ui.js', $scripts);
        foreach ([$head, $scripts] as $html) {
            $this->assertStringNotContainsString('cdn.jsdelivr', $html);
            $this->assertStringNotContainsString('fonts.googleapis', $html);
        }

        $panelHead = self::render('header.php', false);
        $this->assertStringContainsString('bootstrap', $panelHead);
        $this->assertStringNotContainsString('assets/css/base.css', $panelHead);
    }

    #[TestDox('Yazı tipi dosyaları ve lisansları projede')]
    public function testFontFilesAreBundled(): void
    {
        $dir = dirname(__DIR__, 2) . '/public/assets/fonts/';
        foreach (['nunito-latin.woff2', 'nunito-latin-ext.woff2', 'caveat-latin.woff2', 'caveat-latin-ext.woff2', 'OFL-nunito.txt', 'OFL-caveat.txt'] as $file) {
            $this->assertFileExists($dir . $file);
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\Auth;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Açık/koyu tema yalnızca yönetim panelindedir: kayıtlı tema çizimden önce theme-init.js ile uygulanır.
 * Öğrenci sayfalarına, girişe ve Defter temasına bu betik eklenmez; onlar her zaman açık renklidir.
 */
final class PanelThemeTest extends TestCase
{
    /** @param array<string, mixed>|null $user */
    private static function headHtml(?array $user, bool $defterTheme = false): string
    {
        if ($user !== null) {
            Auth::login($user);
        }
        ob_start();
        try {
            (static function (bool $defterTheme): void {
                include dirname(__DIR__, 2) . '/app/Views/partials/header.php';
            })($defterTheme);
        } finally {
            $html = (string)ob_get_clean();
            Auth::logout();
        }
        return $html;
    }

    #[TestDox('Tema betiği Genel Admin ve KAdmin sayfalarında var; öğrencide, oturumsuz sayfada ve Defter temasında yok')]
    public function testThemeScriptOnlyOnPanelPages(): void
    {
        $admin = ['id' => '1', 'email' => 'admin@kampus.test', 'role_slug' => 'admin'];
        $this->assertSame(
            [true, true, false, false, false],
            [
                str_contains(self::headHtml($admin), 'js/theme-init.js'),
                str_contains(self::headHtml(['id' => '2', 'email' => 'kadmin@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [1]]), 'js/theme-init.js'),
                str_contains(self::headHtml(['id' => '3', 'email' => 'ali.kaya@itu.edu.tr', 'role_slug' => 'uye']), 'js/theme-init.js'),
                str_contains(self::headHtml(null), 'js/theme-init.js'),
                str_contains(self::headHtml($admin, true), 'js/theme-init.js'),
            ]
        );
    }

    #[TestDox('Panel satış tarafıyla aynı yazı tipini ve üst çubuk rengini kullanır')]
    public function testPanelSharesSalesFontAndBarColor(): void
    {
        $html = self::headHtml(['id' => '1', 'email' => 'admin@kampus.test', 'role_slug' => 'admin']);

        // Yazı tipleri projedeki dosyalardan gelir; Google Fonts bağlantısı yoktur.
        $this->assertStringContainsString('assets/css/fonts.css', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#2b2a33">', $html);
    }

    #[TestDox('Panel üst çubuğunda ve pano kartlarında satır içi stil ve emoji yok')]
    public function testPanelChromeHasNoInlineStyleOrEmoji(): void
    {
        $views = dirname(__DIR__, 2) . '/app/Views/';
        $emoji = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B05}-\x{2B07}\x{FE0F}]/u';
        $noInlineStyle = ['partials/navbar.php', 'dashboard/partials/kpi-cards.php', 'dashboard/store.php', 'dashboard/index.php', 'dashboard/partials/recent-movements.php'];
        foreach ($noInlineStyle as $file) {
            $this->assertStringNotContainsString('style="', (string)file_get_contents($views . $file), $file);
        }
        // Panel görünümlerinin hiçbirinde emoji yok (öğrenci tarafındaki puan yıldızları ★ bu aralıkta değil).
        $panelDirs = ['partials', 'dashboard', 'orders', 'stock', 'products', 'customer', 'user', 'stores', 'category', 'report', 'returns', 'store-applications'];
        foreach ($panelDirs as $dir) {
            $paths = array_merge(glob($views . $dir . '/*.php') ?: [], glob($views . $dir . '/*/*.php') ?: []);
            $this->assertNotEmpty($paths, $dir);
            foreach ($paths as $path) {
                $this->assertDoesNotMatchRegularExpression($emoji, (string)file_get_contents($path), $path);
            }
        }
    }
}

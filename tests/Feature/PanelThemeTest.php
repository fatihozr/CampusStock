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
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\CategoryController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\OrderController;
use App\Controllers\ReportController;
use App\Controllers\ReturnController;
use App\Controllers\ShopController;
use App\Controllers\StockController;
use App\Controllers\StoreController;
use App\Controllers\StoreApplicationController;
use App\Controllers\UserController;
use App\Helpers\Auth;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;
use Throwable;

/** Panel ve hesap sayfaları: duman testi, pano grafiği, view kuralları ve tek yerde yetki kontrolü. */
final class PanelViewsTest extends TestCase
{
    // Duman testi: panel ve hesap sayfaları her rolde controller üzerinden, bellek içi veriyle
    // uyarısız ve TypeError'sız çizilir (view'lar strict_types ile çalışır).
    private const SMOKE_PAGES = [
        ''      => [['/login', AuthController::class, 'login', []], ['/register', AuthController::class, 'register', []]],
        'uye'   => [
            ['/store-application', StoreApplicationController::class, 'form', []], ['/shop', ShopController::class, 'index', ['store_id' => '1']],
            ['/account/orders', AccountController::class, 'orders', []], ['/account/university', AccountController::class, 'university', []],
            ['/account/email', AccountController::class, 'email', []],
        ],
        'kadmin' => [
            ['/dashboard', DashboardController::class, 'index', []], ['/products', StockController::class, 'index', []],
            ['/products?tab=critical', StockController::class, 'index', ['tab' => 'critical']],
            ['/products/detail', StockController::class, 'detail', ['id' => '1']], ['/products/movements', StockController::class, 'movements', []],
            ['/orders', OrderController::class, 'index', []], ['/orders/detail', OrderController::class, 'detail', ['id' => '1']],
            ['/reports', ReportController::class, 'index', []], ['/reports/pdf', ReportController::class, 'pdf', []],
            ['/returns', ReturnController::class, 'index', []],
        ],
        'admin' => [
            ['/dashboard', DashboardController::class, 'index', []], ['/products', StockController::class, 'index', []],
            ['/products/detail', StockController::class, 'detail', ['id' => '1']], ['/products/movements', StockController::class, 'movements', []],
            ['/orders', OrderController::class, 'index', []], ['/orders/detail', OrderController::class, 'detail', ['id' => '2']],
            ['/categories', CategoryController::class, 'index', []], ['/customers', CustomerController::class, 'index', []],
            ['/reports', ReportController::class, 'index', []], ['/reports/pdf', ReportController::class, 'pdf', []],
            ['/stores', StoreController::class, 'index', []], ['/returns', ReturnController::class, 'index', []],
            ['/users', UserController::class, 'index', []],
        ],
    ];

    #[TestDox("Duman testi: 30 panel/hesap sayfası her rolde uyarısız ve TypeError'sız çizilir")]
    public function testPanelPagesRenderInEveryRole(): void
    {
        $smokeUsers = [];
        foreach ((new User())->getAllUsers() as $smokeProfile) {
            $smokeUsers[$smokeProfile['role_slug']] ??= $smokeProfile;
        }
        $smokeUsers['uye'] = (new User())->find(3);
        $smokeProblems = [];
        $smokeRendered = 0;
        foreach (self::SMOKE_PAGES as $smokeRole => $pages) {
            foreach ($pages as [$smokePath, $smokeClass, $smokeMethod, $smokeQuery]) {
                Auth::logout();
                if ($smokeRole !== '') {
                    Auth::login($smokeUsers[$smokeRole]);
                }
                $_GET = $smokeQuery;
                $label = ($smokeRole !== '' ? $smokeRole : 'misafir') . ' ' . $smokePath;
                set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$smokeProblems, $label): bool {
                    $smokeProblems[] = "{$label}: {$msg} @ " . basename($file) . ":{$line}";
                    return true;
                });
                ob_start();
                try {
                    (new $smokeClass())->$smokeMethod();
                    $html = (string)ob_get_clean();
                    if (!str_contains($html, '</html>')) {
                        $smokeProblems[] = "{$label}: sayfa tamamlanmadı";
                    }
                    $smokeRendered++;
                } catch (Throwable $e) {
                    ob_end_clean();
                    $smokeProblems[] = "{$label}: " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
                }
                restore_error_handler();
            }
        }
        Auth::logout();
        $this->assertTrue(
            $smokeProblems === [] && $smokeRendered === array_sum(array_map('count', self::SMOKE_PAGES)),
            implode("\n   ", array_slice(array_unique($smokeProblems), 0, 25)) . " (çizilen: {$smokeRendered})"
        );
    }

    // Pano: grafik verisi inline script yerine canvas özniteliklerinde, kaçışlı JSON olarak gelir;
    // sayaç ve grafikler public/assets/js/dashboard.js modülündedir.
    #[TestDox('Pano: grafik verisi data özniteliğinde kaçışlı JSON, inline script yok, bilinmeyen ürün adı "—"')]
    public function testDashboardChartDataIsEscapedJson(): void
    {
        [$dashboardHtml, $dashboardWarnings] = self::renderPanelView('dashboard/index', [
            'stats'               => ['total_stock_items' => 3],
            'recentActivities'    => [['type' => 'in', 'product_name' => null, 'description' => null, 'quantity' => 2, 'created_at' => null]],
            'criticalStocks'      => [],
            'criticalThreshold'   => 5,
            'chartTrendLabels'    => ['2026-10', '2026-11'],
            'chartTrendData'      => [1, 4],
            'chartCategoryLabels' => ['Defter "A4"</script>'],
            'chartCategoryData'   => [7],
            'comparison'          => ['month' => '2026-12', 'university_id' => null, 'rows' => []],
            'comparisonErrors'    => [],
            'universities'        => [],
        ]);
        $dashboardCategoryAttr = preg_match('#<canvas id="categoryChart" data-labels="([^"]*)"#', $dashboardHtml, $dashboardMatch)
            ? json_decode(html_entity_decode($dashboardMatch[1], ENT_QUOTES, 'UTF-8'), true)
            : null;
        $this->assertTrue(
            $dashboardWarnings === []
                && $dashboardCategoryAttr === ['Defter "A4"</script>']
                && str_contains($dashboardHtml, 'data-values="[1,4]"')
                && !str_contains($dashboardHtml, '<script')
                && !str_contains($dashboardHtml, '</script>"')
                && str_contains($dashboardHtml, 'me-1" aria-hidden="true"></i>—')
                && str_contains($dashboardHtml, 'data-count="3"'),
            implode("\n   ", $dashboardWarnings)
        );
    }

    // View'lar 300 satırı geçmez; inline <style>, gövdeli <script> ve on* işleyicisi yoktur.
    // Tek istisna footer'daki importmap'tir (betik değil, modül adreslerini veren JSON).
    #[TestDox("View'lar 300 satırın altında; inline stil, betik ve on* işleyicisi yok")]
    public function testViewRules(): void
    {
        $viewsDir = self::root() . '/app/Views/';
        $viewProblems = [];
        foreach (self::filesIn('app/Views') as $viewFileInfo) {
            if ($viewFileInfo->getExtension() !== 'php') {
                continue;
            }
            $viewName = str_replace('\\', '/', substr($viewFileInfo->getPathname(), strlen($viewsDir)));
            $viewSource = (string)file_get_contents($viewFileInfo->getPathname());
            if (substr_count($viewSource, "\n") > 300) {
                $viewProblems[] = "{$viewName}: 300 satırı geçiyor";
            }
            if (preg_match('#<style\b#i', $viewSource)) {
                $viewProblems[] = "{$viewName}: inline <style>";
            }
            if (preg_match_all('#<script\b([^>]*)>#i', $viewSource, $scriptTags)) {
                foreach ($scriptTags[1] as $scriptAttributes) {
                    if (!str_contains($scriptAttributes, 'src=') && !str_contains($scriptAttributes, 'type="importmap"')) {
                        $viewProblems[] = "{$viewName}: gövdeli <script>";
                    }
                }
            }
            if (preg_match('#<[a-z][^>]*\son[a-z]+\s*=#i', $viewSource)) {
                $viewProblems[] = "{$viewName}: on* işleyicisi";
            }
        }
        $this->assertTrue($viewProblems === [], implode("\n   ", $viewProblems));
    }

    // Yetki kontrolü tek yerde: constructor'da Auth::requireRole/requireAuth yapan controller,
    // metotlarında bunu tekrarlamaz.
    #[TestDox("Controller'larda çift yetki kontrolü yok (constructor'da rol kontrolü varsa metotlarda tekrarlanmaz)")]
    public function testNoDoubleAuthorization(): void
    {
        $doubleAuthProblems = [];
        foreach ((array)glob(self::root() . '/app/Controllers/*.php') as $controllerFile) {
            $controllerSource = (string)file_get_contents((string)$controllerFile);
            if (!preg_match('#function __construct\(\)[^{]*\{(.*?)\n    \}#s', $controllerSource, $constructorMatch)
                || !preg_match('#Auth::require(Role|Auth)\(#', $constructorMatch[1])) {
                continue;
            }
            $methodsSource = str_replace($constructorMatch[0], '', $controllerSource);
            if (preg_match_all('#Auth::require(Role|Auth)\(#', $methodsSource) > 0) {
                $doubleAuthProblems[] = basename((string)$controllerFile);
            }
        }
        $this->assertTrue($doubleAuthProblems === [], implode(', ', $doubleAuthProblems));
    }
}

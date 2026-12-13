<?php

declare(strict_types=1);

namespace Tests;

use App\Config\Router;
use App\Helpers\Auth;
use App\Repositories\Repositories;
use App\Services\BearerAuth;
use DomainException;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Repositories\InMemoryCartRepository;
use Tests\Repositories\InMemoryCategoryRepository;
use Tests\Repositories\InMemoryData;
use Tests\Repositories\InMemoryOrderRepository;
use Tests\Repositories\InMemoryProductImageRepository;
use Tests\Repositories\InMemoryProductRepository;
use Tests\Repositories\InMemoryReturnRepository;
use Tests\Repositories\InMemoryStockMovementRepository;
use Tests\Repositories\InMemoryStoreApplicationRepository;
use Tests\Repositories\InMemoryStoreRepository;
use Tests\Repositories\InMemoryUniversityRepository;
use Tests\Repositories\InMemoryUserRepository;

/**
 * Ortak test tabanı: her test tohum veriyle dolu, yeni bir bellek içi veritabanıyla ve
 * boş oturumla başlar. Supabase'e bağlanılmaz.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected InMemoryData $data;

    /**
     * Çalışan testin adı; test bitince null olur. Bir test exit ile süreci keserse
     * (ör. redirect()) bootstrap.php bu adı yazar ve çıkış kodunu 1 yapar.
     */
    public static ?string $runningTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        self::$runningTest = static::class . "::" . $this->name();
        $this->data = new InMemoryData();
        Repositories::useProducts(new InMemoryProductRepository($this->data));
        Repositories::useProductImages(new InMemoryProductImageRepository());
        Repositories::useCategories(new InMemoryCategoryRepository($this->data));
        Repositories::useUniversities(new InMemoryUniversityRepository($this->data));
        Repositories::useStores(new InMemoryStoreRepository($this->data));
        Repositories::useStockMovements(new InMemoryStockMovementRepository($this->data));
        Repositories::useCarts(new InMemoryCartRepository($this->data));
        Repositories::useOrders(new InMemoryOrderRepository($this->data));
        Repositories::useReturns(new InMemoryReturnRepository($this->data));
        Repositories::useUsers(new InMemoryUserRepository($this->data));
        Repositories::useStoreApplications(new InMemoryStoreApplicationRepository());

        Auth::logout();
        BearerAuth::reset();
        $_SESSION = [];
        $_GET = [];
        $_POST = [];
    }

    protected function tearDown(): void
    {
        self::$runningTest = null;
        parent::tearDown();
    }

    protected static function root(): string
    {
        return dirname(__DIR__);
    }

    /** Proje kökünden göreli bir dosyanın içeriği. */
    protected static function source(string $relativePath): string
    {
        return (string)file_get_contents(self::root() . '/' . $relativePath);
    }

    /**
     * Bir klasördeki dosyalar (alt klasörler dahil).
     *
     * @return iterable<SplFileInfo>
     */
    protected static function filesIn(string $relativeDir): iterable
    {
        /** @var iterable<SplFileInfo> */
        return new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::root() . '/' . $relativeDir, FilesystemIterator::SKIP_DOTS));
    }

    /**
     * Web ve API rotaları "YÖNTEM /yol" biçiminde. Rotalar süreç başına bir kez yüklenir.
     *
     * @return list<string>
     */
    protected static function routeKeys(): array
    {
        return array_map(fn (array $r): string => $r['method'] . ' ' . $r['path'], self::routes());
    }

    /** @return list<array{method: string, path: string, handler: mixed}> */
    protected static function routes(): array
    {
        require_once self::root() . '/routes/web.php';
        return array_values(Router::getRoutes());
    }

    /** İşlem verilen kodla (ve verildiyse mesajla) DomainException fırlatır mı? */
    protected static function expectDomainError(callable $fn, int $code, ?string $message = null): bool
    {
        try {
            $fn();
        } catch (DomainException $e) {
            return $e->getCode() === $code && ($message === null || $e->getMessage() === $message);
        }
        return false;
    }

    /**
     * Bir panel görünümünü üst bilgi, menü ve alt bilgi olmadan çizer. Ortak bileşenler (flash, durum rozeti...) çizilir.
     *
     * @param array<string, mixed> $vars
     * @return array{0: string, 1: list<string>} HTML ve PHP uyarıları
     */
    protected static function renderPanelView(string $view, array $vars): array
    {
        $warnings = [];
        set_error_handler(function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = $msg;
            return true;
        });
        $viewFile = self::root() . '/app/Views/' . $view . '.php';
        $code = preg_replace(
            "#<\?php include dirname\(__DIR__\) \. '/partials/(?!flash\.)(?:[a-z]+|page-start|page-end)\.php'; \?>|include dirname\(__DIR__\) \. '/partials/(?!flash\.)(?:[a-z]+|page-start|page-end)\.php';#",
            '',
            (string)file_get_contents($viewFile)
        );
        // Geçici dosyaya kopyalandığı için view'ın kendi partial'ları (__DIR__ . '/partials/...') asıl klasörden okunur.
        $code = str_replace('__DIR__', var_export(dirname((string)realpath($viewFile)), true), (string)$code);
        $tmp = (string)tempnam(sys_get_temp_dir(), 'panelview');
        file_put_contents($tmp, $code);
        try {
            $html = (static function (string $__file, array $__vars): string {
                extract($__vars);
                ob_start();
                include $__file;
                return (string)ob_get_clean();
            })($tmp, $vars);
        } finally {
            unlink($tmp);
            restore_error_handler();
        }
        return [$html, $warnings];
    }

    /** Kart numarası ve güvenlik kodu alanları: öznitelik sırasından bağımsız olarak hiçbir input etiketinde name yok. */
    protected static function cardInputsHaveNoName(): bool
    {
        preg_match_all('/<input\b[^>]*>/i', self::source('app/Views/shop/partials/checkout-form.php'), $checkoutInputs);
        $cardInputs = array_values(array_filter($checkoutInputs[0], fn (string $tag): bool => (bool)preg_match('/\bid="demo-card-(number|cvc)"/', $tag)));
        return count($cardInputs) === 2
            && array_filter($cardInputs, fn (string $tag): bool => (bool)preg_match('/\sname\s*=/i', $tag)) === [];
    }
}

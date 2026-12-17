<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\HomeController;
use App\Models\Store;
use App\Repositories\StoreRepository;
use App\Services\HomeService;
use PHPUnit\Framework\Attributes\TestDox;
use RuntimeException;
use Tests\TestCase;

/**
 * Herkese açık ana sayfa (GET /): kırtasiyesi olan kampüsler listelenir, oturum gerekmez.
 */
final class HomePageTest extends TestCase
{
    #[TestDox('Ana sayfa verisi yalnızca kırtasiyesi olan üniversiteleri getirir; kırtasiyenin iç bilgileri (vergi no, telefon) taşınmaz')]
    public function testOverviewListsOnlyCampusesWithStores(): void
    {
        $overview = (new HomeService())->overview();

        $names = array_column($overview['campuses'], 'name');
        $this->assertSame(['İstanbul Teknik Üniversitesi (İTÜ)', 'Orta Doğu Teknik Üniversitesi (ODTÜ)'], $names);
        $this->assertSame(3, $overview['store_count']);

        $itu = $overview['campuses'][0];
        $this->assertSame(['İTÜ Ayazağa Merkez Kırtasiye', 'İTÜ Maçka Kampüs Kırtasiyesi'], array_column($itu['stores'], 'name'));
        $this->assertSame(['id', 'name', 'address', 'opens_at', 'closes_at'], array_keys($itu['stores'][0]));
    }

    #[TestDox('GET / herkese açıktır ve HomeController::index\'e gider (girişe yönlendirmez)')]
    public function testRootRouteIsPublicHomePage(): void
    {
        $root = array_values(array_filter(self::routes(), static fn (array $r): bool => $r['method'] === 'GET' && $r['path'] === '/'));

        $this->assertCount(1, $root);
        $this->assertSame([HomeController::class, 'index'], $root[0]['handler']);
        $this->assertStringNotContainsString('requireAuth', self::source('app/Controllers/HomeController.php'));
        $this->assertStringNotContainsString('requireLogin', self::source('app/Controllers/HomeController.php'));
    }

    #[TestDox('Ziyaretçi giriş ve kayıt bağlantılarını, oturum açmış kullanıcı "Panele git"i görür; adlar kaçırılır')]
    public function testViewShowsActionsForGuestAndMember(): void
    {
        $campuses = [['id' => 1, 'name' => 'Kampüs <b>', 'stores' => [
            ['id' => 1, 'name' => 'Kırtasiye <script>', 'address' => null, 'opens_at' => '09:00', 'closes_at' => '18:00'],
        ]]];
        $vars = ['campuses' => $campuses, 'storeCount' => 1, 'loadError' => null];

        $vars += ['homePath' => '/dashboard', 'homeLabel' => 'Panele git'];
        [$guest, $guestWarnings] = self::renderPanelView('home/index', $vars + ['isLoggedIn' => false]);
        [$member, $memberWarnings] = self::renderPanelView('home/index', ['isLoggedIn' => true] + $vars);
        [$student, $studentWarnings] = self::renderPanelView('home/index', ['isLoggedIn' => true, 'homePath' => '/shop', 'homeLabel' => 'Mağazaya git'] + $vars);

        $this->assertSame([], array_merge($guestWarnings, $memberWarnings, $studentWarnings));
        $this->assertSame(1, substr_count($guest, '<h1'));
        $this->assertStringContainsString('Kayıt ol', $guest);
        $this->assertStringContainsString('Giriş yap', $guest);
        $this->assertStringNotContainsString('Panele git', $guest);
        $this->assertStringContainsString('Panele git', $member);
        $this->assertStringContainsString('href="' . base_url('dashboard') . '"', $member);
        $this->assertStringNotContainsString('Öğrenci olarak kayıt ol', $member);
        // Öğrencinin panosu yok: ana sayfadaki düğme mağazaya götürür
        $this->assertStringContainsString('Mağazaya git', $student);
        $this->assertStringContainsString('href="' . base_url('shop') . '"', $student);
        $this->assertStringNotContainsString('Panele git', $student);
        $this->assertStringContainsString("'homePath'        => Auth::homePath()", self::source('app/Controllers/HomeController.php'));
        $this->assertStringContainsString('Kampüs &lt;b&gt;', $guest);
        $this->assertStringContainsString('Kırtasiye &lt;script&gt;', $guest);
        $this->assertStringNotContainsString('<script>', $guest);
        $this->assertStringContainsString('09:00–18:00', $guest);
        $this->assertStringContainsString('store-application', $guest);
    }

    #[TestDox('Kırtasiye yoksa boş durum, liste yüklenemezse kısa uyarı gösterilir; teknik ayrıntı sayfaya çıkmaz')]
    public function testEmptyAndFailedListStates(): void
    {
        [$empty] = self::renderPanelView('home/index', ['isLoggedIn' => false, 'campuses' => [], 'storeCount' => 0, 'loadError' => null]);
        $this->assertStringContainsString('Henüz kırtasiye eklenmedi', $empty);
        $this->assertStringNotContainsString('üniversitede', $empty);

        $failingStores = new Store(new class () implements StoreRepository {
            public function findAll(?int $universityId = null): array
            {
                throw new RuntimeException('Supabase bağlantı hatası: gizli ayrıntı');
            }

            public function find(int $id): ?array
            {
                return null;
            }

            public function create(array $store): array
            {
                return [];
            }

            public function update(int $id, array $store): ?array
            {
                return null;
            }

            public function delete(int $id): void
            {
            }
        });

        $logFile = (string)tempnam(sys_get_temp_dir(), 'homelog');
        $previousLog = ini_set('error_log', $logFile);
        try {
            ob_start();
            (new HomeController(new HomeService(stores: $failingStores)))->index();
            $html = (string)ob_get_clean();
        } finally {
            ini_set('error_log', (string)$previousLog);
        }

        $this->assertStringContainsString('gizli ayrıntı', (string)file_get_contents($logFile), 'ayrıntı loga yazılır');
        unlink($logFile);

        $this->assertStringContainsString('Kırtasiye listesi şu anda yüklenemedi', $html);
        $this->assertStringNotContainsString('gizli ayrıntı', $html);
    }

    #[TestDox('robots.txt ve sitemap.xml uygulamanın herkese açık rotalarıdır; kökte statik kopyası ve izin listesinde kaydı kalmaz')]
    public function testRobotsAndSitemapAreRoutes(): void
    {
        $handlers = [];
        foreach (self::routes() as $route) {
            if ($route['method'] === 'GET' && in_array($route['path'], ['/robots.txt', '/sitemap.xml'], true)) {
                $handlers[$route['path']] = $route['handler'];
            }
        }

        $this->assertSame([
            '/robots.txt'  => [HomeController::class, 'robots'],
            '/sitemap.xml' => [HomeController::class, 'sitemap'],
        ], $handlers);
        // Eski statik dosyalar localhost adresi taşıyordu; rota onları gölgelemesin diye kaldırıldı.
        $this->assertFileDoesNotExist(self::root() . '/robots.txt');
        $this->assertFileDoesNotExist(self::root() . '/sitemap.xml');
        $this->assertStringNotContainsString('robots\.txt', self::source('.htaccess'));
        $this->assertStringNotContainsString("'/robots.txt'", self::source('router.php'));
    }

    #[TestDox('APP_URL canlı adresken robots.txt API\'yi kapatır ve site haritasını gösterir; site haritası yalnızca giriş gerektirmeyen sayfaları tam adresle listeler')]
    public function testRobotsAndSitemapUseAppUrl(): void
    {
        [$robots, $robotsCode] = self::withAppUrl('https://campusstock.onrender.com', static fn () => (new HomeController())->robots());
        [$sitemap, $sitemapCode] = self::withAppUrl('https://campusstock.onrender.com/', static fn () => (new HomeController())->sitemap());

        $this->assertSame(200, $robotsCode);
        $this->assertSame("User-agent: *\nDisallow: /api/\n\nSitemap: https://campusstock.onrender.com/sitemap.xml\n", $robots);

        $this->assertSame(200, $sitemapCode);
        $xml = simplexml_load_string($sitemap);
        $this->assertNotFalse($xml, 'geçerli XML');
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $this->assertSame([
            'https://campusstock.onrender.com/',
            'https://campusstock.onrender.com/login',
            'https://campusstock.onrender.com/register',
            'https://campusstock.onrender.com/kvkk',
        ], array_map('strval', $xml->xpath('//s:loc') ?: []));
        $this->assertStringNotContainsString('localhost', $robots . $sitemap);
        $this->assertStringNotContainsString('dashboard', $sitemap, 'giriş gerektiren sayfa listelenmez');
    }

    #[TestDox('APP_URL tanımlı değilse adres uydurulmaz: robots.txt Sitemap satırı yazmaz, sitemap.xml 404 döner')]
    public function testRobotsAndSitemapWithoutAppUrl(): void
    {
        [$robots, $robotsCode] = self::withAppUrl('', static fn () => (new HomeController())->robots());
        [$sitemap, $sitemapCode] = self::withAppUrl('', static fn () => (new HomeController())->sitemap());

        $this->assertSame(200, $robotsCode);
        $this->assertSame("User-agent: *\nDisallow: /api/\n", $robots);
        $this->assertSame(404, $sitemapCode);
        $this->assertSame('', $sitemap);
    }

    /**
     * Çağrıyı verilen APP_URL ile çalıştırır; çıktıyı ve durum kodunu döndürür, ayarı ve kodu eski hâline getirir.
     *
     * @return array{0: string, 1: int}
     */
    private static function withAppUrl(string $appUrl, callable $call): array
    {
        $saved = getenv('APP_URL');
        putenv('APP_URL=' . $appUrl);
        http_response_code(200);
        try {
            ob_start();
            $call();
            $output = (string)ob_get_clean();
            $code = (int)http_response_code();
        } finally {
            putenv($saved === false ? 'APP_URL' : 'APP_URL=' . $saved);
            http_response_code(200);
        }

        return [$output, $code];
    }
}

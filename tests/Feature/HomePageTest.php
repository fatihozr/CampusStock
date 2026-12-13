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
}

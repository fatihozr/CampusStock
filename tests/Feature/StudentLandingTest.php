<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\Auth;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Öğrencinin panosu yok: giriş sonrası başlangıç sayfası mağazadır (/shop). Öğrenci sayfaları kenar
 * menü yerine üst çubuğu (partials/student-topbar.php) kullanır; yöneticiler panelde kalır.
 */
final class StudentLandingTest extends TestCase
{
    /** Öğrenci düzeniyle açılan bütün sayfalar. */
    private const STUDENT_VIEWS = ['shop/index', 'shop/product', 'account/orders', 'account/university', 'account/email', 'store-applications/apply'];

    /** @return array<string, array<string, mixed>> rol => profil */
    private static function usersByRole(): array
    {
        $users = [];
        foreach ((new User())->getAllUsers() as $profile) {
            $users[$profile['role_slug']] ??= $profile;
        }
        $users['uye'] = (new User())->find(3);
        return $users;
    }

    /**
     * partials/page-start.php'yi verilen adreste çizer.
     *
     * @param array<string, mixed> $currentUser
     * @return array{0: string, 1: list<string>} HTML ve PHP uyarıları
     */
    private static function renderPageStart(array $currentUser, string $uri): array
    {
        $_SERVER['REQUEST_URI'] = $uri;
        $warnings = [];
        set_error_handler(function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = $msg;
            return true;
        });
        try {
            $html = (static function (string $__file, array $currentUser): string {
                ob_start();
                include $__file;
                return (string)ob_get_clean();
            })(self::root() . '/app/Views/partials/page-start.php', $currentUser);
        } finally {
            restore_error_handler();
        }
        return [$html, $warnings];
    }

    #[TestDox('Başlangıç sayfası role göre: öğrenci /shop, KAdmin ve Genel Admin /dashboard')]
    public function testHomePathByRole(): void
    {
        $users = self::usersByRole();
        $paths = [];
        foreach (['uye', 'kadmin', 'admin'] as $role) {
            Auth::logout();
            Auth::login($users[$role]);
            $paths[$role] = Auth::homePath();
        }
        Auth::logout();
        $this->assertSame(['uye' => '/shop', 'kadmin' => '/dashboard', 'admin' => '/dashboard'], $paths);
    }

    #[TestDox('Giriş, oturum açıkken giriş sayfası, yetkisiz sayfa ve üniversite seçimi başlangıç sayfasına gider; öğrenci /dashboard açarsa mağazaya yönlenir')]
    public function testRedirectsUseHomePath(): void
    {
        $this->assertStringContainsString('redirect(Auth::homePath());', self::source('app/Controllers/AuthController.php'));
        $this->assertStringNotContainsString("redirect('/dashboard')", self::source('app/Controllers/AuthController.php'));
        $auth = self::source('app/Helpers/Auth.php');
        $this->assertSame(2, substr_count($auth, 'redirect(self::homePath());'));
        $this->assertStringNotContainsString("redirect('/dashboard')", $auth);
        $this->assertMatchesRegularExpression("#Mağaza ve stok listeleri buna göre güncellendi\.';\s*redirect\('/shop'\);#", self::source('app/Controllers/AccountController.php'));

        // Pano: öğrenci view'a ulaşmadan mağazaya yönlenir; öğrenci panosu silindi
        $dashboard = self::source('app/Controllers/DashboardController.php');
        $this->assertMatchesRegularExpression("#if \(Auth::hasRole\('uye'\)\) \{\s*redirect\('/shop'\);\s*\}#", $dashboard);
        $this->assertStringNotContainsString('studentDashboard', $dashboard);
        $this->assertStringNotContainsString('dashboard.student', $dashboard);
        $this->assertFileDoesNotExist(self::root() . '/app/Views/dashboard/student.php');
        $this->assertNotContains('dashboard', (new \App\Models\Role())->findBySlug('uye')['permissions']);
        // KAdmin ve Genel Admin panosu yerinde
        $this->assertContains('GET /dashboard', self::routeKeys());
        $this->assertContains('dashboard', (new \App\Models\Role())->findBySlug('kadmin')['permissions']);
    }

    #[TestDox('Öğrenci sayfaları üst çubuklu düzeni kullanır; öğrenciye panoya giden bağlantı ve kenar menü bölümü kalmadı')]
    public function testStudentPagesUseTopbarLayout(): void
    {
        foreach (self::STUDENT_VIEWS as $view) {
            $src = self::source('app/Views/' . $view . '.php');
            $this->assertStringContainsString("/partials/page-start.php'", $src, $view);
            $this->assertStringContainsString("/partials/page-end.php'", $src, $view);
            $this->assertStringNotContainsString("/partials/sidebar.php'", $src, $view);
            $this->assertStringNotContainsString("/partials/navbar.php'", $src, $view);
            $this->assertStringContainsString("'css/student.css'", $src, $view);
            $this->assertStringNotContainsString("base_url('dashboard')", $src, $view);
        }
        $this->assertFileDoesNotExist(self::root() . '/app/Views/shop/partials/topbar.php');
        $topbar = self::source('app/Views/partials/student-topbar.php');
        $this->assertStringNotContainsString('dashboard', $topbar);
        $sidebar = self::source('app/Views/partials/sidebar.php');
        $this->assertStringNotContainsString('$isStudent', $sidebar);
        $this->assertStringNotContainsString("base_url('store-application')", $sidebar);
        $this->assertStringNotContainsString("base_url('dashboard')", self::source('app/Views/account/university.php'));
    }

    #[TestDox('Üst çubuk: Mağaza, Siparişlerim ve hesap menüsü (Üniversitem, başvuru, e-posta, çıkış); bulunulan sayfa aria-current; ad kaçırılır; kenar menü yok')]
    public function testTopbarRendersForStudent(): void
    {
        $users = self::usersByRole();
        Auth::login($users['uye']);
        $student = ['first_name' => '<b>Ali</b>', 'email' => 'ali@example.com'] + Auth::user();

        [$ordersHtml, $ordersWarnings] = self::renderPageStart($student, '/account/orders');
        [$universityHtml] = self::renderPageStart($student, '/account/university');
        [$shopHtml] = self::renderPageStart($student, '/shop/products/4');
        Auth::logout();

        $this->assertSame([], $ordersWarnings);
        $this->assertStringContainsString('class="student-topbar"', $ordersHtml);
        $this->assertStringContainsString('<main id="main-content" class="student-main">', $ordersHtml);
        $this->assertStringNotContainsString('id="sidebar"', $ordersHtml);
        $this->assertStringNotContainsString('Kontrol Paneli', $ordersHtml);
        $this->assertStringNotContainsString('dashboard', $ordersHtml);
        foreach (['shop', 'account/orders', 'account/university', 'store-application', 'account/email', 'logout'] as $target) {
            $this->assertStringContainsString('"' . base_url($target) . '"', $ordersHtml, $target);
        }
        $this->assertStringContainsString('name="_csrf_token"', $ordersHtml);
        $this->assertStringContainsString('&lt;b&gt;Ali&lt;/b&gt;', $ordersHtml);
        $this->assertStringNotContainsString('<b>Ali</b>', $ordersHtml);
        $this->assertStringContainsString('Hesap menüsü: ', $ordersHtml);
        // Bulunulan sayfa tek yerde işaretlenir
        $this->assertSame(1, substr_count($ordersHtml, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#href="' . preg_quote(base_url('account/orders'), '#') . '" aria-current="page"#', $ordersHtml);
        $this->assertMatchesRegularExpression('#class="dropdown-item active" href="' . preg_quote(base_url('account/university'), '#') . '" aria-current="page"#', $universityHtml);
        $this->assertStringContainsString('dropdown-toggle is-active', $universityHtml);
        $this->assertMatchesRegularExpression('#href="' . preg_quote(base_url('shop'), '#') . '" aria-current="page"#', $shopHtml);
    }

    #[TestDox('Hesap menüsü: üstte baş harfli avatar, ad ve e-posta; başvuru ayrı grupta; çıkış en altta; menü düğmenin 8px altında')]
    public function testAccountMenuLayout(): void
    {
        Auth::login(self::usersByRole()['uye']);
        $student = ['first_name' => 'ilknur', 'last_name' => 'ışık <b>', 'email' => 'ilknur@example.com'] + Auth::user();
        [$html, $warnings] = self::renderPageStart($student, '/shop');
        Auth::logout();

        $this->assertSame([], $warnings);
        // Türkçe baş harfler (i → İ, ı → I); ad kaçışlı
        $this->assertMatchesRegularExpression('#<span class="student-menu-avatar" aria-hidden="true">İI</span>#u', $html);
        $this->assertStringContainsString('<strong class="student-menu-name">ilknur ışık &lt;b&gt;</strong>', $html);
        $this->assertStringContainsString('<small class="student-menu-email">ilknur@example.com</small>', $html);
        // Menü elle yazılmış ui.js ile açılır; Bootstrap özelliği kalmaz.
        $this->assertStringContainsString('data-ui-toggle="dropdown"', $html);
        $this->assertStringNotContainsString('data-bs-', $html);
        // Sıra: başlık, | Üniversitem, E-posta | Kırtasiye başvurusu | Çıkış (gruplar arasında çizgi)
        preg_match_all('#<hr class="dropdown-divider">|>\s*<i class="(?:icon|bi) [^"]+"[^>]*></i>\s*([^<]+?)\s*<#u', (string)strstr($html, 'student-menu-header'), $m);
        $order = array_map(fn (string $all, string $label): string => $label !== '' ? $label : '|', $m[0], $m[1]);
        $this->assertSame(['|', 'Üniversitem', 'E-posta ayarları', '|', 'Kırtasiye başvurusu', '|', 'Çıkış yap'], $order);
        $this->assertStringContainsString('dropdown-item student-menu-logout', $html);
        // Menü açıkken düğme Mağaza düğmesindeki açık yeşil stili alır
        $this->assertMatchesRegularExpression('#\.student-nav \.dropdown-toggle\.show,#', self::source('public/assets/css/student.css'));
    }

    #[TestDox('Sepet adedi tek istekte yazılır (birincil anahtar üzerinde upsert); sepet kimliği aynı istekte bir kez okunur')]
    public function testCartRepositoryWritesQuantityInOneRequest(): void
    {
        $repo = self::source('app/Repositories/SupabaseCartRepository.php');
        $this->assertStringContainsString("->upsert('sepet_urun', [", $repo);
        $this->assertStringContainsString("'kullanici_id,sepet_id,urun_id,kirtasiye_id', false);", $repo);
        $this->assertStringNotContainsString("->update('sepet_urun'", $repo);
        $this->assertStringContainsString('return $this->cartIds[$userId] = $cartId;', $repo);
    }

    #[TestDox('Aynı sayfayı (ör. /account/email) açan yönetici panel düzeninde kalır: kenar menü var, öğrenci üst çubuğu yok')]
    public function testManagerKeepsPanelLayout(): void
    {
        $users = self::usersByRole();
        Auth::login($users['admin']);
        [$html, $warnings] = self::renderPageStart(Auth::user() ?? [], '/account/email');
        Auth::logout();

        $this->assertSame([], $warnings);
        $this->assertStringContainsString('id="sidebar"', $html);
        $this->assertStringContainsString('<main class="main-content" id="main-content">', $html);
        $this->assertStringNotContainsString('student-topbar', $html);
    }

    #[TestDox('Telefonda yönetim menüsü açılır: burger düğmesi #sidebar\'ı çekmece olarak açar (.show), kapat düğmesi, karartma ve Esc kapatır; daraltma yalnızca geniş ekranda')]
    public function testPanelMenuOpensOnPhone(): void
    {
        $users = self::usersByRole();
        Auth::login($users['admin']);
        [$html, $warnings] = self::renderPageStart(Auth::user() ?? [], '/dashboard');
        Auth::logout();

        // Düğme hangi menüyü açtığını ve durumunu ekran okuyucuya bildirir; kapat düğmesi ve karartma sayfada.
        $this->assertSame([], $warnings);
        $this->assertMatchesRegularExpression('/<button[^>]*id="sidebarToggle"[^>]*aria-controls="sidebar"[^>]*aria-expanded="false"/', $html);
        $this->assertStringContainsString('id="sidebarClose" aria-label="Menüyü kapat"', $html);
        $this->assertStringContainsString('<div class="sidebar-backdrop" id="sidebarBackdrop" hidden></div>', $html);

        // Eski hata: düğme yalnızca masaüstü daraltma sınıfını değiştiriyordu, telefonda menü ekran dışında kalıyordu.
        $js = self::source('public/assets/js/app.js');
        $this->assertStringContainsString("window.matchMedia('(max-width: 991.98px)')", $js);
        $this->assertStringContainsString("sidebar.classList.toggle('show', open)", $js);
        $this->assertStringContainsString("event.key === 'Escape'", $js);
        $this->assertStringContainsString("backdrop?.addEventListener('click', close)", $js);

        $css = self::source('public/assets/css/style.css');
        $this->assertMatchesRegularExpression('/@media \(max-width: 991\.98px\) \{\s*#sidebar \{[^}]*transform: translateX\(-100%\);[^}]*visibility: hidden;/', $css);
        $this->assertMatchesRegularExpression('/#sidebar\.show \{[^}]*transform: none;[^}]*visibility: visible;/', $css);
        // Masaüstünde daraltılmış menü telefonda yazısız açılmasın: daraltma kuralları geniş ekrana özel.
        $this->assertMatchesRegularExpression('/@media \(min-width: 992px\) \{\s*\.sidebar-collapsed #sidebar \{\s*width: 70px;/', $css);
        $this->assertSame(1, substr_count($css, '.sidebar-collapsed #sidebar {'), 'daraltma kuralı medya sorgusu dışında tekrar etmez');
    }
}

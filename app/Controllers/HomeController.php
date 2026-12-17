<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\App;
use App\Helpers\Auth;
use App\Services\HomeService;
use RuntimeException;

/**
 * GET /: herkese açık ana sayfa. Siteyi tanıtır, kırtasiyesi olan kampüsleri listeler ve
 * ziyaretçiyi girişe, kayda ya da kırtasiye başvurusuna yönlendirir. Oturum açmış kullanıcıya
 * giriş/kayıt yerine başlangıç sayfası bağlantısı (öğrenciye "Mağazaya git", yöneticiye "Panele git") gösterilir.
 */
final class HomeController
{
    /** Site haritasındaki sayfalar: giriş gerektirmeyenler (ana sayfa, giriş, kayıt, aydınlatma metni). */
    private const PUBLIC_PATHS = ['', 'login', 'register', 'kvkk'];

    public function __construct(private readonly HomeService $home = new HomeService())
    {
    }

    public function index(): void
    {
        // Liste yüklenemezse sayfa yine açılır; ziyaretçiye teknik ayrıntı değil kısa bir not gösterilir.
        try {
            $overview = $this->home->overview();
            $loadError = null;
        } catch (RuntimeException $e) {
            error_log('Ana sayfa kırtasiye listesi yüklenemedi: ' . $e->getMessage());
            $overview = ['campuses' => [], 'store_count' => 0];
            $loadError = 'Kırtasiye listesi şu anda yüklenemedi. Biraz sonra yeniden deneyin.';
        }

        view('home.index', [
            'pageTitle'       => 'CampusStock | Kampüs kırtasiyenden çevrim içi sipariş',
            'pageDescription' => 'CampusStock ile üniversitendeki kırtasiyelerin ürünlerini gör, sepetine ekle ve '
                               . 'siparişini çevrim içi ver. Kırtasiye işletenler stoklarını aynı yerden yönetir.',
            'isLoggedIn'      => Auth::check(),
            // Öğrenci mağazaya, yöneticiler panoya gider (Auth::homePath).
            'homePath'        => Auth::homePath(),
            'homeLabel'       => Auth::hasRole('uye') ? 'Mağazaya git' : 'Panele git',
            'campuses'        => $overview['campuses'],
            'storeCount'      => $overview['store_count'],
            'loadError'       => $loadError,
        ]);
    }

    /** GET /kvkk: kişisel verilerin işlenmesine ilişkin aydınlatma metni; kayıt formu buraya bağlanır. */
    public function privacy(): void
    {
        view('home.kvkk', [
            'pageTitle'       => 'Aydınlatma metni | CampusStock',
            'pageDescription' => 'CampusStock\'un hangi kişisel verileri hangi amaçla işlediğini ve KVKK kapsamındaki haklarınızı açıklar.',
            'isLoggedIn'      => Auth::check(),
            'homePath'        => Auth::homePath(),
            'homeLabel'       => Auth::hasRole('uye') ? 'Mağazaya git' : 'Panele git',
        ]);
    }

    /**
     * GET /robots.txt: arama motorlarına API uçlarını taramamasını söyler ve site haritasını gösterir.
     * Bu bir güvenlik önlemi değildir; gizli dosyaları .htaccess ve router.php korur.
     */
    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        view('home.robots', [
            'sitemapUrl' => self::hasSiteUrl() ? base_url('sitemap.xml') : null,
        ]);
    }

    /**
     * GET /sitemap.xml: yalnızca giriş gerektirmeyen sayfalar. Site haritası tam adres ister;
     * APP_URL tanımlı değilse adres uydurulmaz, 404 döner.
     */
    public function sitemap(): void
    {
        if (!self::hasSiteUrl()) {
            http_response_code(404);
            return;
        }

        header('Content-Type: application/xml; charset=utf-8');
        view('home.sitemap', [
            'urls' => array_map(static fn (string $path): string => base_url($path), self::PUBLIC_PATHS),
        ]);
    }

    /** Site haritası ve robots.txt tam adres ister; APP_URL http(s) ile başlamıyorsa kullanılmaz. */
    private static function hasSiteUrl(): bool
    {
        return preg_match('#^https?://#i', (string)App::get('APP_URL', '')) === 1;
    }
}

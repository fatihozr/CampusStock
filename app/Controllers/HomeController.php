<?php

declare(strict_types=1);

namespace App\Controllers;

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
}

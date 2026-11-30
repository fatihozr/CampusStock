<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\University;
use App\Models\User;
use Throwable;

/**
 * Öğrenci mağazası sayfaları. Yalnızca "uye" rolündeki oturum açmış kullanıcı görebilir.
 *
 * Sayfalar sunucuda iskelet olarak üretilir; ürün, sepet ve sipariş içeriğini
 * public/assets/js/magaza/ altındaki modüller veri katmanından (veri.js) alıp çizer.
 * Kimlik parametreleri yalnızca pozitif tam sayıysa kabul edilir; değilse 404.
 */
final class MagazaController
{
    /** GET /kirtasiyeler — kırtasiye seçimi (FR-11, UI 7.2) */
    public function kirtasiyeler(): void
    {
        $this->sayfa('kirtasiyeler', [
            'baslik' => 'Kırtasiyeler',
            'betik'  => 'kirtasiyeler.js',
            'aktif'  => '/kirtasiyeler',
        ]);
    }

    /** GET /kirtasiye/{id}/urunler — ürün listesi, arama ve kategori filtresi (FR-13 – FR-16) */
    public function urunler(string $id = ''): void
    {
        $kirtasiyeId = $this->kimlik($id);
        $this->sayfa('urunler', [
            'baslik'          => 'Ürünler',
            'betik'           => 'urunler.js',
            'aktif'           => '/kirtasiyeler',
            'kirtasiyeId'     => $kirtasiyeId,
            'kirtasiyeSeridi' => true,
            'konum'           => [
                ['Kırtasiyeler', base_url('kirtasiyeler')],
                ['Kırtasiye', null, 'kirtasiye'],
            ],
        ]);
    }

    /** GET /urun/{id}?kirtasiye=101 — ürün detayı, stok, puan ve yorumlar (FR-17, FR-18) */
    public function urun(string $id = ''): void
    {
        $urunId = $this->kimlik($id);
        $kirtasiyeId = $this->kimlik((string)($_GET['kirtasiye'] ?? ''));
        $this->sayfa('urun', [
            'baslik'          => 'Ürün',
            'betik'           => 'urun.js',
            'aktif'           => '/kirtasiyeler',
            'kirtasiyeId'     => $kirtasiyeId,
            'urunId'          => $urunId,
            'kirtasiyeSeridi' => true,
            'konum'           => [
                ['Kırtasiyeler', base_url('kirtasiyeler')],
                ['Kırtasiye', base_url('kirtasiye/' . $kirtasiyeId . '/urunler'), 'kirtasiye'],
                ['Kategori', base_url('kirtasiye/' . $kirtasiyeId . '/urunler'), 'kategori'],
                ['Ürün', null, 'urun'],
            ],
        ]);
    }

    /** GET /sepet (FR-31 – FR-35) */
    public function sepet(): void
    {
        $this->sayfa('sepet', ['baslik' => 'Sepetim', 'betik' => 'sepet.js', 'aktif' => '/sepet']);
    }

    /** GET /odeme — teslimat adresi, ödeme yöntemi ve sipariş özeti (FR-36 – FR-46) */
    public function odeme(): void
    {
        $this->sayfa('odeme', [
            'baslik' => 'Ödeme',
            'betik'  => 'odeme.js',
            'aktif'  => '/sepet',
            'konum'  => [['Sepetim', base_url('sepet')], ['Ödeme', null]],
        ]);
    }

    /** GET /siparis/{id}/tamamlandi — sipariş onayı (FR-41) */
    public function siparisTamamlandi(string $id = ''): void
    {
        $this->sayfa('siparis-tamamlandi', [
            'baslik'    => 'Siparişiniz alındı',
            'betik'     => 'siparis-tamamlandi.js',
            'aktif'     => '/siparisler',
            'siparisId' => $this->kimlik($id),
        ]);
    }

    /** GET /siparisler (FR-47) */
    public function siparisler(): void
    {
        $this->sayfa('siparisler', ['baslik' => 'Siparişlerim', 'betik' => 'siparisler.js', 'aktif' => '/siparisler']);
    }

    /** GET /siparis/{id} — durum adımları, kargo, iade ve değerlendirme (FR-48 – FR-58) */
    public function siparis(string $id = ''): void
    {
        $siparisId = $this->kimlik($id);
        $this->sayfa('siparis', [
            'baslik'    => 'Sipariş #' . $siparisId,
            'betik'     => 'siparis.js',
            'aktif'     => '/siparisler',
            'siparisId' => $siparisId,
            'konum'     => [['Siparişlerim', base_url('siparisler')], ['Sipariş #' . $siparisId, null]],
        ]);
    }

    /** GET /iadeler — iade taleplerim (FR-52) */
    public function iadeler(): void
    {
        $this->sayfa('iadeler', [
            'baslik' => 'İade Taleplerim',
            'betik'  => 'iadeler.js',
            'aktif'  => '/siparisler',
            'konum'  => [['Siparişlerim', base_url('siparisler')], ['İade Taleplerim', null]],
        ]);
    }

    /** GET /profil — kişisel bilgiler ve teslimat adresi (FR-05, FR-06, UI 7.9) */
    public function profil(): void
    {
        $this->sayfa('profil', ['baslik' => 'Profilim', 'betik' => 'profil.js', 'aktif' => '/profil']);
    }

    /* ---------------------------------------------------------------------- */

    /** URL'deki kimlik yalnızca pozitif tam sayı olabilir; değilse mağaza düzeninde 404 */
    private function kimlik(string $deger): int
    {
        if (preg_match('/^[1-9]\d{0,9}$/', $deger) === 1) {
            return (int)$deger;
        }
        $this->bulunamadi();
    }

    private function bulunamadi(): never
    {
        http_response_code(404);
        $this->sayfa('bulunamadi', ['baslik' => 'Sayfa bulunamadı', 'aktif' => '']);
        exit;
    }

    /**
     * Profil oturum başına bir kez okunur (kullanıcı tabloları her istekte taranmasın).
     * Sayfalara yalnızca gösterim ve teslimat için gereken alanlar verilir.
     *
     * @return array<string, string>
     */
    private function profilBilgisi(array $kullanici): array
    {
        $onbellek = $_SESSION['magaza_profil'] ?? null;
        if (is_array($onbellek) && ($onbellek['_id'] ?? null) === ($kullanici['id'] ?? null)) {
            return $onbellek;
        }

        $kayit = [];
        $universite = '';
        try {
            $kayit = (new User())->find($kullanici['id'] ?? '') ?? [];
            $uniId = (int)($kullanici['universite_id'] ?? 0);
            $universite = $uniId > 0 ? (string)((new University())->find($uniId)['name'] ?? '') : '';
        } catch (Throwable $e) {
            error_log('Mağaza profili alınamadı: ' . $e->getMessage());
        }

        $profil = [
            '_id'        => (string)($kullanici['id'] ?? ''),
            'ad'         => (string)($kayit['first_name'] ?? $kullanici['first_name'] ?? ''),
            'soyad'      => (string)($kayit['last_name'] ?? $kullanici['last_name'] ?? ''),
            'email'      => (string)($kayit['email'] ?? $kullanici['email'] ?? ''),
            'telefon'    => (string)($kayit['phone'] ?? ''),
            'il'         => (string)($kayit['il'] ?? ''),
            'ilce'       => (string)($kayit['ilce'] ?? ''),
            'mahalle'    => (string)($kayit['mahalle'] ?? ''),
            'sokak'      => (string)($kayit['sokak'] ?? ''),
            'postaKodu'  => (string)($kayit['zipcode'] ?? ''),
            'universite' => $universite,
        ];
        $_SESSION['magaza_profil'] = $profil;
        return $profil;
    }

    /** Sayfayı mağaza yerleşimi içinde, önbelleğe alınmadan gösterir. */
    private function sayfa(string $sablon, array $veri): void
    {
        Auth::requireRole('uye');
        $kullanici = Auth::user() ?? [];
        $profil = $this->profilBilgisi($kullanici);

        if (!headers_sent()) {
            header('Cache-Control: no-store'); // kişisel sayfa; çıkıştan sonra geri tuşuyla görünmesin
        }

        view('layouts.magaza', $veri + [
            'sablon'    => $sablon,
            'kullanici' => $kullanici,
            'profil'    => $profil,
            'betik'     => null,
        ]);
    }
}

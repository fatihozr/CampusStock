<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

/**
 * PHP şablonlarını ana yerleşimin (layouts/main.php) içine yerleştirip gönderir.
 *
 * Kullanım: View::goster('shop/sepet', ['baslik' => 'Sepetim', 'betikler' => ['cart.js']]);
 * Şablonda değişkenler doğrudan kullanılır; ekrana yazılan her değer e() ile kaçışlanır.
 */
final class View
{
    /** CSS/JS dosyaları değişince artırılır; tarayıcı önbelleğindeki eski dosya geçersiz olur. */
    public const SURUM = '1';

    private const VARSAYILANLAR = [
        'baslik'   => '',
        'aciklama' => null,   // yalnızca herkese açık sayfalarda (giriş, kayıt) meta description
        'korunan'  => true,   // true ise noindex: arama motorları dizine eklemez
        'betikler' => [],     // public/js altındaki sayfaya özel modüller
    ];

    public static function goster(string $sablon, array $veri = [], int $kod = 200): never
    {
        $veri += self::VARSAYILANLAR;
        $veri['icerik'] = self::parca($sablon, $veri);
        $sayfa = self::parca('layouts/main', $veri);

        http_response_code($kod);
        header('Content-Type: text/html; charset=utf-8');
        // Sayfalar kişisel veri ve oturum belirteci içerir; çıkıştan sonra geri tuşuyla görünmesin
        header('Cache-Control: no-store');
        echo $sayfa;
        exit;
    }

    /** Şablonu ayrı bir kapsamda çalıştırıp çıktısını metin olarak döner. */
    public static function parca(string $sablon, array $veri = []): string
    {
        $dosya = KOK . '/app/Views/' . $sablon . '.php';
        if (!is_file($dosya)) {
            throw new RuntimeException('Şablon bulunamadı: ' . $sablon);
        }

        $calistir = static function (string $__dosya, array $__veri): void {
            extract($__veri, EXTR_SKIP);
            require $__dosya;
        };

        ob_start();
        try {
            $calistir($dosya, $veri);
        } catch (Throwable $hata) {
            ob_end_clean();
            throw $hata;
        }

        return (string) ob_get_clean();
    }
}

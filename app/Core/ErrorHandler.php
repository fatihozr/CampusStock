<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Yakalanmamış her hatayı tek yerde karşılar. App::init() tarafından kaydedilir.
 *
 * Ayrıntı (sınıf, mesaj, dosya, satır, yığın izi) her zaman sunucu günlüğüne yazılır.
 * Kullanıcı yalnızca genel mesajı görür; böylece veritabanı adı, dosya yolu veya
 * anahtar gibi bilgiler dışarı sızmaz (OWASP A05: güvenlik yanlış yapılandırması).
 * Ayrıntı ekranda yalnızca APP_DEBUG=true iken ve HTML kaçışlı olarak gösterilir;
 * canlıda APP_DEBUG mutlaka false olmalıdır.
 *
 * Uyarı ve bildirimler istisnaya çevrilmez, yalnızca günlüğe yazılır
 * (display_errors kapalı, log_errors açık); mevcut ekranların davranışı değişmez.
 */
final class ErrorHandler
{
    public const GENEL_MESAJ = 'Beklenmeyen bir hata oluştu. Lütfen daha sonra tekrar deneyin.';

    private static bool $ayrintiGoster = false;

    public static function kaydet(bool $ayrintiGoster = false): void
    {
        self::$ayrintiGoster = $ayrintiGoster;

        // PHP'nin kendi hata çıktısı hiçbir ortamda tarayıcıya yazılmaz
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');

        set_exception_handler(static function (Throwable $hata): void {
            self::gunlugeYaz($hata::class, $hata->getMessage(), $hata->getFile(), $hata->getLine());
            self::yanitla($hata);
        });

        // Bellek aşımı, sözdizimi hatası gibi ölümcül hatalar exception handler'a düşmez
        register_shutdown_function(static function (): void {
            $son = error_get_last();
            if ($son !== null && in_array($son['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                self::gunlugeYaz('ÖLÜMCÜL', $son['message'], $son['file'], $son['line']);
                self::yanitla(null);
            }
        });
    }

    private static function gunlugeYaz(string $tur, string $mesaj, string $dosya, int $satir): void
    {
        // İstek gövdesi bilerek yazılmaz: parola veya kart bilgisi içerebilir
        error_log(sprintf(
            '[HATA] %s %s | %s: %s (%s:%d)',
            $_SERVER['REQUEST_METHOD'] ?? '-',
            parse_url($_SERVER['REQUEST_URI'] ?? '-', PHP_URL_PATH),
            $tur,
            $mesaj,
            $dosya,
            $satir
        ));
    }

    private static function yanitla(?Throwable $hata): void
    {
        if (headers_sent()) {
            return; // Yanıtın bir kısmı zaten gitti; üzerine başlık yazılamaz
        }
        while (ob_get_level() > 0) {
            ob_end_clean(); // Yarım kalmış sayfa çıktısını at
        }

        http_response_code(500);
        header('Cache-Control: no-store');

        $ayrinti = self::$ayrintiGoster && $hata !== null
            ? sprintf("%s: %s\n%s:%d\n\n%s", $hata::class, $hata->getMessage(), $hata->getFile(), $hata->getLine(), $hata->getTraceAsString())
            : null;

        if (self::apiIstegi()) {
            // BaseApiController::error() ile aynı biçim
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success'   => false,
                'message'   => self::GENEL_MESAJ,
                'errors'    => $ayrinti !== null ? ['ayrinti' => $ayrinti] : null,
                'timestamp' => date('c'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        header('Content-Type: text/html; charset=utf-8');
        try {
            $mesaj = self::GENEL_MESAJ;
            require dirname(__DIR__) . '/Views/errors/500.php';
        } catch (Throwable $sablonHatasi) {
            // Hata şablonun kendisindeyse sade sayfaya düşülür
            error_log('[HATA] 500 sayfası gösterilemedi: ' . $sablonHatasi->getMessage());
            echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Hata</title></head><body><h1>'
                . self::GENEL_MESAJ . '</h1></body></html>';
        }
        exit;
    }

    /** Router ile aynı kural: alt klasörde çalışırken betik klasörü yoldan çıkarılır. */
    private static function apiIstegi(): bool
    {
        $yol = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
        $klasor = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($klasor !== '/' && $klasor !== '.' && str_starts_with($yol, $klasor)) {
            $yol = substr($yol, strlen($klasor));
        }

        return str_starts_with('/' . ltrim($yol, '/'), '/api/');
    }
}

<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Her yanıta eklenen güvenlik başlıkları (OWASP Secure Headers).
 *
 * Content-Security-Policy, tarayıcının yalnızca bu sitenin ve sabit sürümlü CDN'in
 * (jsDelivr, SRI ile) betiklerini çalıştırmasını sağlar. Böylece bir XSS açığından
 * sayfaya giren <script> çalışmaz. Görünümlerde satır içi betik yoktur; tek istisna
 * partials/scripts.php'deki importmap'tir ve her isteğe özel nonce taşır.
 *
 * Sayfa adresleri APP_URL'den üretilir (base_url, asset). Site başka bir adresten açıldığında da
 * (ör. APP_URL=localhost iken 127.0.0.1) dosyalar yüklensin diye APP_URL kökeni 'self' ile aynı sayılır.
 * Ürün görselleri Supabase Storage'da ya da başka sitelerde (https) olabilir; img-src https: kabul eder,
 * görsel betik çalıştıramaz.
 *
 * style-src 'unsafe-inline' içerir: görünümlerde style="" öznitelikleri var ve
 * Bootstrap bileşenleri stil yazar. Stil enjeksiyonu betik çalıştıramaz.
 */
final class SecurityHeaders
{
    private const CDN = 'https://cdn.jsdelivr.net';
    private const FONT_CSS = 'https://fonts.googleapis.com';
    private const FONT_FILES = 'https://fonts.gstatic.com';

    private static ?string $nonce = null;

    /** Bu isteğin CSP nonce'u; importmap etiketine yazılır. */
    public static function nonce(): string
    {
        if (self::$nonce === null) {
            self::$nonce = base64_encode(random_bytes(16));
        }
        return self::$nonce;
    }

    /**
     * Gönderilecek başlıklar. $appOrigin APP_URL'nin, $storageOrigin SUPABASE_URL'nin kökenidir; boş olabilir.
     * Supabase kökeni img-src'ye ayrıca yazılır: yerel Supabase http üzerinden çalışabilir.
     *
     * @return array<string, string>
     */
    public static function headers(bool $https, string $appOrigin = '', string $storageOrigin = ''): array
    {
        $self = trim("'self' " . $appOrigin);

        $policy = implode('; ', [
            "default-src " . $self,
            "script-src $self 'nonce-" . self::nonce() . "' " . self::CDN,
            "style-src $self 'unsafe-inline' " . self::CDN . ' ' . self::FONT_CSS,
            "font-src $self " . self::CDN . ' ' . self::FONT_FILES,
            trim("img-src $self data: https: " . $storageOrigin),
            "connect-src " . $self,
            "object-src 'none'",
            "base-uri 'self'",
            "form-action " . $self,
            "frame-ancestors 'self'",
        ]);

        $headers = [
            'Content-Security-Policy' => $policy,
            'X-Content-Type-Options'  => 'nosniff',
            'X-Frame-Options'         => 'SAMEORIGIN',
            'Referrer-Policy'         => 'strict-origin-when-cross-origin',
            'Permissions-Policy'      => 'camera=(), microphone=(), geolocation=()',
        ];

        // HSTS yalnızca HTTPS üzerinden anlamlıdır; yerel http://127.0.0.1 için gönderilmez.
        if ($https) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        return $headers;
    }

    /** Bir adresin yalnızca köken kısmı (şema + alan adı + port); yol ve sorgu atılır. */
    public static function originOf(string $url): string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
        return isset($parts['port']) ? $origin . ':' . $parts['port'] : $origin;
    }

    public static function send(bool $https, string $appOrigin = '', string $storageOrigin = ''): void
    {
        if (headers_sent()) {
            return;
        }
        foreach (self::headers($https, $appOrigin, $storageOrigin) as $name => $value) {
            header($name . ': ' . $value);
        }
    }
}

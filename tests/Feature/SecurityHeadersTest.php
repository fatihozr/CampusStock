<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\SecurityHeaders;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Güvenlik başlıkları (OWASP Secure Headers): CSP, HSTS ve diğerleri.
 */
final class SecurityHeadersTest extends TestCase
{
    #[TestDox('CSP betikleri yalnızca bu siteden, nonce ile ve sabit sürümlü CDN\'den kabul eder; eval ve satır içi betik izni yok')]
    public function testContentSecurityPolicyRestrictsScripts(): void
    {
        $csp = SecurityHeaders::headers(false)['Content-Security-Policy'];

        $this->assertMatchesRegularExpression(
            "#script-src 'self' 'nonce-[A-Za-z0-9+/=]{24}' https://cdn\.jsdelivr\.net(;|$)#",
            $csp
        );
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringContainsString("connect-src 'self'", $csp);
    }

    #[TestDox('Ürün görselleri için yalnızca Supabase kökeni izinlidir; adres yolu ve anahtar başlığa yazılmaz')]
    public function testImageSourceIsTheSupabaseOriginOnly(): void
    {
        $origin = SecurityHeaders::originOf('https://Abc.supabase.co/rest/v1/?apikey=gizli');
        $this->assertSame('https://abc.supabase.co', $origin);
        $this->assertSame('', SecurityHeaders::originOf('bozuk adres'));

        $csp = SecurityHeaders::headers(false, $origin)['Content-Security-Policy'];
        $this->assertStringContainsString("img-src 'self' data: https://abc.supabase.co", $csp);
        $this->assertStringNotContainsString('gizli', $csp);
    }

    #[TestDox('HSTS yalnızca HTTPS bağlantıda gönderilir; diğer temel başlıklar her zaman vardır')]
    public function testHstsOnlyOverHttps(): void
    {
        $this->assertArrayNotHasKey('Strict-Transport-Security', SecurityHeaders::headers(false));
        $https = SecurityHeaders::headers(true);
        $this->assertSame('max-age=31536000; includeSubDomains', $https['Strict-Transport-Security']);
        $this->assertSame('nosniff', $https['X-Content-Type-Options']);
        $this->assertSame('SAMEORIGIN', $https['X-Frame-Options']);
    }

    #[TestDox('Importmap etiketi CSP başlığındaki nonce\'u taşır; nonce istek boyunca aynıdır')]
    public function testImportmapCarriesTheRequestNonce(): void
    {
        $nonce = SecurityHeaders::nonce();
        $this->assertSame($nonce, SecurityHeaders::nonce());
        $this->assertStringContainsString("'nonce-{$nonce}'", SecurityHeaders::headers(false)['Content-Security-Policy']);

        ob_start();
        include self::root() . '/app/Views/partials/scripts.php';
        $html = (string)ob_get_clean();

        $this->assertStringContainsString('<script type="importmap" nonce="' . e($nonce) . '">', $html);
    }

    #[TestDox('index.php başlıkları SecurityHeaders üzerinden gönderir; eski elle yazılmış header() satırları yok')]
    public function testFrontControllerUsesSecurityHeaders(): void
    {
        $index = self::source('index.php');
        $this->assertStringContainsString('SecurityHeaders::send(', $index);
        $this->assertStringNotContainsString("header('X-Frame-Options", $index);
    }
}

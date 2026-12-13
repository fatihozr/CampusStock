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
        preg_match('/script-src [^;]+/', $csp, $scriptSrc);
        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc[0]);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringContainsString("connect-src 'self'", $csp);
    }

    #[TestDox('APP_URL kökeni sitenin kendisi sayılır (127.0.0.1 ile açılınca localhost dosyaları yüklenir); yol ve sorgu başlığa yazılmaz')]
    public function testAppUrlOriginCountsAsSelf(): void
    {
        $origin = SecurityHeaders::originOf('http://LocalHost:8000/alt/yol?x=gizli');
        $this->assertSame('http://localhost:8000', $origin);
        $this->assertSame('', SecurityHeaders::originOf('bozuk adres'));

        $csp = SecurityHeaders::headers(false, $origin)['Content-Security-Policy'];
        foreach (['default-src', 'style-src', 'font-src', 'connect-src', 'form-action'] as $directive) {
            $this->assertStringContainsString("$directive 'self' http://localhost:8000", $csp, $directive);
        }
        $this->assertMatchesRegularExpression("#script-src 'self' http://localhost:8000 'nonce-#", $csp);
        $this->assertStringNotContainsString('gizli', $csp);
        // APP_URL boşken yalnızca 'self'
        $this->assertStringContainsString("connect-src 'self';", SecurityHeaders::headers(false)['Content-Security-Policy']);
    }

    #[TestDox('Ürün görselleri Supabase Storage\'dan veya başka bir https adresinden gelebilir; http görsel kabul edilmez')]
    public function testImagesAllowHttpsSources(): void
    {
        $csp = SecurityHeaders::headers(false)['Content-Security-Policy'];
        $this->assertStringContainsString("img-src 'self' data: https:;", $csp);
        $this->assertStringNotContainsString('http:', str_replace('https:', '', $csp));

        // Yerel Supabase http üzerinden çalışabilir: SUPABASE_URL kökeni img-src'ye ayrıca eklenir.
        $local = SecurityHeaders::headers(false, '', SecurityHeaders::originOf('http://127.0.0.1:54321/rest/v1/'))['Content-Security-Policy'];
        $this->assertStringContainsString("img-src 'self' data: https: http://127.0.0.1:54321;", $local);
        $this->assertStringContainsString('SUPABASE_URL', self::source('index.php'));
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

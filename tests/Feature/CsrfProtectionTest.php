<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\Csrf;
use App\Helpers\CsrfGuard;
use Closure;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionFunction;
use Tests\TestCase;

/** CSRF belirteci ve merkezi koruma (CsrfGuard + Router); GET durum değiştirmez. */
final class CsrfProtectionTest extends TestCase
{
    private string $goodToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goodToken = Csrf::token();
    }

    private static function acceptBearer(): Closure
    {
        return fn (string $t): bool => $t === 'gecerli-token';
    }

    #[TestDox('CSRF Token Üretme & Doğrulama')]
    public function testTokenIsGeneratedAndVerified(): void
    {
        $this->assertTrue(Csrf::verify($this->goodToken) && !Csrf::verify('gecersiz-token'));
    }

    #[TestDox('CSRF: güvenli yöntemler (GET/HEAD/OPTIONS) belirteçsiz geçer')]
    public function testSafeMethodsPass(): void
    {
        $this->assertTrue(
            CsrfGuard::allows('GET', '/products', [], []) && CsrfGuard::allows('HEAD', '/products', [], []) &&
            CsrfGuard::allows('OPTIONS', '/api/v1/orders', [], [])
        );
    }

    #[TestDox('CSRF: belirteçsiz ve yanlış belirteçli POST reddedilir')]
    public function testPostWithoutValidTokenIsRejected(): void
    {
        $this->assertTrue(
            !CsrfGuard::allows('POST', '/categories/store', [], []) &&
            !CsrfGuard::allows('POST', '/categories/store', [], ['_csrf_token' => 'yanlis']) &&
            !CsrfGuard::allows('POST', '/categories/store', ['HTTP_X_CSRF_TOKEN' => 'yanlis'], []) &&
            !CsrfGuard::allows('POST', '/categories/store', [], ['_csrf_token' => ['dizi']])
        );
    }

    #[TestDox('CSRF: doğru belirteç form alanıyla veya X-CSRF-Token başlığıyla kabul edilir')]
    public function testValidTokenIsAccepted(): void
    {
        $this->assertTrue(
            CsrfGuard::allows('POST', '/categories/store', [], ['_csrf_token' => $this->goodToken]) &&
            CsrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_X_CSRF_TOKEN' => $this->goodToken], [])
        );
    }

    #[TestDox('CSRF: PUT, PATCH ve DELETE de (form _method ile gelse bile) doğrulanır')]
    public function testOtherWriteMethodsAreChecked(): void
    {
        $this->assertTrue(
            !CsrfGuard::allows('PUT', '/api/v1/categories/{id}', [], []) &&
            !CsrfGuard::allows('PATCH', '/api/v1/categories/{id}', [], []) &&
            !CsrfGuard::allows('DELETE', '/api/v1/categories/{id}', [], ['_method' => 'DELETE']) &&
            CsrfGuard::allows('DELETE', '/api/v1/categories/{id}', [], ['_csrf_token' => $this->goodToken])
        );
    }

    #[TestDox('CSRF: yalnızca geçerli Bearer token ile gelen API isteği muaf; geçersiz token veya web rotası muaf değil')]
    public function testOnlyValidBearerOnApiIsExempt(): void
    {
        $acceptBearer = self::acceptBearer();
        $this->assertTrue(
            CsrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer gecerli-token'], [], $acceptBearer) &&
            !CsrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer sahte'], [], $acceptBearer) &&
            CsrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer sahte', 'HTTP_X_CSRF_TOKEN' => $this->goodToken], [], $acceptBearer) &&
            !CsrfGuard::allows('POST', '/categories/store', ['HTTP_AUTHORIZATION' => 'Bearer gecerli-token'], [], $acceptBearer)
        );
    }

    #[TestDox('CSRF: oturumda belirteç yokken hiçbir belirteç kabul edilmez')]
    public function testNoTokenInSessionRejectsAll(): void
    {
        $_SESSION = [];
        $this->assertTrue(!CsrfGuard::allows('POST', '/categories/store', [], ['_csrf_token' => $this->goodToken]));
    }

    #[TestDox('CSRF: durum değiştiren tüm rotalar korunur; muafiyetler yalnızca API girişi ve token yenileme')]
    public function testAllWriteRoutesAreProtected(): void
    {
        $unprotected = [];
        foreach (self::routes() as $route) {
            if (CsrfGuard::requiresCheck($route['method']) && CsrfGuard::allows($route['method'], $route['path'], [], [])) {
                $unprotected[] = $route['method'] . ' ' . $route['path'];
            }
        }
        $this->assertTrue(
            $unprotected === ['POST /api/v1/auth/login', 'POST /api/v1/auth/refresh'] &&
            CsrfGuard::EXEMPT_ROUTES === ['POST /api/v1/auth/login', 'POST /api/v1/auth/refresh']
        );
    }

    #[TestDox("CSRF: Router merkezi kontrolü çağırır, controller'larda tekil kontrol kalmadı, her POST formunda belirteç var")]
    public function testRouterChecksCentrallyAndFormsHaveTokens(): void
    {
        $perControllerChecks = [];
        foreach (self::filesIn('app/Controllers') as $file) {
            if (str_contains((string)file_get_contents($file->getPathname()), 'Csrf::verify')) {
                $perControllerChecks[] = $file->getFilename();
            }
        }
        $formsWithoutToken = [];
        $postFormTotal = 0;
        foreach (self::filesIn('app/Views') as $file) {
            // Her POST formu ayrı ayrı: açılış etiketinden </form>'a kadar Csrf::field() olmalı (tırnak ve satır sonu fark etmez).
            // PHP etiketi kendi kapanış işaretini aşamaz; aşsaydı aynı dosyadaki bir GET formu geri izleme sınırını
            // doldurur ve preg_match_all false döndürüp dosyayı sessizce atlardı.
            $postFormCount = preg_match_all('/<form\b(?:<\?(?:(?!\?>).)*+\?>|[^>])*?method\s*=\s*["\']?post\b.*?<\/form>/is', (string)file_get_contents($file->getPathname()), $postForms);
            if ($postFormCount === false) {
                $formsWithoutToken[] = $file->getFilename() . ' (taranamadı: ' . preg_last_error_msg() . ')';
                continue;
            }
            $postFormTotal += $postFormCount;
            foreach ($postForms[0] as $i => $formHtml) {
                if (!str_contains($formHtml, 'Csrf::field()')) {
                    $formsWithoutToken[] = $file->getFilename() . '#' . ($i + 1);
                }
            }
        }
        $this->assertTrue(
            str_contains(self::source('app/Config/Router.php'), 'CsrfGuard::allows(') && $perControllerChecks === [] && $formsWithoutToken === [] && $postFormTotal >= 18,
            implode(', ', $formsWithoutToken) . ' (POST formu: ' . $postFormTotal . ')'
        );
    }

    #[TestDox("CSRF: Bearer token korumayla controller'da aynı okunur (Apache başlık yedeği, büyük/küçük harf, ek boşluk)")]
    public function testBearerTokenIsParsedTheSameEverywhere(): void
    {
        $this->assertTrue(
            CsrfGuard::bearerToken(['HTTP_AUTHORIZATION' => 'Bearer abc']) === 'abc' &&
            CsrfGuard::bearerToken(['REDIRECT_HTTP_AUTHORIZATION' => 'bearer abc ']) === 'abc' &&
            CsrfGuard::bearerToken([], ['authorization' => 'Bearer xyz']) === 'xyz' &&
            CsrfGuard::bearerToken([], []) === null && CsrfGuard::bearerToken(['HTTP_AUTHORIZATION' => 'Basic abc']) === null &&
            str_contains(self::source('app/Controllers/Api/BaseApiController.php'), 'CsrfGuard::bearerToken($_SERVER)')
        );
    }

    #[TestDox("CSRF: _method yalnızca PUT/PATCH/DELETE'e çevirir (GET ile atlatılamaz); geri dönüş bağlantısı başka siteye gitmez")]
    public function testMethodOverrideAndRefererAreSafe(): void
    {
        $this->assertTrue(
            preg_match("/in_array\(strtoupper\(\\\$override\), \['PUT', 'PATCH', 'DELETE'\], true\)/", self::source('app/Config/Router.php')) === 1 &&
            CsrfGuard::sameOriginReferer(['HTTP_HOST' => 'kampus.test', 'HTTP_REFERER' => 'http://kampus.test/products?x=1']) === '/products?x=1' &&
            CsrfGuard::sameOriginReferer(['HTTP_HOST' => 'kampus.test', 'HTTP_REFERER' => 'http://kampus.test//kotu.example/p']) === base_url('/') &&
            CsrfGuard::sameOriginReferer(['HTTP_HOST' => 'kampus.test', 'HTTP_REFERER' => 'http://kotu.example/p']) === base_url('/')
        );
    }

    #[TestDox('GET durum değiştirmez: çıkış POST /logout (CSRF), GET /logout yalnızca yönlendirir, /setup kaldırıldı, çıkış bağlantısı kalmadı')]
    public function testGetDoesNotChangeState(): void
    {
        $getRoutes = array_values(array_filter(self::routes(), fn (array $r): bool => $r['method'] === 'GET'));
        $getLogout = array_values(array_filter($getRoutes, fn (array $r): bool => $r['path'] === '/logout'))[0] ?? null;
        $getLogoutSrc = '';
        if ($getLogout !== null && $getLogout['handler'] instanceof Closure) {
            $closureRef = new ReflectionFunction($getLogout['handler']);
            $routeLines = (array)file((string)$closureRef->getFileName());
            $getLogoutSrc = implode('', array_slice($routeLines, $closureRef->getStartLine() - 1, $closureRef->getEndLine() - $closureRef->getStartLine() + 1));
        }
        $stateChangingGet = array_filter($getRoutes, fn (array $r): bool => is_array($r['handler']) &&
            preg_match('/^(delete|destroy|remove|store|update|approve|reject|logout|install|setup|cancel)(?![a-z])/', $r['handler'][1]) === 1);
        $logoutLinks = [];
        foreach (self::filesIn('app/Views') as $file) {
            if (preg_match("/href=\"<\?= *(e\()?base_url\('logout'\)/", (string)file_get_contents($file->getPathname()))) {
                $logoutLinks[] = $file->getFilename();
            }
        }
        $allRouteKeys = self::routeKeys();
        $this->assertTrue(
            in_array('POST /logout', $allRouteKeys, true) &&
            str_contains($getLogoutSrc, "redirect('/login')") && !str_contains($getLogoutSrc, 'logout(') &&
            !in_array('GET /setup', $allRouteKeys, true) &&
            $stateChangingGet === [] && $logoutLinks === [] &&
            !CsrfGuard::allows('POST', '/logout', [], [])
        );
    }

    #[TestDox('CSRF: header meta etiketi basar; muaf API girişi oturum açmaz')]
    public function testHeaderHasMetaAndApiLoginDoesNotOpenSession(): void
    {
        preg_match('/public function login\(\).*?\n    \}\n/s', self::source('app/Controllers/Api/AuthApiController.php'), $loginBody);
        $this->assertTrue(
            str_contains(self::source('app/Views/partials/header.php'), '<meta name="csrf-token"') &&
            isset($loginBody[0]) && !str_contains($loginBody[0], 'Auth::login(')
        );
    }
}

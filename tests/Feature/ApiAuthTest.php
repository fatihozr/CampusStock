<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\BaseApiController;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\CsrfGuard;
use App\Models\User;
use App\Services\ApiAuthService;
use App\Services\BearerAuth;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use Tests\Support\FakeAuthServer;
use Tests\TestCase;

/** API girişi Supabase Auth oturum token'ıyla (BearerAuth + ApiAuthService); sahte Auth sunucusuyla. */
final class ApiAuthTest extends TestCase
{
    private const RETURNS_ROUTE = '/api/v1/orders/{id}/returns';

    private FakeAuthServer $fakeAuth;
    private ApiAuthService $apiAuth;

    /** @var array<string, mixed> */
    private array $login;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAuth = new FakeAuthServer([
            'ogrenci@kampus.test' => ['password' => 'Dogru.123', 'user' => ['id' => '3', 'email' => 'ogrenci@kampus.test']],
        ]);
        BearerAuth::useServer($this->fakeAuth);
        $this->apiAuth = ApiAuthService::fromEnvironment();
        $this->login = (array)$this->apiAuth->login('ogrenci@kampus.test', 'Dogru.123');
    }

    protected function tearDown(): void
    {
        BearerAuth::reset();
        parent::tearDown();
    }

    /** @return array<string, string> */
    private static function bearer(string $token): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
    }

    #[TestDox('Bearer girişinde yerel mod yolu yok: kimlik sunucusu her zaman Supabase Auth, 503 dalı kaldırıldı')]
    public function testNoLocalModePath(): void
    {
        $authApiSrc = self::source('app/Controllers/Api/AuthApiController.php');
        $baseApiSrc = self::source('app/Controllers/Api/BaseApiController.php');
        $this->assertTrue(
            !defined(BearerAuth::class . '::DISABLED') && !defined(BearerAuth::class . '::MESSAGE_DISABLED') &&
            !method_exists(BearerAuth::class, 'isAvailable') && !method_exists(ApiAuthService::class, 'isAvailable') &&
            !method_exists(BaseApiController::class, 'requireApiAuthAvailable') &&
            !str_contains($authApiSrc, 'requireApiAuthAvailable') && !str_contains($baseApiSrc, '503') &&
            (new ReflectionMethod(BearerAuth::class, 'server'))->getReturnType()?->allowsNull() === false
        );
    }

    #[TestDox("API girişi: doğru şifre Supabase oturum token'ı, yenileme token'ı ve kullanıcıyı döndürür; yanlış şifre ve kullanıcı adı reddedilir")]
    public function testLogin(): void
    {
        $login = $this->login;
        $wrongPassword = $this->apiAuth->login('ogrenci@kampus.test', 'yanlis');
        $callsBefore = $this->fakeAuth->signInCallCount();
        $notEmail = $this->apiAuth->login('ogrenci', 'Dogru.123');
        $this->assertTrue(
            $login['token_type'] === 'Bearer' && BearerAuth::isUnexpiredJwt($login['token'], time()) &&
            str_starts_with($login['refresh_token'], 'yenile-') && $login['expires_in'] === 3600 &&
            DateTimeImmutable::createFromFormat(DATE_ATOM, $login['expires_at']) !== false &&
            (string)$login['user']['id'] === '3' && $login['user']['email'] === 'ogrenci@kampus.test' &&
            !array_key_exists('password_hash', $login['user']) &&
            $wrongPassword === null && $notEmail === null && $this->fakeAuth->signInCallCount() === $callsBefore
        );
    }

    // Kullanıcı profili, oturum ve API giriş yanıtı yalnızca İngilizce anahtar taşır.
    #[TestDox('Profil, oturum ve API girişinde Türkçe anahtar yok (store_ids, university_id, city...)')]
    public function testProfileKeysAreEnglish(): void
    {
        $turkishProfileKeys = ['kirtasiye_id', 'kirtasiye_ids', 'universite_id', 'il', 'ilce', 'mahalle', 'sokak', 'zipcode', 'ad', 'soyad', 'telefon'];
        $leakedProfileKeys = [];
        foreach ((new User())->getAllUsers() as $profileRow) {
            $leakedProfileKeys = array_merge($leakedProfileKeys, array_intersect($turkishProfileKeys, array_keys($profileRow)));
        }
        $memberProfile = (new User())->find(3) ?? [];
        Auth::login($memberProfile);
        $sessionProfileKeys = array_keys($_SESSION['user'] ?? []);
        Auth::logout();
        $this->assertTrue(
            $leakedProfileKeys === [] && array_intersect($turkishProfileKeys, $sessionProfileKeys) === [] &&
            array_intersect($turkishProfileKeys, array_keys($this->login['user'])) === [] &&
            array_key_exists('store_ids', $this->login['user']) && array_key_exists('university_id', $memberProfile) &&
            array_key_exists('city', $memberProfile) && in_array('university_id', $sessionProfileKeys, true),
            implode(', ', array_unique($leakedProfileKeys))
        );
    }

    #[TestDox('API me: geçerli token kullanıcıyı verir; CsrfGuard ve controller aynı sonucu kullanır, token istekte bir kez doğrulanır')]
    public function testMeResolvesTokenOncePerRequest(): void
    {
        $accessToken = $this->login['token'];
        $this->fakeAuth->resetGetUserCallCount();
        $exemptWithToken = CsrfGuard::allows('POST', self::RETURNS_ROUTE, self::bearer($accessToken), []);
        $meUser = BearerAuth::user($accessToken);
        $this->assertTrue(
            $exemptWithToken && is_array($meUser) && (string)$meUser['id'] === '3' && $this->fakeAuth->getUserCallCount() === 1
        );
    }

    #[TestDox("CSRF: süresi dolmuş, eski (cs_) veya Supabase'in tanımadığı token muaf değil; süresi dolmuş ve bozuk token Supabase'e sorulmaz")]
    public function testExpiredOrUnknownTokenIsNotExempt(): void
    {
        $apiCsrfToken = Csrf::token();
        $expiredJwt = FakeAuthServer::jwt(time() - 10);
        $unknownJwt = FakeAuthServer::jwt(time() + 3600);
        $this->fakeAuth->resetGetUserCallCount();
        $expiredExempt = CsrfGuard::allows('POST', self::RETURNS_ROUTE, self::bearer($expiredJwt), []);
        $oldTokenExempt = CsrfGuard::allows('POST', self::RETURNS_ROUTE, self::bearer('cs_' . str_repeat('a', 64)), []);
        $callsForLocalReject = $this->fakeAuth->getUserCallCount();
        $unknownExempt = CsrfGuard::allows('POST', self::RETURNS_ROUTE, self::bearer($unknownJwt), []);
        $this->assertTrue(
            !$expiredExempt && !$oldTokenExempt && $callsForLocalReject === 0 && !$unknownExempt && $this->fakeAuth->getUserCallCount() === 1 &&
            BearerAuth::user($expiredJwt) === null &&
            CsrfGuard::allows('POST', self::RETURNS_ROUTE, self::bearer($expiredJwt) + ['HTTP_X_CSRF_TOKEN' => $apiCsrfToken], []) &&
            !BearerAuth::isUnexpiredJwt('a.b', time()) && !BearerAuth::isUnexpiredJwt('a..c', time())
        );
    }

    #[TestDox("Supabase Auth'a ulaşılamazsa token kabul edilmez (CSRF muafiyeti yok) ama reddedilmiş de sayılmaz: 401 değil 502")]
    public function testUnreachableAuthIs502(): void
    {
        $expiredJwt = FakeAuthServer::jwt(time() - 10);
        $unknownJwt = FakeAuthServer::jwt(time() + 3600);
        $baseApiSrc = self::source('app/Controllers/Api/BaseApiController.php');
        $this->fakeAuth->failNetwork = true;
        $networkJwt = FakeAuthServer::jwt(time() + 3600);
        $networkServer = self::bearer($networkJwt);
        // Ulaşılamayan Auth sunucusu error_log'a yazar; test çıktısına karışmaması için günlük geçici dosyaya gider.
        $logFile = (string)tempnam(sys_get_temp_dir(), 'phpunit-log');
        $savedLog = ini_set('error_log', $logFile);
        $networkExempt = CsrfGuard::allows('POST', self::RETURNS_ROUTE, $networkServer, []);
        ini_set('error_log', $savedLog === false ? '' : $savedLog);
        $logged = (string)file_get_contents($logFile);
        unlink($logFile);
        $this->fakeAuth->failNetwork = false;
        $this->assertTrue(
            !$networkExempt && str_contains($logged, 'API token doğrulanamadı') && BearerAuth::user($networkJwt) === null &&
            BearerAuth::status($networkJwt) === BearerAuth::UNAVAILABLE &&
            CsrfGuard::rejection(self::RETURNS_ROUTE, $networkServer) === [502, BearerAuth::MESSAGE_UNAVAILABLE] &&
            BearerAuth::status($expiredJwt) === BearerAuth::REJECTED && BearerAuth::status($unknownJwt) === BearerAuth::REJECTED &&
            CsrfGuard::rejection(self::RETURNS_ROUTE, self::bearer($expiredJwt))[0] === 403 &&
            str_contains($baseApiSrc, '=== \App\Services\BearerAuth::UNAVAILABLE) {') &&
            str_contains($baseApiSrc, '$this->error(\App\Services\BearerAuth::MESSAGE_UNAVAILABLE, 502)')
        );
    }

    #[TestDox("API refresh: yenileme token'ı yeni token çifti verir, aynı yenileme token'ı ikinci kez kullanılamaz, boş token reddedilir")]
    public function testRefresh(): void
    {
        $refreshed = $this->apiAuth->refresh($this->login['refresh_token']);
        $reused = $this->apiAuth->refresh($this->login['refresh_token']);
        $this->assertTrue(
            is_array($refreshed) && $refreshed['token'] !== $this->login['token'] && $refreshed['refresh_token'] !== $this->login['refresh_token'] &&
            (string)$refreshed['user']['id'] === '3' && BearerAuth::user($refreshed['token']) !== null &&
            $reused === null && $this->apiAuth->refresh('   ') === null
        );
    }

    #[TestDox('API logout: oturum kapanır, aynı token aynı istekte bile artık geçerli değil ve CSRF muafiyeti sağlamaz; diğer oturum açık kalır')]
    public function testLogout(): void
    {
        $accessToken = $this->login['token'];
        BearerAuth::user($accessToken);
        $refreshed = (array)$this->apiAuth->refresh($this->login['refresh_token']);
        BearerAuth::user($refreshed['token']);
        $this->apiAuth->logout($accessToken);
        $this->fakeAuth->resetGetUserCallCount();
        $this->assertTrue(
            BearerAuth::user($accessToken) === null && $this->fakeAuth->getUserCallCount() === 1 &&
            !CsrfGuard::allows('POST', self::RETURNS_ROUTE, self::bearer($accessToken), []) &&
            BearerAuth::user($refreshed['token']) !== null
        );
    }

    #[TestDox('API logout PHP oturumunu Supabase çağrısından önce kapatır; API girişi parolayı web girişi gibi kırpar')]
    public function testLogoutOrderAndPasswordTrim(): void
    {
        $authApiSrc = self::source('app/Controllers/Api/AuthApiController.php');
        preg_match('/public function logout\(\): void\s*\{(.*?)\n    \}/s', $authApiSrc, $logoutBody);
        $this->assertTrue(
            isset($logoutBody[1]) && strpos($logoutBody[1], 'Auth::logout()') < strpos($logoutBody[1], '->logout($token)') &&
            str_contains($authApiSrc, "? trim(\$body['password']) : ''")
        );
    }

    #[TestDox('API girişi yerel veritabanına bağlı değil: ApiToken yok, refresh rotası kayıtlı, giriş oturum açmaz')]
    public function testApiLoginHasNoLocalTokenTable(): void
    {
        $authApiSrc = self::source('app/Controllers/Api/AuthApiController.php');
        $this->assertTrue(
            !class_exists('App\Models\ApiToken') && in_array('POST /api/v1/auth/refresh', self::routeKeys(), true) &&
            !str_contains($authApiSrc, 'Auth::login(') && !str_contains($authApiSrc, 'ApiToken') &&
            !str_contains(self::source('app/Helpers/CsrfGuard.php'), 'ApiToken')
        );
    }
}

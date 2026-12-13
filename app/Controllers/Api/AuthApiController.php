<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Config\App;
use App\Helpers\Auth;
use App\Services\ApiAuthService;
use App\Services\LoginThrottle;
use App\Services\RegistrationRejected;
use App\Services\RegistrationService;
use Throwable;

class AuthApiController extends BaseApiController
{
    private ?ApiAuthService $apiAuth = null;

    private function apiAuth(): ApiAuthService
    {
        return $this->apiAuth ??= ApiAuthService::fromEnvironment();
    }

    /**
     * POST /api/v1/auth/login — Supabase Auth oturum token'ı döndürür.
     * Oturum açılmaz: bu uç CSRF'ten muaftır (CsrfGuard::EXEMPT_ROUTES). Tarayıcıdan giriş POST /login formuyla yapılır.
     */
    public function login(): void
    {
        $body = $this->getJsonBody();
        $email = is_string($body['email'] ?? null) ? trim($body['email']) : '';
        // Web girişi (AuthController) ve kayıt (User::storeUser) gibi baştaki/sondaki boşluk kırpılır.
        $password = is_string($body['password'] ?? null) ? trim($body['password']) : '';

        if ($email === '' || $password === '') {
            $this->error('E-posta ve şifre zorunludur.', 422);
        }
        // Biçimi bozuk e-posta girdi hatasıdır (422); sayılmaz ve sayaç dosyası açmaz.
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Geçerli bir e-posta adresi girin.', 422, ['email' => 'Geçerli bir e-posta adresi girin.']);
        }

        $throttle = LoginThrottle::fromEnvironment();
        $clientIp = LoginThrottle::clientIp($_SERVER, filter_var(App::get('TRUST_PROXY', false), FILTER_VALIDATE_BOOLEAN));
        // Deneme şifre Supabase'e gitmeden önce sayılır; 6. denemede şifre hiç gönderilmez.
        $waitSeconds = $throttle->attempt($email, $clientIp);
        if ($waitSeconds > 0) {
            if (!headers_sent()) {
                header('Retry-After: ' . $waitSeconds);
            }
            $this->error('Çok fazla hatalı giriş denemesi. Lütfen daha sonra tekrar deneyin.', 429, ['retry_after' => $waitSeconds]);
        }

        try {
            $tokens = $this->apiAuth()->login($email, $password);
        } catch (Throwable $e) {
            error_log('API girişi tamamlanamadı: ' . $e->getMessage());
            // Supabase'e ulaşılamadıysa (bağlantı, 5xx) şifre denenemedi, deneme sayılmaz.
            // Supabase'in kendi 429 sınırı ve diğer 4xx yanıtları sayılmaya devam eder.
            if (LoginThrottle::isServiceOutage($e)) {
                $throttle->release($email, $clientIp);
            }
            $this->error('Giriş şu anda yapılamıyor. Lütfen daha sonra tekrar deneyin.', 502);
        }
        if ($tokens === null) {
            $this->error('Geçersiz e-posta veya şifre.', 401);
        }

        $throttle->clear($email, $clientIp);

        $this->success($tokens, 'Giriş başarılı');
    }

    /**
     * POST /api/v1/auth/refresh — yenileme token'ıyla yeni token çifti döndürür.
     * CSRF'ten muaftır (süresi dolmuş istemcinin elinde ne geçerli token ne oturum vardır); oturum açmaz.
     */
    public function refresh(): void
    {
        $body = $this->getJsonBody();
        $refreshToken = is_string($body['refresh_token'] ?? null) ? trim($body['refresh_token']) : '';
        if ($refreshToken === '') {
            $this->error('refresh_token zorunludur.', 422);
        }

        try {
            $tokens = $this->apiAuth()->refresh($refreshToken);
        } catch (Throwable $e) {
            error_log('API token yenilenemedi: ' . $e->getMessage());
            $this->error('Oturum şu anda yenilenemiyor. Lütfen daha sonra tekrar deneyin.', 502);
        }
        if ($tokens === null) {
            $this->error('Oturum yenilenemedi. Lütfen tekrar giriş yapın.', 401);
        }

        $this->success($tokens, 'Oturum yenilendi');
    }

    /**
     * POST /api/v1/auth/register — öğrenci kaydı (FR-01, FR-02, NFR-06)
     *
     * Gövde (JSON): first_name, last_name, email, password, password_confirmation, phone,
     *               university_id, city, district, neighborhood, street, zipcode
     * Başlık: X-CSRF-Token (kayıt sayfasındaki <meta name="csrf-token"> değeri)
     *
     * 201: hesap oluşturuldu; oturum açılmaz, kullanıcı giriş sayfasına yönlendirilir.
     * 403: CSRF belirteci eksik/yanlış. 409: e-posta kayıtlı. 422: alan hataları (errors: {alan: mesaj}).
     * Parola Supabase Auth'ta hash'lenmiş saklanır; kullanici tablosuna ve günlüğe yazılmaz.
     */
    public function register(): void
    {
        try {
            $newUser = (new RegistrationService())->register($this->getJsonBody());
        } catch (RegistrationRejected $e) {
            $this->error($e->getMessage(), $e->getCode(), $e->fieldErrors !== [] ? $e->fieldErrors : null);
        } catch (Throwable $e) {
            error_log('Kayıt oluşturulamadı: ' . $e->getMessage());
            $this->error('Kayıt şu anda tamamlanamadı. Lütfen daha sonra tekrar deneyin.', 500);
        }

        // Giriş sayfası bu mesajı gösterir (kayıt sayfası 201 sonrası oraya yönlenir)
        $_SESSION['flash_success'] = 'Hesabınız oluşturuldu, giriş yapabilirsiniz.';
        $this->success($newUser, 'Hesabınız oluşturuldu, giriş yapabilirsiniz.', 201);
    }

    /**
     * GET /api/v1/auth/me
     */
    public function me(): void
    {
        $user = $this->requireAuthUser();
        $this->success($user, 'Kullanıcı profili');
    }

    /**
     * POST /api/v1/auth/logout
     */
    public function logout(): void
    {
        // PHP oturumu, Supabase'e ulaşılamasa bile kapatılır.
        Auth::logout();

        $token = $this->getBearerToken();
        if ($token !== null) {
            try {
                $this->apiAuth()->logout($token);
            } catch (Throwable $e) {
                error_log('API çıkışı tamamlanamadı: ' . $e->getMessage());
                $this->error('Çıkış şu anda yapılamıyor. Lütfen daha sonra tekrar deneyin.', 502);
            }
        }

        $this->success(null, 'Çıkış yapıldı');
    }
}

<?php

namespace App\Controllers\Api;

use App\Models\User;
use App\Models\University;
use App\Helpers\Auth;
use App\Helpers\Validator;
use App\Services\ApiAuthService;
use Throwable;

class AuthApiController extends BaseApiController
{
    private User $userModel;
    private ?ApiAuthService $apiAuth = null;

    public function __construct()
    {
        $this->userModel = new User();
    }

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

        try {
            $tokens = $this->apiAuth()->login($email, $password);
        } catch (Throwable $e) {
            error_log('API girişi tamamlanamadı: ' . $e->getMessage());
            $this->error('Giriş şu anda yapılamıyor. Lütfen daha sonra tekrar deneyin.', 502);
        }
        if ($tokens === null) {
            $this->error('Geçersiz e-posta veya şifre.', 401);
        }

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
        $body = $this->getJsonBody();
        // Giriş (web ve API) şifreyi kırptığı için kayıt da kırpılmış şifreyi doğrular ve saklar;
        // böylece doğrulanan değer User::storeUser'ın kaydettiği değerle aynıdır.
        foreach (['password', 'password_confirmation'] as $passwordField) {
            if (is_string($body[$passwordField] ?? null)) {
                $body[$passwordField] = trim($body[$passwordField]);
            }
        }

        $validator = Validator::make($body, [
            'first_name'            => 'required|max:50',
            'last_name'             => 'required|max:50',
            'email'                 => 'required|email|max:254',
            'password'              => 'required|' . User::PASSWORD_RULE,
            'password_confirmation' => 'required|same:password',
            'phone'                 => 'required|phone',
            'university_id'         => 'required|int',
            'city'                  => 'required|max:50',
            'district'              => 'required|max:50',
            'neighborhood'          => 'required|max:100',
            'street'                => 'required|max:200',
            'zipcode'               => 'required|zipcode',
        ], [
            'first_name'            => 'Ad',
            'last_name'             => 'Soyad',
            'email'                 => 'E-posta',
            'password'              => 'Parola',
            'password_confirmation' => 'Parola tekrarı',
            'phone'                 => 'Telefon',
            'university_id'         => 'Üniversite',
            'city'                  => 'İl',
            'district'              => 'İlçe',
            'neighborhood'          => 'Mahalle',
            'street'                => 'Açık adres',
            'zipcode'               => 'Posta kodu',
        ]);

        $errors = $validator->errors();

        // Üniversite listede olmalı; istemcideki açılır liste değiştirilerek başka id gönderilebilir
        if (!isset($errors['university_id']) && (new University())->find((int)$body['university_id']) === null) {
            $errors['university_id'] = 'Geçerli bir üniversite seçin.';
        }

        if ($errors !== []) {
            $count = count($errors);
            $this->error($count === 1 ? '1 alanı düzeltmeniz gerekiyor.' : $count . ' alanı düzeltmeniz gerekiyor.', 422, $errors);
        }

        $email = mb_strtolower(trim((string)$body['email']), 'UTF-8');
        $emailTaken = ['email' => 'Bu e-posta adresiyle zaten bir hesap var.'];

        if ($this->userModel->emailExists($email)) {
            $this->error('Bu e-posta adresiyle zaten bir hesap var.', 409, $emailTaken);
        }

        try {
            $newUser = $this->userModel->storeUser([
                'username'      => $email,
                'email'         => $email,
                'password'      => (string)$body['password'],
                'first_name'    => trim((string)$body['first_name']),
                'last_name'     => trim((string)$body['last_name']),
                'phone'         => Validator::normalizePhone($body['phone']),
                'university_id' => (int)$body['university_id'],
                'city'          => trim((string)$body['city']),
                'district'      => trim((string)$body['district']),
                'neighborhood'  => trim((string)$body['neighborhood']),
                'street'        => trim((string)$body['street']),
                'zip_code'      => trim((string)$body['zipcode']),
                'role_id'       => 3, // üye (öğrenci / müşteri)
                'title'         => 'Öğrenci / Müşteri',
                'status'        => 'active',
            ]);
        } catch (Throwable $e) {
            $this->handleDuplicateOnRegister($e, $emailTaken);
            error_log('Kayıt oluşturulamadı: ' . $e->getMessage());
            $this->error('Kayıt şu anda tamamlanamadı. Lütfen daha sonra tekrar deneyin.', 500);
        }

        // Giriş sayfası bu mesajı gösterir (kayıt sayfası 201 sonrası oraya yönlenir)
        $_SESSION['flash_success'] = 'Hesabınız oluşturuldu, giriş yapabilirsiniz.';

        $this->success([
            'id'         => $newUser['id'],
            'email'      => $email,
            'first_name' => $newUser['first_name'] ?? trim((string)$body['first_name']),
        ], 'Hesabınız oluşturuldu, giriş yapabilirsiniz.', 201);
    }

    /**
     * Ön kontrolden sonra oluşan tekillik ihlallerini (aynı anda iki kayıt) 409'a çevirir.
     * Supabase Auth aynı e-postada 422 "already been registered", PostgREST UNIQUE ihlalinde
     * 409 "duplicate key ... kullanici_<sütun>_key" döner. PostgREST yabancı anahtar hatasını da
     * 409 ile verdiği için yalnızca koda bakılmaz; mesajdan hangi alanın çakıştığı çıkarılır.
     * Tekillik dışı hatalarda bir şey yapmaz, çağıran 500 döner.
     */
    private function handleDuplicateOnRegister(Throwable $e, array $emailTaken): void
    {
        $message = $e->getMessage();
        $code = (int)$e->getCode();

        $authDuplicate = $code === 422 && stripos($message, 'already') !== false;
        $tableDuplicate = $code === 409 && (stripos($message, 'duplicate key') !== false || str_contains($message, '23505'));
        if (!$authDuplicate && !$tableDuplicate) {
            return;
        }

        if ($authDuplicate || stripos($message, 'email') !== false) {
            $this->error('Bu e-posta adresiyle zaten bir hesap var.', 409, $emailTaken);
        }
        if (stripos($message, 'telefon') !== false) {
            $this->error('Bu telefon numarasıyla kayıtlı bir hesap var.', 409, [
                'phone' => 'Bu telefon numarasıyla kayıtlı bir hesap var.',
            ]);
        }
        $this->error('Bu bilgilerle kayıtlı bir hesap var.', 409);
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

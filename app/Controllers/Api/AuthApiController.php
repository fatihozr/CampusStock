<?php

namespace App\Controllers\Api;

use App\Models\User;
use App\Models\ApiToken;
use App\Models\University;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use Throwable;

class AuthApiController extends BaseApiController
{
    private User $userModel;
    private ?ApiToken $tokenModel = null;

    public function __construct()
    {
        $this->userModel = new User();
    }

    /**
     * Belirteç modeli yalnızca gerektiğinde oluşturulur: ApiToken yerel veritabanı bağlantısı açar,
     * kayıt ucunun buna ihtiyacı yoktur ve Supabase modunda bu bağlantı kurulamayabilir.
     */
    private function tokens(): ApiToken
    {
        return $this->tokenModel ??= new ApiToken();
    }

    /**
     * POST /api/v1/auth/login
     */
    public function login(): void
    {
        $body = $this->getJsonBody();
        $identifier = trim($body['email'] ?? $body['username'] ?? '');
        $password = trim($body['password'] ?? '');

        if (empty($identifier) || empty($password)) {
            $this->error('E-posta ve şifre zorunludur.', 422);
        }

        $user = $this->userModel->authenticate($identifier, $password);
        if (!$user) {
            $this->error('Geçersiz e-posta veya şifre.', 401);
        }

        // Update last login
        try {
            $this->userModel->updateLastLogin($user['id']);
        } catch (Throwable) {}

        // Create API Bearer Token
        $tokenData = $this->tokens()->createToken($user['id'], 'mobile_or_web_app', 30);

        // Also initiate session for seamless hybrid use
        try {
            Auth::login($user);
        } catch (Throwable) {}

        $userData = [
            'id'           => $user['id'],
            'username'     => $user['username'] ?? '',
            'email'        => $user['email'],
            'first_name'   => $user['first_name'],
            'last_name'    => $user['last_name'],
            'phone'        => $user['phone'] ?? null,
            'title'        => $user['title'] ?? 'Kullanıcı',
            'role_id'      => (int)($user['role_id'] ?? 3),
            'role_slug'    => $user['role_slug'] ?? 'uye',
            'role_name'    => $user['role_name'] ?? 'Üye',
            'kirtasiye_id' => $user['kirtasiye_id'] ?? null,
            'kirtasiye_ids'=> $user['kirtasiye_ids'] ?? (!empty($user['kirtasiye_id']) ? [(int)$user['kirtasiye_id']] : []),
        ];

        $this->success([
            'token'      => $tokenData['token'],
            'token_type' => 'Bearer',
            'expires_at' => $tokenData['expires_at'],
            'user'       => $userData
        ], 'Giriş başarılı');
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
        if (!Csrf::verify($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->error('Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.', 403);
        }

        $body = $this->getJsonBody();

        $validator = Validator::make($body, [
            'first_name'            => 'required|max:50',
            'last_name'             => 'required|max:50',
            'email'                 => 'required|email|max:254',
            'password'              => 'required|password|min:8|max:72',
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
                'universite_id' => (int)$body['university_id'],
                'il'            => trim((string)$body['city']),
                'ilce'          => trim((string)$body['district']),
                'mahalle'       => trim((string)$body['neighborhood']),
                'sokak'         => trim((string)$body['street']),
                'zipcode'       => trim((string)$body['zipcode']),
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
        $token = $this->getBearerToken();
        if ($token) {
            $this->tokens()->revokeToken($token);
        }

        Auth::logout();

        $this->success(null, 'Çıkış yapıldı');
    }
}

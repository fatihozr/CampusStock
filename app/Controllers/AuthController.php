<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\App;
use App\Helpers\Auth;
use App\Models\User;
use App\Services\LoginThrottle;
use RuntimeException;

class AuthController
{
    private User $userModel;

    public function __construct()
    {
        $this->userModel = new User();
    }

    /**
     * Show login page
     */
    public function login(): void
    {
        Auth::requireGuest();

        $flashError = $_SESSION['flash_error'] ?? null;
        $flashSuccess = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_error'], $_SESSION['flash_success']);

        view('auth.login', [
            'pageTitle'    => 'Giriş Yap | CampusStock Kırtasiye',
            'flashError'   => $flashError,
            'flashSuccess' => $flashSuccess
        ]);
    }

    /**
     * GET /register — öğrenci kayıt sayfası (FR-01).
     * Form JavaScript ile POST /api/v1/auth/register ucuna gönderilir; başarılı olunca giriş sayfasına dönülür.
     */
    public function register(): void
    {
        Auth::requireGuest();

        view('auth.register', [
            'pageTitle'       => 'Kayıt Ol | CampusStock Kırtasiye',
            'pageDescription' => 'CampusStock\'a öğrenci olarak kayıt olun; üniversitenizdeki kampüs kırtasiyelerinden '
                               . 'kırtasiye ürünlerini çevrim içi sipariş edin, siparişinizi takip edin.',
        ]);
    }

    /**
     * Handle login submission
     */
    public function handleLogin(): void
    {
        Auth::requireGuest();

        $identifier = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password   = is_string($_POST['password'] ?? null) ? trim($_POST['password']) : '';

        if (empty($identifier) || empty($password)) {
            $_SESSION['flash_error'] = 'Lütfen e-posta ve şifrenizi giriniz.';
            redirect('/login');
        }

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL) === false) {
            $_SESSION['flash_error'] = 'Giriş için geçerli bir e-posta adresi giriniz.';
            redirect('/login');
        }

        $throttle = LoginThrottle::fromEnvironment();
        $clientIp = LoginThrottle::clientIp($_SERVER, filter_var(App::get('TRUST_PROXY', false), FILTER_VALIDATE_BOOLEAN));
        // Deneme şifre Supabase'e gitmeden önce sayılır; 6. denemede şifre hiç gönderilmez.
        $waitSeconds = $throttle->attempt($identifier, $clientIp);
        if ($waitSeconds > 0) {
            $_SESSION['flash_error'] = 'Çok fazla hatalı giriş denemesi. Lütfen ' . (int)ceil($waitSeconds / 60)
                . ' dakika sonra tekrar deneyin.';
            redirect('/login');
        }

        try {
            $user = $this->userModel->authenticate($identifier, $password);
        } catch (RuntimeException $e) {
            // Supabase şifreyi hiç denetlemediyse (bağlantı, zaman aşımı, kendi 429 sınırı, 5xx) deneme
            // geri alınır; yanlış bilgi (diğer 4xx) zaten null döner. Ayrıntı User'da loglandı.
            if (LoginThrottle::isServiceOutage($e)) {
                $throttle->release($identifier, $clientIp);
            }
            $_SESSION['flash_error'] = 'Giriş şu anda yapılamıyor. Lütfen biraz sonra tekrar deneyin.';
            redirect('/login');
        }
        if (!$user) {
            $_SESSION['flash_error'] = 'Girdiğiniz e-posta veya şifre hatalı.';
            redirect('/login');
        }

        $throttle->clear($identifier, $clientIp);
        Auth::login($user);

        $_SESSION['flash_success'] = 'Giriş başarılı. Hoş geldiniz, ' . htmlspecialchars($user['first_name'], ENT_QUOTES, 'UTF-8');
        redirect(Auth::homePath());
    }

    /**
     * Handle logout
     */
    /** POST /logout (CSRF Router'da doğrulanır). */
    public function logout(): void
    {
        Auth::logout();
        $_SESSION['flash_success'] = 'Güvenli çıkış yapıldı.';
        redirect('/login');
    }
}

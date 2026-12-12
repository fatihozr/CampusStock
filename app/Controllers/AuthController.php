<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\User;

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
        $remember   = isset($_POST['remember']);

        if (empty($identifier) || empty($password)) {
            $_SESSION['flash_error'] = 'Lütfen e-posta ve şifrenizi giriniz.';
            redirect('/login');
            return;
        }

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL) === false) {
            $_SESSION['flash_error'] = 'Giriş için geçerli bir e-posta adresi giriniz.';
            redirect('/login');
            return;
        }

        $user = $this->userModel->authenticate($identifier, $password);
        if (!$user) {
            $_SESSION['flash_error'] = 'Girdiğiniz e-posta veya şifre hatalı.';
            redirect('/login');
            return;
        }

        Auth::login($user, $remember);

        $_SESSION['flash_success'] = 'Giriş başarılı. Hoş geldiniz, ' . htmlspecialchars($user['first_name'], ENT_QUOTES, 'UTF-8');
        redirect('/dashboard');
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

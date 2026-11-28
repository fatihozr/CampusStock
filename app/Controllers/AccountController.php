<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Services\SupabaseClient;
use RuntimeException;

class AccountController
{
    public function email(): void
    {
        Auth::requireAuth();

        $flashError = $_SESSION['flash_error'] ?? null;
        $flashSuccess = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_error'], $_SESSION['flash_success']);

        view('account.email', [
            'pageTitle'    => 'E-posta Ayarları | CampusStock',
            'currentUser'  => Auth::user(),
            'flashError'   => $flashError,
            'flashSuccess' => $flashSuccess,
        ]);
    }

    public function requestEmailChange(): void
    {
        Auth::requireAuth();

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $_SESSION['flash_error'] = 'Güvenlik doğrulaması geçersiz. Sayfayı yenileyip tekrar deneyin.';
            redirect('/account/email');
        }

        if (!SupabaseClient::isEnabled()) {
            $_SESSION['flash_error'] = 'E-posta değişikliği yalnızca Supabase oturumlarında kullanılabilir.';
            redirect('/account/email');
        }

        $currentEmail = trim((string)($_POST['current_email'] ?? ''));
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newEmail = trim((string)($_POST['new_email'] ?? ''));
        $userId = (string)(Auth::user()['id'] ?? '');

        if (
            $userId === '' ||
            filter_var($currentEmail, FILTER_VALIDATE_EMAIL) === false ||
            $currentPassword === '' ||
            filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            $_SESSION['flash_error'] = 'Mevcut e-posta, şifre ve geçerli yeni e-posta gereklidir.';
            redirect('/account/email');
        }

        if (strcasecmp($currentEmail, $newEmail) === 0) {
            $_SESSION['flash_error'] = 'Yeni e-posta mevcut e-postadan farklı olmalıdır.';
            redirect('/account/email');
        }

        $supabase = SupabaseClient::getInstance();

        try {
            $reauth = $supabase->authSignInWithPassword($currentEmail, $currentPassword);
        } catch (RuntimeException $e) {
            if (in_array($e->getCode(), [400, 401], true)) {
                $_SESSION['flash_error'] = 'Mevcut e-posta veya şifre doğrulanamadı.';
            } else {
                error_log('E-posta değişikliği için yeniden doğrulama başarısız: ' . $e->getMessage());
                $_SESSION['flash_error'] = 'Hesap doğrulaması yapılamadı. Lütfen daha sonra tekrar deneyin.';
            }
            redirect('/account/email');
        }

        if ((string)($reauth['user']['id'] ?? '') !== $userId) {
            $_SESSION['flash_error'] = 'Girilen bilgiler oturum açmış kullanıcıya ait değil.';
            redirect('/account/email');
        }

        $accessToken = (string)($reauth['access_token'] ?? '');
        if ($accessToken === '') {
            throw new RuntimeException('Supabase doğrulaması erişim belirteci döndürmedi.');
        }

        try {
            $supabase->authUpdateCurrentUserWithAccessToken($accessToken, ['email' => $newEmail]);
        } catch (RuntimeException $e) {
            if (in_array($e->getCode(), [400, 422], true)) {
                $_SESSION['flash_error'] = 'Yeni e-posta adresi kullanılamıyor veya başka bir hesaba bağlı.';
            } else {
                error_log('E-posta değişikliği isteği başarısız: ' . $e->getMessage());
                $_SESSION['flash_error'] = 'E-posta değişikliği başlatılamadı. Lütfen daha sonra tekrar deneyin.';
            }
            redirect('/account/email');
        }

        $_SESSION['flash_success'] = 'Yeni adresinize doğrulama bağlantısı gönderildi. Doğrulama tamamlanana kadar mevcut e-postanızla giriş yapın.';
        redirect('/account/email');
    }
}

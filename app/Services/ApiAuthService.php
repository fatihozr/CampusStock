<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use LogicException;

/**
 * API girişi: Supabase Auth oturum token'ı verir, yeniler ve kapatır. Token sunucuda saklanmaz.
 * PHP oturumu açılmaz; tarayıcıdan giriş POST /login formuyla yapılır.
 *
 * Supabase kapalıyken (yerel mod) API girişi yoktur: isAvailable() false döner ve
 * controller 503 verir.
 */
final class ApiAuthService
{
    public function __construct(
        private readonly ?AuthServer $server,
        private readonly User $users = new User()
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(BearerAuth::server());
    }

    public function isAvailable(): bool
    {
        return $this->server !== null;
    }

    /**
     * @return array<string, mixed>|null token yanıtı; e-posta veya şifre yanlışsa null
     */
    public function login(string $email, string $password): ?array
    {
        $email = trim($email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || $password === '') {
            return null;
        }
        $session = $this->server()->signInWithPassword($email, $password);
        return $session === null ? null : $this->tokenResponse($session);
    }

    /**
     * @return array<string, mixed>|null yeni token yanıtı; yenileme token'ı geçersiz veya kullanılmışsa null
     */
    public function refresh(string $refreshToken): ?array
    {
        $refreshToken = trim($refreshToken);
        if ($refreshToken === '') {
            return null;
        }
        $session = $this->server()->refreshSession($refreshToken);
        return $session === null ? null : $this->tokenResponse($session);
    }

    /** Token'ın Supabase oturumunu kapatır; aynı istekte de artık geçerli sayılmaz. */
    public function logout(string $accessToken): void
    {
        $this->server()->signOut($accessToken);
        BearerAuth::forget($accessToken);
    }

    private function server(): AuthServer
    {
        return $this->server ?? throw new LogicException('API girişi yalnızca Supabase modunda kullanılabilir.');
    }

    /**
     * @param array<string, mixed> $session
     * @return array<string, mixed>|null
     */
    private function tokenResponse(array $session): ?array
    {
        $accessToken = $session['access_token'] ?? null;
        $refreshToken = $session['refresh_token'] ?? null;
        $authUser = $session['user'] ?? null;
        if (!is_string($accessToken) || $accessToken === '' || !is_string($refreshToken) || $refreshToken === ''
            || !is_array($authUser) || empty($authUser['id'])) {
            return null;
        }

        $expiresIn = max(0, (int)($session['expires_in'] ?? 0));
        $expiresAt = isset($session['expires_at']) ? (int)$session['expires_at'] : time() + $expiresIn;

        return [
            'token'         => $accessToken,
            'token_type'    => 'Bearer',
            'expires_in'    => $expiresIn,
            'expires_at'    => date(DATE_ATOM, $expiresAt),
            'refresh_token' => $refreshToken,
            'user'          => self::publicUser($this->users->profileForAuthUser($authUser)),
        ];
    }

    /**
     * Giriş yanıtındaki kullanıcı alanları (önceki yanıtla aynı).
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private static function publicUser(array $user): array
    {
        $storeIds = $user['kirtasiye_ids'] ?? (!empty($user['kirtasiye_id']) ? [(int)$user['kirtasiye_id']] : []);
        return [
            'id'            => $user['id'],
            'username'      => $user['username'] ?? '',
            'email'         => $user['email'] ?? '',
            'first_name'    => $user['first_name'] ?? '',
            'last_name'     => $user['last_name'] ?? '',
            'phone'         => $user['phone'] ?? null,
            'title'         => $user['title'] ?? 'Kullanıcı',
            'role_id'       => (int)($user['role_id'] ?? 3),
            'role_slug'     => $user['role_slug'] ?? 'uye',
            'role_name'     => $user['role_name'] ?? 'Üye',
            'kirtasiye_id'  => $user['kirtasiye_id'] ?? null,
            'kirtasiye_ids' => $storeIds,
        ];
    }
}

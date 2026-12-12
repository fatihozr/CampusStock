<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\AuthServer;
use RuntimeException;

/** Testler için sahte Supabase Auth: token'lar bellekte, yenileme token'ı tek kullanımlık. */
final class FakeAuthServer implements AuthServer
{
    private int $getUserCalls = 0;
    private int $signInCalls = 0;
    public bool $failNetwork = false;

    /** @var list<array{token: string, email: string}> */
    public array $emailUpdates = [];

    /** @var array<string, array<string, mixed>> erişim token'ı => Auth kullanıcısı */
    private array $sessions = [];

    /** @var array<string, array<string, mixed>> yenileme token'ı => Auth kullanıcısı */
    private array $refreshTokens = [];

    /** @param array<string, array{password: string, user: array<string, mixed>}> $accounts e-posta => hesap */
    public function __construct(private array $accounts)
    {
    }

    /** Supabase'e kaç kez token doğrulatıldı (getUser). */
    public function getUserCallCount(): int
    {
        return $this->getUserCalls;
    }

    public function resetGetUserCallCount(): void
    {
        $this->getUserCalls = 0;
    }

    /** Kaç kez şifreyle giriş denendi. */
    public function signInCallCount(): int
    {
        return $this->signInCalls;
    }

    public static function jwt(int $exp): string
    {
        $b64 = fn (array $d): string => rtrim(strtr(base64_encode((string)json_encode($d)), '+/', '-_'), '=');
        return $b64(['alg' => 'HS256', 'typ' => 'JWT']) . '.' . $b64(['exp' => $exp, 'jti' => bin2hex(random_bytes(4))]) . '.imza';
    }

    public function signInWithPassword(string $email, string $password): ?array
    {
        $this->signInCalls++;
        $account = $this->accounts[$email] ?? null;
        return $account !== null && $account['password'] === $password ? $this->newSession($account['user']) : null;
    }

    public function refreshSession(string $refreshToken): ?array
    {
        $user = $this->refreshTokens[$refreshToken] ?? null;
        unset($this->refreshTokens[$refreshToken]);
        return $user === null ? null : $this->newSession($user);
    }

    public function getUser(string $accessToken): ?array
    {
        $this->getUserCalls++;
        if ($this->failNetwork) {
            throw new RuntimeException('Supabase bağlantı hatası: zaman aşımı');
        }
        return $this->sessions[$accessToken] ?? null;
    }

    public function signOut(string $accessToken): void
    {
        unset($this->sessions[$accessToken]);
    }

    public function updateEmail(string $accessToken, string $newEmail): bool
    {
        if (!isset($this->sessions[$accessToken]) || $newEmail === 'alinmis@example.com') {
            return false;
        }
        $this->emailUpdates[] = ['token' => $accessToken, 'email' => $newEmail];
        return true;
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function newSession(array $user): array
    {
        $access = self::jwt(time() + 3600);
        $refresh = 'yenile-' . bin2hex(random_bytes(6));
        $this->sessions[$access] = $user;
        $this->refreshTokens[$refresh] = $user;
        return ['access_token' => $access, 'refresh_token' => $refresh, 'expires_in' => 3600, 'expires_at' => time() + 3600, 'user' => $user];
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * AuthServer'ın Supabase Auth (/auth/v1) uygulaması. Token'lar sunucuda saklanmaz;
 * her doğrulama Supabase'e sorulur.
 */
final class SupabaseAuthServer implements AuthServer
{
    /** Supabase'in "kimlik bilgisi / token kabul edilmedi" anlamına gelen yanıt kodları. */
    public const REJECTION_CODES = [400, 401, 403, 404, 422];

    private readonly SupabaseClient $client;

    public function __construct(?SupabaseClient $client = null)
    {
        $this->client = $client ?? SupabaseClient::getInstance();
    }

    public function signInWithPassword(string $email, string $password): ?array
    {
        return $this->sessionOrNull(fn (): array => $this->client->authSignInWithPassword($email, $password));
    }

    public function refreshSession(string $refreshToken): ?array
    {
        return $this->sessionOrNull(fn (): array => $this->client->authRefreshSession($refreshToken));
    }

    public function getUser(string $accessToken): ?array
    {
        try {
            $user = $this->client->authGetUser($accessToken);
        } catch (RuntimeException $e) {
            if (self::isRejection($e)) {
                return null;
            }
            throw $e;
        }
        return isset($user['id']) && is_string($user['id']) && $user['id'] !== '' ? $user : null;
    }

    public function signOut(string $accessToken): void
    {
        try {
            $this->client->authSignOut($accessToken);
        } catch (RuntimeException $e) {
            if (!self::isRejection($e)) {
                throw $e;
            }
            // Oturum zaten kapanmış ya da token süresi dolmuş: kapatılacak bir şey yok.
        }
    }

    public function updateEmail(string $accessToken, string $newEmail): bool
    {
        try {
            $this->client->authUpdateCurrentUserWithAccessToken($accessToken, ['email' => $newEmail]);
        } catch (RuntimeException $e) {
            if (in_array($e->getCode(), [400, 422], true)) {
                return false;
            }
            throw $e;
        }
        return true;
    }

    /** @param callable(): array<string, mixed> $call */
    private function sessionOrNull(callable $call): ?array
    {
        try {
            $session = $call();
        } catch (RuntimeException $e) {
            if (self::isRejection($e)) {
                return null;
            }
            throw $e;
        }
        return isset($session['access_token']) ? $session : null;
    }

    /** Supabase isteği "bilgi kabul edilmedi" diye mi reddetti (yanlış şifre, geçersiz token)? Değilse hizmet hatasıdır. */
    public static function isRejection(RuntimeException $e): bool
    {
        return in_array($e->getCode(), self::REJECTION_CODES, true);
    }
}

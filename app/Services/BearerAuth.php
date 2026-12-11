<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Throwable;

/**
 * API Bearer token'ının tek doğrulama noktası. CsrfGuard (muafiyet kararı) ve BaseApiController
 * (oturumdaki kullanıcı) aynı sonucu kullanır; bir token istek boyunca bir kez doğrulanır.
 *
 * Token, Supabase Auth'un verdiği oturum token'ıdır (JWT). Biçimi bozuk ya da süresi dolmuş
 * token Supabase'e sorulmadan reddedilir; kalanlar Supabase Auth'a sorulur (imza ve oturum
 * orada doğrulanır).
 *
 * Sonuç üç durumdan biridir. Token yalnızca VALID iken kabul edilir (kapalı hata); REJECTED
 * istemciye 401, UNAVAILABLE 502 olarak döner. Böylece Supabase'e kısa süre
 * ulaşılamadığında istemci geçerli token'ını silmez.
 */
final class BearerAuth
{
    public const VALID = 'valid';
    /** Token geçersiz, süresi dolmuş veya oturumu kapatılmış. */
    public const REJECTED = 'rejected';
    /** Supabase Auth'a ulaşılamadı; token'ın geçerliliği bilinmiyor. */
    public const UNAVAILABLE = 'unavailable';

    public const MESSAGE_UNAVAILABLE = 'Kimlik doğrulama servisine şu anda ulaşılamıyor. Token\'ınızı silmeden biraz sonra tekrar deneyin.';

    /** @var array<string, array{status: string, user: array<string, mixed>|null}> token özeti => sonuç (istek boyunca) */
    private static array $resolved = [];

    private static ?AuthServer $server = null;

    /** Kimlik sunucusu: Supabase Auth (testlerde useServer ile değiştirilir). */
    public static function server(): AuthServer
    {
        return self::$server ??= new SupabaseAuthServer();
    }

    /**
     * Token'ın sahibi olan kullanıcı profili; durum VALID değilse null.
     *
     * @return array<string, mixed>|null
     */
    public static function user(string $token): ?array
    {
        return self::result($token)['user'];
    }

    /** Doğrulama sonucu: VALID, REJECTED veya UNAVAILABLE. */
    public static function status(string $token): string
    {
        return self::result($token)['status'];
    }

    /** Çıkıştan sonra aynı istekte token'ın geçerli sayılmaması için önbellekten çıkarır. */
    public static function forget(string $token): void
    {
        unset(self::$resolved[hash('sha256', trim($token))]);
    }

    /** Testler için kimlik sunucusunu değiştirir. Önbellek temizlenir. */
    public static function useServer(AuthServer $server): void
    {
        self::$server = $server;
        self::$resolved = [];
    }

    /** Varsayılan sunucuya (Supabase Auth) döner. */
    public static function reset(): void
    {
        self::$server = null;
        self::$resolved = [];
    }

    /**
     * Token üç parçalı bir JWT mi ve `exp` süresi dolmamış mı? İmza burada doğrulanmaz;
     * bu yalnızca açıkça geçersiz token'ları Supabase'e sormadan elemek içindir.
     */
    public static function isUnexpiredJwt(string $token, int $now): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || in_array('', $parts, true)) {
            return false;
        }
        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $payload = is_string($json) ? json_decode($json, true) : null;
        $exp = is_array($payload) ? ($payload['exp'] ?? null) : null;
        return is_int($exp) && $exp > $now;
    }

    /** @return array{status: string, user: array<string, mixed>|null} */
    private static function result(string $token): array
    {
        $token = trim($token);
        if ($token === '') {
            return ['status' => self::REJECTED, 'user' => null];
        }
        $key = hash('sha256', $token);
        if (!array_key_exists($key, self::$resolved)) {
            self::$resolved[$key] = self::resolve($token);
        }
        return self::$resolved[$key];
    }

    /** @return array{status: string, user: array<string, mixed>|null} */
    private static function resolve(string $token): array
    {
        if (!self::isUnexpiredJwt($token, time())) {
            return ['status' => self::REJECTED, 'user' => null];
        }
        try {
            $authUser = self::server()->getUser($token);
        } catch (Throwable $e) {
            error_log('API token doğrulanamadı (Supabase Auth): ' . $e->getMessage());
            return ['status' => self::UNAVAILABLE, 'user' => null];
        }
        if ($authUser === null) {
            return ['status' => self::REJECTED, 'user' => null];
        }
        try {
            return ['status' => self::VALID, 'user' => (new User())->profileForAuthUser($authUser)];
        } catch (Throwable $e) {
            error_log('API token sahibinin profili okunamadı: ' . $e->getMessage());
            return ['status' => self::UNAVAILABLE, 'user' => null];
        }
    }
}

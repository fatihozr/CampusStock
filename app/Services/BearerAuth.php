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
 * orada doğrulanır). Supabase kapalıyken (yerel mod) Bearer girişi yoktur.
 */
final class BearerAuth
{
    /** @var array<string, array<string, mixed>|null> token özeti => kullanıcı (istek boyunca) */
    private static array $resolved = [];

    private static ?AuthServer $server = null;
    private static bool $serverOverridden = false;

    /** Bearer girişi kullanılabilir mi (Supabase modu)? */
    public static function isAvailable(): bool
    {
        return self::server() !== null;
    }

    /** Yerel modda null döner. */
    public static function server(): ?AuthServer
    {
        if (self::$serverOverridden) {
            return self::$server;
        }
        return self::$server ??= SupabaseClient::isEnabled() ? new SupabaseAuthServer() : null;
    }

    /**
     * Token'ın sahibi olan kullanıcı profili; token geçersizse, süresi dolmuşsa veya oturumu
     * kapatılmışsa null.
     *
     * @return array<string, mixed>|null
     */
    public static function user(string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $key = hash('sha256', $token);
        if (!array_key_exists($key, self::$resolved)) {
            self::$resolved[$key] = self::resolve($token);
        }
        return self::$resolved[$key];
    }

    /** Çıkıştan sonra aynı istekte token'ın geçerli sayılmaması için önbellekten çıkarır. */
    public static function forget(string $token): void
    {
        unset(self::$resolved[hash('sha256', trim($token))]);
    }

    /** Testler için kimlik sunucusunu değiştirir (null = yerel mod). Önbellek temizlenir. */
    public static function useServer(?AuthServer $server): void
    {
        self::$server = $server;
        self::$serverOverridden = true;
        self::$resolved = [];
    }

    /** Ortamdan seçilen varsayılan sunucuya döner. */
    public static function reset(): void
    {
        self::$server = null;
        self::$serverOverridden = false;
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

    /** @return array<string, mixed>|null */
    private static function resolve(string $token): ?array
    {
        $server = self::server();
        if ($server === null || !self::isUnexpiredJwt($token, time())) {
            return null;
        }
        try {
            $authUser = $server->getUser($token);
            return $authUser === null ? null : (new User())->profileForAuthUser($authUser);
        } catch (Throwable $e) {
            // Doğrulanamayan token geçersiz sayılır (kapalı hata).
            error_log('API token doğrulanamadı: ' . $e->getMessage());
            return null;
        }
    }
}

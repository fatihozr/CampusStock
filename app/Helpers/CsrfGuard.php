<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\ApiToken;
use Closure;
use Throwable;

/**
 * Merkezi CSRF koruması. Router, eşleşen her rotayı çalıştırmadan önce buraya sorar.
 *
 * Durum değiştiren her istek (POST, PUT, PATCH, DELETE) doğrulanır. Belirteç form alanı
 * `_csrf_token` ya da `X-CSRF-Token` başlığıyla gelir. Muaf olanlar:
 *  - `/api/` altında geçerli bir Bearer token ile doğrulanan istekler (çerez kullanmazlar).
 *  - EXEMPT_ROUTES'taki rotalar (gerekçesiyle aşağıda).
 */
final class CsrfGuard
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * Açıkça muaf tutulan rotalar ("YÖNTEM /yol", rota tanımındaki haliyle).
     * POST /api/v1/auth/login: API istemcisinin elinde henüz ne oturum ne token vardır;
     * token almanın tek yolu budur. Bu uç oturum açmaz, yalnızca token döndürür.
     */
    public const EXEMPT_ROUTES = ['POST /api/v1/auth/login'];

    public static function requiresCheck(string $method): bool
    {
        return !in_array(strtoupper($method), self::SAFE_METHODS, true);
    }

    /**
     * @param array<string, mixed> $server $_SERVER
     * @param array<string, mixed> $post   $_POST
     * @param Closure(string): bool|null $isValidBearer token doğrulayıcı (testte değiştirilir)
     */
    public static function allows(string $method, string $routePath, array $server, array $post, ?Closure $isValidBearer = null): bool
    {
        $method = strtoupper($method);
        if (!self::requiresCheck($method)) {
            return true;
        }
        if (in_array($method . ' ' . $routePath, self::EXEMPT_ROUTES, true)) {
            return true;
        }
        if (str_starts_with($routePath, '/api/')) {
            $bearer = self::bearerToken($server);
            if ($bearer !== null && ($isValidBearer ?? self::defaultBearerValidator())($bearer)) {
                return true;
            }
        }
        return Csrf::verify(self::submittedToken($server, $post));
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $post
     */
    public static function submittedToken(array $server, array $post): ?string
    {
        $field = $post['_csrf_token'] ?? null;
        if (is_string($field) && $field !== '') {
            return $field;
        }
        $header = $server['HTTP_X_CSRF_TOKEN'] ?? null;
        return is_string($header) && $header !== '' ? $header : null;
    }

    /** @param array<string, mixed> $server */
    public static function bearerToken(array $server): ?string
    {
        $header = $server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!is_string($header) || $header === '') {
            return null;
        }
        return preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m) === 1 ? $m[1] : null;
    }

    /** Reddedilen isteğe 403 döner: API ve AJAX isteklerine JSON, formlara açıklayıcı sayfa. */
    public static function reject(string $uri): never
    {
        http_response_code(403);
        $message = 'Güvenlik doğrulaması geçersiz. Sayfayı yenileyip tekrar deneyin.';
        if (str_starts_with($uri, '/api/') || self::wantsJson($_SERVER)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => $message, 'errors' => null, 'timestamp' => date('c')], JSON_UNESCAPED_UNICODE);
            exit;
        }
        view('errors/csrf', ['message' => $message, 'backUrl' => self::sameOriginReferer($_SERVER)]);
        exit;
    }

    /** @param array<string, mixed> $server */
    private static function wantsJson(array $server): bool
    {
        $accept = (string)($server['HTTP_ACCEPT'] ?? '');
        $requestedWith = (string)($server['HTTP_X_REQUESTED_WITH'] ?? '');
        return str_contains($accept, 'application/json') || strcasecmp($requestedWith, 'XMLHttpRequest') === 0;
    }

    /**
     * Geri dönüş bağlantısı yalnızca aynı sunucudan gelen referer'dan kurulur (açık yönlendirme olmasın).
     * @param array<string, mixed> $server
     */
    private static function sameOriginReferer(array $server): string
    {
        $fallback = base_url('/');
        $referer = $server['HTTP_REFERER'] ?? null;
        $host = $server['HTTP_HOST'] ?? null;
        if (!is_string($referer) || !is_string($host)) {
            return $fallback;
        }
        $parts = parse_url($referer);
        $refHost = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if ($parts === false || strcasecmp($refHost, $host) !== 0) {
            return $fallback;
        }
        return ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /** @return Closure(string): bool */
    private static function defaultBearerValidator(): Closure
    {
        return static function (string $token): bool {
            try {
                return (new ApiToken())->findUserByToken($token) !== null;
            } catch (Throwable $e) {
                error_log('API token doğrulanamadı: ' . $e->getMessage());
                return false;
            }
        };
    }
}

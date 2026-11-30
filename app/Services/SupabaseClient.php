<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\App;
use RuntimeException;

/**
 * Supabase REST (PostgREST) & Auth HTTP İstemcisi
 *
 * - Hem yeni `sb_secret_...` anahtar formatını hem de klasik JWT `service_role` anahtarını destekler.
 * - İstek içi bellek önbelleği (request-level cache) ile aynı HTTP isteğinde tekrar eden sorguları önler.
 */
final class SupabaseClient
{
    private static ?self $instance = null;
    private string $baseUrl;
    private string $serviceKey;

    /** @var array<string, mixed> */
    private array $requestCache = [];

    private function __construct()
    {
        $rawUrl = (string)App::get('SUPABASE_URL', '');
        // Eğer /rest/v1/ ile verilmişse taban URL'yi temizle
        $rawUrl = preg_replace('#/rest/v1/?$#i', '', trim($rawUrl));
        $this->baseUrl    = rtrim((string)$rawUrl, '/');
        $this->serviceKey = trim((string)App::get('SUPABASE_SERVICE_KEY', ''));
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function isEnabled(): bool
    {
        $conn = strtolower((string)App::get('DB_CONNECTION', 'sqlite'));
        $url  = trim((string)App::get('SUPABASE_URL', ''));
        $key  = trim((string)App::get('SUPABASE_SERVICE_KEY', ''));
        return $conn === 'supabase' && $url !== '' && $key !== '' && !str_contains($url, 'xxxxxxxxxxxx');
    }

    public function clearCache(?string $prefix = null): void
    {
        if ($prefix === null) {
            $this->requestCache = [];
            return;
        }
        foreach (array_keys($this->requestCache) as $k) {
            if (str_starts_with($k, $prefix . ':')) {
                unset($this->requestCache[$k]);
            }
        }
    }

    /**
     * PostgREST SELECT sorgusu
     *
     * @param string $table Tablo veya view adı
     * @param array<string, string|int|float> $query PostgREST sorgu parametreleri (select, order, limit, eq.vb.)
     * @param bool $useCache İstek içi önbellek kullanılsın mı
     * @return array<int, array<string, mixed>>
     */
    public function select(string $table, array $query = ['select' => '*'], bool $useCache = true): array
    {
        if (!isset($query['select'])) {
            $query['select'] = '*';
        }
        $qs = $this->buildQueryString($query);
        $cacheKey = $table . ':' . $qs;

        if ($useCache && array_key_exists($cacheKey, $this->requestCache)) {
            return $this->requestCache[$cacheKey];
        }

        $res = $this->request('GET', '/rest/v1/' . rawurlencode($table) . ($qs !== '' ? '?' . $qs : ''));
        $data = is_array($res['body']) ? $res['body'] : [];

        if ($useCache) {
            $this->requestCache[$cacheKey] = $data;
        }

        return $data;
    }

    /**
     * Tek kayıt getirir
     */
    public function findOne(string $table, array $filters, string $select = '*'): ?array
    {
        $query = array_merge($filters, ['select' => $select, 'limit' => 1]);
        $rows = $this->select($table, $query, false);
        return $rows[0] ?? null;
    }

    /**
     * Kayıt sayısı döndürür (Prefer: count=exact)
     */
    public function count(string $table, array $filters = []): int
    {
        $query = array_merge($filters, ['select' => '*', 'limit' => 1]);
        $qs = $this->buildQueryString($query);
        $res = $this->request(
            'GET',
            '/rest/v1/' . rawurlencode($table) . ($qs !== '' ? '?' . $qs : ''),
            null,
            ['Prefer: count=exact', 'Range: 0-0']
        );
        $range = $res['headers']['content-range'] ?? '';
        if (preg_match('#/(\d+)$#', $range, $m)) {
            return (int)$m[1];
        }
        return is_array($res['body']) ? count($res['body']) : 0;
    }

    /**
     * Yeni kayıt ekler
     *
     * @return array<int, array<string, mixed>>|array<string, mixed>
     */
    public function insert(string $table, array $data, bool $returning = true): array
    {
        $this->clearCache($table);
        $headers = $returning ? ['Prefer: return=representation'] : ['Prefer: return=minimal'];
        $res = $this->request('POST', '/rest/v1/' . rawurlencode($table), $data, $headers);
        return is_array($res['body']) ? $res['body'] : [];
    }

    /**
     * Upsert (varsa güncelle, yoksa ekle)
     */
    public function upsert(string $table, array $data, string $onConflict = '', bool $returning = true): array
    {
        $this->clearCache($table);
        $prefer = $returning
            ? 'Prefer: resolution=merge-duplicates,return=representation'
            : 'Prefer: resolution=merge-duplicates,return=minimal';
        $path = '/rest/v1/' . rawurlencode($table);
        if ($onConflict !== '') {
            $path .= '?on_conflict=' . rawurlencode($onConflict);
        }
        $res = $this->request('POST', $path, $data, [$prefer]);
        return is_array($res['body']) ? $res['body'] : [];
    }

    /**
     * Mevcut kaydı günceller
     */
    public function update(string $table, array $filters, array $data, bool $returning = true): array
    {
        $this->clearCache($table);
        $qs = $this->buildQueryString($filters);
        $headers = $returning ? ['Prefer: return=representation'] : ['Prefer: return=minimal'];
        $res = $this->request(
            'PATCH',
            '/rest/v1/' . rawurlencode($table) . ($qs !== '' ? '?' . $qs : ''),
            $data,
            $headers
        );
        return is_array($res['body']) ? $res['body'] : [];
    }

    /**
     * Kayıt siler
     */
    public function delete(string $table, array $filters): bool
    {
        $this->clearCache($table);
        $qs = $this->buildQueryString($filters);
        $this->request('DELETE', '/rest/v1/' . rawurlencode($table) . ($qs !== '' ? '?' . $qs : ''));
        return true;
    }

    // =========================================================================
    // SUPABASE AUTH API (/auth/v1/...)
    // =========================================================================

    public function authSignInWithPassword(string $email, string $password): array
    {
        $res = $this->request('POST', '/auth/v1/token?grant_type=password', [
            'email'    => $email,
            'password' => $password,
        ]);
        return is_array($res['body']) ? $res['body'] : [];
    }

    public function authUpdateCurrentUserWithAccessToken(string $accessToken, array $attributes): array
    {
        if (trim($accessToken) === '') {
            throw new RuntimeException('Supabase kullanıcı oturumu bulunamadı.');
        }

        $res = $this->request('PUT', '/auth/v1/user', $attributes, [], $accessToken);
        return is_array($res['body']) ? $res['body'] : [];
    }

    public function authAdminCreateUser(string $email, string $password, array $userMetadata = []): array
    {
        $res = $this->request('POST', '/auth/v1/admin/users', [
            'email'         => $email,
            'password'      => $password,
            'email_confirm' => true,
            'user_metadata' => $userMetadata,
        ]);
        return is_array($res['body']) ? $res['body'] : [];
    }

    public function authAdminUpdateUser(string $uuid, array $attributes): array
    {
        $res = $this->request('PUT', '/auth/v1/admin/users/' . rawurlencode($uuid), $attributes);
        return is_array($res['body']) ? $res['body'] : [];
    }

    public function authAdminDeleteUser(string $uuid): bool
    {
        $this->request('DELETE', '/auth/v1/admin/users/' . rawurlencode($uuid));
        return true;
    }

    public function authAdminListUsers(): array
    {
        $res = $this->request('GET', '/auth/v1/admin/users');
        return $res['body']['users'] ?? [];
    }

    // =========================================================================
    // HTTP TRANSPORT
    // =========================================================================

    private function buildQueryString(array $params): string
    {
        $parts = [];
        foreach ($params as $key => $val) {
            if ($val === null || $val === '') {
                continue;
            }
            $parts[] = rawurlencode((string)$key) . '=' . rawurlencode((string)$val);
        }
        return implode('&', $parts);
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: mixed}
     */
    public function request(
        string $method,
        string $path,
        ?array $payload = null,
        array $extraHeaders = [],
        ?string $bearerToken = null
    ): array
    {
        if ($this->baseUrl === '' || $this->serviceKey === '') {
            throw new RuntimeException('Supabase yapılandırması eksik (.env içinde SUPABASE_URL ve SUPABASE_SERVICE_KEY kontrol edin).');
        }

        $url = $this->baseUrl . $path;
        $headers = [
            'apikey: ' . $this->serviceKey,
            'Authorization: Bearer ' . ($bearerToken ?? $this->serviceKey),
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        foreach ($extraHeaders as $h) {
            $headers[] = $h;
        }

        $jsonBody = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null;

        if (function_exists('curl_init')) {
            return $this->sendViaCurl($method, $url, $headers, $jsonBody);
        }

        return $this->sendViaStreams($method, $url, $headers, $jsonBody);
    }

    private function sendViaCurl(string $method, string $url, array $headers, ?string $jsonBody): array
    {
        $ch = curl_init($url);
        $responseHeaders = [];

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HEADERFUNCTION => function ($ch, $headerLine) use (&$responseHeaders) {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        if ($jsonBody !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
        }

        // Windows'ta php.ini'de curl.cainfo tanımlı değilse işletim sisteminin sertifika deposu kullanılır.
        // Sertifika doğrulaması kapatılmaz; yalnızca güvenilen kök sertifikaların kaynağı değişir.
        if (defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }

        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);

        if ($raw === false) {
            throw new RuntimeException('Supabase bağlantı hatası: ' . $err);
        }

        return $this->parseResponse($status, $responseHeaders, (string)$raw);
    }

    private function sendViaStreams(string $method, string $url, array $headers, ?string $jsonBody): array
    {
        $opts = [
            'http' => [
                'method'        => $method,
                'header'        => implode("\r\n", $headers),
                'content'       => $jsonBody ?? '',
                'ignore_errors' => true,
                'timeout'       => 15,
            ],
        ];
        $ctx = stream_context_create($opts);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            throw new RuntimeException('Supabase bağlantı hatası (stream).');
        }

        $status = 200;
        $responseHeaders = [];
        $headerLines = function_exists('http_get_last_response_headers')
            ? http_get_last_response_headers()
            : ($http_response_header ?? []);
        if (is_array($headerLines)) {
            foreach ($headerLines as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                    $status = (int)$m[1];
                } elseif (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($k))] = trim($v);
                }
            }
        }

        return $this->parseResponse($status, $responseHeaders, $raw);
    }

    private function parseResponse(int $status, array $headers, string $raw): array
    {
        $decoded = $raw !== '' ? json_decode($raw, true) : null;
        if ($status >= 400) {
            $msg = is_array($decoded)
                ? ($decoded['message'] ?? $decoded['msg'] ?? $decoded['error_description'] ?? $decoded['error'] ?? $raw)
                : $raw;
            throw new RuntimeException("Supabase Hatası ({$status}): " . (string)$msg, $status);
        }

        return [
            'status'  => $status,
            'headers' => $headers,
            'body'    => $decoded,
        ];
    }
}

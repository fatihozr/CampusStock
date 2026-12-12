<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\App;
use RuntimeException;

/**
 * Supabase REST (PostgREST) & Auth HTTP İstemcisi
 *
 * - Hem yeni `sb_secret_...` anahtar formatını hem de klasik JWT `service_role` anahtarını destekler.
 * - İstek içi önbellek aynı sorgunun tekrarlanmasını önler; seçilen katalog verileri oturumda kısa süre tutulur.
 * - Yazma işlemleri ilgili tablo önbelleğini temizler; canlı stok ve sipariş sorguları oturum önbelleğine alınmaz.
 */
final class SupabaseClient
{
    private const SESSION_CACHE_KEY = 'campusstock_supabase_select_cache';
    private const SESSION_CACHE_LIMIT = 40;
    private const MAX_SESSION_CACHE_TTL = 600;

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

    /**
     * Uygulamanın açılması için eksik ya da örnek değerde kalmış Supabase ayarlarının adları.
     * Değerler döndürülmez (gizli anahtar loga veya ekrana yazılmaz). Boş liste: yapılandırma tamam.
     *
     * @return list<string>
     */
    public static function missingSettings(): array
    {
        $missing = [];
        $url = trim((string)App::get('SUPABASE_URL', ''));
        if ($url === '' || str_contains($url, 'xxxxxxxxxxxx')) {
            $missing[] = 'SUPABASE_URL';
        }
        if (trim((string)App::get('SUPABASE_SERVICE_KEY', '')) === '') {
            $missing[] = 'SUPABASE_SERVICE_KEY';
        }
        return $missing;
    }

    public function clearCache(?string $prefix = null): void
    {
        if ($prefix === null) {
            $this->requestCache = [];
        } else {
            foreach (array_keys($this->requestCache) as $k) {
                if (str_starts_with($k, $prefix . ':')) {
                    unset($this->requestCache[$k]);
                }
            }
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        if ($prefix === null) {
            unset($_SESSION[self::SESSION_CACHE_KEY]);
            return;
        }

        $sessionCache = $_SESSION[self::SESSION_CACHE_KEY] ?? [];
        if (!is_array($sessionCache)) {
            $sessionCache = [];
        }
        foreach (array_keys($sessionCache) as $key) {
            if (str_starts_with((string)$key, $prefix . ':')) {
                unset($sessionCache[$key]);
            }
        }
        if ($sessionCache === []) {
            unset($_SESSION[self::SESSION_CACHE_KEY]);
        } else {
            $_SESSION[self::SESSION_CACHE_KEY] = $sessionCache;
        }
    }

    /**
     * PostgREST SELECT sorgusu
     *
     * @param string $table Tablo veya view adı
     * @param array<string, string|int|float> $query PostgREST sorgu parametreleri (select, order, limit, eq.vb.)
     * @param bool $useCache İstek içi önbellek kullanılsın mı
     * @param int $sessionCacheTtlSeconds Oturumda tutulacak süre; 0 ise oturum önbelleği kullanılmaz
     * @return array<int, array<string, mixed>>
     */
    public function select(
        string $table,
        array $query = ['select' => '*'],
        bool $useCache = true,
        int $sessionCacheTtlSeconds = 0
    ): array {
        if (!isset($query['select'])) {
            $query['select'] = '*';
        }
        $qs = $this->buildQueryString($query);
        $cacheKey = $table . ':' . hash('sha256', $qs);
        $sessionCacheTtlSeconds = min(self::MAX_SESSION_CACHE_TTL, max(0, $sessionCacheTtlSeconds));

        if ($useCache && array_key_exists($cacheKey, $this->requestCache)) {
            if ($sessionCacheTtlSeconds > 0) {
                $this->setSessionCache($cacheKey, $this->requestCache[$cacheKey], $sessionCacheTtlSeconds);
            }
            return $this->requestCache[$cacheKey];
        }

        if ($useCache && $sessionCacheTtlSeconds > 0) {
            $cachedRows = $this->getSessionCache($cacheKey);
            if ($cachedRows !== null) {
                $this->requestCache[$cacheKey] = $cachedRows;
                return $cachedRows;
            }
        }

        $res = $this->request('GET', '/rest/v1/' . rawurlencode($table) . ($qs !== '' ? '?' . $qs : ''));
        $data = is_array($res['body']) ? $res['body'] : [];

        if ($useCache) {
            $this->requestCache[$cacheKey] = $data;
            if ($sessionCacheTtlSeconds > 0) {
                $this->setSessionCache($cacheKey, $data, $sessionCacheTtlSeconds);
            }
        }

        return $data;
    }

    /** `in.(...)` süzgecinde bir istekteki en fazla kimlik; uzun listeler URL sınırını aşmasın. */
    public const IN_CHUNK_SIZE = 100;

    /** PostgREST'in tek yanıtta döndürdüğü en fazla satır (Supabase varsayılanı). */
    public const PAGE_SIZE = 1000;

    /**
     * Kimlik listesine göre okur; liste IN_CHUNK_SIZE'lık parçalara bölünür. Önbellek kullanılmaz.
     * Kimlik başına birden çok satır olabiliyorsa (ör. sipariş kalemleri) benzersiz bir sıralama
     * ($order) verilir; her parça sayfalanarak okunur ve 1000 satır sınırında kayıt kaybolmaz.
     *
     * @param list<int|string> $values
     * @return list<array<string, mixed>>
     */
    public function selectIn(string $table, string $columns, string $column, array $values, ?string $order = null): array
    {
        $rows = [];
        foreach (array_chunk(array_values(array_unique($values)), self::IN_CHUNK_SIZE) as $chunk) {
            $query = ['select' => $columns, $column => 'in.(' . implode(',', $chunk) . ')'];
            $part = $order !== null
                ? $this->selectAllPages($table, $query + ['order' => $order])
                : $this->select($table, $query, false);
            array_push($rows, ...$part);
        }
        return $rows;
    }

    /**
     * Tablonun tüm satırlarını PAGE_SIZE'lık sayfalarla okur; 1000 satır sınırında kayıt kaybolmaz.
     * Sorgu kararlı bir sıralama (order) içermelidir. TTL verilirse her sayfa oturum önbelleğinde
     * tutulur; $useRequestCache ile yalnızca istek içi önbellek kullanılır (select ile aynı kurallar,
     * tabloya yazınca temizlenir). İkisi de verilmezse önbellek kullanılmaz.
     *
     * @param array<string, string|int|float> $query
     * @return list<array<string, mixed>>
     */
    public function selectAllPages(string $table, array $query, int $sessionCacheTtlSeconds = 0, bool $useRequestCache = false): array
    {
        $rows = [];
        for ($offset = 0; ; $offset += self::PAGE_SIZE) {
            $page = $this->select(
                $table,
                $query + ['limit' => self::PAGE_SIZE, 'offset' => $offset],
                $useRequestCache || $sessionCacheTtlSeconds > 0,
                $sessionCacheTtlSeconds
            );
            array_push($rows, ...$page);
            if (count($page) < self::PAGE_SIZE) {
                return $rows;
            }
        }
    }

    /**
     * Tek kayıt getirir; yalnızca açıkça TTL verilirse oturumda saklar.
     */
    public function findOne(string $table, array $filters, string $select = '*', int $sessionCacheTtlSeconds = 0): ?array
    {
        $query = array_merge($filters, ['select' => $select, 'limit' => 1]);
        $rows = $this->select($table, $query, true, $sessionCacheTtlSeconds);
        return $rows[0] ?? null;
    }

    private function getSessionCache(string $cacheKey): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }

        $sessionCache = $_SESSION[self::SESSION_CACHE_KEY] ?? [];
        $entry = is_array($sessionCache) ? ($sessionCache[$cacheKey] ?? null) : null;
        if (
            !is_array($entry) ||
            !isset($entry['expires_at'], $entry['data']) ||
            (int)$entry['expires_at'] <= time() ||
            !is_array($entry['data'])
        ) {
            if (is_array($sessionCache)) {
                unset($sessionCache[$cacheKey]);
                if ($sessionCache === []) {
                    unset($_SESSION[self::SESSION_CACHE_KEY]);
                } else {
                    $_SESSION[self::SESSION_CACHE_KEY] = $sessionCache;
                }
            }
            return null;
        }

        return $entry['data'];
    }

    private function setSessionCache(string $cacheKey, array $data, int $ttlSeconds): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || $ttlSeconds <= 0) {
            return;
        }

        $sessionCache = $_SESSION[self::SESSION_CACHE_KEY] ?? [];
        if (!is_array($sessionCache)) {
            $sessionCache = [];
        }
        foreach ($sessionCache as $key => $entry) {
            if (
                !is_array($entry) ||
                !isset($entry['expires_at']) ||
                (int)$entry['expires_at'] <= time()
            ) {
                unset($sessionCache[$key]);
            }
        }

        while (count($sessionCache) >= self::SESSION_CACHE_LIMIT) {
            $oldestKey = null;
            $oldestExpiry = PHP_INT_MAX;
            foreach ($sessionCache as $key => $entry) {
                $expiry = (int)($entry['expires_at'] ?? 0);
                if ($expiry < $oldestExpiry) {
                    $oldestExpiry = $expiry;
                    $oldestKey = $key;
                }
            }
            if ($oldestKey === null) {
                break;
            }
            unset($sessionCache[$oldestKey]);
        }

        $sessionCache[$cacheKey] = [
            'expires_at' => time() + $ttlSeconds,
            'data'       => $data,
        ];
        $_SESSION[self::SESSION_CACHE_KEY] = $sessionCache;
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

    public function rpc(string $function, array $parameters): mixed
    {
        $res = $this->request('POST', '/rest/v1/rpc/' . rawurlencode($function), $parameters);
        return $res['body'];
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

    /** Yenileme token'ıyla yeni oturum alır. Supabase yenileme token'ını tek kullanımlık sayar. */
    public function authRefreshSession(string $refreshToken): array
    {
        $res = $this->request('POST', '/auth/v1/token?grant_type=refresh_token', [
            'refresh_token' => $refreshToken,
        ]);
        return is_array($res['body']) ? $res['body'] : [];
    }

    /** Oturum token'ının sahibi olan Auth kullanıcısı. Token geçersizse Supabase 401/403 döner (istisna). */
    public function authGetUser(string $accessToken): array
    {
        if (trim($accessToken) === '') {
            throw new RuntimeException('Supabase kullanıcı oturumu bulunamadı.');
        }
        $res = $this->request('GET', '/auth/v1/user', null, [], $accessToken);
        return is_array($res['body']) ? $res['body'] : [];
    }

    /** Yalnızca bu token'ın oturumunu kapatır (scope=local); kullanıcının diğer oturumları açık kalır. */
    public function authSignOut(string $accessToken): void
    {
        if (trim($accessToken) === '') {
            throw new RuntimeException('Supabase kullanıcı oturumu bulunamadı.');
        }
        $this->request('POST', '/auth/v1/logout?scope=local', null, [], $accessToken);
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
    ): array {
        $this->requireConfig();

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

        return $this->send($method, $url, $headers, $jsonBody);
    }

    /**
     * Supabase Storage'a dosya yükler (aynı yolda dosya varsa hata verir). Gövde JSON değil,
     * dosyanın kendisidir; içerik türünü çağıran belirler.
     */
    public function uploadObject(string $bucket, string $path, string $bytes, string $contentType): void
    {
        $this->requireConfig();
        $this->send('POST', $this->objectUrl($bucket, $path), [
            'apikey: ' . $this->serviceKey,
            'Authorization: Bearer ' . $this->serviceKey,
            'Content-Type: ' . $contentType,
            'x-upsert: false',
        ], $bytes);
    }

    public function deleteObject(string $bucket, string $path): void
    {
        $this->requireConfig();
        $this->send('DELETE', $this->objectUrl($bucket, $path), [
            'apikey: ' . $this->serviceKey,
            'Authorization: Bearer ' . $this->serviceKey,
        ], null);
    }

    /** Herkese açık depodaki dosyanın adresi (tarayıcı görseli buradan okur). */
    public function publicObjectUrl(string $bucket, string $path): string
    {
        return $this->baseUrl . '/storage/v1/object/public/' . rawurlencode($bucket) . '/' . $this->encodePath($path);
    }

    /** publicObjectUrl ile üretilmiş adresin depodaki yolu; bu depoya ait değilse null. */
    public function objectPathFromPublicUrl(string $bucket, string $url): ?string
    {
        $prefix = $this->baseUrl . '/storage/v1/object/public/' . rawurlencode($bucket) . '/';
        if ($this->baseUrl === '' || !str_starts_with($url, $prefix)) {
            return null;
        }
        $path = rawurldecode(substr($url, strlen($prefix)));
        return $path !== '' && !str_contains($path, '..') ? $path : null;
    }

    private function objectUrl(string $bucket, string $path): string
    {
        return $this->baseUrl . '/storage/v1/object/' . rawurlencode($bucket) . '/' . $this->encodePath($path);
    }

    private function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    private function requireConfig(): void
    {
        if ($this->baseUrl === '' || $this->serviceKey === '') {
            throw new RuntimeException('Supabase yapılandırması eksik (.env içinde SUPABASE_URL ve SUPABASE_SERVICE_KEY kontrol edin).');
        }
    }

    /** @param list<string> $headers */
    private function send(string $method, string $url, array $headers, ?string $body): array
    {
        if (function_exists('curl_init')) {
            return $this->sendViaCurl($method, $url, $headers, $body);
        }

        return $this->sendViaStreams($method, $url, $headers, $body);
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
            : $http_response_header;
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

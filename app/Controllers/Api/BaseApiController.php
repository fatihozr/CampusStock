<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Actor;
use App\Models\User;
use App\Services\CatalogRejected;
use App\Services\CatalogService;
use App\Services\StoreAccessService;
use DomainException;
use Throwable;

class BaseApiController
{
    /**
     * Send standard JSON response
     */
    protected function json(mixed $data, int $statusCode = 200): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        }

        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Standard Success Response
     */
    protected function success(mixed $data = null, string $message = 'İşlem başarılı', int $statusCode = 200): never
    {
        $response = [
            'success' => true,
            'message' => $message,
            'data'    => $data,
            'timestamp' => date('c')
        ];

        $this->json($response, $statusCode);
    }

    /**
     * Standard Error Response
     */
    protected function error(string $message = 'Bir hata oluştu', int $statusCode = 400, mixed $errors = null): never
    {
        $response = [
            'success' => false,
            'message' => $message,
            'errors'  => $errors,
            'timestamp' => date('c')
        ];

        $this->json($response, $statusCode);
    }

    /**
     * Parse incoming JSON request body or fallback to $_POST
     */
    protected function getJsonBody(): array
    {
        $input = file_get_contents('php://input');
        if (!empty($input)) {
            $decoded = json_decode($input, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $_POST;
    }

    /**
     * Get validated integer from parameter or $_GET
     */
    protected function getParamInt(mixed $val, ?string $key = null): int
    {
        if ($val !== null && is_numeric($val)) {
            return (int)$val;
        }
        if ($key !== null && isset($_GET[$key]) && is_numeric($_GET[$key])) {
            return (int)$_GET[$key];
        }
        return 0;
    }

    /**
     * Extract Bearer token from HTTP Authorization header
     */
    protected function getBearerToken(): ?string
    {
        // Merkezi CSRF korumasıyla aynı okuma: ikisi aynı token'ı görür.
        return \App\Helpers\CsrfGuard::bearerToken($_SERVER);
    }

    /**
     * Bearer token (Supabase Auth oturum token'ı) ya da PHP oturumundaki kullanıcı.
     * Token, CsrfGuard'la aynı yerde (BearerAuth) ve istek boyunca bir kez doğrulanır.
     */
    protected function getAuthUser(): ?array
    {
        $token = $this->getBearerToken();
        if ($token !== null) {
            $user = \App\Services\BearerAuth::user($token);
            if ($user !== null) {
                return $user;
            }
        }

        // Fallback to active PHP Session
        if (\App\Helpers\Auth::check()) {
            return \App\Helpers\Auth::user();
        }

        return null;
    }

    /**
     * Require authenticated user, exit with 401 if unauthorized
     */
    protected function requireAuthUser(): array
    {
        $user = $this->getAuthUser();
        if (!$user) {
            $token = $this->getBearerToken();
            // Token reddedilmedi ama doğrulanamadıysa 401 verilmez: istemci geçerli token'ını silmesin.
            if ($token !== null && \App\Services\BearerAuth::status($token) === \App\Services\BearerAuth::UNAVAILABLE) {
                $this->error(\App\Services\BearerAuth::MESSAGE_UNAVAILABLE, 502);
            }
            $this->error('Yetkisiz erişim. Lütfen geçerli bir Bearer token veya oturum ile giriş yapınız.', 401);
        }
        return $user;
    }

    /**
     * İşlemi yapan kullanıcı (yetki kontrolleri Service'lerde bununla yapılır). KAdmin atamaları
     * oturumdaki kopyadan değil depodan okunur: geri alınan atama bir sonraki istekte geçerli olur.
     */
    protected function actor(array $user): Actor
    {
        if (strtolower((string)($user['role_slug'] ?? '')) === 'kadmin') {
            return Actor::fromUser($user, (new User())->managerStoreIds((string)$user['id']));
        }
        return Actor::fromUser($user);
    }

    /**
     * Yönetim verisi için kırtasiye: ?store_id= istenirse o, yoksa Genel Admin'de tümü (null),
     * KAdmin'de ilk ataması. KAdmin atanmadığı bir kırtasiyeyi isterse 403.
     */
    protected function managedStoreId(array $user): ?int
    {
        $raw = $_GET['store_id'] ?? null;
        $requested = null;
        if ($raw !== null && $raw !== '') {
            $requested = is_string($raw) || is_int($raw) ? filter_var((string)$raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($requested === false) {
                $this->error('Geçersiz kırtasiye kimliği.', 400);
            }
        }
        try {
            return (new StoreAccessService())->managedStoreId($this->actor($user), $requested);
        } catch (DomainException $e) {
            $this->error($e->getMessage(), $e->getCode());
        }
    }

    protected function requireRoleUser(string|array $roles): array
    {
        $user = $this->requireAuthUser();
        $role = strtolower((string)($user['role_slug'] ?? ''));
        if (in_array($role, ['student', 'customer'], true)) {
            $role = 'uye';
        }

        $roles = is_array($roles) ? $roles : [$roles];
        $roles = array_map('strtolower', $roles);
        if (!in_array($role, $roles, true)) {
            $this->error('Bu işlem için yetkiniz bulunmamaktadır.', 403);
        }
        return $user;
    }

    /**
     * Kategori, üniversite ve kırtasiye yazma uçları için ortak akış: oturum (401), işlem ve
     * yetki CatalogService'te (403 KAdmin ve öğrenci), alan hataları 422, çakışma 409.
     *
     * @param callable(CatalogService, Actor): array<string, mixed> $write
     */
    protected function catalogWrite(callable $write, string $message, int $status = 200): never
    {
        $actor = $this->actor($this->requireAuthUser());
        try {
            $result = $write(new CatalogService(), $actor);
        } catch (CatalogRejected $e) {
            $this->error($e->getMessage(), $e->getCode(), $e->fieldErrors !== [] ? $e->fieldErrors : null);
        } catch (Throwable $e) {
            error_log('Katalog kaydı yazılamadı: ' . $e->getMessage());
            $this->error('Kayıt şu anda kaydedilemedi. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success($result, $message, $status);
    }

    /** Yol parametresindeki kayıt kimliği; geçersizse 400. */
    protected function requirePathId(mixed $id, string $message): int
    {
        $value = is_string($id) || is_int($id) ? filter_var((string)$id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($value === false) {
            $this->error($message, 400);
        }
        return $value;
    }

    /** Ürün kataloğu dışındaki, hiçbir rolün yapamadığı yazma işlemleri (teslim kodu, API'den stok). */
    protected function denyManagementWrite(): never
    {
        $this->requireAuthUser();
        $this->error('Yönetici hesapları yalnızca görüntüleme yetkisine sahiptir.', 403);
    }
}


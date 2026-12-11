<?php

namespace App\Helpers;

use App\Models\Role;
use App\Models\User;
use App\Services\SupabaseClient;

class Auth
{
    private const REMEMBER_COOKIE_NAME = 'campusstock_remember_token';
    private const SESSION_VERSION = 2;
    private static ?array $storeIdsCache = null;

    /**
     * Start session if not started
     */
    public static function init(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
    }

    /**
     * Check if user is logged in with valid session
     */
    public static function check(): bool
    {
        self::init();
        return isset($_SESSION['user'])
            && !empty($_SESSION['user']['id'])
            && (int)($_SESSION['user']['auth_version'] ?? 0) === self::SESSION_VERSION
            && in_array(strtolower((string)($_SESSION['user']['role_slug'] ?? '')), ['admin', 'kadmin', 'uye'], true);
    }

    /**
     * Get logged-in user data
     */
    public static function user(): ?array
    {
        self::init();
        return $_SESSION['user'] ?? null;
    }

    /**
     * Log in a user and set authenticated session
     */
    public static function login(array $user, bool $remember = false): void
    {
        self::init();
        self::$storeIdsCache = null;
        
        // Regenerate session ID for security against session fixation if headers not sent
        if (!headers_sent()) {
            session_regenerate_id(true);
        }

        $roleModel = new Role();
        $role = $roleModel->findBySlug(strtolower((string)($user['role_slug'] ?? '')));
        if ($role === null) {
            $role = $roleModel->findBySlug('uye');
        }

        $_SESSION['user'] = [
            'id'           => $user['id'],
            'username'     => $user['username'] ?? '',
            'email'        => $user['email'],
            'first_name'   => $user['first_name'] ?? 'Kullanıcı',
            'last_name'    => $user['last_name'] ?? '',
            'role_id'      => $role['id'],
            'role_slug'    => $role['slug'],
            'role_name'    => $role['name'],
            'kirtasiye_id' => $user['kirtasiye_id'] ?? null,
            'kirtasiye_ids'=> $user['kirtasiye_ids'] ?? (!empty($user['kirtasiye_id']) ? [(int)$user['kirtasiye_id']] : []),
            'universite_id'=> $user['universite_id'] ?? null,
            'auth_version' => self::SESSION_VERSION,
            'permissions'  => $role['permissions'],
            'title'        => $user['title'] ?? $role['name']
        ];

        if ($remember) {
            $token = bin2hex(random_bytes(32));
            setcookie(self::REMEMBER_COOKIE_NAME, $token, [
                'expires'  => time() + (30 * 24 * 60 * 60), // 30 days
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
    }

    /**
     * Log out current user and destroy all session data & cookies
     */
    public static function logout(): void
    {
        self::init();
        self::$storeIdsCache = null;
        unset($_SESSION['user']);

        if (isset($_COOKIE[self::REMEMBER_COOKIE_NAME])) {
            setcookie(self::REMEMBER_COOKIE_NAME, '', [
                'expires' => time() - 3600,
                'path'    => '/'
            ]);
        }
    }

    /**
     * Middleware: Require logged-in user, redirect to login if guest
     */
    public static function requireAuth(): void
    {
        if (!self::check()) {
            $_SESSION['flash_error'] = 'GÜVENLİK UYARISI: Lütfen önce sisteme kullanıcı adınız ve şifreniz ile giriş yapınız.';
            redirect('/login');
            exit;
        }
    }

    /**
     * Alias for requireAuth
     */
    public static function requireLogin(): void
    {
        self::requireAuth();
    }

    /**
     * Middleware: Require guest, redirect to dashboard if already logged in
     */
    public static function requireGuest(): void
    {
        if (self::check()) {
            redirect('/dashboard');
            exit;
        }
    }

    /**
     * Check if currently logged in user has permission for a module
     */
    public static function hasPermission(string $module): bool
    {
        if (!self::check()) return false;
        
        $user = self::user();
        if (empty($user)) return false;
        
        // Fetch fresh permissions from role model
        $roleModel = new Role();
        $role = $roleModel->findBySlug($user['role_slug'] ?? '');

        $permissions = $role['permissions'] ?? [];
        return in_array($module, $permissions, true);
    }

    /**
     * Check if currently logged in user is an Admin
     */
    public static function isAdmin(): bool
    {
        if (!self::check()) return false;
        $user = self::user();
        if (empty($user)) return false;
        return strtolower($user['role_slug'] ?? '') === 'admin';
    }

    /**
     * Check if currently logged in user is a general or stationery administrator.
     */
    public static function isManager(): bool
    {
        if (!self::check()) return false;
        $user = self::user();
        if (empty($user)) return false;
        $slug = strtolower($user['role_slug'] ?? '');
        return in_array($slug, ['admin', 'kadmin'], true);
    }

    public static function canWriteManagementData(): bool
    {
        return self::hasPermission('manage_catalog');
    }

    /**
     * Oturumdaki kullanıcı bu kırtasiyenin sipariş durumunu ve iade kararını yönetebilir mi.
     * Karar Actor::canManageOrders'tadır (rol yetkisi + kırtasiye ataması); burası yalnızca görünümler içindir.
     */
    public static function canManageOrders(?int $storeId): bool
    {
        return \App\Helpers\Actor::fromAuth()?->canManageOrders($storeId) ?? false;
    }

    public static function storeIds(): array
    {
        if (!self::hasRole('kadmin')) {
            return [];
        }
        if (self::$storeIdsCache !== null) {
            return self::$storeIdsCache;
        }

        $user = self::user() ?? [];
        if (SupabaseClient::isEnabled()) {
            $rows = SupabaseClient::getInstance()->select('kadmin', [
                'select'      => 'kirtasiye_id',
                'yonetici_id' => 'eq.' . (string)$user['id'],
            ], false);
            $storeIds = array_column($rows, 'kirtasiye_id');
        } else {
            $storeIds = $user['kirtasiye_ids'] ?? [];
            if (!is_array($storeIds)) {
                $storeIds = [$storeIds];
            }
            if ($storeIds === [] && !empty($user['kirtasiye_id'])) {
                $storeIds[] = $user['kirtasiye_id'];
            }
        }

        $storeIds = array_values(array_unique(array_filter(
            array_map('intval', $storeIds),
            fn(int $id): bool => $id > 0
        )));
        sort($storeIds, SORT_NUMERIC);
        self::$storeIdsCache = $storeIds;
        return self::$storeIdsCache;
    }

    public static function resolveStoreId(?int $requestedId = null): ?int
    {
        $storeIds = self::storeIds();
        if ($requestedId === null) {
            return $storeIds[0] ?? null;
        }

        return in_array($requestedId, $storeIds, true) ? $requestedId : null;
    }

    public static function requireAssignedStoreId(?int $requestedId = null): int
    {
        $storeId = self::resolveStoreId($requestedId);
        if ($storeId === null) {
            http_response_code(403);
            echo '403 - Bu kırtasiyeye erişim yetkiniz bulunmamaktadır.';
            exit;
        }

        return $storeId;
    }

    public static function canAdjustStoreStock(): bool
    {
        return self::hasRole('kadmin')
            && self::hasPermission('stocks')
            && self::storeIds() !== [];
    }

    /**
     * Check if currently logged in user has specific role by slug(s)
     */
    public static function hasRole(string|array $roles): bool
    {
        if (!self::check()) return false;
        $user = self::user();
        if (empty($user)) return false;
        $userRole = strtolower($user['role_slug'] ?? '');
        if (is_array($roles)) {
            $roles = array_map('strtolower', $roles);
            return in_array($userRole, $roles, true);
        }
        return $userRole === strtolower($roles);
    }

    /**
     * Middleware: Require specific module permission or redirect to dashboard with 403 error
     */
    public static function requirePermission(string $module): void
    {
        self::requireAuth();

        if (!self::hasPermission($module)) {
            $_SESSION['flash_error'] = 'YETKİSİZ ERİŞİM! Bu sayfayı (' . htmlspecialchars($module) . ') görüntüleme yetkiniz bulunmamaktadır!';
            redirect('/dashboard');
            exit;
        }
    }

    /**
     * Middleware: Require one of the specified roles or return HTTP 403.
     */
    public static function requireRole(string|array $roles): void
    {
        self::requireAuth();

        if (!self::hasRole($roles)) {
            http_response_code(403);
            echo '403 - Bu sayfaya erişim yetkiniz bulunmamaktadır.';
            exit;
        }
    }

    /**
     * Managers are read-only according to the requirements document.
     */
    public static function denyManagementWrite(): void
    {
        self::requireRole(['admin', 'kadmin']);
        http_response_code(403);
        echo '403 - Bu işlem için yetkiniz bulunmamaktadır.';
        exit;
    }
}

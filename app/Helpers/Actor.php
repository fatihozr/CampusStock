<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * İşlemi yapan kullanıcı. Controller oturumdan oluşturur, Service'ler parametre olarak alır;
 * böylece Service'ler $_SESSION okumadan yetki kontrolü yapar.
 */
final class Actor
{
    /**
     * @param list<int> $storeIds KAdmin'e atanmış kırtasiyeler
     * @param int|null $universityId öğrencinin seçtiği üniversite
     */
    public function __construct(
        public readonly string $id,
        public readonly string $role,
        public readonly array $storeIds = [],
        public readonly ?int $universityId = null
    ) {
    }

    /** Oturumdaki kullanıcıdan oluşturur; oturum yoksa null. */
    public static function fromAuth(): ?self
    {
        $user = Auth::user();
        if (!is_array($user) || !isset($user['id'])) {
            return null;
        }
        return self::fromUser($user, Auth::storeIds());
    }

    /**
     * API token'ı veya oturumdan gelen kullanıcı dizisinden oluşturur.
     *
     * @param array<string, mixed> $user
     * @param list<int>|null $storeIds verilmezse kullanıcı dizisindeki atamalar kullanılır
     */
    public static function fromUser(array $user, ?array $storeIds = null): self
    {
        $role = strtolower((string)($user['role_slug'] ?? ''));
        if (in_array($role, ['student', 'customer'], true)) {
            $role = 'uye';
        }
        if ($storeIds === null) {
            $raw = $user['store_ids'] ?? [];
            $storeIds = is_array($raw) ? $raw : [$raw];
        }
        $storeIds = array_values(array_filter(array_map('intval', $storeIds), fn (int $id): bool => $id > 0));

        $universityId = (int)($user['university_id'] ?? 0);

        return new self((string)$user['id'], $role, $storeIds, $universityId > 0 ? $universityId : null);
    }

    public function isStudent(): bool
    {
        return $this->role === 'uye';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isStoreManager(): bool
    {
        return $this->role === 'kadmin';
    }

    /** Genel Admin her kırtasiyeyi, KAdmin yalnızca atandıklarını yönetir. */
    public function canManageStore(?int $storeId): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        return $this->isStoreManager() && $storeId !== null && in_array($storeId, $this->storeIds, true);
    }

    /**
     * Sipariş durumu ve iade kararı yetkisinin tek kontrol noktası: rolün 'order_management'
     * yetkisi (Role) ve kırtasiye ataması birlikte aranır. Genel Admin her kırtasiyeyi, KAdmin
     * yalnızca atandıklarını yönetir; öğrenci hiçbirini.
     */
    public function canManageOrders(?int $storeId): bool
    {
        return $this->hasPermission('order_management') && $this->canManageStore($storeId);
    }

    /**
     * Stok giriş/çıkışı (Admin Hareket) yetkisinin tek kontrol noktası: rolün 'stocks' yetkisi ve
     * KAdmin'in o kırtasiyeye ataması birlikte aranır. Genel Admin stok hareketi yapmaz: alan
     * modelinde Admin Hareket'i KAdmin yapar ve admin_hareket satırı kadmin kaydına bağlıdır (K8).
     */
    public function canAdjustStock(?int $storeId): bool
    {
        return $this->isStoreManager()
            && $this->hasPermission('stocks')
            && $storeId !== null
            && in_array($storeId, $this->storeIds, true);
    }

    /**
     * Kategori, üniversite ve kırtasiye ekleme/düzenleme yetkisinin tek kontrol noktası: rolün
     * 'catalog' yetkisi (Role). Yalnızca Genel Admin'de vardır; KAdmin ve öğrenci yazamaz.
     * Ürün kataloğu panelden veya API'den yazılmaz (K10).
     */
    public function canManageCatalog(): bool
    {
        return $this->hasPermission('catalog');
    }

    /** Rolün yetki listesinde bu modül var mı (Role tek kaynak). */
    public function hasPermission(string $module): bool
    {
        $role = (new \App\Models\Role())->findBySlug($this->role);
        return in_array($module, $role['permissions'] ?? [], true);
    }

    /** RPC'lere gönderilecek yönetici kimliği: KAdmin için kendi kimliği, Genel Admin için null. */
    public function managerIdForRpc(): ?string
    {
        return $this->isStoreManager() ? $this->id : null;
    }
}

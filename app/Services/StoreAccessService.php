<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Actor;
use App\Models\Store;
use DomainException;

/**
 * Kim hangi kırtasiyeyi ve üniversiteyi görür; API controller'larının tek erişim noktası.
 * - Genel Admin: hepsi.
 * - KAdmin: atandığı kırtasiyelerin hepsi (yalnızca birincisi değil) ve onların üniversiteleri.
 * - Öğrenci: seçtiği üniversite ve oradaki kırtasiyeler.
 * DomainException kodu HTTP durumudur (403).
 */
final class StoreAccessService
{
    public function __construct(private readonly Store $stores = new Store())
    {
    }

    /** @param int|null $universityFilter yalnızca bu üniversitenin kırtasiyeleri */
    public function visibleStores(Actor $actor, ?int $universityFilter = null): array
    {
        if ($actor->isAdmin()) {
            return $this->stores->getAll($universityFilter);
        }
        if ($actor->isStoreManager()) {
            return array_values(array_filter(
                $this->stores->getAll($universityFilter),
                fn (array $store): bool => in_array((int)$store['id'], $actor->storeIds, true)
            ));
        }
        if ($actor->isStudent() && $actor->universityId !== null) {
            if ($universityFilter !== null && $universityFilter !== $actor->universityId) {
                return [];
            }
            return $this->stores->getAll($actor->universityId);
        }

        return [];
    }

    public function canViewStore(Actor $actor, array $store): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }
        if ($actor->isStoreManager()) {
            return $actor->canManageStore((int)$store['id']);
        }

        return $actor->isStudent()
            && $actor->universityId !== null
            && $actor->universityId === (int)($store['university_id'] ?? 0);
    }

    /** @return list<int>|null görebildiği üniversiteler; null: hepsi (Genel Admin) */
    public function visibleUniversityIds(Actor $actor): ?array
    {
        if ($actor->isAdmin()) {
            return null;
        }
        if ($actor->isStudent()) {
            return $actor->universityId !== null ? [$actor->universityId] : [];
        }
        if ($actor->isStoreManager()) {
            $ids = array_map(
                fn (array $store): int => (int)($store['university_id'] ?? 0),
                $this->visibleStores($actor)
            );
            return array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));
        }

        return [];
    }

    public function canViewUniversity(Actor $actor, int $universityId): bool
    {
        $ids = $this->visibleUniversityIds($actor);
        return $ids === null || in_array($universityId, $ids, true);
    }

    /**
     * Yönetim verisi (ürün, rapor) için kırtasiye seçimi.
     * Genel Admin: istenen kırtasiye ya da null (tümü). KAdmin: istenen atanmış kırtasiye,
     * istenmediyse ilk ataması; atanmamış bir kırtasiye istenirse 403.
     */
    public function managedStoreId(Actor $actor, ?int $requestedStoreId): ?int
    {
        if ($actor->isAdmin()) {
            return $requestedStoreId;
        }
        if (!$actor->isStoreManager()) {
            throw new DomainException('Bu işlem için yetkiniz bulunmamaktadır.', 403);
        }
        if ($actor->storeIds === []) {
            throw new DomainException('Bu Kırtasiye Yöneticisine kırtasiye atanmamış.', 403);
        }
        if ($requestedStoreId !== null && !$actor->canManageStore($requestedStoreId)) {
            throw new DomainException('Bu kırtasiyeye erişim yetkiniz bulunmamaktadır.', 403);
        }

        return $requestedStoreId ?? $actor->storeIds[0];
    }
}

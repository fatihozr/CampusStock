<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Store;
use App\Models\University;

/**
 * Herkese açık ana sayfanın verisi: kırtasiyesi olan üniversiteler ve kırtasiyeleri.
 * Yalnızca okur; ziyaretçiye kırtasiyenin adı, adresi ve çalışma saatleri gösterilir
 * (vergi numarası gibi iç bilgiler sayfaya taşınmaz).
 */
final class HomeService
{
    public function __construct(
        private readonly University $universities = new University(),
        private readonly Store $stores = new Store(),
    ) {
    }

    /**
     * @return array{
     *     campuses: list<array{id: int, name: string, stores: list<array{id: int, name: string, address: string|null, opens_at: string|null, closes_at: string|null}>}>,
     *     store_count: int
     * } kırtasiyesi olmayan üniversite listelenmez; üniversiteler ve kırtasiyeler ada göre sıralıdır
     */
    public function overview(): array
    {
        $storesByUniversity = [];
        foreach ($this->stores->getAll() as $store) {
            $universityId = $store['university_id'] ?? null;
            if ($universityId === null) {
                continue;
            }
            $storesByUniversity[(int)$universityId][] = [
                'id'        => (int)$store['id'],
                'name'      => (string)$store['name'],
                'address'   => $store['address'] ?? null,
                'opens_at'  => $store['opens_at'] ?? null,
                'closes_at' => $store['closes_at'] ?? null,
            ];
        }

        $campuses = [];
        $storeCount = 0;
        foreach ($this->universities->getAll() as $university) {
            $stores = $storesByUniversity[(int)$university['id']] ?? [];
            if ($stores === []) {
                continue;
            }
            usort($stores, self::byName(...));
            $campuses[] = ['id' => (int)$university['id'], 'name' => (string)$university['name'], 'stores' => $stores];
            $storeCount += count($stores);
        }
        usort($campuses, self::byName(...));

        return ['campuses' => $campuses, 'store_count' => $storeCount];
    }

    /**
     * Türkçe alfabeye göre ad karşılaştırması (intl yoksa küçük harfe çevrilmiş ad).
     *
     * @param array{name: string} $a
     * @param array{name: string} $b
     */
    private static function byName(array $a, array $b): int
    {
        static $collator = null;
        $collator ??= class_exists(\Collator::class) ? new \Collator('tr_TR') : false;
        return $collator instanceof \Collator
            ? (int)$collator->compare($a['name'], $b['name'])
            : strcmp(mb_strtolower($a['name'], 'UTF-8'), mb_strtolower($b['name'], 'UTF-8'));
    }
}

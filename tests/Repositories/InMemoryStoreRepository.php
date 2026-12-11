<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\StoreRepository;

/** Testler için bellek içi kırtasiye verisi. */
final class InMemoryStoreRepository implements StoreRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function findAll(?int $universityId = null): array
    {
        $rows = [];
        foreach ($this->db->stores as $store) {
            if ($universityId === null || $store['university_id'] === $universityId) {
                $rows[] = $this->formatRow($store);
            }
        }
        return $rows;
    }

    public function find(int $id): ?array
    {
        return isset($this->db->stores[$id]) ? $this->formatRow($this->db->stores[$id]) : null;
    }

    public function create(array $store): array
    {
        $id = InMemoryData::nextId($this->db->stores);
        $this->db->stores[$id] = ['id' => $id] + $store;
        return $this->formatRow($this->db->stores[$id]);
    }

    /** @return array<string, mixed> */
    private function formatRow(array $s): array
    {
        $univId = $s['university_id'];
        return [
            'id'              => $s['id'],
            'university_id'   => $univId,
            'university_name' => $univId !== null
                ? ($this->db->universities[$univId]['name'] ?? 'Üniversite #' . $univId)
                : 'Bağımsız Şube',
            'name'            => $s['name'],
            'address'         => $s['address'],
            'phone'           => $s['phone'],
            'tax_number'      => $s['tax_number'],
            'opens_at'        => $s['opens_at'],
            'closes_at'       => $s['closes_at'],
            'is_active'       => 1,
        ];
    }
}

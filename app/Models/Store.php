<?php

declare(strict_types=1);

namespace App\Models;

use App\Repositories\Repositories;
use App\Repositories\StoreRepository;

/**
 * Kampüs kırtasiyeleri. Veri erişimi StoreRepository'dedir.
 */
class Store
{
    private StoreRepository $repository;

    public function __construct(?StoreRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::stores();
    }

    public function getAll(?int $universityId = null, bool $onlyActive = true): array
    {
        $rows = $this->repository->findAll($universityId);
        if ($onlyActive) {
            $rows = array_values(array_filter($rows, fn(array $r): bool => (int)$r['is_active'] === 1));
        }
        return $rows;
    }

    public function find(int $id): ?array
    {
        return $this->repository->find($id);
    }

    public function store(array $data): array
    {
        return $this->repository->create([
            'university_id' => !empty($data['university_id']) ? (int)$data['university_id'] : null,
            'name'          => trim((string)($data['name'] ?? '')),
            'address'       => trim((string)($data['address'] ?? '')),
            'phone'         => trim((string)($data['phone'] ?? '')),
            'tax_number'    => trim((string)($data['tax_number'] ?? '')),
            'opens_at'      => trim((string)($data['opens_at'] ?? '08:30')),
            'closes_at'     => trim((string)($data['closes_at'] ?? '19:00')),
        ]);
    }

    public function getStoreProducts(int $storeId, array $filters = []): array
    {
        $filters['store_id'] = $storeId;
        return (new Product())->getAll($filters);
    }
}

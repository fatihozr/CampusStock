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

    public function getAll(?int $universityId = null): array
    {
        return $this->repository->findAll($universityId);
    }

    public function find(int $id): ?array
    {
        return $this->repository->find($id);
    }

    /** Doğrulama ve yetki CatalogService'tedir. */
    public function create(array $data): array
    {
        return $this->repository->create(self::normalize($data));
    }

    /** @return array<string, mixed>|null kırtasiye yoksa null */
    public function update(int $id, array $data): ?array
    {
        return $this->repository->update($id, self::normalize($data));
    }

    /** @throws \App\Repositories\RecordInUse stok, sipariş veya yönetici kaydı varsa */
    public function delete(int $id): void
    {
        $this->repository->delete($id);
    }

    /** @return array{university_id: int|null, name: string, address: string|null, phone: string|null, tax_number: string|null, opens_at: string|null, closes_at: string|null} */
    private static function normalize(array $data): array
    {
        return [
            'university_id' => !empty($data['university_id']) ? (int)$data['university_id'] : null,
            'name'          => trim((string)($data['name'] ?? '')),
            'address'       => self::nullIfEmpty($data['address'] ?? null),
            'phone'         => self::nullIfEmpty($data['phone'] ?? null),
            'tax_number'    => self::nullIfEmpty($data['tax_number'] ?? null),
            'opens_at'      => self::nullIfEmpty($data['opens_at'] ?? null),
            'closes_at'     => self::nullIfEmpty($data['closes_at'] ?? null),
        ];
    }

    public function getStoreProducts(int $storeId, array $filters = []): array
    {
        $filters['store_id'] = $storeId;
        return (new Product())->getAll($filters);
    }

    private static function nullIfEmpty(mixed $value): ?string
    {
        $text = trim((string)$value);
        return $text !== '' ? $text : null;
    }
}

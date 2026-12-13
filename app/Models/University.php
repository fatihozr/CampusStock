<?php

declare(strict_types=1);

namespace App\Models;

use App\Repositories\Repositories;
use App\Repositories\UniversityRepository;

/**
 * Üniversiteler. Veri erişimi UniversityRepository'dedir.
 */
class University
{
    private UniversityRepository $repository;

    public function __construct(?UniversityRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::universities();
    }

    public function getAll(): array
    {
        return $this->repository->findAll();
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

    /** @return array<string, mixed>|null üniversite yoksa null */
    public function update(int $id, array $data): ?array
    {
        return $this->repository->update($id, self::normalize($data));
    }

    /** @throws \App\Repositories\RecordInUse kırtasiyesi veya öğrencisi varsa */
    public function delete(int $id): void
    {
        $this->repository->delete($id);
    }

    /** @return array{name: string, city: string, address: string|null, phone: string|null} */
    private static function normalize(array $data): array
    {
        return [
            'name'    => trim((string)($data['name'] ?? '')),
            'city'    => trim((string)($data['city'] ?? '')),
            'address' => trim((string)($data['address'] ?? '')) ?: null,
            'phone'   => trim((string)($data['phone'] ?? '')) ?: null,
        ];
    }
}

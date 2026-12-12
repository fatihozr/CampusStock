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

    public function store(array $data): array
    {
        return $this->repository->create([
            'name'    => trim((string)($data['name'] ?? '')),
            'city'    => trim((string)($data['city'] ?? '')),
            'address' => trim((string)($data['address'] ?? '')) ?: null,
            'phone'   => trim((string)($data['phone'] ?? '')) ?: null,
        ]);
    }
}

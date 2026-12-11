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

    public function getAll(bool $onlyActive = true): array
    {
        $rows = $this->repository->findAll();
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
            'name'    => trim((string)($data['name'] ?? '')),
            'city'    => trim((string)($data['city'] ?? '')),
            'address' => trim((string)($data['address'] ?? '')),
            'phone'   => trim((string)($data['phone'] ?? '')),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Repositories\CategoryRepository;
use App\Repositories\Repositories;

/**
 * Ürün kategorileri. Veri erişimi CategoryRepository'dedir.
 */
class Category
{
    private CategoryRepository $repository;

    public function __construct(?CategoryRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::categories();
    }

    public function getAll(): array
    {
        return $this->repository->findAll();
    }

    public function find(int $id): ?array
    {
        return $this->repository->find($id);
    }

    public function store(array $data): int
    {
        return $this->create($data);
    }

    public function create(array $data): int
    {
        $name = trim((string)($data['name'] ?? ''));
        return $this->repository->create($name !== '' ? $name : 'Yeni Kategori');
    }
}

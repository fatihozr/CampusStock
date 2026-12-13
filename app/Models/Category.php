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

    /** Doğrulama ve yetki CatalogService'tedir; ad burada yalnızca kırpılır. */
    public function create(string $name): int
    {
        return $this->repository->create(trim($name));
    }

    /** @return array<string, mixed>|null kategori yoksa null */
    public function update(int $id, string $name): ?array
    {
        return $this->repository->update($id, trim($name));
    }

    /** @throws \App\Repositories\RecordInUse kategoride ürün varsa */
    public function delete(int $id): void
    {
        $this->repository->delete($id);
    }
}

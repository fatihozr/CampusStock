<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\StoreApplicationRepository;

/** Testler için bellek içi kırtasiye başvuruları; boş başlar. */
final class InMemoryStoreApplicationRepository implements StoreApplicationRepository
{
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    public function findAll(): array
    {
        $rows = array_values($this->rows);
        usort($rows, static fn (array $a, array $b): int => $b['id'] <=> $a['id']);
        return $rows;
    }

    public function find(int $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    public function create(array $application): array
    {
        $id = $this->rows === [] ? 1 : max(array_keys($this->rows)) + 1;
        $this->rows[$id] = ['id' => $id] + $application + ['created_at' => date('Y-m-d H:i:s')];
        return $this->rows[$id];
    }

    public function update(int $id, array $changes): ?array
    {
        if (!isset($this->rows[$id])) {
            return null;
        }
        unset($changes['id']);
        $this->rows[$id] = array_merge($this->rows[$id], $changes);
        return $this->rows[$id];
    }

    public function delete(int $id): bool
    {
        $found = isset($this->rows[$id]);
        unset($this->rows[$id]);
        return $found;
    }
}

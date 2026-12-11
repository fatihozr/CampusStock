<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\CategoryRepository;

/** Testler için bellek içi kategori verisi. */
final class InMemoryCategoryRepository implements CategoryRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function findAll(): array
    {
        $counts = array_count_values(array_column($this->db->products, 'category_id'));
        $rows = [];
        foreach ($this->db->categories as $id => $category) {
            $row = $this->formatRow($category);
            $row['product_count'] = $counts[$id] ?? 0;
            $rows[] = $row;
        }
        return $rows;
    }

    public function find(int $id): ?array
    {
        return isset($this->db->categories[$id]) ? $this->formatRow($this->db->categories[$id]) : null;
    }

    public function create(string $name): int
    {
        $id = InMemoryData::nextId($this->db->categories);
        $this->db->categories[$id] = ['id' => $id, 'name' => $name, 'description' => ''];
        return $id;
    }

    /** @return array{id: int, name: string, slug: string, description: string} */
    private function formatRow(array $c): array
    {
        return [
            'id'          => $c['id'],
            'name'        => $c['name'],
            'slug'        => strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $c['name']), '-')),
            'description' => $c['description'],
        ];
    }
}

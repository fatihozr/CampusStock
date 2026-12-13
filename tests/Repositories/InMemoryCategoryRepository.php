<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\CategoryRepository;
use App\Repositories\RecordInUse;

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
        $this->assertUniqueName($name, null);
        $id = InMemoryData::nextId($this->db->categories);
        $this->db->categories[$id] = ['id' => $id, 'name' => $name];
        return $id;
    }

    public function update(int $id, string $name): ?array
    {
        if (!isset($this->db->categories[$id])) {
            return null;
        }
        $this->assertUniqueName($name, $id);
        $this->db->categories[$id]['name'] = $name;
        return $this->formatRow($this->db->categories[$id]);
    }

    /** Veritabanındaki yabancı anahtar gibi: ürünü olan kategori silinmez. */
    public function delete(int $id): void
    {
        if (in_array($id, array_column($this->db->products, 'category_id'), true)) {
            throw new RecordInUse('Kategoride ürün var.', 409);
        }
        unset($this->db->categories[$id]);
    }

    /** Supabase'deki UNIQUE (kategori_adi) kısıtı: PostgREST'in 409 hatasını taklit eder. */
    private function assertUniqueName(string $name, ?int $exceptId): void
    {
        foreach ($this->db->categories as $id => $category) {
            if ($id !== $exceptId && $category['name'] === $name) {
                throw new \RuntimeException('Supabase Hatası (409): duplicate key value violates unique constraint "kategori_kategori_adi_key"', 409);
            }
        }
    }

    /** @return array{id: int, name: string, slug: string} */
    private function formatRow(array $c): array
    {
        return [
            'id'          => $c['id'],
            'name'        => $c['name'],
            'slug'        => strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $c['name']), '-')),
        ];
    }
}

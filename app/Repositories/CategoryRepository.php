<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Kategori (kategori) veri erişimi.
 *
 * Kategori satırı: id, name, slug, description; findAll ayrıca product_count döndürür.
 */
interface CategoryRepository
{
    /**
     * Kategoriler, id'ye göre artan sırada; her birinde ürün sayısı (product_count).
     *
     * @return list<array<string, mixed>>
     */
    public function findAll(): array;

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array;

    public function create(string $name): int;

    /** @return array<string, mixed>|null güncellenen satır; kategori yoksa null */
    public function update(int $id, string $name): ?array;

    /**
     * Kategoriyi siler; satır yoksa hiçbir şey yapmaz.
     *
     * @throws RecordInUse kategoride ürün varsa (veritabanındaki yabancı anahtar silmeyi reddeder)
     */
    public function delete(int $id): void;
}

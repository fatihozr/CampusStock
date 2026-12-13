<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;
use RuntimeException;

/**
 * Kategori verisi Supabase'de: kategori (kategori_id, kategori_adi); ürün sayısı urun'dan.
 */
final class SupabaseCategoryRepository implements CategoryRepository
{
    private const CATEGORY_CACHE_TTL = 300;
    private const PRODUCT_CACHE_TTL = 60;

    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function findAll(): array
    {
        $sb = $this->client();
        $cats = $sb->selectAllPages('kategori', [
            'select' => 'kategori_id,kategori_adi',
            'order'  => 'kategori_id.asc',
        ], self::CATEGORY_CACHE_TTL);
        // Sayfalı okunur; ürün sayısı 1000'i geçince sayım eksik kalmaz.
        $products = $sb->selectAllPages(
            'urun',
            ['select' => 'urun_id,kategori_id', 'order' => 'urun_id.asc'],
            self::PRODUCT_CACHE_TTL
        );

        $counts = [];
        foreach ($products as $p) {
            $cid = (int)($p['kategori_id'] ?? 0);
            $counts[$cid] = ($counts[$cid] ?? 0) + 1;
        }

        return array_map(function (array $c) use ($counts): array {
            $row = $this->formatRow($c);
            $row['product_count'] = $counts[$row['id']] ?? 0;
            return $row;
        }, $cats);
    }

    public function find(int $id): ?array
    {
        $c = $this->client()->findOne(
            'kategori',
            ['kategori_id' => 'eq.' . $id],
            'kategori_id,kategori_adi',
            self::CATEGORY_CACHE_TTL
        );
        return $c ? $this->formatRow($c) : null;
    }

    public function create(string $name): int
    {
        $inserted = $this->client()->insert('kategori', ['kategori_adi' => $name]);
        $row = $inserted[0] ?? $inserted;
        return (int)($row['kategori_id'] ?? 0);
    }

    public function update(int $id, string $name): ?array
    {
        $updated = $this->client()->update('kategori', ['kategori_id' => 'eq.' . $id], ['kategori_adi' => $name]);
        $row = $updated[0] ?? null;
        return is_array($row) ? $this->formatRow($row) : null;
    }

    public function delete(int $id): void
    {
        try {
            $this->client()->delete('kategori', ['kategori_id' => 'eq.' . $id]);
        } catch (RuntimeException $e) {
            // PostgREST yabancı anahtar ihlalini (23503) 409 ile bildirir: kategoride ürün var.
            if ($e->getCode() === 409) {
                throw new RecordInUse('Kategoride ürün var.', 409, $e);
            }
            throw $e;
        }
    }

    /** @return array{id: int, name: string, slug: string} */
    private function formatRow(array $c): array
    {
        $name = trim((string)($c['kategori_adi'] ?? ''));
        return [
            'id'          => (int)$c['kategori_id'],
            'name'        => $name,
            'slug'        => strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')),
        ];
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

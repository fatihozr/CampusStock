<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;
use RuntimeException;

/**
 * Üniversite verisi Supabase'de: universite (universite_id, ad, il, adres, telefon).
 */
final class SupabaseUniversityRepository implements UniversityRepository
{
    private const CACHE_TTL = 300;
    private const COLUMNS = 'universite_id,ad,il,adres,telefon';

    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function findAll(): array
    {
        $rows = $this->client()->select('universite', [
            'select' => self::COLUMNS,
            'order'  => 'universite_id.asc',
        ], true, self::CACHE_TTL);

        return array_map([$this, 'formatRow'], $rows);
    }

    public function find(int $id): ?array
    {
        $row = $this->client()->findOne('universite', [
            'universite_id' => 'eq.' . $id,
        ], self::COLUMNS, self::CACHE_TTL);
        return $row ? $this->formatRow($row) : null;
    }

    public function create(array $university): array
    {
        $inserted = $this->client()->insert('universite', self::toColumns($university));

        return $this->formatRow($inserted[0] ?? $inserted);
    }

    public function update(int $id, array $university): ?array
    {
        $updated = $this->client()->update('universite', ['universite_id' => 'eq.' . $id], self::toColumns($university));
        $row = $updated[0] ?? null;
        return is_array($row) ? $this->formatRow($row) : null;
    }

    public function delete(int $id): void
    {
        try {
            $this->client()->delete('universite', ['universite_id' => 'eq.' . $id]);
        } catch (RuntimeException $e) {
            // PostgREST yabancı anahtar ihlalini (23503) 409 ile bildirir: kırtasiyesi veya öğrencisi var.
            if ($e->getCode() === 409) {
                throw new RecordInUse('Üniversitenin kırtasiyesi veya öğrencisi var.', 409, $e);
            }
            throw $e;
        }
    }

    /**
     * @param array{name: string, city: string, address: string|null, phone: string|null} $university
     * @return array<string, string|null>
     */
    private static function toColumns(array $university): array
    {
        return [
            'ad'      => $university['name'],
            'il'      => $university['city'],
            'adres'   => $university['address'],
            'telefon' => $university['phone'],
        ];
    }

    /** @return array<string, mixed> */
    private function formatRow(array $r): array
    {
        return [
            'id'      => (int)($r['universite_id'] ?? 0),
            'name'    => (string)($r['ad'] ?? ''),
            'city'    => (string)($r['il'] ?? ''),
            'address' => self::nullIfEmpty($r['adres'] ?? null),
            'phone'   => self::nullIfEmpty($r['telefon'] ?? null),
        ];
    }

    private static function nullIfEmpty(mixed $value): ?string
    {
        $text = trim((string)$value);
        return $text !== '' ? $text : null;
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

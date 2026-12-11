<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;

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
        $inserted = $this->client()->insert('universite', [
            'ad'      => $university['name'],
            'il'      => $university['city'],
            'adres'   => $university['address'],
            'telefon' => $university['phone'],
        ]);

        return $this->formatRow($inserted[0] ?? $inserted);
    }

    /** @return array<string, mixed> */
    private function formatRow(array $r): array
    {
        $name = (string)($r['ad'] ?? '');
        return [
            'id'        => (int)($r['universite_id'] ?? 0),
            'name'      => $name,
            'city'      => (string)($r['il'] ?? ''),
            'address'   => (string)($r['adres'] ?? ''),
            'phone'     => (string)($r['telefon'] ?? ''),
            'code'      => strtoupper(substr((string)preg_replace('/[^A-Za-z]/', '', $name), 0, 4) ?: 'UNV'),
            'is_active' => 1,
        ];
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

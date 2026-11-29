<?php

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;

class University
{
    private const TABLE = 'universities';
    private const CACHE_TTL = 300;

    public function getAll(bool $onlyActive = true): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            if ($onlyActive) {
                return array_values(array_filter($rows, fn($r) => (int)($r['is_active'] ?? 1) === 1));
            }
            return $rows;
        }

        $rows = SupabaseClient::getInstance()->select('universite', [
            'select' => 'universite_id,ad,il,adres,telefon',
            'order'  => 'universite_id.asc',
        ], true, self::CACHE_TTL);

        return array_map([$this, 'formatRow'], $rows);
    }

    public function find(int $id): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            return MockDataService::find(self::TABLE, $id);
        }

        $row = SupabaseClient::getInstance()->findOne('universite', [
            'universite_id' => 'eq.' . $id,
        ], 'universite_id,ad,il,adres,telefon', self::CACHE_TTL);
        return $row ? $this->formatRow($row) : null;
    }

    public function store(array $data): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);
            $new = [
                'id'        => $newId,
                'name'      => trim($data['name'] ?? ''),
                'city'      => trim($data['city'] ?? ''),
                'address'   => trim($data['address'] ?? ''),
                'phone'     => trim($data['phone'] ?? ''),
                'code'      => strtoupper(trim($data['code'] ?? 'UNV')),
                'is_active' => 1
            ];
            $rows[] = $new;
            MockDataService::saveAll(self::TABLE, $rows);
            return $new;
        }

        $inserted = SupabaseClient::getInstance()->insert('universite', [
            'ad'      => trim((string)($data['name'] ?? $data['ad'] ?? '')),
            'il'      => trim((string)($data['city'] ?? $data['il'] ?? '')),
            'adres'   => trim((string)($data['address'] ?? $data['adres'] ?? '')),
            'telefon' => trim((string)($data['phone'] ?? $data['telefon'] ?? '')),
        ]);

        $row = $inserted[0] ?? $inserted;
        return $this->formatRow($row);
    }

    private function formatRow(array $r): array
    {
        $id = (int)($r['universite_id'] ?? $r['id'] ?? 0);
        $name = (string)($r['ad'] ?? $r['name'] ?? '');
        return [
            'id'            => $id,
            'universite_id' => $id,
            'name'          => $name,
            'ad'            => $name,
            'city'          => (string)($r['il'] ?? $r['city'] ?? ''),
            'il'            => (string)($r['il'] ?? $r['city'] ?? ''),
            'address'       => (string)($r['adres'] ?? $r['address'] ?? ''),
            'adres'         => (string)($r['adres'] ?? $r['address'] ?? ''),
            'phone'         => (string)($r['telefon'] ?? $r['phone'] ?? ''),
            'telefon'       => (string)($r['telefon'] ?? $r['phone'] ?? ''),
            'code'          => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 4) ?: 'UNV'),
            'is_active'     => 1,
        ];
    }
}

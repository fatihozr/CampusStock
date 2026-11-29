<?php

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;

class Store
{
    private const TABLE = 'stores';
    private const STORE_CACHE_TTL = 60;
    private const UNIVERSITY_CACHE_TTL = 300;

    public function getAll(?int $universityId = null, bool $onlyActive = true): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $filtered = [];

            foreach ($rows as $row) {
                if ($universityId !== null && (int)($row['university_id'] ?? 0) !== $universityId) {
                    continue;
                }
                if ($onlyActive && (int)($row['is_active'] ?? 1) !== 1) {
                    continue;
                }
                $filtered[] = $row;
            }

            return $filtered;
        }

        $sb = SupabaseClient::getInstance();
        $query = [
            'select' => 'kirtasiye_id,universite_id,ad,adres,telefon,vergi_no,calisma_saatleri',
            'order'  => 'kirtasiye_id.asc',
        ];
        if ($universityId !== null) {
            $query['universite_id'] = 'eq.' . $universityId;
        }

        $rows = $sb->select('kirtasiye', $query, true, self::STORE_CACHE_TTL);
        $univs = $sb->select('universite', ['select' => 'universite_id,ad'], true, self::UNIVERSITY_CACHE_TTL);
        $univMap = [];
        foreach ($univs as $u) {
            $univMap[(int)$u['universite_id']] = $u['ad'] ?? '';
        }

        return array_map(fn($r) => $this->formatRow($r, $univMap), $rows);
    }

    public function find(int $id): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            return MockDataService::find(self::TABLE, $id);
        }

        $sb = SupabaseClient::getInstance();
        $row = $sb->findOne(
            'kirtasiye',
            ['kirtasiye_id' => 'eq.' . $id],
            'kirtasiye_id,universite_id,ad,adres,telefon,vergi_no,calisma_saatleri',
            self::STORE_CACHE_TTL
        );
        if (!$row) {
            return null;
        }

        $univMap = [];
        if (!empty($row['universite_id'])) {
            $u = $sb->findOne(
                'universite',
                ['universite_id' => 'eq.' . (int)$row['universite_id']],
                '*',
                self::UNIVERSITY_CACHE_TTL
            );
            if ($u) {
                $univMap[(int)$u['universite_id']] = $u['ad'] ?? '';
            }
        }
        return $this->formatRow($row, $univMap);
    }

    public function store(array $data): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);
            $univId = (int)($data['university_id'] ?? 1);
            $univ = MockDataService::find('universities', $univId);

            $new = [
                'id'              => $newId,
                'university_id'   => $univId,
                'university_name' => $univ['name'] ?? 'Üniversite',
                'name'            => trim($data['name'] ?? ''),
                'address'         => trim($data['address'] ?? ''),
                'phone'           => trim($data['phone'] ?? ''),
                'tax_number'      => trim($data['tax_number'] ?? ''),
                'opens_at'        => $data['opens_at'] ?? '08:30',
                'closes_at'       => $data['closes_at'] ?? '19:00',
                'is_active'       => 1
            ];
            $rows[] = $new;
            MockDataService::saveAll(self::TABLE, $rows);
            return $new;
        }

        $opens = trim((string)($data['opens_at'] ?? '08:30'));
        $closes = trim((string)($data['closes_at'] ?? '19:00'));
        $hours = trim((string)($data['calisma_saatleri'] ?? ($opens . ' - ' . $closes)));
        $univId = !empty($data['university_id']) ? (int)$data['university_id'] : (!empty($data['universite_id']) ? (int)$data['universite_id'] : null);

        $inserted = SupabaseClient::getInstance()->insert('kirtasiye', [
            'ad'               => trim((string)($data['name'] ?? $data['ad'] ?? '')),
            'adres'            => trim((string)($data['address'] ?? $data['adres'] ?? '')),
            'telefon'          => trim((string)($data['phone'] ?? $data['telefon'] ?? '')),
            'vergi_no'         => trim((string)($data['tax_number'] ?? $data['vergi_no'] ?? '')),
            'calisma_saatleri' => $hours,
            'universite_id'    => $univId,
        ]);

        $row = $inserted[0] ?? $inserted;
        return $this->formatRow($row, []);
    }

    public function getStoreProducts(int $storeId, array $filters = []): array
    {
        $filters['store_id'] = $storeId;
        return (new Product())->getAll($filters);
    }

    private function formatRow(array $r, array $univMap): array
    {
        $id = (int)($r['kirtasiye_id'] ?? $r['id'] ?? 0);
        $univId = !empty($r['universite_id']) ? (int)$r['universite_id'] : null;
        $hours = (string)($r['calisma_saatleri'] ?? '08:30 - 19:00');
        $opens = '08:30';
        $closes = '19:00';
        if (str_contains($hours, '-')) {
            $parts = array_map('trim', explode('-', $hours, 2));
            if ($parts[0] !== '') $opens = $parts[0];
            if (($parts[1] ?? '') !== '') $closes = $parts[1];
        }

        return [
            'id'               => $id,
            'kirtasiye_id'     => $id,
            'university_id'    => $univId,
            'universite_id'    => $univId,
            'university_name'  => $univId !== null ? ($univMap[$univId] ?? 'Üniversite #' . $univId) : 'Bağımsız Şube',
            'name'             => (string)($r['ad'] ?? $r['name'] ?? ''),
            'ad'               => (string)($r['ad'] ?? $r['name'] ?? ''),
            'address'          => (string)($r['adres'] ?? $r['address'] ?? ''),
            'adres'            => (string)($r['adres'] ?? $r['address'] ?? ''),
            'phone'            => (string)($r['telefon'] ?? $r['phone'] ?? ''),
            'telefon'          => (string)($r['telefon'] ?? $r['phone'] ?? ''),
            'tax_number'       => (string)($r['vergi_no'] ?? $r['tax_number'] ?? ''),
            'vergi_no'         => (string)($r['vergi_no'] ?? $r['tax_number'] ?? ''),
            'calisma_saatleri' => $hours,
            'opens_at'         => $opens,
            'closes_at'        => $closes,
            'is_active'        => 1,
        ];
    }
}

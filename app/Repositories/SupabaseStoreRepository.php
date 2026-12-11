<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;

/**
 * Kırtasiye verisi Supabase'de: kirtasiye (ad, adres, telefon, vergi_no, calisma_saatleri
 * "08:30 - 19:00" biçiminde, universite_id); üniversite adı universite'den.
 */
final class SupabaseStoreRepository implements StoreRepository
{
    private const STORE_CACHE_TTL = 60;
    private const UNIVERSITY_CACHE_TTL = 300;
    private const COLUMNS = 'kirtasiye_id,universite_id,ad,adres,telefon,vergi_no,calisma_saatleri';

    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function findAll(?int $universityId = null): array
    {
        $sb = $this->client();
        $query = [
            'select' => self::COLUMNS,
            'order'  => 'kirtasiye_id.asc',
        ];
        if ($universityId !== null) {
            $query['universite_id'] = 'eq.' . $universityId;
        }

        $rows = $sb->select('kirtasiye', $query, true, self::STORE_CACHE_TTL);
        $univs = $sb->select('universite', ['select' => 'universite_id,ad'], true, self::UNIVERSITY_CACHE_TTL);
        $univMap = [];
        foreach ($univs as $u) {
            $univMap[(int)$u['universite_id']] = (string)($u['ad'] ?? '');
        }

        return array_map(fn(array $r): array => $this->formatRow($r, $univMap), $rows);
    }

    public function find(int $id): ?array
    {
        $sb = $this->client();
        $row = $sb->findOne('kirtasiye', ['kirtasiye_id' => 'eq.' . $id], self::COLUMNS, self::STORE_CACHE_TTL);
        if (!$row) {
            return null;
        }

        $univMap = [];
        if (!empty($row['universite_id'])) {
            $u = $sb->findOne(
                'universite',
                ['universite_id' => 'eq.' . (int)$row['universite_id']],
                'universite_id,ad',
                self::UNIVERSITY_CACHE_TTL
            );
            if ($u) {
                $univMap[(int)$u['universite_id']] = (string)($u['ad'] ?? '');
            }
        }
        return $this->formatRow($row, $univMap);
    }

    public function create(array $store): array
    {
        $inserted = $this->client()->insert('kirtasiye', [
            'ad'               => $store['name'],
            'adres'            => $store['address'],
            'telefon'          => $store['phone'],
            'vergi_no'         => $store['tax_number'],
            'calisma_saatleri' => $store['opens_at'] . ' - ' . $store['closes_at'],
            'universite_id'    => $store['university_id'],
        ]);

        return $this->formatRow($inserted[0] ?? $inserted, []);
    }

    /**
     * @param array<int, string> $univMap
     * @return array<string, mixed>
     */
    private function formatRow(array $r, array $univMap): array
    {
        $univId = !empty($r['universite_id']) ? (int)$r['universite_id'] : null;
        $hours = (string)($r['calisma_saatleri'] ?? '08:30 - 19:00');
        $opens = '08:30';
        $closes = '19:00';
        if (str_contains($hours, '-')) {
            $parts = array_map('trim', explode('-', $hours, 2));
            if ($parts[0] !== '') {
                $opens = $parts[0];
            }
            if (($parts[1] ?? '') !== '') {
                $closes = $parts[1];
            }
        }

        return [
            'id'              => (int)($r['kirtasiye_id'] ?? 0),
            'university_id'   => $univId,
            'university_name' => $univId !== null ? ($univMap[$univId] ?? 'Üniversite #' . $univId) : 'Bağımsız Şube',
            'name'            => (string)($r['ad'] ?? ''),
            'address'         => (string)($r['adres'] ?? ''),
            'phone'           => (string)($r['telefon'] ?? ''),
            'tax_number'      => (string)($r['vergi_no'] ?? ''),
            'opens_at'        => $opens,
            'closes_at'       => $closes,
            'is_active'       => 1,
        ];
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

<?php

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;

class StockMovement
{
    private const TABLE = 'stock_movements';

    public function getRecent(int $limit = 10): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_reverse(MockDataService::all(self::TABLE));
            return array_slice($rows, 0, $limit);
        }

        return $this->getAll(['limit' => $limit]);
    }

    public function getAll(array $filters = []): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_reverse(MockDataService::all(self::TABLE));
            if (!empty($filters['product_id'])) {
                $rows = array_values(array_filter($rows, fn($r) => (int)$r['product_id'] === (int)$filters['product_id']));
            }
            return $rows;
        }

        $sb = SupabaseClient::getInstance();
        $query = [
            'select' => '*',
            'order'  => 'hareket_id.desc',
        ];
        if (!empty($filters['product_id'])) {
            $query['urun_id'] = 'eq.' . (int)$filters['product_id'];
        }
        if (!empty($filters['store_id'])) {
            $query['kirtasiye_id'] = 'eq.' . (int)$filters['store_id'];
        }
        if (!empty($filters['limit'])) {
            $query['limit'] = (int)$filters['limit'];
        }

        $rows = $sb->select('stok_hareket', $query, false);
        $urunler = $sb->select('urun', ['select' => 'urun_id,urun_adi']);
        $stores = $sb->select('kirtasiye', ['select' => 'kirtasiye_id,ad']);

        $urunMap = [];
        foreach ($urunler as $u) {
            $urunMap[(int)$u['urun_id']] = $u['urun_adi'] ?? '';
        }
        $storeMap = [];
        foreach ($stores as $s) {
            $storeMap[(int)$s['kirtasiye_id']] = $s['ad'] ?? '';
        }

        return array_map(function (array $r) use ($urunMap, $storeMap) {
            $pid = (int)($r['urun_id'] ?? 0);
            $sid = (int)($r['kirtasiye_id'] ?? 0);
            return [
                'id'             => (int)($r['hareket_id'] ?? 0),
                'hareket_id'     => (int)($r['hareket_id'] ?? 0),
                'product_id'     => $pid,
                'urun_id'        => $pid,
                'store_id'       => $sid,
                'kirtasiye_id'   => $sid,
                'store_name'     => $storeMap[$sid] ?? ('Şube #' . $sid),
                'product_name'   => $urunMap[$pid] ?? ('Ürün #' . $pid),
                'movement_type'  => (string)($r['hareket_tipi'] ?? 'adjustment'),
                'quantity'       => (float)($r['miktar'] ?? 0),
                'prev_stock'     => 0,
                'next_stock'     => 0,
                'unit_cost'      => 0,
                'reference_type' => 'supabase',
                'reference_id'   => null,
                'notes'          => (string)($r['aciklama'] ?? ''),
                'created_at'     => (string)($r['tarih'] ?? date('Y-m-d H:i:s')),
            ];
        }, $rows);
    }

    public function getPendingMovements(): array
    {
        return [];
    }

    public function record(array $data): int
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);
            $rows[] = [
                'id'             => $newId,
                'product_id'     => (int)($data['product_id'] ?? 0),
                'product_name'   => $data['product_name'] ?? 'Kırtasiye Ürünü',
                'movement_type'  => $data['movement_type'] ?? 'adjustment',
                'quantity'       => (float)($data['quantity'] ?? 0),
                'prev_stock'     => (float)($data['prev_stock'] ?? 0),
                'next_stock'     => (float)($data['next_stock'] ?? 0),
                'unit_cost'      => (float)($data['unit_cost'] ?? 0),
                'reference_type' => $data['reference_type'] ?? 'manual',
                'reference_id'   => $data['reference_id'] ?? null,
                'notes'          => $data['notes'] ?? '',
                'created_at'     => date('Y-m-d H:i:s')
            ];
            MockDataService::saveAll(self::TABLE, $rows);
            return $newId;
        }

        $sb = SupabaseClient::getInstance();
        $storeId = !empty($data['store_id']) ? (int)$data['store_id'] : (!empty($data['kirtasiye_id']) ? (int)$data['kirtasiye_id'] : null);
        if ($storeId === null) {
            $stores = $sb->select('kirtasiye', ['select' => 'kirtasiye_id', 'limit' => 1]);
            $storeId = isset($stores[0]['kirtasiye_id']) ? (int)$stores[0]['kirtasiye_id'] : 1;
        }

        $inserted = $sb->insert('stok_hareket', [
            'urun_id'      => (int)($data['product_id'] ?? $data['urun_id'] ?? 0),
            'kirtasiye_id' => $storeId,
            'tarih'        => date('c'),
            'miktar'       => (int)round((float)($data['quantity'] ?? $data['miktar'] ?? 0)),
            'hareket_tipi' => (string)($data['movement_type'] ?? $data['hareket_tipi'] ?? 'giris'),
            'aciklama'     => (string)($data['notes'] ?? $data['aciklama'] ?? ''),
        ]);

        $row = $inserted[0] ?? $inserted;
        return (int)($row['hareket_id'] ?? 0);
    }
}

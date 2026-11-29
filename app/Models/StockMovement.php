<?php

namespace App\Models;

use App\Helpers\Auth;
use App\Services\MockDataService;
use App\Services\SupabaseClient;
use RuntimeException;

class StockMovement
{
    private const TABLE = 'stock_movements';

    public function getRecent(int $limit = 10, ?int $storeId = null): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_reverse(MockDataService::all(self::TABLE));
            if ($storeId !== null) {
                $rows = array_values(array_filter($rows, fn($row) => (int)($row['store_id'] ?? 0) === $storeId));
            }
            return array_slice($rows, 0, $limit);
        }

        $filters = ['limit' => $limit];
        if ($storeId !== null) {
            $filters['store_id'] = $storeId;
        }
        return $this->getAll($filters);
    }

    public function getAll(array $filters = []): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_reverse(MockDataService::all(self::TABLE));
            if (!empty($filters['product_id'])) {
                $rows = array_values(array_filter($rows, fn($r) => (int)$r['product_id'] === (int)$filters['product_id']));
            }
            if (array_key_exists('store_id', $filters)) {
                $rows = array_values(array_filter($rows, fn($r) => (int)($r['store_id'] ?? 0) === (int)$filters['store_id']));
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
        if (array_key_exists('store_id', $filters)) {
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
        $movementType = strtolower(trim((string)($data['movement_type'] ?? $data['hareket_tipi'] ?? 'giris')));
        $referenceType = strtolower(trim((string)($data['reference_type'] ?? '')));
        $quantity = (int)round((float)($data['quantity'] ?? $data['miktar'] ?? 0));
        if ($quantity === 0) {
            throw new RuntimeException('Stok hareketi miktarı sıfır olamaz.');
        }

        if (in_array($movementType, ['sale', 'out', 'cikis', 'satış', 'satis'], true)) {
            $movementType = 'Satış';
            $quantity = -abs($quantity);
        } elseif (in_array($movementType, ['sale_return', 'return', 'iade'], true)) {
            $movementType = 'İade';
            $quantity = abs($quantity);
        } elseif (
            in_array($movementType, ['cancel', 'cancellation', 'iptal'], true) ||
            in_array($referenceType, ['cancel', 'order_rollback'], true)
        ) {
            $movementType = 'İptal';
            $quantity = abs($quantity);
        } elseif (in_array($movementType, ['adjustment', 'adjust', 'düzeltme', 'duzeltme'], true)) {
            $movementType = 'Düzeltme';
        } else {
            $movementType = 'Giriş';
            $quantity = abs($quantity);
        }

        $notes = trim((string)($data['notes'] ?? $data['aciklama'] ?? ''));
        if ($movementType === 'Düzeltme' && $notes === '') {
            $notes = 'Stok düzeltmesi';
        }

        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);
            $rows[] = [
                'id'             => $newId,
                'product_id'     => (int)($data['product_id'] ?? 0),
                'store_id'       => (int)($data['store_id'] ?? $data['kirtasiye_id'] ?? 0),
                'product_name'   => $data['product_name'] ?? 'Kırtasiye Ürünü',
                'movement_type'  => $movementType,
                'quantity'       => $quantity,
                'prev_stock'     => (float)($data['prev_stock'] ?? 0),
                'next_stock'     => (float)($data['next_stock'] ?? 0),
                'unit_cost'      => (float)($data['unit_cost'] ?? 0),
                'reference_type' => $data['reference_type'] ?? 'manual',
                'reference_id'   => $data['reference_id'] ?? null,
                'notes'          => $notes,
                'created_at'     => date('Y-m-d H:i:s')
            ];
            MockDataService::saveAll(self::TABLE, $rows);
            return $newId;
        }

        $sb = SupabaseClient::getInstance();
        $storeId = !empty($data['store_id']) ? (int)$data['store_id'] : (!empty($data['kirtasiye_id']) ? (int)$data['kirtasiye_id'] : null);
        if ($storeId === null) {
            $stores = $sb->select('kirtasiye', ['select' => 'kirtasiye_id', 'limit' => 1]);
            $storeId = isset($stores[0]['kirtasiye_id']) ? (int)$stores[0]['kirtasiye_id'] : 0;
        }
        if ($storeId <= 0) {
            throw new RuntimeException('Stok hareketi için geçerli bir kırtasiye şubesi bulunamadı.');
        }

        $productId = (int)($data['product_id'] ?? $data['urun_id'] ?? 0);
        $referenceId = trim((string)($data['reference_id'] ?? ''));
        if (in_array($referenceType, ['order', 'cancel', 'order_rollback'], true)) {
            if ($referenceId === '' || !ctype_digit($referenceId) || (int)$referenceId <= 0) {
                throw new RuntimeException('Sipariş stok hareketi için geçerli sipariş kimliği gerekli.');
            }

            $movementResult = $sb->rpc('campusstock_record_order_stock_movement', [
                'p_urun_id'      => $productId,
                'p_kirtasiye_id' => $storeId,
                'p_miktar'       => $quantity,
                'p_hareket_tipi' => $movementType,
                'p_aciklama'     => $notes,
                'p_siparis_id'   => (int)$referenceId,
            ]);
        } else {
            $userId = $data['user_id'] ?? Auth::user()['id'] ?? null;
            if (!is_string($userId) || trim($userId) === '') {
                throw new RuntimeException('Yönetici stok hareketi için geçerli yönetici kimliği bulunamadı.');
            }

            $movementResult = $sb->rpc('campusstock_record_admin_stock_movement', [
                'p_urun_id'      => $productId,
                'p_kirtasiye_id' => $storeId,
                'p_miktar'       => $quantity,
                'p_hareket_tipi' => $movementType,
                'p_aciklama'     => $notes,
                'p_yonetici_id'  => $userId,
            ]);
        }

        $movementId = is_numeric($movementResult) ? (int)$movementResult : 0;
        if ($movementId <= 0) {
            throw new RuntimeException('Supabase stok hareketi kaydı oluşturulamadı.');
        }
        foreach (['stok', 'stok_hareket', 'siparis_hareket', 'admin_hareket'] as $table) {
            $sb->clearCache($table);
        }
        return $movementId;
    }
}

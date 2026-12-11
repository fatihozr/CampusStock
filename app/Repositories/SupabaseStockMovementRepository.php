<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;
use RuntimeException;

/**
 * Stok hareketleri Supabase'de. Yazma iki RPC iledir: sipariş hareketi
 * (campusstock_record_order_stock_movement) ve yönetici hareketi
 * (campusstock_record_admin_stock_movement, admin_hareket.yonetici_id). Stok miktarı
 * aynı işlemde trigger ile değişir (011).
 */
final class SupabaseStockMovementRepository implements StockMovementRepository
{
    private const ORDER_REFERENCE_TYPES = ['order', 'cancel', 'order_rollback'];

    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function findAll(?int $productId = null, ?int $storeId = null, ?int $limit = null): array
    {
        $sb = $this->client();
        $query = [
            'select' => 'hareket_id,urun_id,kirtasiye_id,tarih,miktar,hareket_tipi,aciklama',
            'order'  => 'hareket_id.desc',
        ];
        if ($productId !== null) {
            $query['urun_id'] = 'eq.' . $productId;
        }
        if ($storeId !== null) {
            $query['kirtasiye_id'] = 'eq.' . $storeId;
        }
        if ($limit !== null) {
            $query['limit'] = $limit;
        }

        // Limit yoksa tüm hareketler sayfalı okunur (1000 satır sınırı); ürün adları yalnızca
        // hareketlerdeki ürünler için okunur (tüm ürün tablosu okunmaz).
        $rows = $limit === null
            ? $sb->selectAllPages('stok_hareket', $query)
            : $sb->select('stok_hareket', $query, false);
        $productIds = array_values(array_unique(array_map(static fn(array $r): int => (int)($r['urun_id'] ?? 0), $rows)));
        $stores = $sb->select('kirtasiye', ['select' => 'kirtasiye_id,ad']);

        $productNames = [];
        foreach ($sb->selectIn('urun', 'urun_id,urun_adi', 'urun_id', $productIds) as $product) {
            $productNames[(int)$product['urun_id']] = (string)($product['urun_adi'] ?? '');
        }
        $storeMap = [];
        foreach ($stores as $s) {
            $storeMap[(int)$s['kirtasiye_id']] = (string)($s['ad'] ?? '');
        }

        return array_map(function (array $r) use ($productNames, $storeMap): array {
            $pid = (int)($r['urun_id'] ?? 0);
            $sid = (int)($r['kirtasiye_id'] ?? 0);
            return [
                'id'            => (int)($r['hareket_id'] ?? 0),
                'product_id'    => $pid,
                'product_name'  => $productNames[$pid] ?? ('Ürün #' . $pid),
                'store_id'      => $sid,
                'store_name'    => $storeMap[$sid] ?? ('Şube #' . $sid),
                'movement_type' => (string)($r['hareket_tipi'] ?? ''),
                'quantity'      => (float)($r['miktar'] ?? 0),
                'notes'         => (string)($r['aciklama'] ?? ''),
                'created_at'    => (string)($r['tarih'] ?? ''),
            ];
        }, $rows);
    }

    public function record(
        int $productId,
        int $storeId,
        int $quantity,
        string $movementType,
        string $notes,
        string $referenceType,
        ?string $referenceId,
        ?string $userId
    ): int {
        $sb = $this->client();
        if (in_array($referenceType, self::ORDER_REFERENCE_TYPES, true)) {
            $orderId = trim((string)$referenceId);
            if ($orderId === '' || !ctype_digit($orderId) || (int)$orderId <= 0) {
                throw new RuntimeException('Sipariş stok hareketi için geçerli sipariş kimliği gerekli.');
            }

            $movementResult = $sb->rpc('campusstock_record_order_stock_movement', [
                'p_urun_id'      => $productId,
                'p_kirtasiye_id' => $storeId,
                'p_miktar'       => $quantity,
                'p_hareket_tipi' => $movementType,
                'p_aciklama'     => $notes,
                'p_siparis_id'   => (int)$orderId,
            ]);
        } else {
            if ($userId === null || trim($userId) === '') {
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

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

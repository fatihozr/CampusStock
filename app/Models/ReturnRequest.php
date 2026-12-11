<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReturnStatus;
use App\Services\MockDataService;
use App\Services\SupabaseClient;
use RuntimeException;

/**
 * İade talepleri (Supabase: iade). Bir iade, bir siparişteki ürün satırının tamamını kapsar.
 * Kurallar ReturnService'tedir; Supabase'de oluşturma ve onay 007 numaralı betikteki
 * RPC'lerle atomik yapılır.
 */
class ReturnRequest
{
    private const TABLE = 'returns';

    /** @return list<array<string, mixed>> */
    public function getAll(?int $storeId = null): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_reverse(MockDataService::all(self::TABLE));
            if ($storeId !== null) {
                $rows = array_filter($rows, fn(array $r): bool => (int)($r['store_id'] ?? 0) === $storeId);
            }
            return array_values(array_map(fn(array $r): array => $this->formatMock($r), $rows));
        }

        $sb = SupabaseClient::getInstance();
        $rows = $sb->select('iade', ['select' => '*', 'order' => 'iade_id.desc'], false);
        $orders = $sb->select('siparis', ['select' => 'siparis_id,kullanici_id,kirtasiye_id'], false);

        $orderMap = [];
        foreach ($orders as $o) {
            $orderMap[(int)$o['siparis_id']] = $o;
        }
        if ($storeId !== null) {
            $rows = array_values(array_filter(
                $rows,
                fn(array $r): bool => (int)($orderMap[(int)($r['siparis_id'] ?? 0)]['kirtasiye_id'] ?? 0) === $storeId
            ));
        }

        $productNames = [];
        foreach ($sb->select('urun', ['select' => 'urun_id,urun_adi']) as $u) {
            $productNames[(int)$u['urun_id']] = (string)($u['urun_adi'] ?? '');
        }
        $userNames = [];
        foreach ($sb->select('kullanici', ['select' => 'kullanici_id,ad,soyad']) as $k) {
            $userNames[(string)$k['kullanici_id']] = trim(($k['ad'] ?? '') . ' ' . ($k['soyad'] ?? ''));
        }

        return array_map(function (array $r) use ($orderMap, $productNames, $userNames): array {
            $orderId = (int)($r['siparis_id'] ?? 0);
            $productId = (int)($r['urun_id'] ?? 0);
            $order = $orderMap[$orderId] ?? [];
            $studentId = (string)($order['kullanici_id'] ?? '');

            return [
                'id'            => (int)$r['iade_id'],
                'order_id'      => $orderId,
                'product_id'    => $productId,
                'store_id'      => isset($order['kirtasiye_id']) ? (int)$order['kirtasiye_id'] : null,
                'order_no'      => self::orderNo($orderId),
                'product_name'  => $productNames[$productId] ?? null,
                'customer_name' => $userNames[$studentId] ?? null,
                'reason'        => (string)($r['iade_nedeni'] ?? ''),
                'return_amount' => (float)($r['iade_tutari'] ?? 0),
                'status'        => $r['iade_durumu'] ?? null,
                'created_at'    => $r['iade_tarihi'] ?? null,
            ];
        }, $rows);
    }

    /** @return array{id:int, order_id:int, product_id:int, store_id:int|null, status:string|null}|null */
    public function findById(int $id): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            $row = MockDataService::find(self::TABLE, $id);
            return $row ? $this->summary($this->formatMock($row)) : null;
        }

        $sb = SupabaseClient::getInstance();
        $row = $sb->findOne('iade', ['iade_id' => 'eq.' . $id]);
        if (!$row) {
            return null;
        }
        $order = $sb->findOne('siparis', ['siparis_id' => 'eq.' . (int)$row['siparis_id']], 'kirtasiye_id');

        return [
            'id'         => (int)$row['iade_id'],
            'order_id'   => (int)$row['siparis_id'],
            'product_id' => (int)$row['urun_id'],
            'store_id'   => isset($order['kirtasiye_id']) ? (int)$order['kirtasiye_id'] : null,
            'status'     => $row['iade_durumu'] ?? null,
        ];
    }

    /**
     * Siparişlerdeki iade durumları: [sipariş id][ürün id] => durum.
     *
     * @param list<int> $orderIds
     * @return array<int, array<int, string>>
     */
    public function statusesForOrders(array $orderIds): array
    {
        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds), fn(int $id): bool => $id > 0)));
        if ($orderIds === []) {
            return [];
        }

        if (!SupabaseClient::isEnabled()) {
            $rows = array_filter(
                MockDataService::all(self::TABLE),
                fn(array $r): bool => in_array((int)($r['order_id'] ?? 0), $orderIds, true)
            );
            $rows = array_map(fn(array $r): array => ['siparis_id' => $r['order_id'], 'urun_id' => $r['product_id'], 'iade_durumu' => $r['status']], $rows);
        } else {
            $rows = SupabaseClient::getInstance()->select('iade', [
                'select'     => 'siparis_id,urun_id,iade_durumu',
                'siparis_id' => 'in.(' . implode(',', $orderIds) . ')',
            ], false);
        }

        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['siparis_id']][(int)$r['urun_id']] = (string)$r['iade_durumu'];
        }
        return $map;
    }

    public function existsForItem(int $orderId, int $productId): bool
    {
        return isset($this->statusesForOrders([$orderId])[$orderId][$productId]);
    }

    /**
     * Talep oluşturur. Kurallar ReturnService'te önceden kontrol edilir; Supabase RPC'si
     * aynı kuralları kilit altında yeniden uygular.
     *
     * @param array{student_id:string, order_id:int, product_id:int, store_id:int, quantity:int,
     *              unit_price:float, product_name:?string, customer_name:?string, reason:string} $data
     */
    public function create(array $data): int
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $id = MockDataService::nextId(self::TABLE);
            $rows[] = [
                'id'            => $id,
                'order_id'      => $data['order_id'],
                'product_id'    => $data['product_id'],
                'store_id'      => $data['store_id'],
                'student_id'    => $data['student_id'],
                'quantity'      => $data['quantity'],
                'product_name'  => $data['product_name'],
                'customer_name' => $data['customer_name'],
                'reason'        => $data['reason'],
                'return_amount' => round($data['quantity'] * $data['unit_price'], 2),
                'status'        => ReturnStatus::Requested->value,
                'created_at'    => date('Y-m-d H:i:s'),
            ];
            MockDataService::saveAll(self::TABLE, $rows);
            return $id;
        }

        $id = SupabaseClient::getInstance()->rpc('campusstock_create_return_request', [
            'p_kullanici_id' => $data['student_id'],
            'p_siparis_id'   => $data['order_id'],
            'p_urun_id'      => $data['product_id'],
            'p_neden'        => $data['reason'],
        ]);
        if (!is_numeric($id) || (int)$id <= 0) {
            throw new RuntimeException('Supabase iade talebi kimliği döndürmedi.');
        }
        SupabaseClient::getInstance()->clearCache('iade');
        return (int)$id;
    }

    /**
     * Onaylar: durum "Onaylandı" olur ve satırın tamamı stoğa geri eklenir (Supabase'de tek işlemde).
     *
     * @param string|null $managerId KAdmin kimliği; Genel Admin için null
     */
    public function approve(int $id, ?string $managerId): void
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            foreach ($rows as &$row) {
                if ((int)$row['id'] !== $id) {
                    continue;
                }
                if (($row['status'] ?? null) !== ReturnStatus::Requested->value) {
                    throw new RuntimeException('İade talebi onaylanabilir durumda değil.');
                }
                (new Product())->adjustStock(
                    (int)$row['product_id'],
                    (float)$row['quantity'],
                    'return',
                    'return',
                    (string)$id,
                    'İade talebi #' . $id . ' (sipariş #' . $row['order_id'] . ')',
                    $managerId,
                    (int)$row['store_id']
                );
                $row['status'] = ReturnStatus::Approved->value;
                MockDataService::saveAll(self::TABLE, $rows);
                return;
            }
            throw new RuntimeException('İade talebi bulunamadı.');
        }

        SupabaseClient::getInstance()->rpc('campusstock_approve_return', [
            'p_iade_id'     => $id,
            'p_yonetici_id' => $managerId,
        ]);
        foreach (['iade', 'stok', 'stok_hareket', 'siparis_hareket'] as $table) {
            SupabaseClient::getInstance()->clearCache($table);
        }
    }

    /** Reddeder; yalnızca durum hâlâ "Talep edildi" ise değişir. Stoğa dokunmaz. */
    public function reject(int $id): bool
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            foreach ($rows as &$row) {
                if ((int)$row['id'] === $id && ($row['status'] ?? null) === ReturnStatus::Requested->value) {
                    $row['status'] = ReturnStatus::Rejected->value;
                    MockDataService::saveAll(self::TABLE, $rows);
                    return true;
                }
            }
            return false;
        }

        $updated = SupabaseClient::getInstance()->update(
            'iade',
            ['iade_id' => 'eq.' . $id, 'iade_durumu' => 'eq.' . ReturnStatus::Requested->value],
            ['iade_durumu' => ReturnStatus::Rejected->value]
        );
        return $updated !== [];
    }

    private static function orderNo(int $orderId): string
    {
        return 'SIP-' . str_pad((string)$orderId, 5, '0', STR_PAD_LEFT);
    }

    /** @return array<string, mixed> */
    private function formatMock(array $r): array
    {
        $orderId = (int)($r['order_id'] ?? 0);
        return [
            'id'            => (int)$r['id'],
            'order_id'      => $orderId,
            'product_id'    => (int)($r['product_id'] ?? 0),
            'store_id'      => isset($r['store_id']) ? (int)$r['store_id'] : null,
            'order_no'      => self::orderNo($orderId),
            'product_name'  => $r['product_name'] ?? null,
            'customer_name' => $r['customer_name'] ?? null,
            'reason'        => (string)($r['reason'] ?? ''),
            'return_amount' => (float)($r['return_amount'] ?? 0),
            'status'        => $r['status'] ?? null,
            'created_at'    => $r['created_at'] ?? null,
        ];
    }

    /** @return array{id:int, order_id:int, product_id:int, store_id:int|null, status:string|null} */
    private function summary(array $formatted): array
    {
        return [
            'id'         => $formatted['id'],
            'order_id'   => $formatted['order_id'],
            'product_id' => $formatted['product_id'],
            'store_id'   => $formatted['store_id'],
            'status'     => $formatted['status'],
        ];
    }
}

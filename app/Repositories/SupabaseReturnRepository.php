<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ReturnStatus;
use App\Services\SupabaseClient;
use RuntimeException;

/**
 * İadeler Supabase'de: iade (siparis_id, urun_id, iade_nedeni, iade_tutari, iade_durumu,
 * iade_tarihi). Oluşturma ve onay 007 numaralı betikteki RPC'lerle atomiktir. Okumalar
 * sayfalıdır; sipariş, ürün ve kullanıcılar yalnızca ilgili kimliklerle okunur.
 */
final class SupabaseReturnRepository implements ReturnRepository
{
    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function pendingCountsByStore(): array
    {
        $sb = $this->client();
        $pending = $sb->selectAllPages('iade', [
            'select'      => 'iade_id,siparis_id',
            'iade_durumu' => 'eq.' . ReturnStatus::Requested->value,
            'order'       => 'iade_id.asc',
        ]);
        $orderIds = array_map(static fn (array $r): int => (int)$r['siparis_id'], $pending);
        $storeOfOrder = array_column($sb->selectIn('siparis', 'siparis_id,kirtasiye_id', 'siparis_id', $orderIds), 'kirtasiye_id', 'siparis_id');

        $counts = [];
        foreach ($orderIds as $orderId) {
            if (isset($storeOfOrder[$orderId])) {
                $storeId = (int)$storeOfOrder[$orderId];
                $counts[$storeId] = ($counts[$storeId] ?? 0) + 1;
            }
        }
        return $counts;
    }

    public function findAll(?int $storeId = null): array
    {
        $sb = $this->client();
        $rows = $sb->selectAllPages('iade', [
            'select' => 'iade_id,siparis_id,urun_id,iade_nedeni,iade_tutari,iade_durumu,iade_tarihi',
            'order'  => 'iade_id.desc',
        ]);
        if ($rows === []) {
            return [];
        }

        $orderMap = [];
        foreach ($sb->selectIn('siparis', 'siparis_id,kullanici_id,kirtasiye_id', 'siparis_id', array_map(
            static fn (array $r): int => (int)$r['siparis_id'],
            $rows
        )) as $o) {
            $orderMap[(int)$o['siparis_id']] = $o;
        }
        if ($storeId !== null) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $r): bool => (int)($orderMap[(int)$r['siparis_id']]['kirtasiye_id'] ?? 0) === $storeId
            ));
        }

        $productNames = [];
        foreach ($sb->selectIn('urun', 'urun_id,urun_adi', 'urun_id', array_map(static fn (array $r): int => (int)$r['urun_id'], $rows)) as $u) {
            $productNames[(int)$u['urun_id']] = (string)($u['urun_adi'] ?? '');
        }
        $studentIds = array_values(array_filter(array_map(static fn (array $o): string => (string)($o['kullanici_id'] ?? ''), $orderMap)));
        $userNames = [];
        foreach ($sb->selectIn('kullanici', 'kullanici_id,ad,soyad', 'kullanici_id', $studentIds) as $k) {
            $userNames[(string)$k['kullanici_id']] = trim(($k['ad'] ?? '') . ' ' . ($k['soyad'] ?? ''));
        }

        return array_map(static function (array $r) use ($orderMap, $productNames, $userNames): array {
            $orderId = (int)$r['siparis_id'];
            $productId = (int)$r['urun_id'];
            $order = $orderMap[$orderId] ?? [];
            return [
                'id'            => (int)$r['iade_id'],
                'order_id'      => $orderId,
                'product_id'    => $productId,
                'store_id'      => isset($order['kirtasiye_id']) ? (int)$order['kirtasiye_id'] : null,
                'product_name'  => $productNames[$productId] ?? null,
                'customer_name' => $userNames[(string)($order['kullanici_id'] ?? '')] ?? null,
                'reason'        => (string)($r['iade_nedeni'] ?? ''),
                'return_amount' => (float)($r['iade_tutari'] ?? 0),
                'status'        => $r['iade_durumu'] ?? null,
                'created_at'    => $r['iade_tarihi'] ?? null,
            ];
        }, $rows);
    }

    public function find(int $id): ?array
    {
        $sb = $this->client();
        $row = $sb->findOne('iade', ['iade_id' => 'eq.' . $id], 'iade_id,siparis_id,urun_id,iade_durumu');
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

    public function statusesForOrders(array $orderIds): array
    {
        $map = [];
        foreach ($this->client()->selectIn('iade', 'siparis_id,urun_id,iade_durumu', 'siparis_id', $orderIds, 'siparis_id.asc,urun_id.asc,iade_id.asc') as $r) {
            $map[(int)$r['siparis_id']][(int)$r['urun_id']] = (string)$r['iade_durumu'];
        }
        return $map;
    }

    public function create(string $studentId, int $orderId, int $productId, string $reason): int
    {
        $id = $this->client()->rpc('campusstock_create_return_request', [
            'p_kullanici_id' => $studentId,
            'p_siparis_id'   => $orderId,
            'p_urun_id'      => $productId,
            'p_neden'        => $reason,
        ]);
        if (!is_numeric($id) || (int)$id <= 0) {
            throw new RuntimeException('Supabase iade talebi kimliği döndürmedi.');
        }
        $this->client()->clearCache('iade');
        return (int)$id;
    }

    public function approve(int $id, ?string $managerId): void
    {
        $sb = $this->client();
        $sb->rpc('campusstock_approve_return', [
            'p_iade_id'     => $id,
            'p_yonetici_id' => $managerId,
        ]);
        foreach (['iade', 'stok', 'stok_hareket', 'siparis_hareket'] as $table) {
            $sb->clearCache($table);
        }
    }

    public function reject(int $id): bool
    {
        $updated = $this->client()->update(
            'iade',
            ['iade_id' => 'eq.' . $id, 'iade_durumu' => 'eq.' . ReturnStatus::Requested->value],
            ['iade_durumu' => ReturnStatus::Rejected->value]
        );
        return $updated !== [];
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

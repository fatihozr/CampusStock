<?php

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;

class ReturnRequest
{
    private const TABLE = 'returns';

    public function getAll(?int $storeId = null): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_reverse(MockDataService::all(self::TABLE));
            if ($storeId !== null) {
                $storeSaleIds = array_column((new Sale())->getAll(['store_id' => $storeId]), 'id');
                $rows = array_values(array_filter(
                    $rows,
                    fn($row) => in_array((int)($row['sale_id'] ?? 0), $storeSaleIds, true)
                ));
            }
            return $rows;
        }

        $sb = SupabaseClient::getInstance();
        $rows = $sb->select('iade', [
            'select' => '*',
            'order'  => 'iade_id.desc',
        ], false);

        $urunler = $sb->select('urun', ['select' => 'urun_id,urun_adi']);
        $siparisler = $sb->select('siparis', ['select' => 'siparis_id,kullanici_id,kirtasiye_id']);
        if ($storeId !== null) {
            $storeOrderIds = [];
            foreach ($siparisler as $order) {
                if ((int)($order['kirtasiye_id'] ?? 0) === $storeId) {
                    $storeOrderIds[(int)$order['siparis_id']] = true;
                }
            }
            $rows = array_values(array_filter(
                $rows,
                fn($row) => isset($storeOrderIds[(int)($row['siparis_id'] ?? 0)])
            ));
        }
        $kullanicilar = $sb->select('kullanici', ['select' => 'kullanici_id,ad,soyad']);

        $urunMap = [];
        foreach ($urunler as $u) $urunMap[(int)$u['urun_id']] = $u['urun_adi'] ?? '';
        $userMap = [];
        foreach ($kullanicilar as $k) $userMap[$k['kullanici_id']] = trim(($k['ad'] ?? '') . ' ' . ($k['soyad'] ?? ''));
        $siparisUserMap = [];
        foreach ($siparisler as $s) $siparisUserMap[(int)$s['siparis_id']] = $s['kullanici_id'] ?? '';

        return array_map(function (array $r) use ($urunMap, $userMap, $siparisUserMap) {
            $siparisId = (int)($r['siparis_id'] ?? 0);
            $urunId = (int)($r['urun_id'] ?? 0);
            $uid = $siparisUserMap[$siparisId] ?? '';

            return [
                'id'            => (int)($r['iade_id'] ?? 0),
                'iade_id'       => (int)($r['iade_id'] ?? 0),
                'sale_id'       => $siparisId,
                'urun_id'       => $urunId,
                'receipt_no'    => 'SIP-' . str_pad((string)$siparisId, 5, '0', STR_PAD_LEFT),
                'product_name'  => $urunMap[$urunId] ?? ('Ürün #' . $urunId),
                'customer_name' => $uid !== '' ? ($userMap[$uid] ?? 'Kullanıcı') : 'Müşteri',
                'reason'        => (string)($r['iade_nedeni'] ?? ''),
                'return_amount' => (float)($r['iade_tutari'] ?? 0),
                'status'        => (string)($r['iade_durumu'] ?? 'Bekliyor'),
                'created_at'    => (string)($r['iade_tarihi'] ?? date('Y-m-d H:i:s')),
            ];
        }, $rows);
    }

    public function updateStatus(int $id, string $status): bool
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            foreach ($rows as &$row) {
                if ((int)$row['id'] === $id) {
                    $row['status'] = $status;
                    break;
                }
            }
            MockDataService::saveAll(self::TABLE, $rows);
            return true;
        }

        SupabaseClient::getInstance()->update('iade', ['iade_id' => 'eq.' . $id], [
            'iade_durumu' => $status,
        ]);
        return true;
    }
}

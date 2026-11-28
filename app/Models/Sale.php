<?php

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;

class Sale
{
    private const TABLE = 'sales';

    public function getAll(array $filters = []): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_reverse(MockDataService::all(self::TABLE));
            $filtered = [];

            foreach ($rows as $row) {
                if (!empty($filters['status']) && ($row['status'] ?? '') !== $filters['status']) {
                    continue;
                }
                if (array_key_exists('store_id', $filters) && (int)($row['store_id'] ?? 0) !== (int)$filters['store_id']) {
                    continue;
                }
                if (!empty($filters['payment_method']) && ($row['payment_method'] ?? '') !== $filters['payment_method']) {
                    continue;
                }
                $filtered[] = $row;
            }

            if (!empty($filters['limit'])) {
                $filtered = array_slice($filtered, 0, (int)$filters['limit']);
            }
            return $filtered;
        }

        $sb = SupabaseClient::getInstance();
        $query = [
            'select' => '*',
            'order'  => 'siparis_id.desc',
        ];
        if (array_key_exists('store_id', $filters)) {
            $query['kirtasiye_id'] = 'eq.' . (int)$filters['store_id'];
        }
        if (!empty($filters['limit'])) {
            $query['limit'] = (int)$filters['limit'];
        }

        $siparisler = $sb->select('siparis', $query, false);
        $totals = $sb->select('siparis_toplam', ['select' => '*']);
        $payments = $sb->select('odeme', ['select' => '*']);
        $cargos = $sb->select('kargo', ['select' => '*']);
        $users = $sb->select('kullanici', ['select' => 'kullanici_id,ad,soyad']);
        $stores = $sb->select('kirtasiye', ['select' => 'kirtasiye_id,ad']);

        $totalMap = [];
        foreach ($totals as $t) $totalMap[(int)$t['siparis_id']] = (float)($t['toplam_tutar'] ?? 0);
        $payMap = [];
        foreach ($payments as $p) $payMap[(int)$p['siparis_id']] = $p;
        $cargoMap = [];
        foreach ($cargos as $c) $cargoMap[(int)$c['siparis_id']] = $c;
        $userMap = [];
        foreach ($users as $u) $userMap[$u['kullanici_id']] = trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? ''));
        $storeMap = [];
        foreach ($stores as $s) $storeMap[(int)$s['kirtasiye_id']] = $s['ad'] ?? '';

        $filtered = [];
        foreach ($siparisler as $s) {
            $id = (int)$s['siparis_id'];
            $pay = $payMap[$id] ?? null;
            $cargo = $cargoMap[$id] ?? null;
            $grandTotal = $totalMap[$id] ?? 0.0;
            $payMethodRaw = strtolower((string)($pay['odeme_yontemi'] ?? 'cash'));
            $payMethod = str_contains($payMethodRaw, 'kart') || str_contains($payMethodRaw, 'card') ? 'credit_card' : 'cash';

            if (!empty($filters['payment_method']) && $payMethod !== $filters['payment_method']) {
                continue;
            }

            $filtered[] = [
                'id'             => $id,
                'siparis_id'     => $id,
                'receipt_no'     => 'KRT-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT),
                'customer_id'    => $s['kullanici_id'] ?? null,
                'customer_name'  => !empty($s['kullanici_id']) ? ($userMap[$s['kullanici_id']] ?? 'Öğrenci') : 'Peşin Kasa Müşterisi',
                'store_id'       => (int)($s['kirtasiye_id'] ?? 1),
                'store_name'     => $storeMap[(int)($s['kirtasiye_id'] ?? 1)] ?? 'Kırtasiye Şubesi',
                'sale_type'      => 'pos',
                'payment_method' => $payMethod,
                'payment_status' => $pay['odeme_durumu'] ?? 'Ödendi',
                'order_status'   => $s['siparis_durum'] ?? 'Teslim Edildi',
                'cargo_company'  => $cargo['kargo_firmasi'] ?? 'Mağaza Kasa',
                'cargo_tracking' => $cargo['takip_no'] ?? '-',
                'cargo_fee'      => (float)($cargo['kargo_ucreti'] ?? 0),
                'subtotal'       => $grandTotal,
                'tax_total'      => round($grandTotal * 0.1667, 2),
                'discount_total' => 0.0,
                'grand_total'    => $grandTotal,
                'status'         => 'completed',
                'created_at'     => $s['tarih'] ?? date('Y-m-d H:i:s'),
            ];
        }

        return $filtered;
    }

    public function find(int $id, ?int $storeId = null): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            $sale = MockDataService::find(self::TABLE, $id);
            if ($sale && $storeId !== null && (int)($sale['store_id'] ?? 0) !== $storeId) {
                return null;
            }
            return $sale;
        }

        $sb = SupabaseClient::getInstance();
        $query = ['siparis_id' => 'eq.' . $id];
        if ($storeId !== null) {
            $query['kirtasiye_id'] = 'eq.' . $storeId;
        }
        $row = $sb->findOne('siparis', $query);
        if (!$row) {
            return null;
        }

        $all = $this->getAll($storeId !== null ? ['store_id' => $storeId] : []);
        $found = null;
        foreach ($all as $s) {
            if ((int)$s['id'] === $id) {
                $found = $s;
                break;
            }
        }
        if (!$found) {
            return null;
        }

        $detaylar = $sb->select('siparis_detay', ['siparis_id' => 'eq.' . $id], false);
        $urunler = $sb->select('urun', ['select' => 'urun_id,urun_adi']);
        $urunMap = [];
        foreach ($urunler as $u) {
            $urunMap[(int)$u['urun_id']] = $u['urun_adi'] ?? '';
        }

        $items = [];
        foreach ($detaylar as $d) {
            $pid = (int)$d['urun_id'];
            $qty = (int)($d['adet'] ?? 1);
            $price = (float)($d['birim_fiyat'] ?? 0);
            $items[] = [
                'id'                => $pid,
                'product_id'        => $pid,
                'product_name'      => $urunMap[$pid] ?? ('Ürün #' . $pid),
                'quantity'          => $qty,
                'unit_price'        => $price,
                'line_total'        => round($qty * $price, 2),
                'returned_quantity' => 0.0,
            ];
        }
        $found['items'] = $items;
        return $found;
    }

    public function getDailySummary(?string $date = null, ?int $storeId = null): array
    {
        $date = $date ?? date('Y-m-d');
        $sales = $storeId !== null || SupabaseClient::isEnabled()
            ? $this->getAll($storeId !== null ? ['store_id' => $storeId] : [])
            : MockDataService::all(self::TABLE);

        $count = 0;
        $total = 0.0;
        $cash = 0.0;
        $card = 0.0;

        foreach ($sales as $s) {
            if (str_starts_with((string)($s['created_at'] ?? ''), $date)) {
                $count++;
                $amt = (float)($s['grand_total'] ?? 0);
                $total += $amt;
                if (($s['payment_method'] ?? '') === 'cash') {
                    $cash += $amt;
                } else {
                    $card += $amt;
                }
            }
        }

        return [
            'date'              => $date,
            'total_sales_count' => $count,
            'total_revenue'     => $total,
            'cash_total'        => $cash,
            'card_total'        => $card
        ];
    }

    public function create(array $saleData, array $items): int
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);
            $receiptNo = $saleData['receipt_no'] ?? ('KRT-' . date('Ymd') . '-' . str_pad((string)$newId, 4, '0', STR_PAD_LEFT));

            $formattedItems = [];
            foreach ($items as $idx => $item) {
                $formattedItems[] = [
                    'id'                => ($newId * 100) + $idx + 1,
                    'product_id'        => (int)$item['product_id'],
                    'product_name'      => $item['product_name'] ?? 'Kırtasiye Ürünü',
                    'quantity'          => (float)$item['quantity'],
                    'unit_price'        => (float)$item['unit_price'],
                    'line_total'        => (float)$item['line_total'],
                    'returned_quantity' => 0.0
                ];
            }

            $rows[] = [
                'id'             => $newId,
                'receipt_no'     => $receiptNo,
                'customer_id'    => $saleData['customer_id'] ?? null,
                'customer_name'  => $saleData['customer_name'] ?? 'Peşin Kasa Müşterisi',
                'store_id'       => (int)($saleData['store_id'] ?? 1),
                'store_name'     => 'İTÜ Ayazağa Merkez Kırtasiye',
                'sale_type'      => $saleData['sale_type'] ?? 'pos',
                'payment_method' => $saleData['payment_method'] ?? 'cash',
                'payment_status' => 'Ödendi',
                'order_status'   => 'Teslim Edildi',
                'cargo_company'  => 'Mağaza Kasa',
                'cargo_tracking' => '-',
                'cargo_fee'      => 0.00,
                'subtotal'       => (float)($saleData['subtotal'] ?? 0),
                'tax_total'      => (float)($saleData['tax_total'] ?? 0),
                'discount_total' => (float)($saleData['discount_total'] ?? 0),
                'grand_total'    => (float)($saleData['grand_total'] ?? 0),
                'status'         => 'completed',
                'created_at'     => date('Y-m-d H:i:s'),
                'items'          => $formattedItems
            ];

            MockDataService::saveAll(self::TABLE, $rows);
            return $newId;
        }

        $orderModel = new Order();
        $order = $orderModel->createOrder([
            'student_id'     => $saleData['customer_id'] ?? null,
            'store_id'       => (int)($saleData['store_id'] ?? 1),
            'payment_status' => 'paid',
            'payment_method' => ($saleData['payment_method'] ?? 'cash') === 'credit_card' ? 'Kredi Kartı' : 'Nakit',
            'order_status'   => 'Teslim Edildi',
        ], $items);

        return (int)($order['id'] ?? 0);
    }

    public function updateOrderStatus(int $id, string $orderStatus, ?string $cargoCompany = null, ?string $cargoTracking = null): bool
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            foreach ($rows as &$row) {
                if ((int)$row['id'] === $id) {
                    $row['order_status'] = $orderStatus;
                    if ($cargoCompany !== null) $row['cargo_company'] = $cargoCompany;
                    if ($cargoTracking !== null) $row['cargo_tracking'] = $cargoTracking;
                    MockDataService::saveAll(self::TABLE, $rows);
                    return true;
                }
            }
            return false;
        }

        $sb = SupabaseClient::getInstance();
        $sb->update('siparis', ['siparis_id' => 'eq.' . $id], [
            'siparis_durum' => $orderStatus,
        ]);

        if ($cargoCompany !== null || $cargoTracking !== null) {
            $existingCargo = $sb->findOne('kargo', ['siparis_id' => 'eq.' . $id]);
            if ($existingCargo) {
                $sb->update('kargo', ['siparis_id' => 'eq.' . $id], [
                    'kargo_firmasi' => $cargoCompany ?? ($existingCargo['kargo_firmasi'] ?? ''),
                    'takip_no'      => $cargoTracking ?? ($existingCargo['takip_no'] ?? ''),
                    'kargo_durumu'  => $orderStatus,
                ]);
            } else {
                $sb->insert('kargo', [
                    'siparis_id'    => $id,
                    'kargo_firmasi' => $cargoCompany ?? 'Kampüs Kargo',
                    'takip_no'      => $cargoTracking ?? '-',
                    'kargo_durumu'  => $orderStatus,
                    'kargo_ucreti'  => 0,
                ]);
            }
        }

        return true;
    }
}

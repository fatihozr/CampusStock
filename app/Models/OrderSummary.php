<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Services\MockDataService;
use App\Services\SupabaseClient;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Dashboard ve raporlar için sipariş özetleri (eski Sale modelinin yerini alır).
 * Veri siparişlerden gelir (Supabase: siparis, siparis_toplam, odeme, siparis_detay).
 * İptal edilen siparişler sayıma ve ciroya katılmaz.
 */
final class OrderSummary
{
    private const MOCK_TABLE = 'orders';
    private const PAGE_SIZE = 1000;

    /**
     * Siparişler, en yeniden eskiye.
     *
     * @param array{store_id?:int, date_start?:string, date_end_exclusive?:string, limit?:int, offset?:int} $filters
     * @return list<array{id:int, order_no:string, student_name:?string, store_id:?int, store_name:?string,
     *                    payment_method:?string, payment_status:?string, order_status:?string,
     *                    total_amount:float, created_at:?string}>
     */
    public function getAll(array $filters = []): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_reverse(MockDataService::all(self::MOCK_TABLE));
            $rows = array_values(array_filter($rows, fn(array $r): bool => $this->matchesMock($r, $filters)));
            if (!empty($filters['limit'])) {
                $rows = array_slice($rows, max(0, (int)($filters['offset'] ?? 0)), (int)$filters['limit']);
            }
            return array_map(fn(array $r): array => [
                'id'             => (int)$r['id'],
                'order_no'       => self::orderNo((int)$r['id']),
                'student_name'   => $r['student_name'] ?? null,
                'store_id'       => isset($r['store_id']) ? (int)$r['store_id'] : null,
                'store_name'     => $r['store_name'] ?? null,
                'payment_method' => $r['payment_method'] ?? null,
                'payment_status' => $r['payment_status'] ?? null,
                'order_status'   => $r['order_status'] ?? null,
                'total_amount'   => (float)($r['total_amount'] ?? 0),
                'created_at'     => $r['created_at'] ?? null,
            ], $rows);
        }

        $sb = SupabaseClient::getInstance();
        $query = ['select' => 'siparis_id,kullanici_id,kirtasiye_id,tarih,siparis_durum', 'order' => 'siparis_id.desc'];
        if (isset($filters['store_id'])) {
            $query['kirtasiye_id'] = 'eq.' . (int)$filters['store_id'];
        }
        $start = $filters['date_start'] ?? null;
        $end = $filters['date_end_exclusive'] ?? null;
        if ($start !== null && $end !== null) {
            $query['and'] = '(tarih.gte.' . $start . ',tarih.lt.' . $end . ')';
        } elseif ($start !== null) {
            $query['tarih'] = 'gte.' . $start;
        } elseif ($end !== null) {
            $query['tarih'] = 'lt.' . $end;
        }
        if (!empty($filters['limit'])) {
            $query['limit'] = (int)$filters['limit'];
        }
        if (isset($filters['offset'])) {
            $query['offset'] = max(0, (int)$filters['offset']);
        }

        $orders = $sb->select('siparis', $query, false);
        if ($orders === []) {
            return [];
        }
        $orderIds = array_map(fn(array $o): int => (int)$o['siparis_id'], $orders);
        $totals = [];
        foreach (self::selectIn($sb, 'siparis_toplam', 'siparis_id,toplam_tutar', 'siparis_id', $orderIds) as $t) {
            $totals[(int)$t['siparis_id']] = (float)($t['toplam_tutar'] ?? 0);
        }
        $payments = [];
        foreach (self::selectIn($sb, 'odeme', 'siparis_id,odeme_yontemi,odeme_durumu', 'siparis_id', $orderIds) as $p) {
            $payments[(int)$p['siparis_id']] = $p;
        }
        $studentIds = array_values(array_unique(array_filter(array_map(fn(array $o): string => (string)($o['kullanici_id'] ?? ''), $orders))));
        $students = [];
        foreach (self::selectIn($sb, 'kullanici', 'kullanici_id,ad,soyad', 'kullanici_id', $studentIds) as $u) {
            $students[(string)$u['kullanici_id']] = trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? ''));
        }
        $stores = [];
        foreach ($sb->select('kirtasiye', ['select' => 'kirtasiye_id,ad']) as $st) {
            $stores[(int)$st['kirtasiye_id']] = (string)($st['ad'] ?? '');
        }

        return array_map(function (array $o) use ($totals, $payments, $students, $stores): array {
            $id = (int)$o['siparis_id'];
            $storeId = isset($o['kirtasiye_id']) ? (int)$o['kirtasiye_id'] : null;
            return [
                'id'             => $id,
                'order_no'       => self::orderNo($id),
                'student_name'   => $students[(string)($o['kullanici_id'] ?? '')] ?? null,
                'store_id'       => $storeId,
                'store_name'     => $storeId !== null ? ($stores[$storeId] ?? null) : null,
                'payment_method' => $payments[$id]['odeme_yontemi'] ?? null,
                'payment_status' => $payments[$id]['odeme_durumu'] ?? null,
                'order_status'   => $o['siparis_durum'] ?? null,
                'total_amount'   => $totals[$id] ?? 0.0,
                'created_at'     => $o['tarih'] ?? null,
            ];
        }, $orders);
    }

    /** @return array{date:string, total_orders_count:int, total_revenue:float} */
    public function getDailySummary(?string $date = null, ?int $storeId = null): array
    {
        $date ??= date('Y-m-d');
        if (DateTimeImmutable::createFromFormat('!Y-m-d', $date) === false) {
            throw new InvalidArgumentException('Günlük özet için YYYY-AA-GG biçiminde tarih belirtilmelidir.');
        }
        $end = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
        return ['date' => $date] + $this->summarize($date, $end, $storeId);
    }

    /** @return array{month:string, total_orders_count:int, total_revenue:float} */
    public function getMonthlySummary(?string $month = null, ?int $storeId = null): array
    {
        $month ??= date('Y-m');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new InvalidArgumentException('Aylık sipariş özeti için YYYY-MM biçiminde ay belirtilmelidir.');
        }
        $start = $month . '-01';
        $end = (new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
        return ['month' => $month] + $this->summarize($start, $end, $storeId);
    }

    /**
     * Ürün bazında satılan adet ve tutar (iptal edilen siparişler hariç), en çok satılandan başlayarak.
     *
     * @return list<array{product_id:int, total_sold_qty:float, total_revenue:float}>
     */
    public function getProductTotals(?int $storeId = null): array
    {
        $validOrderIds = [];
        foreach ($this->allOrders(null, null, $storeId) as $order) {
            if (!self::isCancelled($order)) {
                $validOrderIds[$order['id']] = true;
            }
        }

        if (!SupabaseClient::isEnabled()) {
            $lines = [];
            foreach (MockDataService::all(self::MOCK_TABLE) as $r) {
                if (isset($validOrderIds[(int)$r['id']])) {
                    foreach ($r['items'] ?? [] as $item) {
                        $lines[] = ['product_id' => (int)$item['product_id'], 'quantity' => (float)$item['quantity'], 'unit_price' => (float)$item['unit_price']];
                    }
                }
            }
        } else {
            $lines = [];
            foreach (SupabaseClient::getInstance()->select('siparis_detay', ['select' => 'siparis_id,urun_id,adet,birim_fiyat'], false) as $d) {
                if (isset($validOrderIds[(int)$d['siparis_id']])) {
                    $lines[] = ['product_id' => (int)$d['urun_id'], 'quantity' => (float)($d['adet'] ?? 0), 'unit_price' => (float)($d['birim_fiyat'] ?? 0)];
                }
            }
        }

        $totals = [];
        foreach ($lines as $line) {
            $pid = $line['product_id'];
            $totals[$pid]['total_sold_qty'] = ($totals[$pid]['total_sold_qty'] ?? 0.0) + $line['quantity'];
            $totals[$pid]['total_revenue'] = ($totals[$pid]['total_revenue'] ?? 0.0) + $line['quantity'] * $line['unit_price'];
        }
        $rows = [];
        foreach ($totals as $pid => $t) {
            $rows[] = ['product_id' => (int)$pid, 'total_sold_qty' => $t['total_sold_qty'], 'total_revenue' => round($t['total_revenue'], 2)];
        }
        usort($rows, fn(array $a, array $b): int => $b['total_sold_qty'] <=> $a['total_sold_qty']);
        return $rows;
    }

    /** @return array{total_orders_count:int, total_revenue:float} */
    private function summarize(string $start, string $endExclusive, ?int $storeId): array
    {
        $orders = array_filter($this->allOrders($start, $endExclusive, $storeId), fn(array $o): bool => !self::isCancelled($o));
        return [
            'total_orders_count' => count($orders),
            'total_revenue'      => round(array_sum(array_column($orders, 'total_amount')), 2),
        ];
    }

    /** Sayfalayarak tüm siparişleri okur. */
    private function allOrders(?string $start, ?string $endExclusive, ?int $storeId): array
    {
        $filters = [];
        if ($start !== null) {
            $filters['date_start'] = $start;
        }
        if ($endExclusive !== null) {
            $filters['date_end_exclusive'] = $endExclusive;
        }
        if ($storeId !== null) {
            $filters['store_id'] = $storeId;
        }
        $all = [];
        for ($offset = 0; ; $offset += self::PAGE_SIZE) {
            $page = $this->getAll($filters + ['limit' => self::PAGE_SIZE, 'offset' => $offset]);
            $all = array_merge($all, $page);
            if (count($page) < self::PAGE_SIZE) {
                return $all;
            }
        }
    }

    private static function isCancelled(array $order): bool
    {
        return ($order['order_status'] ?? null) === OrderStatus::Cancelled->value;
    }

    private function matchesMock(array $r, array $filters): bool
    {
        if (isset($filters['store_id']) && (int)($r['store_id'] ?? 0) !== (int)$filters['store_id']) {
            return false;
        }
        $day = substr((string)($r['created_at'] ?? ''), 0, 10);
        if (isset($filters['date_start']) && $day < $filters['date_start']) {
            return false;
        }
        if (isset($filters['date_end_exclusive']) && $day >= $filters['date_end_exclusive']) {
            return false;
        }
        return true;
    }

    /** Supabase `in.(...)` filtresini parçalara böler; uzun kimlik listeleri URL sınırını aşmasın. */
    private const IN_CHUNK_SIZE = 100;

    /**
     * @param list<int|string> $values
     * @return list<array<string, mixed>>
     */
    private static function selectIn(SupabaseClient $sb, string $table, string $columns, string $column, array $values): array
    {
        $rows = [];
        foreach (array_chunk(array_values(array_unique($values)), self::IN_CHUNK_SIZE) as $chunk) {
            $part = $sb->select($table, ['select' => $columns, $column => 'in.(' . implode(',', $chunk) . ')'], false);
            array_push($rows, ...$part);
        }
        return $rows;
    }

    private static function orderNo(int $id): string
    {
        return 'SIP-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
    }
}

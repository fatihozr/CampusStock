<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Repositories\OrderRepository;
use App\Repositories\Repositories;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Dashboard ve raporlar için sipariş özetleri (eski Sale modelinin yerini alır).
 * İptal edilen siparişler sayıma ve ciroya katılmaz. Veri erişimi OrderRepository'dedir.
 */
final class OrderSummary
{
    private const PAGE_SIZE = 1000;

    private OrderRepository $repository;

    public function __construct(?OrderRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::orders();
    }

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
        $rows = $this->repository->summaries(
            isset($filters['store_id']) ? (int)$filters['store_id'] : null,
            $filters['date_start'] ?? null,
            $filters['date_end_exclusive'] ?? null,
            !empty($filters['limit']) ? (int)$filters['limit'] : null,
            max(0, (int)($filters['offset'] ?? 0))
        );

        return array_map(static fn(array $r): array => [
            'id'             => (int)$r['id'],
            'order_no'       => Order::orderNo((int)$r['id']),
            'student_name'   => $r['student_name'],
            'store_id'       => $r['store_id'],
            'store_name'     => $r['store_name'],
            'payment_method' => $r['payment_method'],
            'payment_status' => $r['payment_status'],
            'order_status'   => $r['order_status'],
            'total_amount'   => (float)$r['total_amount'],
            'created_at'     => $r['created_at'],
        ], $rows);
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
     * Kalemler yalnızca geçerli siparişlerin kimlikleriyle okunur (tüm tablo okunmaz).
     *
     * @return list<array{product_id:int, total_sold_qty:float, total_revenue:float}>
     */
    public function getProductTotals(?int $storeId = null): array
    {
        $validOrderIds = [];
        foreach ($this->allOrders(null, null, $storeId) as $order) {
            if (!self::isCancelled($order)) {
                $validOrderIds[] = (int)$order['id'];
            }
        }

        $totals = [];
        foreach ($this->repository->itemLines($validOrderIds) as $line) {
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
        $all = [];
        for ($offset = 0; ; $offset += self::PAGE_SIZE) {
            $page = $this->repository->summaries($storeId, $start, $endExclusive, self::PAGE_SIZE, $offset);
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
}

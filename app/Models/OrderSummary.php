<?php

declare(strict_types=1);

namespace App\Models;

use App\Config\App;
use App\Enums\OrderStatus;
use App\Repositories\OrderRepository;
use App\Repositories\Repositories;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Dashboard ve raporlar için sipariş özetleri (eski Sale modelinin yerini alır).
 * İptal edilen siparişler sayıma ve ciroya katılmaz. Veri erişimi OrderRepository'dedir.
 * Gün ve ay sınırları uygulama saat diliminde (App::TIMEZONE) kurulur.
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
     *        Tarihler YYYY-AA-GG; o günün uygulama saat dilimindeki başlangıcı sınır olur.
     * @return list<array{id:int, order_no:string, student_name:?string, store_id:?int, store_name:?string,
     *                    payment_method:?string, payment_status:?string, order_status:?string,
     *                    total_amount:float, created_at:?string}>
     */
    public function getAll(array $filters = []): array
    {
        $rows = $this->repository->summaries(
            isset($filters['store_id']) ? (int)$filters['store_id'] : null,
            isset($filters['date_start']) ? self::dayStart((string)$filters['date_start']) : null,
            isset($filters['date_end_exclusive']) ? self::dayStart((string)$filters['date_end_exclusive']) : null,
            !empty($filters['limit']) ? (int)$filters['limit'] : null,
            max(0, (int)($filters['offset'] ?? 0))
        );

        return array_map(static fn (array $r): array => [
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
        $date ??= (new DateTimeImmutable('now', self::timezone()))->format('Y-m-d');
        $start = self::dayStart($date, 'Günlük özet için YYYY-AA-GG biçiminde tarih belirtilmelidir.');
        return ['date' => $date] + $this->summarize($start, $start->modify('+1 day'), $storeId);
    }

    /** @return array{month:string, total_orders_count:int, total_revenue:float} */
    public function getMonthlySummary(?string $month = null, ?int $storeId = null): array
    {
        $month ??= (new DateTimeImmutable('now', self::timezone()))->format('Y-m');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new InvalidArgumentException('Aylık sipariş özeti için YYYY-MM biçiminde ay belirtilmelidir.');
        }
        $start = self::dayStart($month . '-01');
        return ['month' => $month] + $this->summarize($start, $start->modify('+1 month'), $storeId);
    }

    /**
     * Ürün bazında satılan adet ve tutar (iptal edilen siparişler hariç), en çok satılandan başlayarak.
     * Kalemler yalnızca geçerli siparişlerin kimlikleriyle okunur (tüm tablo okunmaz).
     *
     * @param string|null $month YYYY-MM verilirse yalnızca o ayın siparişleri
     * @return list<array{product_id:int, total_sold_qty:float, total_revenue:float}>
     */
    public function getProductTotals(?int $storeId = null, ?string $month = null): array
    {
        $start = null;
        if ($month !== null) {
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                throw new InvalidArgumentException('Ürün satış toplamı için YYYY-MM biçiminde ay belirtilmelidir.');
            }
            $start = self::dayStart($month . '-01');
        }
        $validOrderIds = [];
        foreach ($this->allOrders($start, $start?->modify('+1 month'), $storeId) as $order) {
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
        usort($rows, fn (array $a, array $b): int => $b['total_sold_qty'] <=> $a['total_sold_qty']);
        return $rows;
    }

    /**
     * Ayın siparişleri kırtasiyeye göre (iptaller hariç); siparişler tek seferde okunur.
     *
     * @param string $month YYYY-MM
     * @return array<int, array{total_orders_count:int, total_revenue:float}> kırtasiye kimliği => toplam; siparişi olmayan kırtasiye yer almaz
     */
    public function getMonthlyTotalsByStore(string $month): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new InvalidArgumentException('Aylık sipariş özeti için YYYY-MM biçiminde ay belirtilmelidir.');
        }
        $start = self::dayStart($month . '-01');
        $totals = [];
        foreach ($this->allOrders($start, $start->modify('+1 month'), null) as $order) {
            if (self::isCancelled($order) || $order['store_id'] === null) {
                continue;
            }
            $storeId = (int)$order['store_id'];
            $totals[$storeId]['total_orders_count'] = ($totals[$storeId]['total_orders_count'] ?? 0) + 1;
            $totals[$storeId]['total_revenue'] = round(($totals[$storeId]['total_revenue'] ?? 0.0) + (float)$order['total_amount'], 2);
        }
        return $totals;
    }

    /** @return array{total_orders_count:int, total_revenue:float} */
    private function summarize(DateTimeImmutable $start, DateTimeImmutable $endExclusive, ?int $storeId): array
    {
        $orders = array_filter($this->allOrders($start, $endExclusive, $storeId), fn (array $o): bool => !self::isCancelled($o));
        return [
            'total_orders_count' => count($orders),
            'total_revenue'      => round(array_sum(array_column($orders, 'total_amount')), 2),
        ];
    }

    /** Sayfalayarak tüm siparişleri okur. */
    private function allOrders(?DateTimeImmutable $start, ?DateTimeImmutable $endExclusive, ?int $storeId): array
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

    /** YYYY-AA-GG gününün uygulama saat dilimindeki başlangıcı (ör. 2026-12-11T00:00:00+03:00). */
    private static function dayStart(string $date, string $error = 'Tarih YYYY-AA-GG biçiminde olmalıdır.'): DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, self::timezone());
        if ($day === false || $day->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException($error);
        }
        return $day;
    }

    private static function timezone(): DateTimeZone
    {
        return new DateTimeZone(App::TIMEZONE);
    }

    private static function isCancelled(array $order): bool
    {
        return ($order['order_status'] ?? null) === OrderStatus::Cancelled->value;
    }
}

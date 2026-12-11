<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Services\SupabaseClient;
use DomainException;
use Exception;

/**
 * Siparişler Supabase'de. Yazma RPC'lerle atomiktir: campusstock_create_student_order (009)
 * ve campusstock_update_order_status (007, 012, 013).
 */
final class SupabaseOrderRepository implements OrderRepository
{
    /** `in.(...)` süzgeci parçalara bölünür; uzun kimlik listeleri URL sınırını aşmasın. */
    private const IN_CHUNK_SIZE = 100;

    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function create(array $order, array $items): int
    {
        $sb = $this->client();
        $rpcResult = $sb->rpc('campusstock_create_student_order', self::withCardDetails($order, [
            'p_kullanici_id'      => $this->requireUuid($order['student_id']),
            'p_kirtasiye_id'      => $order['store_id'],
            'p_items'             => array_map(static fn(array $item): array => [
                'product_id' => (int)$item['product_id'],
                'quantity'   => (int)$item['quantity'],
            ], $items),
            'p_expected_subtotal' => $order['subtotal'],
            'p_delivery_type'     => $order['delivery_type']->value,
            'p_shipping_fee'      => $order['shipping_fee'],
            'p_payment_method'    => $order['payment_method']->value,
            'p_clear_cart'        => $order['clear_cart'],
        ]));
        $orderId = is_numeric($rpcResult) ? (int)$rpcResult : 0;
        if ($orderId <= 0) {
            throw new Exception('Supabase sipariş işlemi geçerli bir sipariş kimliği döndürmedi.');
        }

        foreach (['siparis', 'siparis_detay', 'odeme', 'kargo', 'stok', 'stok_hareket', 'siparis_hareket', 'sepet_urun'] as $table) {
            $sb->clearCache($table);
        }
        return $orderId;
    }

    public function findAll(array $filters, int $limit, int $offset): array
    {
        $sb = $this->client();
        $query = [
            'select' => '*',
            'order'  => 'siparis_id.desc',
        ];
        if (!empty($filters['order_id'])) {
            $query['siparis_id'] = 'eq.' . (int)$filters['order_id'];
        }
        // Öğrenci süzgeci verildiyse geçerli bir UUID olmalı; değilse hiçbir sipariş dönmez (süzgeç kalkmış sayılmaz).
        if (array_key_exists('student_id', $filters)) {
            if (!self::isUuid($filters['student_id'])) {
                return [];
            }
            $query['kullanici_id'] = 'eq.' . $filters['student_id'];
        }
        if (!empty($filters['store_id'])) {
            $query['kirtasiye_id'] = 'eq.' . (int)$filters['store_id'];
        }
        if (isset($filters['store_ids'])) {
            if ($filters['store_ids'] === []) {
                return [];
            }
            $query['kirtasiye_id'] = 'in.(' . implode(',', $filters['store_ids']) . ')';
        }
        if (!empty($filters['order_status'])) {
            $query['siparis_durum'] = 'eq.' . $filters['order_status'];
        }
        $query['limit'] = $limit;
        $query['offset'] = $offset;

        $orders = $sb->select('siparis', $query, false);
        if ($orders === []) {
            return [];
        }
        $orderIds = array_map(static fn(array $o): int => (int)$o['siparis_id'], $orders);
        $studentIds = array_values(array_unique(array_filter(array_map(static fn(array $o): string => (string)($o['kullanici_id'] ?? ''), $orders))));

        $totalMap = [];
        foreach ($this->selectIn('siparis_toplam', 'siparis_id,toplam_tutar', 'siparis_id', $orderIds) as $t) {
            $totalMap[(int)$t['siparis_id']] = (float)($t['toplam_tutar'] ?? 0);
        }
        $userMap = [];
        foreach ($this->selectIn('kullanici', 'kullanici_id,ad,soyad,telefon,email', 'kullanici_id', $studentIds) as $u) {
            $userMap[(string)$u['kullanici_id']] = $u;
        }
        $storeMap = [];
        foreach ($sb->select('kirtasiye', ['select' => 'kirtasiye_id,ad']) as $s) {
            $storeMap[(int)$s['kirtasiye_id']] = (string)($s['ad'] ?? '');
        }
        $payMap = [];
        foreach ($this->selectIn('odeme', 'siparis_id,odeme_yontemi,odeme_durumu', 'siparis_id', $orderIds) as $p) {
            $payMap[(int)$p['siparis_id']] = $p;
        }
        $shipmentMap = [];
        foreach ($this->selectIn('kargo', 'siparis_id,kargo_ucreti', 'siparis_id', $orderIds) as $k) {
            $shipmentMap[(int)$k['siparis_id']] = $k;
        }

        return array_map(function (array $o) use ($totalMap, $userMap, $storeMap, $payMap, $shipmentMap): array {
            $id = (int)$o['siparis_id'];
            $uid = (string)($o['kullanici_id'] ?? '');
            $sid = (int)($o['kirtasiye_id'] ?? 1);
            $u = $userMap[$uid] ?? null;
            $p = $payMap[$id] ?? null;
            $delivery = isset($shipmentMap[$id]) ? DeliveryType::Shipping : DeliveryType::Pickup;
            $shippingFee = $delivery === DeliveryType::Shipping
                ? (isset($shipmentMap[$id]['kargo_ucreti']) ? (float)$shipmentMap[$id]['kargo_ucreti'] : null)
                : 0.0;

            return [
                'id'                => $id,
                'delivery_type'     => $delivery->value,
                'shipping_fee'      => $shippingFee,
                'student_id'        => $uid,
                'student_full_name' => $u ? trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? '')) : 'Misafir Kullanıcı',
                'student_phone'     => $u['telefon'] ?? '',
                'student_email'     => $u['email'] ?? '',
                'store_id'          => $sid,
                'store_name'        => $storeMap[$sid] ?? ('Şube #' . $sid),
                'total_amount'      => $totalMap[$id] ?? 0.0,
                'payment_status'    => $p['odeme_durumu'] ?? 'Bekliyor',
                'payment_method'    => $p['odeme_yontemi'] ?? 'Nakit',
                'order_status'      => $o['siparis_durum'] ?? 'Hazırlanıyor',
                'created_at'        => $o['tarih'] ?? date('Y-m-d H:i:s'),
            ];
        }, $orders);
    }

    public function findItems(int $orderId): array
    {
        $sb = $this->client();
        $detaylar = $sb->select('siparis_detay', ['siparis_id' => 'eq.' . $orderId], false);
        $productIds = array_values(array_unique(array_map(static fn(array $d): int => (int)$d['urun_id'], $detaylar)));
        $urunMap = [];
        foreach ($this->selectIn('urun', 'urun_id,urun_adi,gorsel_url', 'urun_id', $productIds) as $u) {
            $urunMap[(int)$u['urun_id']] = $u;
        }

        return array_map(static function (array $d) use ($urunMap): array {
            $pid = (int)$d['urun_id'];
            $qty = (int)($d['adet'] ?? 1);
            $price = (float)($d['birim_fiyat'] ?? 0);
            return [
                'id'           => $pid,
                'order_id'     => (int)$d['siparis_id'],
                'product_id'   => $pid,
                'product_name' => $urunMap[$pid]['urun_adi'] ?? ('Ürün #' . $pid),
                'quantity'     => $qty,
                'unit_price'   => $price,
                'line_total'   => round($qty * $price, 2),
                'image_url'    => $urunMap[$pid]['gorsel_url'] ?? '',
            ];
        }, $detaylar);
    }

    public function changeStatus(int $id, OrderStatus $next, ?string $managerId): void
    {
        $sb = $this->client();
        $sb->rpc('campusstock_update_order_status', [
            'p_siparis_id'  => $id,
            'p_yeni_durum'  => $next->value,
            'p_yonetici_id' => $managerId,
        ]);
        foreach (['siparis', 'stok', 'stok_hareket', 'siparis_hareket', 'kargo', 'odeme'] as $table) {
            $sb->clearCache($table);
        }
    }

    public function summaries(?int $storeId, ?string $dateStart, ?string $dateEndExclusive, ?int $limit, int $offset): array
    {
        $sb = $this->client();
        $query = ['select' => 'siparis_id,kullanici_id,kirtasiye_id,tarih,siparis_durum', 'order' => 'siparis_id.desc'];
        if ($storeId !== null) {
            $query['kirtasiye_id'] = 'eq.' . $storeId;
        }
        if ($dateStart !== null && $dateEndExclusive !== null) {
            $query['and'] = '(tarih.gte.' . $dateStart . ',tarih.lt.' . $dateEndExclusive . ')';
        } elseif ($dateStart !== null) {
            $query['tarih'] = 'gte.' . $dateStart;
        } elseif ($dateEndExclusive !== null) {
            $query['tarih'] = 'lt.' . $dateEndExclusive;
        }
        if ($limit !== null) {
            $query['limit'] = $limit;
        }
        $query['offset'] = $offset;

        $orders = $sb->select('siparis', $query, false);
        if ($orders === []) {
            return [];
        }
        $orderIds = array_map(static fn(array $o): int => (int)$o['siparis_id'], $orders);
        $totals = [];
        foreach ($this->selectIn('siparis_toplam', 'siparis_id,toplam_tutar', 'siparis_id', $orderIds) as $t) {
            $totals[(int)$t['siparis_id']] = (float)($t['toplam_tutar'] ?? 0);
        }
        $payments = [];
        foreach ($this->selectIn('odeme', 'siparis_id,odeme_yontemi,odeme_durumu', 'siparis_id', $orderIds) as $p) {
            $payments[(int)$p['siparis_id']] = $p;
        }
        $studentIds = array_values(array_unique(array_filter(array_map(static fn(array $o): string => (string)($o['kullanici_id'] ?? ''), $orders))));
        $students = [];
        foreach ($this->selectIn('kullanici', 'kullanici_id,ad,soyad', 'kullanici_id', $studentIds) as $u) {
            $students[(string)$u['kullanici_id']] = trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? ''));
        }
        $stores = [];
        foreach ($sb->select('kirtasiye', ['select' => 'kirtasiye_id,ad']) as $st) {
            $stores[(int)$st['kirtasiye_id']] = (string)($st['ad'] ?? '');
        }

        return array_map(static function (array $o) use ($totals, $payments, $students, $stores): array {
            $id = (int)$o['siparis_id'];
            $sid = isset($o['kirtasiye_id']) ? (int)$o['kirtasiye_id'] : null;
            return [
                'id'             => $id,
                'student_name'   => $students[(string)($o['kullanici_id'] ?? '')] ?? null,
                'store_id'       => $sid,
                'store_name'     => $sid !== null ? ($stores[$sid] ?? null) : null,
                'payment_method' => $payments[$id]['odeme_yontemi'] ?? null,
                'payment_status' => $payments[$id]['odeme_durumu'] ?? null,
                'order_status'   => $o['siparis_durum'] ?? null,
                'total_amount'   => $totals[$id] ?? 0.0,
                'created_at'     => $o['tarih'] ?? null,
            ];
        }, $orders);
    }

    public function itemLines(array $orderIds): array
    {
        $lines = [];
        foreach ($this->selectIn('siparis_detay', 'siparis_id,urun_id,adet,birim_fiyat', 'siparis_id', $orderIds) as $d) {
            $lines[] = [
                'order_id'   => (int)$d['siparis_id'],
                'product_id' => (int)$d['urun_id'],
                'quantity'   => (float)($d['adet'] ?? 0),
                'unit_price' => (float)($d['birim_fiyat'] ?? 0),
            ];
        }
        return $lines;
    }

    /**
     * Kimlik listesine göre okur; liste parçalara bölünür. Her parça 1000 satır sınırının altında kalır
     * (parça başına en fazla 100 kimlik; sipariş başına kalem sayısı küçüktür).
     *
     * @param list<int|string> $values
     * @return list<array<string, mixed>>
     */
    private function selectIn(string $table, string $columns, string $column, array $values): array
    {
        $rows = [];
        foreach (array_chunk(array_values(array_unique($values)), self::IN_CHUNK_SIZE) as $chunk) {
            $part = $this->client()->select($table, ['select' => $columns, $column => 'in.(' . implode(',', $chunk) . ')'], false);
            array_push($rows, ...$part);
        }
        return $rows;
    }

    /**
     * Kart bilgisi yalnızca kartla ödemede RPC'ye eklenir (009'da varsayılanı null). Teslimde ödemede
     * parametreler hiç gönderilmez; böylece kod 009'dan önce yayınlansa da 008'in imzası çalışır.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function withCardDetails(array $order, array $params): array
    {
        if ($order['payment_method'] === PaymentMethod::CardDemo) {
            $params['p_card_holder'] = $order['card_holder'];
            $params['p_card_last4'] = $order['card_last4'];
        }
        return $params;
    }

    /**
     * Supabase'de öğrenci kimliği UUID'dir. Geçersiz kimlikle sipariş yazılmaz
     * (önceden başka bir kullanıcının kimliğine düşülüyordu).
     */
    private function requireUuid(string $studentId): string
    {
        if (!self::isUuid($studentId)) {
            throw new DomainException('Oturum açmış öğrenci bulunamadı.', 403);
        }
        return $studentId;
    }

    private static function isUuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

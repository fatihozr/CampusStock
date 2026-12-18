<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Services\SupabaseClient;
use DateTimeImmutable;
use DomainException;
use Exception;

/**
 * Siparişler Supabase'de. Yazma RPC'lerle atomiktir: campusstock_create_student_order (009),
 * sepetten çok kırtasiyeli sipariş campusstock_create_student_orders (017) ve
 * campusstock_update_order_status (007, 012, 013, 018); kargo bilgisiyle kargoya verme campusstock_ship_order (018).
 */
final class SupabaseOrderRepository implements OrderRepository
{
    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function create(array $order, array $items): int
    {
        $sb = $this->client();
        $rpcResult = $sb->rpc('campusstock_create_student_order', self::withCardDetails($order, [
            'p_kullanici_id'      => $this->requireUuid($order['student_id']),
            'p_kirtasiye_id'      => $order['store_id'],
            'p_items'             => array_map(static fn (array $item): array => [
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

        $this->clearOrderCaches();
        return $orderId;
    }

    public function createMany(array $orders): array
    {
        if ($orders === []) {
            return [];
        }
        $first = $orders[0]['order'];
        $rpcResult = $this->client()->rpc('campusstock_create_student_orders', self::withCardDetails($first, [
            'p_kullanici_id'   => $this->requireUuid($first['student_id']),
            'p_orders'         => array_map(static fn (array $entry): array => [
                'store_id'          => (int)$entry['order']['store_id'],
                'items'             => array_map(static fn (array $item): array => [
                    'product_id' => (int)$item['product_id'],
                    'quantity'   => (int)$item['quantity'],
                ], $entry['items']),
                'expected_subtotal' => $entry['order']['subtotal'],
                'shipping_fee'      => $entry['order']['shipping_fee'],
            ], $orders),
            'p_delivery_type'  => $first['delivery_type']->value,
            'p_payment_method' => $first['payment_method']->value,
        ]));

        $orderIds = is_array($rpcResult) ? array_values(array_map('intval', $rpcResult)) : [];
        if (count($orderIds) !== count($orders) || in_array(0, $orderIds, true)) {
            throw new Exception('Supabase sipariş işlemi geçerli sipariş kimlikleri döndürmedi.');
        }

        $this->clearOrderCaches();
        return $orderIds;
    }

    private function clearOrderCaches(): void
    {
        foreach (['siparis', 'siparis_detay', 'odeme', 'kargo', 'stok', 'stok_hareket', 'siparis_hareket', 'sepet_urun'] as $table) {
            $this->client()->clearCache($table);
        }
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
        $orderIds = array_map(static fn (array $o): int => (int)$o['siparis_id'], $orders);
        $studentIds = array_values(array_unique(array_filter(array_map(static fn (array $o): string => (string)($o['kullanici_id'] ?? ''), $orders))));

        $totalMap = [];
        foreach ($this->client()->selectIn('siparis_toplam', 'siparis_id,toplam_tutar', 'siparis_id', $orderIds) as $t) {
            $totalMap[(int)$t['siparis_id']] = (float)($t['toplam_tutar'] ?? 0);
        }
        $userMap = [];
        foreach ($this->client()->selectIn('kullanici', 'kullanici_id,ad,soyad,telefon,email,mahalle,sokak,zipcode,posta_kodu(il,ilce)', 'kullanici_id', $studentIds) as $u) {
            $userMap[(string)$u['kullanici_id']] = $u;
        }
        $storeMap = [];
        foreach ($sb->select('kirtasiye', ['select' => 'kirtasiye_id,ad']) as $s) {
            $storeMap[(int)$s['kirtasiye_id']] = (string)($s['ad'] ?? '');
        }
        $payMap = [];
        foreach ($this->client()->selectIn('odeme', 'siparis_id,odeme_yontemi,odeme_durumu', 'siparis_id', $orderIds) as $p) {
            $payMap[(int)$p['siparis_id']] = $p;
        }
        $shipmentMap = [];
        foreach ($this->client()->selectIn('kargo', 'siparis_id,kargo_ucreti,kargo_firmasi,takip_no,tahmini_teslim,kargo_durumu', 'siparis_id', $orderIds) as $k) {
            $shipmentMap[(int)$k['siparis_id']] = $k;
        }

        return array_map(function (array $o) use ($totalMap, $userMap, $storeMap, $payMap, $shipmentMap): array {
            $id = (int)$o['siparis_id'];
            $uid = (string)($o['kullanici_id'] ?? '');
            $sid = isset($o['kirtasiye_id']) ? (int)$o['kirtasiye_id'] : null;
            $u = $userMap[$uid] ?? null;
            $p = $payMap[$id] ?? null;
            $k = $shipmentMap[$id] ?? null;
            $delivery = isset($shipmentMap[$id]) ? DeliveryType::Shipping : DeliveryType::Pickup;
            $shippingFee = $delivery === DeliveryType::Shipping
                ? (isset($shipmentMap[$id]['kargo_ucreti']) ? (float)$shipmentMap[$id]['kargo_ucreti'] : null)
                : 0.0;

            return [
                'id'                => $id,
                'delivery_type'     => $delivery->value,
                'shipping_fee'      => $shippingFee,
                'student_id'        => $uid !== '' ? $uid : null,
                'student_full_name' => $u ? trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? '')) : null,
                'student_phone'     => $u['telefon'] ?? null,
                'student_email'     => $u['email'] ?? null,
                // Teslimat adresi yalnızca kargolu siparişte verilir (Gel-Al'da kırtasiyenin adrese ihtiyacı yok).
                // Şemada siparişe özel adres yok: öğrencinin profilindeki güncel adres kullanılır.
                'shipping_address'  => $delivery === DeliveryType::Shipping && $u !== null ? [
                    'street'       => self::nonEmpty($u['sokak'] ?? null),
                    'neighborhood' => self::nonEmpty($u['mahalle'] ?? null),
                    'district'     => self::nonEmpty(is_array($u['posta_kodu'] ?? null) ? ($u['posta_kodu']['ilce'] ?? null) : null),
                    'city'         => self::nonEmpty(is_array($u['posta_kodu'] ?? null) ? ($u['posta_kodu']['il'] ?? null) : null),
                    'zip_code'     => self::nonEmpty($u['zipcode'] ?? null),
                ] : null,
                'store_id'          => $sid,
                'store_name'        => $sid !== null ? ($storeMap[$sid] ?? null) : null,
                'total_amount'      => $totalMap[$id] ?? 0.0,
                'payment_status'    => $p['odeme_durumu'] ?? null,
                'payment_method'    => $p['odeme_yontemi'] ?? null,
                'order_status'      => $o['siparis_durum'] ?? null,
                'created_at'        => $o['tarih'] ?? null,
                'carrier'            => self::nonEmpty($k['kargo_firmasi'] ?? null),
                'tracking_no'        => self::nonEmpty($k['takip_no'] ?? null),
                'estimated_delivery' => self::nonEmpty($k['tahmini_teslim'] ?? null),
                'shipment_status'    => self::nonEmpty($k['kargo_durumu'] ?? null),
            ];
        }, $orders);
    }

    public function findItems(array $orderIds): array
    {
        $orderIds = array_values(array_filter($orderIds, static fn (int $id): bool => $id > 0));
        if ($orderIds === []) {
            return [];
        }
        $sb = $this->client();
        $lines = $sb->selectIn('siparis_detay', '*', 'siparis_id', $orderIds, 'siparis_id.asc,urun_id.asc');
        $productIds = array_values(array_unique(array_map(static fn (array $d): int => (int)$d['urun_id'], $lines)));
        $products = [];
        foreach ($this->client()->selectIn('urun', 'urun_id,urun_adi,gorsel_url', 'urun_id', $productIds) as $u) {
            $products[(int)$u['urun_id']] = $u;
        }

        $items = [];
        foreach ($lines as $d) {
            $items[(int)$d['siparis_id']][] = self::itemRow($d, $products);
        }
        return $items;
    }

    /**
     * @param array<string, mixed>             $d        siparis_detay satırı
     * @param array<int, array<string, mixed>> $products urun_id => urun satırı
     * @return array<string, mixed>
     */
    private static function itemRow(array $d, array $products): array
    {
        $pid = (int)$d['urun_id'];
        $qty = (int)($d['adet'] ?? 0);
        $price = (float)($d['birim_fiyat'] ?? 0);
        return [
            'order_id'     => (int)$d['siparis_id'],
            'product_id'   => $pid,
            'product_name' => $products[$pid]['urun_adi'] ?? null,
            'quantity'     => $qty,
            'unit_price'   => $price,
            'line_total'   => round($qty * $price, 2),
            'image_url'    => $products[$pid]['gorsel_url'] ?? '',
            'rating'       => isset($d['puan']) ? (int)$d['puan'] : null,
            'comment'      => self::nonEmpty($d['yorum'] ?? null),
            'reviewed_at'  => $d['yorum_tarihi'] ?? null,
        ];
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

    public function ship(int $id, string $carrier, string $trackingNo, ?string $estimatedDelivery, ?string $managerId): void
    {
        $sb = $this->client();
        $sb->rpc('campusstock_ship_order', [
            'p_siparis_id'     => $id,
            'p_kargo_firmasi'  => $carrier,
            'p_takip_no'       => $trackingNo,
            'p_tahmini_teslim' => $estimatedDelivery,
            'p_yonetici_id'    => $managerId,
        ]);
        foreach (['siparis', 'kargo', 'odeme'] as $table) {
            $sb->clearCache($table);
        }
    }

    public function saveReview(int $orderId, int $productId, int $rating, ?string $comment): void
    {
        $this->client()->update(
            'siparis_detay',
            ['siparis_id' => 'eq.' . $orderId, 'urun_id' => 'eq.' . $productId],
            ['puan' => $rating, 'yorum' => $comment, 'yorum_tarihi' => date(DATE_ATOM)],
            false
        );
    }

    public function deleteReview(int $orderId, int $productId): void
    {
        $this->client()->update(
            'siparis_detay',
            ['siparis_id' => 'eq.' . $orderId, 'urun_id' => 'eq.' . $productId],
            ['puan' => null, 'yorum' => null, 'yorum_tarihi' => null],
            false
        );
    }

    public function productReviews(int $productId): array
    {
        $sb = $this->client();
        $rows = $sb->selectAllPages('siparis_detay', [
            'select'  => 'siparis_id,kirtasiye_id,puan,yorum,yorum_tarihi',
            'urun_id' => 'eq.' . $productId,
            'puan'    => 'not.is.null',
            'order'   => 'yorum_tarihi.desc.nullslast,siparis_id.desc',
        ]);
        if ($rows === []) {
            return [];
        }
        $orderIds = array_values(array_unique(array_map(static fn (array $r): int => (int)$r['siparis_id'], $rows)));
        $studentOf = [];
        foreach ($sb->selectIn('siparis', 'siparis_id,kullanici_id', 'siparis_id', $orderIds) as $o) {
            $studentOf[(int)$o['siparis_id']] = (string)($o['kullanici_id'] ?? '');
        }
        $names = [];
        foreach ($sb->selectIn('kullanici', 'kullanici_id,ad,soyad', 'kullanici_id', array_values(array_filter(array_unique($studentOf)))) as $u) {
            $name = trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? ''));
            $names[(string)$u['kullanici_id']] = $name !== '' ? $name : null;
        }
        $stores = [];
        $storeIds = array_values(array_unique(array_map(static fn (array $r): int => (int)$r['kirtasiye_id'], $rows)));
        foreach ($sb->selectIn('kirtasiye', 'kirtasiye_id,ad', 'kirtasiye_id', $storeIds) as $s) {
            $stores[(int)$s['kirtasiye_id']] = (string)($s['ad'] ?? '');
        }

        return array_map(static fn (array $r): array => [
            'rating'       => (int)$r['puan'],
            'comment'      => self::nonEmpty($r['yorum'] ?? null),
            'reviewed_at'  => $r['yorum_tarihi'] ?? null,
            'student_name' => $names[$studentOf[(int)$r['siparis_id']] ?? ''] ?? null,
            'store_name'   => $stores[(int)$r['kirtasiye_id']] ?? null,
        ], $rows);
    }

    private static function nonEmpty(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    public function summaries(?int $storeId, ?DateTimeImmutable $from, ?DateTimeImmutable $toExclusive, ?int $limit, int $offset): array
    {
        $sb = $this->client();
        $query = ['select' => 'siparis_id,kullanici_id,kirtasiye_id,tarih,siparis_durum', 'order' => 'siparis_id.desc'];
        if ($storeId !== null) {
            $query['kirtasiye_id'] = 'eq.' . $storeId;
        }
        $query += self::dateRangeFilter($from, $toExclusive);
        if ($limit !== null) {
            $query['limit'] = $limit;
        }
        $query['offset'] = $offset;

        $orders = $sb->select('siparis', $query, false);
        if ($orders === []) {
            return [];
        }
        $orderIds = array_map(static fn (array $o): int => (int)$o['siparis_id'], $orders);
        $totals = [];
        foreach ($this->client()->selectIn('siparis_toplam', 'siparis_id,toplam_tutar', 'siparis_id', $orderIds) as $t) {
            $totals[(int)$t['siparis_id']] = (float)($t['toplam_tutar'] ?? 0);
        }
        $payments = [];
        foreach ($this->client()->selectIn('odeme', 'siparis_id,odeme_yontemi,odeme_durumu', 'siparis_id', $orderIds) as $p) {
            $payments[(int)$p['siparis_id']] = $p;
        }
        $studentIds = array_values(array_unique(array_filter(array_map(static fn (array $o): string => (string)($o['kullanici_id'] ?? ''), $orders))));
        $students = [];
        foreach ($this->client()->selectIn('kullanici', 'kullanici_id,ad,soyad', 'kullanici_id', $studentIds) as $u) {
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

    /**
     * `siparis.tarih` (timestamptz) süzgeci. Sınırlar ofsetiyle (ATOM) gönderilir; ofsetsiz
     * `2026-12-11` Postgres'te UTC gece yarısı sayılır ve İstanbul'da 00:00–03:00 arası siparişler
     * önceki güne düşerdi. and(...) içinde `:` ve `+` ayrılmış karakter olduğu için değer tırnaklanır.
     *
     * @return array<string, string>
     */
    public static function dateRangeFilter(?DateTimeImmutable $from, ?DateTimeImmutable $toExclusive): array
    {
        if ($from !== null && $toExclusive !== null) {
            return ['and' => '(tarih.gte."' . $from->format(DATE_ATOM) . '",tarih.lt."' . $toExclusive->format(DATE_ATOM) . '")'];
        }
        if ($from !== null) {
            return ['tarih' => 'gte.' . $from->format(DATE_ATOM)];
        }
        if ($toExclusive !== null) {
            return ['tarih' => 'lt.' . $toExclusive->format(DATE_ATOM)];
        }
        return [];
    }

    public function itemLines(array $orderIds): array
    {
        $lines = [];
        foreach ($this->client()->selectIn('siparis_detay', 'siparis_id,urun_id,adet,birim_fiyat', 'siparis_id', $orderIds, 'siparis_id.asc,urun_id.asc') as $d) {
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

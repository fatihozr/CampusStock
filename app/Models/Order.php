<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Services\MockDataService;
use App\Services\SupabaseClient;
use DomainException;
use Exception;
use RuntimeException;

/**
 * Öğrenci siparişleri. Supabase: siparis, siparis_detay, siparis_toplam, odeme, kargo.
 * Kargo kaydı olan sipariş kargolu, olmayan Gel-Al'dır (DeliveryType).
 * Supabase kapalıyken (yerel mod) siparişler MockDataService'teki 'orders' tablosundan okunur;
 * böylece /orders, /account/orders, iadeler, dashboard ve raporlar (OrderSummary) aynı veriyi gösterir.
 */
class Order
{
    private const MOCK_TABLE = 'orders';

    /**
     * Siparişi kalemleri, ödemesi ve (kargoysa) kargo kaydıyla yazar. Tutarlar OrderService'te
     * stok tablosundan hesaplanmıştır. Supabase'de campusstock_create_student_order (009) fiyatı
     * kilit altında yeniden okur, ara toplam uyuşmazsa ya da stok yetmezse hiçbir şey yazmaz.
     *
     * @param array{student_id: string, store_id: int, subtotal: float, shipping_fee: float,
     *              delivery_type: DeliveryType, payment_method: PaymentMethod, clear_cart: bool,
     *              card_holder: ?string, card_last4: ?string} $orderData
     */
    public function createOrder(array $orderData, array $items): array
    {
        if (!SupabaseClient::isEnabled()) {
            return $this->createMockOrder($orderData, $items);
        }

        $sb = SupabaseClient::getInstance();
        try {
            $rpcResult = $sb->rpc('campusstock_create_student_order', self::withCardDetails($orderData, [
                'p_kullanici_id'      => $this->requireKullaniciUuid($orderData['student_id']),
                'p_kirtasiye_id'      => (int)$orderData['store_id'],
                'p_items'             => array_map(static fn(array $item): array => [
                    'product_id' => (int)$item['product_id'],
                    'quantity'   => (int)$item['quantity'],
                ], $items),
                'p_expected_subtotal' => (float)$orderData['subtotal'],
                'p_delivery_type'     => $orderData['delivery_type']->value,
                'p_shipping_fee'      => (float)$orderData['shipping_fee'],
                'p_payment_method'    => $orderData['payment_method']->value,
                'p_clear_cart'        => (bool)$orderData['clear_cart'],
            ]));
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), 'CS_PRICE_CHANGED')) {
                throw new DomainException('Sepetinizdeki bazı ürünlerin fiyatı değişti. Sepeti kontrol edip tekrar deneyin.', 409, $e);
            }
            if (str_contains($e->getMessage(), 'Yetersiz stok')) {
                throw new DomainException('Sepetinizdeki bir ürünün stoğu yetersiz. Sepeti güncelleyip tekrar deneyin.', 422, $e);
            }
            throw $e;
        }
        $orderId = is_numeric($rpcResult) ? (int)$rpcResult : 0;
        if ($orderId <= 0) {
            throw new Exception('Supabase sipariş işlemi geçerli bir sipariş kimliği döndürmedi.');
        }

        foreach (['siparis', 'siparis_detay', 'odeme', 'kargo', 'stok', 'stok_hareket', 'siparis_hareket', 'sepet_urun'] as $table) {
            $sb->clearCache($table);
        }

        // Sipariş yazıldı; bundan sonraki okuma hatası siparişi başarısız göstermemeli (öğrenci tekrar sipariş vermesin).
        try {
            $order = $this->findById($orderId);
        } catch (\Throwable $e) {
            error_log('Sipariş #' . $orderId . ' oluşturuldu ama okunamadı: ' . $e->getMessage());
            $order = null;
        }
        return $order ?? ['id' => $orderId, 'order_no' => self::orderNo($orderId)];
    }

    public function findById(int $id): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            $row = $this->findMockRow($id);
            if ($row === null) {
                return null;
            }
            $order = $this->mapMockOrder($row, $this->mockUsersById());
            $order['items'] = $this->mapMockItems($row);
            return $order;
        }

        $orders = $this->getAll(['siparis_id' => $id, 'per_page' => 1]);
        if (empty($orders)) {
            return null;
        }
        $order = $orders[0];
        $order['items'] = $this->getOrderItems($id);
        return $order;
    }

    /** Sipariş numarası (SIP-00012) sonundaki sayı sipariş kimliğidir. */
    public function findByOrderNo(string $orderNo): ?array
    {
        return preg_match('/(\d+)$/', trim($orderNo), $m) ? $this->findById((int)$m[1]) : null;
    }

    /** Teslim kodu (CS-0012) sonundaki sayı sipariş kimliğidir. Kargolu siparişin Gel-Al kodu yoktur. */
    public function findByPickupCode(string $code): ?array
    {
        $order = preg_match('/(\d+)$/', trim($code), $m) ? $this->findById((int)$m[1]) : null;
        return $order !== null && $order['pickup_code'] !== null ? $order : null;
    }

    public function getOrderItems(int $orderId): array
    {
        if (!SupabaseClient::isEnabled()) {
            $row = $this->findMockRow($orderId);
            return $row === null ? [] : $this->mapMockItems($row);
        }

        $sb = SupabaseClient::getInstance();
        $detaylar = $sb->select('siparis_detay', ['siparis_id' => 'eq.' . $orderId], false);
        $urunler = $sb->select('urun', ['select' => 'urun_id,urun_adi,gorsel_url']);
        $urunMap = [];
        foreach ($urunler as $u) {
            $urunMap[(int)$u['urun_id']] = $u;
        }

        return array_map(function (array $d) use ($urunMap) {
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

    public function getAll(array $filters = []): array
    {
        $limit = min(100, max(1, (int)($filters['per_page'] ?? 30)));
        $page = max(1, (int)($filters['page'] ?? 1));

        if (!SupabaseClient::isEnabled()) {
            $users = $this->mockUsersById();
            $rows = array_filter(
                array_reverse(MockDataService::all(self::MOCK_TABLE)),
                fn(array $row): bool => $this->matchesMockFilters($row, $filters)
            );
            return array_map(
                fn(array $row): array => $this->mapMockOrder($row, $users),
                array_slice(array_values($rows), ($page - 1) * $limit, $limit)
            );
        }

        $sb = SupabaseClient::getInstance();
        $query = [
            'select' => '*',
            'order'  => 'siparis_id.desc',
        ];
        if (!empty($filters['siparis_id'])) {
            $query['siparis_id'] = 'eq.' . (int)$filters['siparis_id'];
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
            $storeIds = self::positiveIds($filters['store_ids']);
            if ($storeIds === []) {
                return [];
            }
            $query['kirtasiye_id'] = 'in.(' . implode(',', $storeIds) . ')';
        }
        if (!empty($filters['order_status'])) {
            $query['siparis_durum'] = 'eq.' . $filters['order_status'];
        }

        $query['limit'] = $limit;
        $query['offset'] = ($page - 1) * $limit;

        $orders = $sb->select('siparis', $query, false);
        $totals = $sb->select('siparis_toplam', ['select' => '*']);
        $users = $sb->select('kullanici', ['select' => 'kullanici_id,ad,soyad,telefon,email']);
        $stores = $sb->select('kirtasiye', ['select' => 'kirtasiye_id,ad']);
        $payments = $sb->select('odeme', ['select' => '*']);
        $orderIds = array_map(static fn(array $o): int => (int)$o['siparis_id'], $orders);
        $shipments = $orderIds === [] ? [] : $sb->select('kargo', [
            'select'     => 'siparis_id,kargo_ucreti',
            'siparis_id' => 'in.(' . implode(',', $orderIds) . ')',
        ], false);

        $totalMap = [];
        foreach ($totals as $t) {
            $totalMap[(int)$t['siparis_id']] = (float)($t['toplam_tutar'] ?? 0);
        }
        $userMap = [];
        foreach ($users as $u) {
            $userMap[$u['kullanici_id']] = $u;
        }
        $storeMap = [];
        foreach ($stores as $s) {
            $storeMap[(int)$s['kirtasiye_id']] = $s['ad'] ?? '';
        }
        $payMap = [];
        foreach ($payments as $p) {
            $payMap[(int)$p['siparis_id']] = $p;
        }
        $shipmentMap = [];
        foreach ($shipments as $k) {
            $shipmentMap[(int)$k['siparis_id']] = $k;
        }

        return array_map(function (array $o) use ($totalMap, $userMap, $storeMap, $payMap, $shipmentMap) {
            $id = (int)$o['siparis_id'];
            $uid = (string)($o['kullanici_id'] ?? '');
            $sid = (int)($o['kirtasiye_id'] ?? 1);
            $u = $userMap[$uid] ?? null;
            $p = $payMap[$id] ?? null;
            $total = $totalMap[$id] ?? 0.0;
            $delivery = isset($shipmentMap[$id]) ? DeliveryType::Shipping : DeliveryType::Pickup;
            $shippingFee = $delivery === DeliveryType::Shipping
                ? (isset($shipmentMap[$id]['kargo_ucreti']) ? (float)$shipmentMap[$id]['kargo_ucreti'] : null)
                : 0.0;

            return [
                'id'                => $id,
                'siparis_id'        => $id,
                'order_no'          => self::orderNo($id),
                'pickup_code'       => $delivery === DeliveryType::Pickup ? self::pickupCode($id) : null,
                'delivery_type'     => $delivery->value,
                'shipping_fee'      => $shippingFee,
                'student_id'        => $uid,
                'student_full_name' => $u ? trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? '')) : 'Misafir Kullanıcı',
                'student_phone'     => $u['telefon'] ?? '',
                'student_email'     => $u['email'] ?? '',
                'store_id'          => $sid,
                'store_name'        => $storeMap[$sid] ?? ('Şube #' . $sid),
                'total_amount'      => $total,
                'discount_amount'   => 0.0,
                'final_amount'      => round($total + ($shippingFee ?? 0.0), 2),
                'payment_status'    => $p['odeme_durumu'] ?? 'Bekliyor',
                'payment_method'    => $p['odeme_yontemi'] ?? 'Nakit',
                'order_status'      => $o['siparis_durum'] ?? 'Hazırlanıyor',
                'created_at'        => $o['tarih'] ?? date('Y-m-d H:i:s'),
            ];
        }, $orders);
    }

    /**
     * Sipariş durumunu değiştirir. Geçiş ve yetki kuralları OrderStatusService'te kontrol edilir;
     * Supabase'de campusstock_update_order_status (007, 012, 013) aynı kuralları kilit altında yeniden uygular;
     * iptalde stoğu geri ekler, kargo ve ödeme durumunu aynı işlemde günceller.
     *
     * @param string|null $managerId KAdmin kimliği; Genel Admin için null
     */
    public function changeStatus(int $id, OrderStatus $next, ?string $managerId): void
    {
        if (SupabaseClient::isEnabled()) {
            $sb = SupabaseClient::getInstance();
            $sb->rpc('campusstock_update_order_status', [
                'p_siparis_id'  => $id,
                'p_yeni_durum'  => $next->value,
                'p_yonetici_id' => $managerId,
            ]);
            foreach (['siparis', 'stok', 'stok_hareket', 'siparis_hareket', 'kargo', 'odeme'] as $table) {
                $sb->clearCache($table);
            }
            return;
        }

        // Yerel mod (mock): iptalde stok geri eklenir, durum mock siparişe yazılır.
        $rows = MockDataService::all(self::MOCK_TABLE);
        foreach ($rows as $i => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if ($next === OrderStatus::Cancelled) {
                $productModel = new Product();
                foreach ($row['items'] ?? [] as $item) {
                    $productModel->increaseStock(
                        (int)$item['product_id'],
                        (float)$item['quantity'],
                        'cancel',
                        (string)$id,
                        isset($row['store_id']) ? (int)$row['store_id'] : null
                    );
                }
            }
            $rows[$i]['order_status'] = $next->value;
            if (array_key_exists('payment_status', $row)) {
                $rows[$i]['payment_status'] = PaymentMethod::statusAfterOrderChange($next, $row['payment_status']);
            }
            MockDataService::saveAll(self::MOCK_TABLE, $rows);
            return;
        }
        throw new Exception('Sipariş bulunamadı.');
    }

    /**
     * Yerel mod: stok OrderService'te düşülmüştür; burada sipariş mock tabloya yazılır.
     * Yeni siparişler "Hazırlanıyor" durumuyla başlar (Supabase RPC'siyle aynı).
     */
    private function createMockOrder(array $orderData, array $items): array
    {
        $delivery = $orderData['delivery_type'];
        $payment = $orderData['payment_method'];
        $storeId = (int)$orderData['store_id'];
        $studentId = $orderData['student_id'];
        $student = $studentId !== null ? ($this->mockUsersById()[(string)$studentId] ?? null) : null;
        $store = (new Store())->find($storeId);

        $rows = MockDataService::all(self::MOCK_TABLE);
        $id = MockDataService::nextId(self::MOCK_TABLE);
        $rows[] = [
            'id'             => $id,
            'student_id'     => $studentId,
            'student_name'   => $student !== null ? self::fullName($student) : null,
            'store_id'       => $storeId,
            'store_name'     => $store['name'] ?? null,
            'payment_method' => $payment->recordedName($delivery),
            'payment_status' => $payment->initialStatus(),
            'card_holder'    => $orderData['card_holder'] ?? null,
            'card_last4'     => $orderData['card_last4'] ?? null,
            'order_status'   => OrderStatus::Preparing->value,
            'delivery_type'  => $delivery->value,
            'shipping_fee'   => round((float)$orderData['shipping_fee'], 2),
            'total_amount'   => round((float)$orderData['subtotal'], 2),
            'created_at'     => date('Y-m-d H:i:s'),
            'items'          => array_map(static fn(array $item): array => [
                'product_id'   => (int)$item['product_id'],
                'product_name' => $item['product_name'] ?? null,
                'quantity'     => (int)round((float)$item['quantity']),
                'unit_price'   => (float)$item['unit_price'],
                'line_total'   => round((float)$item['line_total'], 2),
            ], $items),
        ];
        MockDataService::saveAll(self::MOCK_TABLE, $rows);

        return $this->findById($id) ?? throw new Exception('Sipariş oluşturulamadı.');
    }

    private function findMockRow(int $id): ?array
    {
        foreach (MockDataService::all(self::MOCK_TABLE) as $row) {
            if ((int)($row['id'] ?? 0) === $id) {
                return $row;
            }
        }
        return null;
    }

    /** Öğrenci filtresi verildiyse (boş bile olsa) yalnızca o öğrencinin siparişleri döner. */
    private function matchesMockFilters(array $row, array $filters): bool
    {
        if (!empty($filters['siparis_id']) && (int)$row['id'] !== (int)$filters['siparis_id']) {
            return false;
        }
        if (array_key_exists('student_id', $filters) && (string)($row['student_id'] ?? '') !== (string)$filters['student_id']) {
            return false;
        }
        if (!empty($filters['store_id']) && (int)($row['store_id'] ?? 0) !== (int)$filters['store_id']) {
            return false;
        }
        if (isset($filters['store_ids']) && !in_array((int)($row['store_id'] ?? 0), self::positiveIds($filters['store_ids']), true)) {
            return false;
        }
        if (!empty($filters['order_status']) && ($row['order_status'] ?? null) !== $filters['order_status']) {
            return false;
        }
        return true;
    }

    /**
     * Mock siparişi Supabase dalıyla aynı alanlara çevirir. Mock'ta karşılığı olmayan alan null döner.
     *
     * @param array<string, array<string, mixed>> $users
     */
    private function mapMockOrder(array $row, array $users): array
    {
        $id = (int)$row['id'];
        $studentId = $row['student_id'] ?? null;
        $student = $studentId !== null ? ($users[(string)$studentId] ?? null) : null;
        $total = (float)($row['total_amount'] ?? 0);
        // Mock'ta da kargo kaydı (delivery_type = shipping) olmayan sipariş Gel-Al'dır.
        $delivery = DeliveryType::tryFrom((string)($row['delivery_type'] ?? '')) ?? DeliveryType::Pickup;
        $shippingFee = $delivery === DeliveryType::Shipping ? (float)($row['shipping_fee'] ?? 0) : 0.0;

        return [
            'id'                => $id,
            'order_no'          => self::orderNo($id),
            'pickup_code'       => $delivery === DeliveryType::Pickup ? self::pickupCode($id) : null,
            'delivery_type'     => $delivery->value,
            'shipping_fee'      => $shippingFee,
            'student_id'        => $studentId !== null ? (string)$studentId : null,
            'student_full_name' => $row['student_name'] ?? ($student !== null ? self::fullName($student) : null),
            'student_phone'     => $student['phone'] ?? null,
            'student_email'     => $student['email'] ?? null,
            'store_id'          => isset($row['store_id']) ? (int)$row['store_id'] : null,
            'store_name'        => $row['store_name'] ?? null,
            'total_amount'      => $total,
            'discount_amount'   => 0.0,
            'final_amount'      => round($total + $shippingFee, 2),
            'payment_status'    => $row['payment_status'] ?? null,
            'payment_method'    => $row['payment_method'] ?? null,
            'order_status'      => $row['order_status'] ?? null,
            'created_at'        => $row['created_at'] ?? null,
        ];
    }

    private function mapMockItems(array $row): array
    {
        $orderId = (int)$row['id'];
        return array_map(static function (array $item) use ($orderId): array {
            $pid = (int)$item['product_id'];
            $qty = (int)($item['quantity'] ?? 0);
            $price = (float)($item['unit_price'] ?? 0);
            return [
                'id'           => $pid,
                'order_id'     => $orderId,
                'product_id'   => $pid,
                'product_name' => $item['product_name'] ?? null,
                'quantity'     => $qty,
                'unit_price'   => $price,
                'line_total'   => round((float)($item['line_total'] ?? $qty * $price), 2),
                'image_url'    => null,
            ];
        }, $row['items'] ?? []);
    }

    /** @return array<string, array<string, mixed>> */
    private function mockUsersById(): array
    {
        $users = [];
        foreach (MockDataService::all('users') as $user) {
            $users[(string)$user['id']] = $user;
        }
        return $users;
    }

    /**
     * `store_ids` süzgecindeki geçerli kırtasiye kimlikleri. Süzgeç verildiyse boş liste hiçbir
     * sipariş döndürmez (süzgeç kaldırılmış sayılmaz).
     *
     * @return list<int>
     */
    private static function positiveIds(mixed $ids): array
    {
        $ids = is_array($ids) ? $ids : [$ids];
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
    }

    private static function fullName(array $user): ?string
    {
        $name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        return $name !== '' ? $name : null;
    }

    private static function orderNo(int $id): string
    {
        return 'SIP-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
    }

    private static function pickupCode(int $id): string
    {
        return 'CS-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Kart bilgisi yalnızca kartla ödemede RPC'ye eklenir (009'da varsayılanı null). Teslimde ödemede
     * parametreler hiç gönderilmez; böylece kod 009'dan önce yayınlansa da 008'in imzası çalışır.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function withCardDetails(array $orderData, array $params): array
    {
        if ($orderData['payment_method'] === PaymentMethod::CardDemo) {
            $params['p_card_holder'] = $orderData['card_holder'];
            $params['p_card_last4'] = $orderData['card_last4'];
        }
        return $params;
    }

    /**
     * Supabase'de öğrenci kimliği UUID'dir. Geçersiz kimlikle sipariş yazılmaz
     * (önceden başka bir kullanıcının kimliğine düşülüyordu).
     */
    private function requireKullaniciUuid(mixed $studentId): string
    {
        if (!self::isUuid($studentId)) {
            throw new DomainException('Oturum açmış öğrenci bulunamadı.', 403);
        }
        return (string)$studentId;
    }

    private static function isUuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }
}

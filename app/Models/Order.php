<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Services\MockDataService;
use App\Services\SupabaseClient;
use Exception;

/**
 * Öğrenci siparişleri. Supabase: siparis, siparis_detay, siparis_toplam, odeme.
 * Supabase kapalıyken (yerel mod) siparişler MockDataService'teki 'orders' tablosundan okunur;
 * böylece /orders, /account/orders, iadeler, dashboard ve raporlar (OrderSummary) aynı veriyi gösterir.
 */
class Order
{
    private const MOCK_TABLE = 'orders';

    /**
     * Ödeme yöntemi kodunun görünen adı ve başlangıç ödeme durumu. Supabase'de aynı eşlemeyi
     * campusstock_create_student_order (003) yapar; yerel mod bununla aynı değerleri yazar.
     */
    private const MOCK_PAYMENT = [
        'cash_pickup'      => ['method' => 'Gel-Al (Teslimde)', 'status' => 'Bekliyor'],
        'online_card_demo' => ['method' => 'Kart (Demo)', 'status' => 'Simülasyon'],
    ];

    /** Create an order with its item and payment records. */
    public function createOrder(array $orderData, array $items): array
    {
        if (!SupabaseClient::isEnabled()) {
            return $this->createMockOrder($orderData, $items);
        }

        $sb = SupabaseClient::getInstance();
        $storeId = (int)($orderData['store_id'] ?? 1);
        $kullaniciId = $this->resolveKullaniciUuid($orderData['student_id'] ?? null);
        $paymentMethod = (string)($orderData['payment_method'] ?? 'cash_pickup');
        $rpcResult = $sb->rpc('campusstock_create_student_order', [
            'p_kullanici_id' => $kullaniciId,
            'p_kirtasiye_id' => $storeId,
            'p_items' => array_map(static fn(array $item): array => [
                'product_id' => (int)$item['product_id'],
                'quantity'   => (int)round((float)$item['quantity']),
                'unit_price' => (float)$item['unit_price'],
            ], $items),
            'p_payment_method' => $paymentMethod,
            'p_final_amount'   => (float)($orderData['final_amount'] ?? 0),
        ]);
        $orderId = is_numeric($rpcResult) ? (int)$rpcResult : 0;
        if ($orderId <= 0) {
            throw new Exception('Supabase sipariş işlemi geçerli bir sipariş kimliği döndürmedi.');
        }

        foreach (['siparis', 'siparis_detay', 'odeme', 'stok', 'stok_hareket', 'siparis_hareket'] as $table) {
            $sb->clearCache($table);
        }

        return $this->findById($orderId) ?? ['id' => $orderId, 'siparis_id' => $orderId];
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

    /** Teslim kodu (CS-0012) sonundaki sayı sipariş kimliğidir. */
    public function findByPickupCode(string $code): ?array
    {
        return preg_match('/(\d+)$/', trim($code), $m) ? $this->findById((int)$m[1]) : null;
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
        if (!empty($filters['student_id']) && str_contains((string)$filters['student_id'], '-')) {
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

        return array_map(function (array $o) use ($totalMap, $userMap, $storeMap, $payMap) {
            $id = (int)$o['siparis_id'];
            $uid = (string)($o['kullanici_id'] ?? '');
            $sid = (int)($o['kirtasiye_id'] ?? 1);
            $u = $userMap[$uid] ?? null;
            $p = $payMap[$id] ?? null;
            $total = $totalMap[$id] ?? 0.0;

            return [
                'id'                => $id,
                'siparis_id'        => $id,
                'order_no'          => self::orderNo($id),
                'pickup_code'       => self::pickupCode($id),
                'student_id'        => $uid,
                'student_full_name' => $u ? trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? '')) : 'Misafir Kullanıcı',
                'student_phone'     => $u['telefon'] ?? '',
                'student_email'     => $u['email'] ?? '',
                'store_id'          => $sid,
                'store_name'        => $storeMap[$sid] ?? ('Şube #' . $sid),
                'total_amount'      => $total,
                'discount_amount'   => 0.0,
                'final_amount'      => $total,
                'payment_status'    => $p['odeme_durumu'] ?? 'Bekliyor',
                'payment_method'    => $p['odeme_yontemi'] ?? 'Nakit',
                'order_status'      => $o['siparis_durum'] ?? 'Hazırlanıyor',
                'created_at'        => $o['tarih'] ?? date('Y-m-d H:i:s'),
            ];
        }, $orders);
    }

    /**
     * Sipariş durumunu değiştirir. Geçiş ve yetki kuralları OrderStatusService'te kontrol edilir;
     * Supabase'de campusstock_update_order_status (007) aynı kuralları kilit altında yeniden uygular
     * ve iptalde stoğu aynı işlemde geri ekler.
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
            foreach (['siparis', 'stok', 'stok_hareket', 'siparis_hareket'] as $table) {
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
        $paymentMethod = (string)($orderData['payment_method'] ?? 'cash_pickup');
        $payment = self::MOCK_PAYMENT[$paymentMethod] ?? throw new Exception('Desteklenmeyen ödeme yöntemi.');
        $storeId = (int)($orderData['store_id'] ?? 1);
        $studentId = $orderData['student_id'] ?? null;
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
            'payment_method' => $payment['method'],
            'payment_status' => $payment['status'],
            'order_status'   => OrderStatus::Preparing->value,
            'total_amount'   => round((float)($orderData['final_amount'] ?? 0), 2),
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

        return [
            'id'                => $id,
            'order_no'          => self::orderNo($id),
            'pickup_code'       => self::pickupCode($id),
            'student_id'        => $studentId !== null ? (string)$studentId : null,
            'student_full_name' => $row['student_name'] ?? ($student !== null ? self::fullName($student) : null),
            'student_phone'     => $student['phone'] ?? null,
            'student_email'     => $student['email'] ?? null,
            'store_id'          => isset($row['store_id']) ? (int)$row['store_id'] : null,
            'store_name'        => $row['store_name'] ?? null,
            'total_amount'      => $total,
            'discount_amount'   => 0.0,
            'final_amount'      => $total,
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

    private function resolveKullaniciUuid(mixed $studentId): ?string
    {
        if (is_string($studentId) && preg_match('/^[0-9a-f\-]{36}$/i', $studentId)) {
            return $studentId;
        }
        $rows = SupabaseClient::getInstance()->select('kullanici', ['select' => 'kullanici_id', 'limit' => 1]);
        return $rows[0]['kullanici_id'] ?? null;
    }
}

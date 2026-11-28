<?php

namespace App\Models;

use App\Config\Database;
use App\Services\SupabaseClient;
use PDO;
use Throwable;
use Exception;

class Order
{
    private ?PDO $db = null;

    public function __construct()
    {
        if (!SupabaseClient::isEnabled()) {
            $this->db = Database::getConnection();
            $this->ensureTableExists();
        }
    }

    private function ensureTableExists(): void
    {
        if (!$this->db) return;

        try {
            $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $this->db->exec("
                    CREATE TABLE IF NOT EXISTS orders (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        order_no TEXT UNIQUE NOT NULL,
                        student_id INTEGER NOT NULL,
                        store_id INTEGER NOT NULL DEFAULT 1,
                        total_amount REAL NOT NULL DEFAULT 0.0,
                        discount_amount REAL NOT NULL DEFAULT 0.0,
                        final_amount REAL NOT NULL DEFAULT 0.0,
                        payment_status TEXT DEFAULT 'pending',
                        payment_method TEXT DEFAULT 'cash_pickup',
                        order_status TEXT DEFAULT 'received',
                        pickup_code TEXT NOT NULL,
                        notes TEXT,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE TABLE IF NOT EXISTS order_items (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        order_id INTEGER NOT NULL,
                        product_id INTEGER NOT NULL,
                        product_name TEXT NOT NULL,
                        quantity REAL NOT NULL,
                        unit_price REAL NOT NULL,
                        line_total REAL NOT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    );
                ");
            }
        } catch (Throwable) {}
    }

    /** Create an order with its item and payment records. */
    public function createOrder(array $orderData, array $items): array
    {
        if (SupabaseClient::isEnabled()) {
            $sb = SupabaseClient::getInstance();
            $storeId = (int)($orderData['store_id'] ?? 1);
            $kullaniciId = $this->resolveKullaniciUuid($orderData['student_id'] ?? null);
            $paymentMethod = (string)($orderData['payment_method'] ?? 'cash_pickup');
            $isDemoCard = $paymentMethod === 'online_card_demo';
            $orderId = 0;

            try {
                $inserted = $sb->insert('siparis', [
                    'kullanici_id'  => $kullaniciId,
                    'kirtasiye_id'  => $storeId,
                    'tarih'         => date('c'),
                    'siparis_durum' => $orderData['order_status'] ?? 'Hazırlanıyor',
                ]);
                $orderRow = $inserted[0] ?? $inserted;
                $orderId = (int)($orderRow['siparis_id'] ?? 0);
                if ($orderId <= 0) {
                    throw new Exception("Supabase siparişi oluşturulamadı.");
                }

                foreach ($items as $item) {
                    $pid = (int)$item['product_id'];
                    $qty = (int)round((float)$item['quantity']);
                    $unitPrice = (float)$item['unit_price'];

                    $sb->insert('siparis_detay', [
                        'siparis_id'   => $orderId,
                        'urun_id'      => $pid,
                        'kirtasiye_id' => $storeId,
                        'adet'         => $qty,
                        'birim_fiyat'  => $unitPrice,
                    ]);
                }

                $paymentStatus = (string)($orderData['payment_status'] ?? 'pending');
                $sb->insert('odeme', [
                    'siparis_id'    => $orderId,
                    'odeme_tarihi'  => date('c'),
                    'odeme_durumu'  => $isDemoCard
                        ? 'Simülasyon'
                        : ($paymentStatus === 'paid' ? 'Ödendi' : 'Bekliyor'),
                    'odeme_yontemi' => $isDemoCard ? 'Kart (Demo)' : 'Gel-Al (Teslimde)',
                    'odeme_tutar'   => (float)($orderData['final_amount'] ?? 0),
                ]);

                return $this->findById($orderId) ?? ['id' => $orderId, 'siparis_id' => $orderId];
            } catch (Throwable $e) {
                if ($orderId > 0) {
                    foreach (['odeme', 'siparis_detay', 'siparis'] as $table) {
                        try {
                            $sb->delete($table, ['siparis_id' => 'eq.' . $orderId]);
                        } catch (Throwable $cleanupError) {
                            error_log('Supabase sipariş geri alımı başarısız (' . $table . '): ' . $cleanupError->getMessage());
                        }
                    }
                }
                throw $e;
            }
        }

        $this->db->beginTransaction();
        try {
            $orderNo = 'ORD-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            $pickupCode = 'CS-' . rand(1000, 9999);

            $stmt = $this->db->prepare("
                INSERT INTO orders (
                    order_no, student_id, store_id, total_amount, discount_amount,
                    final_amount, payment_status, payment_method, order_status, pickup_code, notes
                ) VALUES (
                    :order_no, :student_id, :store_id, :total_amount, :discount_amount,
                    :final_amount, :payment_status, :payment_method, :order_status, :pickup_code, :notes
                )
            ");

            $stmt->execute([
                'order_no'        => $orderNo,
                'student_id'      => (int)$orderData['student_id'],
                'store_id'        => (int)($orderData['store_id'] ?? 1),
                'total_amount'    => (float)($orderData['total_amount'] ?? 0.0),
                'discount_amount' => (float)($orderData['discount_amount'] ?? 0.0),
                'final_amount'    => (float)($orderData['final_amount'] ?? 0.0),
                'payment_status'  => $orderData['payment_status'] ?? 'pending',
                'payment_method'  => $orderData['payment_method'] ?? 'cash_pickup',
                'order_status'    => 'received',
                'pickup_code'     => $pickupCode,
                'notes'           => $orderData['notes'] ?? null
            ]);

            $orderId = (int)$this->db->lastInsertId();

            $itemStmt = $this->db->prepare("
                INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price, line_total)
                VALUES (:order_id, :product_id, :product_name, :quantity, :unit_price, :line_total)
            ");

            foreach ($items as $item) {
                $itemStmt->execute([
                    'order_id'     => $orderId,
                    'product_id'   => (int)$item['product_id'],
                    'product_name' => $item['product_name'] ?? 'Ürün',
                    'quantity'     => (float)$item['quantity'],
                    'unit_price'   => (float)$item['unit_price'],
                    'line_total'   => (float)$item['line_total']
                ]);
            }

            $this->db->commit();

            return $this->findById($orderId);
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw new Exception("Sipariş oluşturulamadı: " . $e->getMessage());
        }
    }

    public function findById(int $id): ?array
    {
        if (SupabaseClient::isEnabled()) {
            $orders = $this->getAll(['siparis_id' => $id, 'per_page' => 1]);
            if (empty($orders)) {
                return null;
            }
            $order = $orders[0];
            $order['items'] = $this->getOrderItems($id);
            return $order;
        }

        try {
            $stmt = $this->db->prepare("
                SELECT o.*, 
                       u.username as student_username, u.first_name as student_first_name, u.last_name as student_last_name, u.email as student_email, u.phone as student_phone,
                       s.name as store_name
                FROM orders o
                LEFT JOIN users u ON o.student_id = u.id
                LEFT JOIN stores s ON o.store_id = s.id
                WHERE o.id = :id
                LIMIT 1
            ");
            $stmt->execute(['id' => $id]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($order) {
                $order['items'] = $this->getOrderItems($id);
                return $order;
            }
        } catch (Throwable) {}

        return null;
    }

    public function findByOrderNo(string $orderNo): ?array
    {
        if (SupabaseClient::isEnabled()) {
            if (preg_match('/(\d+)$/', trim($orderNo), $m)) {
                return $this->findById((int)$m[1]);
            }
            return null;
        }

        try {
            $stmt = $this->db->prepare("SELECT id FROM orders WHERE order_no = :order_no LIMIT 1");
            $stmt->execute(['order_no' => trim($orderNo)]);
            $id = $stmt->fetchColumn();
            if ($id) {
                return $this->findById((int)$id);
            }
        } catch (Throwable) {}

        return null;
    }

    public function findByPickupCode(string $code): ?array
    {
        if (SupabaseClient::isEnabled()) {
            if (preg_match('/(\d+)$/', trim($code), $m)) {
                return $this->findById((int)$m[1]);
            }
            return null;
        }

        try {
            $stmt = $this->db->prepare("SELECT id FROM orders WHERE pickup_code = :code ORDER BY id DESC LIMIT 1");
            $stmt->execute(['code' => trim($code)]);
            $id = $stmt->fetchColumn();
            if ($id) {
                return $this->findById((int)$id);
            }
        } catch (Throwable) {}

        return null;
    }

    public function getOrderItems(int $orderId): array
    {
        if (SupabaseClient::isEnabled()) {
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
                    'unit'         => 'Adet',
                ];
            }, $detaylar);
        }

        try {
            $stmt = $this->db->prepare("
                SELECT oi.*, p.barcode, p.image_url, p.unit
                FROM order_items oi
                LEFT JOIN products p ON oi.product_id = p.id
                WHERE oi.order_id = :order_id
            ");
            $stmt->execute(['order_id' => $orderId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
    }

    public function getAll(array $filters = []): array
    {
        if (SupabaseClient::isEnabled()) {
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
            if (!empty($filters['order_status'])) {
                $query['siparis_durum'] = 'eq.' . $filters['order_status'];
            }

            $limit = min(100, max(1, (int)($filters['per_page'] ?? 30)));
            $page = max(1, (int)($filters['page'] ?? 1));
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
                    'order_no'          => 'SIP-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT),
                    'pickup_code'       => 'CS-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT),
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

        try {
            $sql = "
                SELECT o.*, 
                       u.first_name || ' ' || u.last_name as student_full_name,
                       u.phone as student_phone,
                       s.name as store_name
                FROM orders o
                LEFT JOIN users u ON o.student_id = u.id
                LEFT JOIN stores s ON o.store_id = s.id
                WHERE 1=1
            ";
            $params = [];

            if (!empty($filters['student_id'])) {
                $sql .= " AND o.student_id = :student_id";
                $params['student_id'] = (int)$filters['student_id'];
            }
            if (!empty($filters['store_id'])) {
                $sql .= " AND o.store_id = :store_id";
                $params['store_id'] = (int)$filters['store_id'];
            }
            if (!empty($filters['order_status'])) {
                $sql .= " AND o.order_status = :order_status";
                $params['order_status'] = $filters['order_status'];
            }
            if (!empty($filters['search'])) {
                $sql .= " AND (o.order_no LIKE :search OR o.pickup_code LIKE :search2)";
                $params['search'] = '%' . $filters['search'] . '%';
                $params['search2'] = '%' . $filters['search'] . '%';
            }

            $sql .= " ORDER BY o.id DESC LIMIT :limit OFFSET :offset";

            $limit = min(100, max(1, (int)($filters['per_page'] ?? 30)));
            $page = max(1, (int)($filters['page'] ?? 1));
            $offset = ($page - 1) * $limit;

            $stmt = $this->db->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
    }

    public function updateStatus(int $id, string $status, ?string $paymentStatus = null): bool
    {
        if (SupabaseClient::isEnabled()) {
            $sb = SupabaseClient::getInstance();
            $sb->update('siparis', ['siparis_id' => 'eq.' . $id], [
                'siparis_durum' => $status,
            ]);
            if ($paymentStatus !== null) {
                $sb->update('odeme', ['siparis_id' => 'eq.' . $id], [
                    'odeme_durumu' => $paymentStatus === 'paid' ? 'Ödendi' : $paymentStatus,
                ]);
            }
            return true;
        }

        try {
            $sql = "UPDATE orders SET order_status = :status";
            $params = ['id' => $id, 'status' => $status];

            if ($paymentStatus !== null) {
                $sql .= ", payment_status = :payment_status";
                $params['payment_status'] = $paymentStatus;
            }

            $sql .= ", updated_at = :now WHERE id = :id";
            $params['now'] = date('Y-m-d H:i:s');

            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
        } catch (Throwable) {
            return false;
        }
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

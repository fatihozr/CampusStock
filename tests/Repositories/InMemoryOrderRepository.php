<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Config\App;
use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\StockMovement;
use App\Repositories\OrderRepository;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Testler için bellek içi siparişler. Supabase RPC'lerinin kurallarını uygular: sipariş
 * yazılmadan önce fiyat ve stok kontrol edilir (hata olursa hiçbir şey yazılmaz), stok satış
 * hareketiyle düşer; iptalde geri eklenir, ödeme ve kargo durumu aynı adımda güncellenir.
 */
final class InMemoryOrderRepository implements OrderRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function create(array $order, array $items): int
    {
        $storeId = $order['store_id'];
        $lines = [];
        $subtotal = 0.0;
        foreach ($items as $item) {
            $stock = $this->db->stocks[$item['product_id'] . ':' . $storeId] ?? null;
            if ($stock === null || $stock['quantity'] < $item['quantity']) {
                throw new RuntimeException('Yetersiz stok (ürün ' . $item['product_id'] . ')');
            }
            $lines[] = ['product_id' => $item['product_id'], 'quantity' => $item['quantity'], 'unit_price' => $stock['price']];
            $subtotal += $stock['price'] * $item['quantity'];
        }
        if (abs(round($subtotal, 2) - $order['subtotal']) > 0.001) {
            throw new RuntimeException('CS_PRICE_CHANGED');
        }

        $id = InMemoryData::nextId($this->db->orders);
        $delivery = $order['delivery_type'];
        $payment = $order['payment_method'];
        $this->db->orders[$id] = [
            'id'              => $id,
            'student_id'      => $order['student_id'],
            'store_id'        => $storeId,
            'order_status'    => OrderStatus::Preparing->value,
            'payment_method'  => $payment->recordedName($delivery),
            'payment_status'  => $payment->initialStatus(),
            'card_holder'     => $payment === PaymentMethod::CardDemo ? $order['card_holder'] : null,
            'card_last4'      => $payment === PaymentMethod::CardDemo ? $order['card_last4'] : null,
            'shipping_fee'    => $delivery === DeliveryType::Shipping ? round($order['shipping_fee'], 2) : null,
            'shipment_status' => $delivery === DeliveryType::Shipping ? 'Hazırlanıyor' : null,
            'total_amount'    => round($subtotal, 2),
            'created_at'      => date('Y-m-d H:i:s'),
            'items'           => $lines,
        ];

        foreach ($lines as $line) {
            (new StockMovement())->record([
                'product_id'     => $line['product_id'],
                'store_id'       => $storeId,
                'movement_type'  => 'sale',
                'quantity'       => $line['quantity'],
                'reference_type' => 'order',
                'reference_id'   => (string)$id,
                'notes'          => 'Öğrenci siparişi',
            ]);
        }

        if ($order['clear_cart']) {
            foreach ($this->db->carts as $cartId => $cart) {
                if ($cart['user_id'] === $order['student_id']) {
                    foreach ($lines as $line) {
                        unset($this->db->carts[$cartId]['lines'][$storeId][$line['product_id']]);
                    }
                }
            }
        }

        return $id;
    }

    /** RPC gibi tek işlem: bir sipariş reddedilirse bellek içi veri başlangıç hâline döner. */
    public function createMany(array $orders): array
    {
        $before = get_object_vars($this->db);
        try {
            return array_map(fn (array $entry): int => $this->create($entry['order'], $entry['items']), $orders);
        } catch (RuntimeException $e) {
            foreach ($before as $table => $rows) {
                $this->db->$table = $rows;
            }
            throw $e;
        }
    }

    public function findAll(array $filters, int $limit, int $offset): array
    {
        $rows = [];
        foreach (array_reverse($this->db->orders, true) as $o) {
            if (!empty($filters['order_id']) && $o['id'] !== (int)$filters['order_id']) {
                continue;
            }
            if (array_key_exists('student_id', $filters) && $o['student_id'] !== (string)$filters['student_id']) {
                continue;
            }
            if (!empty($filters['store_id']) && $o['store_id'] !== (int)$filters['store_id']) {
                continue;
            }
            if (isset($filters['store_ids']) && !in_array($o['store_id'], $filters['store_ids'], true)) {
                continue;
            }
            if (!empty($filters['order_status']) && $o['order_status'] !== $filters['order_status']) {
                continue;
            }
            $rows[] = $o;
        }

        return array_map(function (array $o): array {
            $student = $this->student($o['student_id']);
            return [
                'id'                => $o['id'],
                'delivery_type'     => $o['shipping_fee'] !== null ? DeliveryType::Shipping->value : DeliveryType::Pickup->value,
                'shipping_fee'      => $o['shipping_fee'] ?? 0.0,
                'student_id'        => $o['student_id'],
                'student_full_name' => $student['name'],
                'student_phone'     => $student['phone'],
                'student_email'     => $student['email'],
                'shipping_address'  => $o['shipping_fee'] !== null ? $student['address'] : null,
                'store_id'          => $o['store_id'],
                'store_name'        => $this->db->stores[$o['store_id']]['name'] ?? null,
                'total_amount'      => $o['total_amount'],
                'payment_status'    => $o['payment_status'],
                'payment_method'    => $o['payment_method'],
                'order_status'      => $o['order_status'],
                'created_at'        => $o['created_at'],
                'carrier'            => $o['carrier'] ?? null,
                'tracking_no'        => $o['tracking_no'] ?? null,
                'estimated_delivery' => $o['estimated_delivery'] ?? null,
                'shipment_status'    => $o['shipment_status'] ?? null,
            ];
        }, array_slice($rows, $offset, $limit));
    }

    public function findItems(array $orderIds): array
    {
        $items = [];
        foreach ($orderIds as $orderId) {
            $lines = $this->orderLines($orderId);
            if ($lines !== []) {
                $items[$orderId] = $lines;
            }
        }
        return $items;
    }

    /** @return list<array<string, mixed>> */
    private function orderLines(int $orderId): array
    {
        $order = $this->db->orders[$orderId] ?? null;
        if ($order === null) {
            return [];
        }
        return array_map(fn (array $line): array => [
            'order_id'     => $orderId,
            'product_id'   => $line['product_id'],
            'product_name' => $this->db->products[$line['product_id']]['name'] ?? null,
            'quantity'     => $line['quantity'],
            'unit_price'   => $line['unit_price'],
            'line_total'   => round($line['quantity'] * $line['unit_price'], 2),
            'image_url'    => $this->db->products[$line['product_id']]['image_url'] ?? '',
            'rating'       => $line['rating'] ?? null,
            'comment'      => $line['comment'] ?? null,
            'reviewed_at'  => $line['reviewed_at'] ?? null,
        ], $order['items']);
    }

    public function changeStatus(int $id, OrderStatus $next, ?string $managerId): void
    {
        $order = $this->db->orders[$id] ?? throw new RuntimeException('Sipariş bulunamadı.');
        if ($next === OrderStatus::Shipped && $order['shipping_fee'] === null) {
            throw new RuntimeException('Gel-Al siparişi kargoya verilemez.');
        }
        if ($next === OrderStatus::Shipped && ($order['tracking_no'] ?? null) === null) {
            throw new RuntimeException('Kargo firması ve takip numarası girilmeden sipariş kargoya verilemez.');
        }
        if ($next === OrderStatus::Delivered && $order['shipping_fee'] !== null && $order['order_status'] !== OrderStatus::Shipped->value) {
            throw new RuntimeException('Kargolu sipariş önce kargoya verilir, sonra teslim edilir.');
        }

        if ($next === OrderStatus::Cancelled) {
            foreach ($order['items'] as $line) {
                (new StockMovement())->record([
                    'product_id'     => $line['product_id'],
                    'store_id'       => $order['store_id'],
                    'movement_type'  => 'cancel',
                    'quantity'       => $line['quantity'],
                    'reference_type' => 'cancel',
                    'reference_id'   => (string)$id,
                    'notes'          => 'Sipariş iptali',
                ]);
            }
        }

        $this->db->orders[$id]['order_status'] = $next->value;
        $this->db->orders[$id]['payment_status'] = PaymentMethod::statusAfterOrderChange($next, $order['payment_status']);
        if ($order['shipment_status'] !== null) {
            $this->db->orders[$id]['shipment_status'] = $next === OrderStatus::Cancelled ? 'Teslim edilemedi' : $next->value;
        }
    }

    /** campusstock_ship_order (018) gibi: önce kargo bilgisi, sonra durum; kural ihlalinde hiçbir şey değişmez. */
    public function ship(int $id, string $carrier, string $trackingNo, ?string $estimatedDelivery, ?string $managerId): void
    {
        $order = $this->db->orders[$id] ?? throw new RuntimeException('Sipariş bulunamadı.');
        if ($order['order_status'] !== OrderStatus::Preparing->value) {
            throw new RuntimeException('Sipariş durumu "' . $order['order_status'] . '" iken "Kargoya verildi" yapılamaz.');
        }
        if ($order['shipping_fee'] === null) {
            throw new RuntimeException('Gel-Al siparişi kargoya verilemez.');
        }
        if (trim($carrier) === '' || preg_match('/^[A-Z0-9-]{5,30}$/', strtoupper(trim($trackingNo))) !== 1) {
            throw new RuntimeException('Kargo firması ve takip numarası girilmeden sipariş kargoya verilemez.');
        }
        $this->db->orders[$id]['carrier'] = trim($carrier);
        $this->db->orders[$id]['tracking_no'] = strtoupper(trim($trackingNo));
        $this->db->orders[$id]['estimated_delivery'] = $estimatedDelivery;
        $this->changeStatus($id, OrderStatus::Shipped, $managerId);
    }

    public function saveReview(int $orderId, int $productId, int $rating, ?string $comment): void
    {
        $this->setReview($orderId, $productId, ['rating' => $rating, 'comment' => $comment, 'reviewed_at' => date('Y-m-d H:i:s')]);
    }

    public function deleteReview(int $orderId, int $productId): void
    {
        $this->setReview($orderId, $productId, ['rating' => null, 'comment' => null, 'reviewed_at' => null]);
    }

    /** @param array{rating: ?int, comment: ?string, reviewed_at: ?string} $review */
    private function setReview(int $orderId, int $productId, array $review): void
    {
        foreach ($this->db->orders[$orderId]['items'] ?? [] as $index => $line) {
            if ($line['product_id'] === $productId) {
                $this->db->orders[$orderId]['items'][$index] = $review + $line;
            }
        }
    }

    public function productReviews(int $productId): array
    {
        $reviews = [];
        foreach ($this->db->orders as $order) {
            foreach ($order['items'] as $line) {
                if ($line['product_id'] !== $productId || ($line['rating'] ?? null) === null) {
                    continue;
                }
                $reviews[] = [
                    'rating'       => $line['rating'],
                    'comment'      => $line['comment'] ?? null,
                    'reviewed_at'  => $line['reviewed_at'] ?? null,
                    'student_name' => $this->student($order['student_id'])['name'],
                    'store_name'   => $this->db->stores[$order['store_id']]['name'] ?? null,
                ];
            }
        }
        usort($reviews, static fn (array $a, array $b): int => strcmp((string)$b['reviewed_at'], (string)$a['reviewed_at']));
        return $reviews;
    }

    public function summaries(?int $storeId, ?DateTimeImmutable $from, ?DateTimeImmutable $toExclusive, ?int $limit, int $offset): array
    {
        $rows = [];
        foreach (array_reverse($this->db->orders, true) as $o) {
            // created_at uygulama saat dilimindeki duvar saatidir; sınırlarla an olarak karşılaştırılır.
            $at = new DateTimeImmutable($o['created_at'], new DateTimeZone(App::TIMEZONE));
            if (($storeId !== null && $o['store_id'] !== $storeId) ||
                ($from !== null && $at < $from) ||
                ($toExclusive !== null && $at >= $toExclusive)) {
                continue;
            }
            $rows[] = [
                'id'             => $o['id'],
                'student_name'   => $this->student($o['student_id'])['name'],
                'store_id'       => $o['store_id'],
                'store_name'     => $this->db->stores[$o['store_id']]['name'] ?? null,
                'payment_method' => $o['payment_method'],
                'payment_status' => $o['payment_status'],
                'order_status'   => $o['order_status'],
                'total_amount'   => $o['total_amount'],
                'created_at'     => $o['created_at'],
            ];
        }
        return $limit !== null ? array_slice($rows, $offset, $limit) : array_slice($rows, $offset);
    }

    public function itemLines(array $orderIds): array
    {
        $lines = [];
        foreach ($orderIds as $orderId) {
            foreach ($this->db->orders[$orderId]['items'] ?? [] as $line) {
                $lines[] = [
                    'order_id'   => $orderId,
                    'product_id' => $line['product_id'],
                    'quantity'   => (float)$line['quantity'],
                    'unit_price' => $line['unit_price'],
                ];
            }
        }
        return $lines;
    }

    /** @return array{name: ?string, phone: ?string, email: ?string, address: array<string, ?string>} */
    private function student(string $studentId): array
    {
        $user = $this->db->users[$studentId] ?? null;
        $name = $user !== null ? trim($user['first_name'] . ' ' . $user['last_name']) : '';
        return [
            'name'  => $name !== '' ? $name : null,
            'phone' => $user['phone'] ?? null,
            'email' => $user['email'] ?? null,
            'address' => [
                'street'       => $user['street'] ?? null,
                'neighborhood' => $user['neighborhood'] ?? null,
                'district'     => $user['district'] ?? null,
                'city'         => $user['city'] ?? null,
                'zip_code'     => $user['zip_code'] ?? null,
            ],
        ];
    }
}

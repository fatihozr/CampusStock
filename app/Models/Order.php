<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Repositories\OrderRepository;
use App\Repositories\Repositories;
use DomainException;
use RuntimeException;

/**
 * Öğrenci siparişleri. Sipariş numarası ve Gel-Al kodu burada hesaplanır; veri erişimi
 * OrderRepository'dedir. Kargo kaydı olan sipariş kargolu, olmayan Gel-Al'dır (DeliveryType).
 */
class Order
{
    private OrderRepository $repository;

    public function __construct(?OrderRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::orders();
    }

    /**
     * Siparişi kalemleri, ödemesi ve (kargoysa) kargo kaydıyla tek işlemde yazar. Tutarlar
     * OrderService'te stok tablosundan hesaplanmıştır; fiyat yazarken yeniden okunur, ara toplam
     * uyuşmazsa ya da stok yetmezse hiçbir şey yazılmaz.
     *
     * @param array{student_id: string, store_id: int, subtotal: float, shipping_fee: float,
     *              delivery_type: \App\Enums\DeliveryType, payment_method: \App\Enums\PaymentMethod, clear_cart: bool,
     *              card_holder: ?string, card_last4: ?string} $orderData
     * @param list<array{product_id: int, quantity: int}> $items
     */
    public function createOrder(array $orderData, array $items): array
    {
        try {
            $orderId = $this->repository->create($orderData, array_map(static fn (array $item): array => [
                'product_id' => (int)$item['product_id'],
                'quantity'   => (int)$item['quantity'],
            ], $items));
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), 'CS_PRICE_CHANGED')) {
                throw new DomainException('Sepetinizdeki bazı ürünlerin fiyatı değişti. Sepeti kontrol edip tekrar deneyin.', 409, $e);
            }
            if (str_contains($e->getMessage(), 'Yetersiz stok')) {
                throw new DomainException('Sepetinizdeki bir ürünün stoğu yetersiz. Sepeti güncelleyip tekrar deneyin.', 422, $e);
            }
            throw $e;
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
        $orders = $this->getAll(['order_id' => $id, 'per_page' => 1]);
        if ($orders === []) {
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
        return $this->repository->findItems($orderId);
    }

    /**
     * @param array{order_id?: int, student_id?: mixed, store_id?: int, store_ids?: mixed, order_status?: string, page?: int, per_page?: int} $filters
     *        student_id verildiyse (boş bile olsa) yalnızca o öğrencinin; store_ids verildiyse yalnızca o kırtasiyelerin siparişleri
     */
    public function getAll(array $filters = []): array
    {
        $limit = min(100, max(1, (int)($filters['per_page'] ?? 30)));
        $page = max(1, (int)($filters['page'] ?? 1));

        $repoFilters = [];
        if (!empty($filters['order_id'])) {
            $repoFilters['order_id'] = (int)$filters['order_id'];
        }
        if (array_key_exists('student_id', $filters)) {
            $repoFilters['student_id'] = (string)$filters['student_id'];
        }
        if (!empty($filters['store_id'])) {
            $repoFilters['store_id'] = (int)$filters['store_id'];
        }
        // Süzgeç verildiyse boş liste hiçbir sipariş döndürmez (süzgeç kaldırılmış sayılmaz).
        if (isset($filters['store_ids'])) {
            $repoFilters['store_ids'] = self::positiveIds($filters['store_ids']);
        }
        if (!empty($filters['order_status'])) {
            $repoFilters['order_status'] = (string)$filters['order_status'];
        }

        return array_map(static function (array $row): array {
            $id = (int)$row['id'];
            $shippingFee = $row['shipping_fee'];
            return [
                'id'          => $id,
                'order_no'    => self::orderNo($id),
                'pickup_code' => $row['delivery_type'] === 'pickup' ? self::pickupCode($id) : null,
            ] + $row + [
                'discount_amount' => 0.0,
                'final_amount'    => round((float)$row['total_amount'] + (float)($shippingFee ?? 0.0), 2),
            ];
        }, $this->repository->findAll($repoFilters, $limit, ($page - 1) * $limit));
    }

    /**
     * Sipariş durumunu değiştirir. Geçiş ve yetki kuralları OrderStatusService'te kontrol edilir;
     * veritabanı aynı kuralları kilit altında yeniden uygular; iptalde stoğu geri ekler,
     * kargo ve ödeme durumunu aynı işlemde günceller.
     *
     * @param string|null $managerId KAdmin kimliği; Genel Admin için null
     */
    public function changeStatus(int $id, OrderStatus $next, ?string $managerId): void
    {
        $this->repository->changeStatus($id, $next, $managerId);
    }

    /** @return list<int> */
    private static function positiveIds(mixed $ids): array
    {
        $ids = is_array($ids) ? $ids : [$ids];
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    public static function orderNo(int $id): string
    {
        return 'SIP-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
    }

    private static function pickupCode(int $id): string
    {
        return 'CS-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
    }
}

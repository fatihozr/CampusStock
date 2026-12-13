<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Enums\ReturnStatus;
use App\Models\StockMovement;
use App\Repositories\ReturnRepository;
use RuntimeException;

/**
 * Testler için bellek içi iadeler. 007 RPC'lerinin kurallarını uygular: tutar sipariş
 * satırından hesaplanır; onayda satırın tamamı iade hareketiyle stoğa geri eklenir.
 */
final class InMemoryReturnRepository implements ReturnRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function pendingCountsByStore(): array
    {
        $counts = [];
        foreach ($this->db->returns as $r) {
            $storeId = $this->db->orders[$r['order_id']]['store_id'] ?? null;
            if ($r['status'] === ReturnStatus::Requested->value && $storeId !== null) {
                $counts[$storeId] = ($counts[$storeId] ?? 0) + 1;
            }
        }
        return $counts;
    }

    public function findAll(?int $storeId = null): array
    {
        $rows = [];
        foreach (array_reverse($this->db->returns, true) as $r) {
            $order = $this->db->orders[$r['order_id']] ?? null;
            $rowStoreId = $order['store_id'] ?? null;
            if ($storeId !== null && $rowStoreId !== $storeId) {
                continue;
            }
            $rows[] = [
                'id'            => $r['id'],
                'order_id'      => $r['order_id'],
                'product_id'    => $r['product_id'],
                'store_id'      => $rowStoreId,
                'product_name'  => $this->db->products[$r['product_id']]['name'] ?? null,
                'customer_name' => $order !== null ? $this->studentName($order['student_id']) : null,
                'reason'        => $r['reason'],
                'return_amount' => $r['return_amount'],
                'status'        => $r['status'],
                'created_at'    => $r['created_at'],
            ];
        }
        return $rows;
    }

    public function find(int $id): ?array
    {
        $r = $this->db->returns[$id] ?? null;
        if ($r === null) {
            return null;
        }
        return [
            'id'         => $r['id'],
            'order_id'   => $r['order_id'],
            'product_id' => $r['product_id'],
            'store_id'   => $this->db->orders[$r['order_id']]['store_id'] ?? null,
            'status'     => $r['status'],
        ];
    }

    public function statusesForOrders(array $orderIds): array
    {
        $map = [];
        foreach ($this->db->returns as $r) {
            if (in_array($r['order_id'], $orderIds, true)) {
                $map[$r['order_id']][$r['product_id']] = $r['status'];
            }
        }
        return $map;
    }

    public function create(string $studentId, int $orderId, int $productId, string $reason): int
    {
        $order = $this->db->orders[$orderId] ?? null;
        if ($order === null || $order['student_id'] !== $studentId) {
            throw new RuntimeException('Sipariş bulunamadı.');
        }
        $line = array_values(array_filter($order['items'], fn (array $l): bool => $l['product_id'] === $productId))[0] ?? null;
        if ($line === null) {
            throw new RuntimeException('Ürün bu siparişte bulunamadı.');
        }
        if (isset($this->statusesForOrders([$orderId])[$orderId][$productId])) {
            throw new RuntimeException('Bu ürün için zaten bir iade talebi var.');
        }

        $id = InMemoryData::nextId($this->db->returns);
        $this->db->returns[$id] = [
            'id'            => $id,
            'order_id'      => $orderId,
            'product_id'    => $productId,
            'reason'        => $reason,
            'return_amount' => round($line['quantity'] * $line['unit_price'], 2),
            'status'        => ReturnStatus::Requested->value,
            'created_at'    => date('Y-m-d H:i:s'),
        ];
        return $id;
    }

    public function approve(int $id, ?string $managerId): void
    {
        $r = $this->db->returns[$id] ?? throw new RuntimeException('İade talebi bulunamadı.');
        if ($r['status'] !== ReturnStatus::Requested->value) {
            throw new RuntimeException('İade talebi onaylanabilir durumda değil.');
        }
        $order = $this->db->orders[$r['order_id']];
        $quantity = array_sum(array_map(
            fn (array $l): int => $l['product_id'] === $r['product_id'] ? $l['quantity'] : 0,
            $order['items']
        ));

        (new StockMovement())->record([
            'product_id'     => $r['product_id'],
            'store_id'       => $order['store_id'],
            'movement_type'  => 'return',
            'quantity'       => $quantity,
            'reference_type' => 'return',
            'reference_id'   => (string)$id,
            'notes'          => 'İade talebi #' . $id . ' (sipariş #' . $r['order_id'] . ')',
            'user_id'        => $managerId,
        ]);
        $this->db->returns[$id]['status'] = ReturnStatus::Approved->value;
    }

    public function reject(int $id): bool
    {
        if (($this->db->returns[$id]['status'] ?? null) !== ReturnStatus::Requested->value) {
            return false;
        }
        $this->db->returns[$id]['status'] = ReturnStatus::Rejected->value;
        return true;
    }

    private function studentName(string $studentId): ?string
    {
        $user = $this->db->users[$studentId] ?? null;
        $name = $user !== null ? trim($user['first_name'] . ' ' . $user['last_name']) : '';
        return $name !== '' ? $name : null;
    }
}

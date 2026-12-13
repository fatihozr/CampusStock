<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\StockMovementFilter;
use App\Repositories\StockMovementRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Testler için bellek içi stok hareketleri. Veritabanındaki trigger gibi hareketi yazarken
 * stok satırının miktarını da değiştirir: satır yoksa veya miktar sıfırın altına düşecekse reddeder.
 */
final class InMemoryStockMovementRepository implements StockMovementRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function findAll(?int $productId = null, ?int $storeId = null, ?int $limit = null): array
    {
        $rows = [];
        foreach (array_reverse($this->db->movements, true) as $m) {
            if (($productId !== null && $m['product_id'] !== $productId) || ($storeId !== null && $m['store_id'] !== $storeId)) {
                continue;
            }
            $rows[] = [
                'id'            => $m['id'],
                'product_id'    => $m['product_id'],
                'product_name'  => $this->db->products[$m['product_id']]['name'] ?? null,
                'store_id'      => $m['store_id'],
                'store_name'    => $this->db->stores[$m['store_id']]['name'] ?? null,
                'movement_type' => $m['movement_type'],
                'quantity'      => (float)$m['quantity'],
                'notes'         => $m['notes'],
                'created_at'    => $m['created_at'],
            ];
        }
        return $limit !== null ? array_slice($rows, 0, $limit) : $rows;
    }

    public function findPage(StockMovementFilter $filter, int $limit, int $offset): array
    {
        $matches = array_values(array_filter(
            $this->findAll($filter->productId, $filter->storeId),
            static function (array $m) use ($filter): bool {
                $createdAt = new DateTimeImmutable((string)$m['created_at']);
                return ($filter->direction === null || ($filter->direction === StockMovementFilter::DIRECTION_IN) === ($m['quantity'] > 0))
                    && ($filter->movementType === null || $m['movement_type'] === $filter->movementType)
                    && ($filter->from === null || $createdAt >= $filter->from)
                    && ($filter->toExclusive === null || $createdAt < $filter->toExclusive);
            }
        ));
        return ['rows' => array_slice($matches, $offset, $limit), 'total' => count($matches)];
    }

    public function record(
        int $productId,
        int $storeId,
        int $quantity,
        string $movementType,
        string $notes,
        string $referenceType,
        ?string $referenceId,
        ?string $userId
    ): int {
        $key = $productId . ':' . $storeId;
        if (!isset($this->db->stocks[$key])) {
            throw new RuntimeException("Ürünün bu kırtasiyede stok kaydı yok (ID: {$productId})");
        }
        $current = $this->db->stocks[$key]['quantity'];
        if ($current + $quantity < 0) {
            throw new RuntimeException("Yetersiz stok! Mevcut: {$current}, İstenen çıkış: " . abs($quantity));
        }

        $id = InMemoryData::nextId($this->db->movements);
        $this->db->movements[$id] = [
            'id'             => $id,
            'product_id'     => $productId,
            'store_id'       => $storeId,
            'movement_type'  => $movementType,
            'quantity'       => $quantity,
            'notes'          => $notes,
            'reference_type' => $referenceType,
            'reference_id'   => $referenceId,
            'user_id'        => $userId,
            'created_at'     => date('Y-m-d H:i:s'),
        ];
        $this->db->stocks[$key]['quantity'] = $current + $quantity;
        return $id;
    }
}

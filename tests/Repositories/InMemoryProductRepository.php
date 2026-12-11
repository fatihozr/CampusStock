<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Models\StockMovement;
use App\Repositories\ProductRepository;
use Exception;

/**
 * Testler için bellek içi ürün verisi. Supabase şeması gibi ürün ve kırtasiye × ürün stok
 * satırlarını ayrı tutar; miktar yalnızca stok hareketiyle değişir ve sıfırın altına inmez.
 */
final class InMemoryProductRepository implements ProductRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function findAll(?int $storeId = null, ?int $categoryId = null, bool $lowestStockRow = false): array
    {
        $rows = [];
        foreach ($this->db->products as $id => $product) {
            if ($categoryId !== null && $product['category_id'] !== $categoryId) {
                continue;
            }

            $stockRows = array_values(array_filter(
                $this->db->stocks,
                fn(array $s): bool => $s['product_id'] === $id && ($storeId === null || $s['store_id'] === $storeId)
            ));
            if ($storeId !== null && $stockRows === []) {
                continue;
            }

            if ($stockRows === []) {
                $price = 0.0;
                $quantity = 0;
                $rowStoreId = $storeId ?? 1;
            } elseif ($lowestStockRow) {
                usort($stockRows, fn(array $a, array $b): int => $a['quantity'] <=> $b['quantity']);
                $price = $stockRows[0]['price'];
                $quantity = $stockRows[0]['quantity'];
                $rowStoreId = $stockRows[0]['store_id'];
            } else {
                $price = $stockRows[0]['price'];
                $quantity = array_sum(array_column($stockRows, 'quantity'));
                $rowStoreId = $stockRows[0]['store_id'];
            }

            $rows[] = [
                'id'            => $id,
                'category_id'   => $product['category_id'],
                'category_name' => $this->db->categories[$product['category_id']]['name'] ?? 'Genel Kırtasiye',
                'store_id'      => $rowStoreId,
                'name'          => $product['name'],
                'description'   => $product['description'],
                'sale_price'    => $price,
                'current_stock' => $quantity,
                'image_url'     => $product['image_url'],
                'status'        => 'active',
            ];
        }

        usort($rows, fn(array $a, array $b): int => $b['id'] <=> $a['id']);
        return $rows;
    }

    public function stockSnapshot(int $storeId): array
    {
        $snapshot = [];
        foreach ($this->db->stocks as $s) {
            if ($s['store_id'] === $storeId) {
                $snapshot[$s['product_id']] = max(0, $s['quantity']);
            }
        }
        return $snapshot;
    }

    public function inventoryValue(?int $storeId = null): float
    {
        $total = 0.0;
        foreach ($this->db->stocks as $s) {
            if ($storeId === null || $s['store_id'] === $storeId) {
                $total += $s['price'] * $s['quantity'];
            }
        }
        return $total;
    }

    public function create(array $product): int
    {
        $id = InMemoryData::nextId($this->db->products);
        $this->db->products[$id] = [
            'id'          => $id,
            'name'        => $product['name'],
            'description' => $product['description'],
            'image_url'   => $product['image_url'],
            'category_id' => $product['category_id'],
        ];
        return $id;
    }

    public function update(int $id, array $fields): bool
    {
        if (!isset($this->db->products[$id])) {
            return false;
        }
        foreach (['name', 'description', 'image_url', 'category_id'] as $key) {
            if (array_key_exists($key, $fields)) {
                $this->db->products[$id][$key] = $fields[$key];
            }
        }
        return true;
    }

    public function setPrice(int $productId, int $storeId, float $price): void
    {
        if (!isset($this->db->products[$productId])) {
            throw new Exception("Ürün bulunamadı (ID: {$productId})");
        }
        $key = $productId . ':' . $storeId;
        if (isset($this->db->stocks[$key])) {
            $this->db->stocks[$key]['price'] = $price;
            return;
        }
        $this->db->stocks[$key] = ['product_id' => $productId, 'store_id' => $storeId, 'price' => $price, 'quantity' => 0];
    }

    public function delete(int $id): bool
    {
        unset($this->db->products[$id]);
        $this->db->stocks = array_filter($this->db->stocks, fn(array $s): bool => $s['product_id'] !== $id);
        return true;
    }

    public function recordStockMovement(
        int $productId,
        int $storeId,
        int $quantity,
        string $type,
        string $referenceType,
        ?string $referenceId,
        string $notes,
        ?string $userId
    ): void {
        $key = $productId . ':' . $storeId;
        if (!isset($this->db->stocks[$key])) {
            throw new Exception("Ürünün bu kırtasiyede stok kaydı yok (ID: {$productId})");
        }

        $prev = $this->db->stocks[$key]['quantity'];
        $next = $prev + $quantity;
        if ($next < 0) {
            throw new Exception("Yetersiz stok! Mevcut: {$prev}, İstenen çıkış: " . abs($quantity));
        }

        (new StockMovement())->record([
            'product_id'     => $productId,
            'store_id'       => $storeId,
            'product_name'   => $this->db->products[$productId]['name'] ?? '',
            'movement_type'  => $type,
            'quantity'       => $quantity,
            'prev_stock'     => $prev,
            'next_stock'     => $next,
            'reference_type' => $referenceType,
            'reference_id'   => $referenceId,
            'notes'          => $notes,
            'created_by'     => $userId,
        ]);
        $this->db->stocks[$key]['quantity'] = $next;
    }

    public function firstStoreId(): int
    {
        $storeIds = array_column($this->db->stocks, 'store_id');
        return $storeIds === [] ? 1 : min($storeIds);
    }
}

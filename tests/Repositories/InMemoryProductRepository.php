<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\ProductRepository;
use App\Repositories\RecordInUse;
use Exception;
use RuntimeException;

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
                fn (array $s): bool => $s['product_id'] === $id && ($storeId === null || $s['store_id'] === $storeId)
            ));
            if ($storeId !== null && $stockRows === []) {
                continue;
            }

            if ($stockRows === []) {
                $price = 0.0;
                $quantity = 0;
                $rowStoreId = $storeId;
            } elseif ($lowestStockRow) {
                usort($stockRows, fn (array $a, array $b): int => $a['quantity'] <=> $b['quantity']);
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
                'category_name' => $this->db->categories[$product['category_id']]['name'] ?? null,
                'store_id'      => $rowStoreId,
                'name'          => $product['name'],
                'description'   => $product['description'],
                'sale_price'    => $price,
                'current_stock' => $quantity,
                'image_url'     => $product['image_url'],
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['id'] <=> $a['id']);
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

    public function create(array $product, ?array $listing = null): int
    {
        // Supabase'deki RPC gibi tek işlem: satışa açma reddedilirse ürün de eklenmez.
        $before = [$this->db->products, $this->db->stocks, $this->db->movements];
        $id = InMemoryData::nextId($this->db->products);
        $this->db->products[$id] = [
            'id'          => $id,
            'name'        => $product['name'],
            'description' => $product['description'],
            'image_url'   => $product['image_url'],
            'category_id' => $product['category_id'],
        ];
        if ($listing !== null) {
            try {
                $this->addToStore($id, $listing['store_id'], $listing['price'], $listing['quantity'], $listing['manager_id']);
            } catch (Exception $e) {
                [$this->db->products, $this->db->stocks, $this->db->movements] = $before;
                throw $e;
            }
        }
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

    public function addToStore(int $productId, int $storeId, float $price, int $quantity, string $managerId): void
    {
        if (!in_array($storeId, $this->db->users[$managerId]['store_ids'] ?? [], true)) {
            throw new RuntimeException('kirtasiye_yetkisi_yok: kırtasiye bu yöneticiye atanmamış.');
        }
        if (!isset($this->db->products[$productId])) {
            throw new RuntimeException("urun_bulunamadi: urun_id={$productId}");
        }
        $key = $productId . ':' . $storeId;
        if (isset($this->db->stocks[$key])) {
            throw new RuntimeException("urun_magazada_var: urun_id={$productId}");
        }
        $this->db->stocks[$key] = ['product_id' => $productId, 'store_id' => $storeId, 'price' => $price, 'quantity' => 0];
        if ($quantity > 0) {
            (new InMemoryStockMovementRepository($this->db))->record($productId, $storeId, $quantity, 'Giriş', 'Açılış stoğu', 'manual', null, $managerId);
        }
    }

    public function updatePrice(int $productId, int $storeId, float $price): bool
    {
        $key = $productId . ':' . $storeId;
        if (!isset($this->db->stocks[$key])) {
            return false;
        }
        $this->db->stocks[$key]['price'] = $price;
        return true;
    }

    public function stockRows(array $storeIds): array
    {
        $rows = [];
        foreach ($this->db->stocks as $s) {
            if (in_array($s['store_id'], $storeIds, true)) {
                $rows[] = ['product_id' => $s['product_id'], 'store_id' => $s['store_id'], 'price' => (float)$s['price'], 'quantity' => max(0, $s['quantity'])];
            }
        }
        usort($rows, fn (array $a, array $b): int => [$a['product_id'], $a['store_id']] <=> [$b['product_id'], $b['store_id']]);
        return $rows;
    }

    public function sellerStoreIds(int $productId): array
    {
        $storeIds = [];
        foreach ($this->db->stocks as $s) {
            if ($s['product_id'] === $productId) {
                $storeIds[] = $s['store_id'];
            }
        }
        sort($storeIds);
        return $storeIds;
    }

    public function delete(int $id): bool
    {
        if (!isset($this->db->products[$id])) {
            return false;
        }
        if ($this->isReferenced($id)) {
            throw new RecordInUse('Ürünün stok hareketi, sipariş veya sepet kaydı var.', 409);
        }
        unset($this->db->products[$id]);
        $this->db->stocks = array_filter($this->db->stocks, fn (array $s): bool => $s['product_id'] !== $id);
        return true;
    }

    /** Veritabanındaki gibi: hareket, sipariş kalemi veya sepet satırı olan ürün silinmez. */
    private function isReferenced(int $id): bool
    {
        foreach ($this->db->movements as $m) {
            if ($m['product_id'] === $id) {
                return true;
            }
        }
        foreach ($this->db->orders as $order) {
            if (in_array($id, array_column($order['items'], 'product_id'), true)) {
                return true;
            }
        }
        foreach ($this->db->carts as $cart) {
            if (isset($cart['lines'][$id])) {
                return true;
            }
        }
        return false;
    }

    public function firstStoreId(): int
    {
        $storeIds = array_column($this->db->stocks, 'store_id');
        return $storeIds === [] ? 1 : min($storeIds);
    }
}

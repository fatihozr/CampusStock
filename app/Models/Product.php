<?php

declare(strict_types=1);

namespace App\Models;

use App\Repositories\ProductRepository;
use App\Repositories\Repositories;
use Exception;

/**
 * Ürün listesi, süzme ve stok hareketleri. Veri erişimi ProductRepository'dedir.
 */
class Product
{
    /** Mevcut miktar bu değere eşit veya altındaysa stok kritik sayılır. */
    public const CRITICAL_STOCK_THRESHOLD = 5;

    private ProductRepository $repository;

    public function __construct(?ProductRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::products();
    }

    /**
     * @param array{store_id?: int|null, category_id?: int|null, low_stock?: bool, search?: string, limit?: int, offset?: int} $filters
     */
    public function getAll(array $filters = []): array
    {
        $storeId = array_key_exists('store_id', $filters) ? (int)$filters['store_id'] : null;
        $categoryId = !empty($filters['category_id']) ? (int)$filters['category_id'] : null;
        $lowStock = !empty($filters['low_stock']);
        $search = !empty($filters['search']) ? mb_strtolower(trim((string)$filters['search']), 'UTF-8') : '';

        $filtered = [];
        foreach ($this->repository->findAll($storeId, $categoryId, $lowStock) as $row) {
            if ($lowStock && (float)$row['current_stock'] > self::CRITICAL_STOCK_THRESHOLD) {
                continue;
            }
            if ($search !== '') {
                $haystack = mb_strtolower(
                    $row['name'] . ' ' . $row['description'] . ' ' . $row['category_name'],
                    'UTF-8'
                );
                if (!str_contains($haystack, $search)) {
                    continue;
                }
            }
            $filtered[] = $this->formatProduct($row);
        }

        if (!empty($filters['limit'])) {
            $filtered = array_slice($filtered, (int)($filters['offset'] ?? 0), (int)$filters['limit']);
        }

        return $filtered;
    }

    public function find(int $id, ?int $storeId = null): ?array
    {
        $filters = $storeId !== null ? ['store_id' => $storeId] : [];
        foreach ($this->getAll($filters) as $row) {
            if ((int)$row['id'] === $id) {
                return $row;
            }
        }
        return null;
    }

    /** @return array<int, int> ürün kimliği => mevcut miktar */
    public function getStoreStockSnapshot(int $storeId): array
    {
        if ($storeId <= 0) {
            throw new Exception('Stok görüntüsü için geçerli bir kırtasiye seçilmelidir.');
        }
        return $this->repository->stockSnapshot($storeId);
    }

    public function getCriticalStock(int $limit = 50, ?int $storeId = null): array
    {
        $filters = ['low_stock' => true, 'limit' => $limit];
        if ($storeId !== null) {
            $filters['store_id'] = $storeId;
        }
        return $this->getAll($filters);
    }

    /**
     * Envanter değeri: her stok satırı (kırtasiye × ürün) kendi fiyatıyla çarpılıp toplanır.
     * Şube seçilmediğinde toplam miktarı tek bir şubenin fiyatıyla çarpmak yanlış sonuç verir.
     */
    public function getInventoryValue(?int $storeId = null): float
    {
        return $this->repository->inventoryValue($storeId);
    }

    public function getCriticalStockCount(?int $storeId = null): int
    {
        $filters = ['low_stock' => true];
        if ($storeId !== null) {
            $filters['store_id'] = $storeId;
        }
        return count($this->getAll($filters));
    }

    /**
     * Ürünü oluşturur, kırtasiyede fiyatıyla stok satırını açar; açılış stoğu bir giriş hareketidir.
     *
     * @param array{name?: string, description?: string, image_url?: string, category_id?: int, store_id?: int|null, sale_price?: float, current_stock?: float} $data
     */
    public function create(array $data): int
    {
        $newId = $this->repository->create([
            'name'        => trim((string)($data['name'] ?? 'Yeni Kırtasiye Ürünü')),
            'description' => (string)($data['description'] ?? ''),
            'image_url'   => (string)($data['image_url'] ?? ''),
            'category_id' => !empty($data['category_id']) ? (int)$data['category_id'] : 1,
        ]);

        $storeId = $this->resolveStoreId($data['store_id'] ?? null);
        if ($storeId <= 0) {
            return $newId;
        }

        $this->repository->setPrice($newId, $storeId, (float)($data['sale_price'] ?? 0));

        $stock = max(0, (int)round((float)($data['current_stock'] ?? 0)));
        if ($stock > 0) {
            $this->adjustStock($newId, $stock, 'purchase', 'manual', null, 'Yeni ürün açılış stoğu', null, $storeId);
        }

        return $newId;
    }

    /**
     * Ürün alanlarını ve kırtasiyedeki satış fiyatını günceller. Miktar burada değişmez;
     * stok yalnızca stok giriş/çıkış hareketiyle değişir.
     *
     * @param array{name?: string, description?: string, image_url?: string, category_id?: int, store_id?: int|null, sale_price?: float} $data
     */
    public function update(int $id, array $data): bool
    {
        $fields = [];
        if (isset($data['name'])) {
            $fields['name'] = trim((string)$data['name']);
        }
        if (array_key_exists('description', $data)) {
            $fields['description'] = (string)$data['description'];
        }
        if (array_key_exists('image_url', $data)) {
            $fields['image_url'] = (string)$data['image_url'];
        }
        if (isset($data['category_id'])) {
            $fields['category_id'] = (int)$data['category_id'];
        }

        // Kırtasiye ürün alanları yazılmadan önce belirlenir; hata olursa hiçbir şey yarım kalmaz.
        $hasPrice = array_key_exists('sale_price', $data);
        $storeId = 0;
        if ($hasPrice) {
            $storeId = $this->resolveStoreId($data['store_id'] ?? null);
            if ($storeId <= 0) {
                throw new Exception('Ürün güncellemesi için geçerli bir kırtasiye şubesi bulunamadı.');
            }
        }

        if ($fields !== [] && !$this->repository->update($id, $fields)) {
            return false;
        }
        if ($hasPrice) {
            $this->repository->setPrice($id, $storeId, (float)$data['sale_price']);
        }

        return true;
    }

    public function delete(int $id): bool
    {
        return $this->repository->delete($id);
    }

    public function adjustStock(int $productId, float $quantityChange, string $type, string $refType = 'manual', ?string $refId = null, ?string $notes = null, int|string|null $userId = null, ?int $storeId = null): bool
    {
        $resolvedStoreId = $this->resolveStoreId($storeId);
        if ($resolvedStoreId <= 0) {
            throw new Exception('Stok işlemi için geçerli bir kırtasiye şubesi bulunamadı.');
        }

        // Miktar yalnızca hareketle değişir; hareket stok satırını aynı işlemde günceller.
        (new StockMovement())->record([
            'product_id'     => $productId,
            'store_id'       => $resolvedStoreId,
            'movement_type'  => $type,
            'quantity'       => (int)round($quantityChange),
            'reference_type' => $refType,
            'reference_id'   => $refId,
            'notes'          => $notes ?? ($quantityChange >= 0 ? 'Stok girişi' : 'Stok çıkışı'),
            'user_id'        => is_string($userId) ? $userId : null,
        ]);

        return true;
    }

    public function decreaseStock(int $productId, float $quantity, string $refType = 'order', ?string $refId = null, ?int $storeId = null): bool
    {
        return $this->adjustStock($productId, -$quantity, 'sale', $refType, $refId, null, null, $storeId);
    }

    public function increaseStock(int $productId, float $quantity, string $refType = 'cancel', ?string $refId = null, ?int $storeId = null): bool
    {
        return $this->adjustStock($productId, $quantity, 'adjustment', $refType, $refId, null, null, $storeId);
    }

    /** Süzgece uyan ürünlerin toplam sayısı; sayfalama (limit, offset) sayıyı etkilemez. */
    public function count(array $filters = []): int
    {
        unset($filters['limit'], $filters['offset']);
        return count($this->getAll($filters));
    }

    private function resolveStoreId(mixed $storeId = null): int
    {
        if (!empty($storeId)) {
            return (int)$storeId;
        }
        // KAdmin oturumunda ilk atanmış kırtasiye
        $sessionStoreIds = $_SESSION['user']['store_ids'] ?? [];
        if (is_array($sessionStoreIds) && !empty($sessionStoreIds[0])) {
            return (int)$sessionStoreIds[0];
        }
        return $this->repository->firstStoreId();
    }

    private function formatProduct(array $row): array
    {
        $stock = (float)($row['current_stock'] ?? 0);
        $min   = self::CRITICAL_STOCK_THRESHOLD;

        $row['current_stock']      = $stock;
        $row['sale_price']         = (float)($row['sale_price'] ?? 0);
        $row['stock_status_label'] = $stock <= 0 ? 'Tükendi' : ($stock <= $min ? 'Kritik' : 'Yeterli');
        $row['badge_class']        = $stock <= 0 ? 'bg-danger-subtle text-danger' : ($stock <= $min ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success');

        return $row;
    }
}

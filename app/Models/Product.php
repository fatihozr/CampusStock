<?php

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;
use Exception;
use Throwable;

class Product
{
    private const TABLE = 'products';
    private const PRODUCT_CACHE_TTL = 60;
    private const CATEGORY_CACHE_TTL = 300;

    /** Mevcut miktar bu değere eşit veya altındaysa stok kritik sayılır. */
    public const CRITICAL_STOCK_THRESHOLD = 5;

    public function getAll(array $filters = []): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $filtered = [];

            foreach ($rows as $row) {
                if (!empty($filters['status']) && ($row['status'] ?? 'active') !== $filters['status']) {
                    continue;
                }
                if (array_key_exists('store_id', $filters) && (int)($row['store_id'] ?? 0) !== (int)$filters['store_id']) {
                    continue;
                }
                if (!empty($filters['category_id']) && (int)($row['category_id'] ?? 0) !== (int)$filters['category_id']) {
                    continue;
                }
                if (!empty($filters['low_stock']) && (float)($row['current_stock'] ?? 0) > self::CRITICAL_STOCK_THRESHOLD) {
                    continue;
                }
                if (!empty($filters['search'])) {
                    $q = mb_strtolower(trim($filters['search']), 'UTF-8');
                    $haystack = mb_strtolower(
                        ($row['name'] ?? '') . ' ' . ($row['description'] ?? '') . ' ' . ($row['category_name'] ?? ''),
                        'UTF-8'
                    );
                    if (!str_contains($haystack, $q)) {
                        continue;
                    }
                }
                $filtered[] = $this->formatProduct($row);
            }

            usort($filtered, fn($a, $b) => $b['id'] <=> $a['id']);

            if (!empty($filters['limit'])) {
                $offset = (int)($filters['offset'] ?? 0);
                $filtered = array_slice($filtered, $offset, (int)$filters['limit']);
            }

            return $filtered;
        }

        $sb = SupabaseClient::getInstance();
        $query = [
            'select' => 'urun_id,urun_adi,aciklama,gorsel_url,kategori_id',
            'order'  => 'urun_id.desc',
        ];
        if (!empty($filters['category_id'])) {
            $query['kategori_id'] = 'eq.' . (int)$filters['category_id'];
        }

        $urunler = $sb->select('urun', $query, true, self::PRODUCT_CACHE_TTL);
        $kategoriler = $sb->select(
            'kategori',
            ['select' => 'kategori_id,kategori_adi'],
            true,
            self::CATEGORY_CACHE_TTL
        );
        $stokQuery = ['select' => 'urun_id,kirtasiye_id,fiyat,mevcut_miktar'];
        $storeId = array_key_exists('store_id', $filters) ? (int)$filters['store_id'] : null;
        if ($storeId !== null) {
            $stokQuery['kirtasiye_id'] = 'eq.' . $storeId;
        }
        $stoklar = $sb->select('stok', $stokQuery);

        $catMap = [];
        foreach ($kategoriler as $k) {
            $catMap[(int)$k['kategori_id']] = trim((string)($k['kategori_adi'] ?? ''));
        }

        // Ürün bazlı stok ve fiyat haritası
        $stokMap = [];
        foreach ($stoklar as $s) {
            $uid = (int)$s['urun_id'];
            if (!isset($stokMap[$uid])) {
                $stokMap[$uid] = [
                    'fiyat'         => (float)($s['fiyat'] ?? 0),
                    'mevcut_miktar' => 0,
                    'kirtasiye_id'  => (int)($s['kirtasiye_id'] ?? 0),
                    'min_miktar'    => PHP_INT_MAX,
                    'min_fiyat'     => 0.0,
                    'min_kirtasiye' => 0,
                ];
            }
            $qty = (int)($s['mevcut_miktar'] ?? 0);
            $stokMap[$uid]['mevcut_miktar'] += $qty;
            // Kritik stok kırtasiye × ürün bazındadır; en düşük stoklu şubenin satırı ayrıca tutulur.
            if ($qty < $stokMap[$uid]['min_miktar']) {
                $stokMap[$uid]['min_miktar']    = $qty;
                $stokMap[$uid]['min_fiyat']     = (float)($s['fiyat'] ?? 0);
                $stokMap[$uid]['min_kirtasiye'] = (int)($s['kirtasiye_id'] ?? 0);
            }
        }

        $filtered = [];
        foreach ($urunler as $u) {
            $uid = (int)$u['urun_id'];
            if ($storeId !== null && !isset($stokMap[$uid])) {
                continue;
            }
            // Eğer belirli bir şube istenmişse ve o şubede stok kaydı varsa şube fiyat/stoğunu göster
            $stokInfo = $stokMap[$uid] ?? ['fiyat' => 0.0, 'mevcut_miktar' => 0, 'kirtasiye_id' => $storeId ?? 1];
            if (!empty($filters['low_stock']) && isset($stokMap[$uid])) {
                // Kritik listede, eşiğin altına düşen şubenin miktarı, fiyatı ve kimliği gösterilir;
                // böylece miktar, etiket ve filtre aynı stok satırına dayanır.
                $stokInfo = [
                    'fiyat'         => $stokMap[$uid]['min_fiyat'],
                    'mevcut_miktar' => $stokMap[$uid]['min_miktar'],
                    'kirtasiye_id'  => $stokMap[$uid]['min_kirtasiye'],
                ];
            }
            $catId = (int)($u['kategori_id'] ?? 0);
            $catName = $catMap[$catId] ?? 'Genel Kırtasiye';

            $row = [
                'id'              => $uid,
                'urun_id'         => $uid,
                'category_id'     => $catId,
                'kategori_id'     => $catId,
                'store_id'        => $stokInfo['kirtasiye_id'],
                'category_name'   => $catName,
                'name'            => (string)($u['urun_adi'] ?? ''),
                'urun_adi'        => (string)($u['urun_adi'] ?? ''),
                'description'     => (string)($u['aciklama'] ?? ''),
                'sale_price'      => $stokInfo['fiyat'],
                'current_stock'   => $stokInfo['mevcut_miktar'],
                'image_url'       => (string)($u['gorsel_url'] ?? ''),
                'status'          => 'active',
            ];

            if (!empty($filters['low_stock']) && $row['current_stock'] > self::CRITICAL_STOCK_THRESHOLD) {
                continue;
            }
            if (!empty($filters['search'])) {
                $q = mb_strtolower(trim($filters['search']), 'UTF-8');
                $haystack = mb_strtolower(
                    $row['name'] . ' ' . $row['description'] . ' ' . $row['category_name'],
                    'UTF-8'
                );
                if (!str_contains($haystack, $q)) {
                    continue;
                }
            }

            $filtered[] = $this->formatProduct($row);
        }

        if (!empty($filters['limit'])) {
            $offset = (int)($filters['offset'] ?? 0);
            $filtered = array_slice($filtered, $offset, (int)$filters['limit']);
        }

        return $filtered;
    }

    public function find(int $id, ?int $storeId = null): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            $row = MockDataService::find(self::TABLE, $id);
            if ($row && $storeId !== null && (int)($row['store_id'] ?? 0) !== $storeId) {
                return null;
            }
            return $row ? $this->formatProduct($row) : null;
        }

        $filters = $storeId !== null ? ['store_id' => $storeId] : [];
        foreach ($this->getAll($filters) as $row) {
            if ((int)$row['id'] === $id) {
                return $row;
            }
        }
        return null;
    }

    public function getStoreStockSnapshot(int $storeId): array
    {
        if ($storeId <= 0) {
            throw new Exception('Stok görüntüsü için geçerli bir kırtasiye seçilmelidir.');
        }

        if (!SupabaseClient::isEnabled()) {
            $snapshot = [];
            foreach ($this->getAll(['store_id' => $storeId]) as $product) {
                $snapshot[(int)$product['id']] = max(0, (int)$product['current_stock']);
            }
            return $snapshot;
        }

        $rows = SupabaseClient::getInstance()->select('stok', [
            'select'       => 'urun_id,mevcut_miktar',
            'kirtasiye_id' => 'eq.' . $storeId,
        ], false);

        $snapshot = [];
        foreach ($rows as $row) {
            $productId = (int)($row['urun_id'] ?? 0);
            if ($productId > 0) {
                $snapshot[$productId] = ($snapshot[$productId] ?? 0) + (int)($row['mevcut_miktar'] ?? 0);
            }
        }

        foreach ($snapshot as &$stock) {
            $stock = max(0, $stock);
        }
        unset($stock);

        return $snapshot;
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
        if (!SupabaseClient::isEnabled()) {
            $filters = $storeId !== null ? ['store_id' => $storeId] : [];
            return array_sum(array_map(
                fn(array $p): float => (float)$p['current_stock'] * (float)$p['sale_price'],
                $this->getAll($filters)
            ));
        }

        $query = ['select' => 'fiyat,mevcut_miktar'];
        if ($storeId !== null) {
            $query['kirtasiye_id'] = 'eq.' . $storeId;
        }
        $total = 0.0;
        foreach (SupabaseClient::getInstance()->select('stok', $query) as $s) {
            $total += (float)($s['fiyat'] ?? 0) * (int)($s['mevcut_miktar'] ?? 0);
        }
        return $total;
    }

    public function getCriticalStockCount(?int $storeId = null): int
    {
        $filters = ['low_stock' => true];
        if ($storeId !== null) {
            $filters['store_id'] = $storeId;
        }
        return count($this->getAll($filters));
    }

    public function create(array $data): int
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);

            $catName = 'Genel Kırtasiye';
            if (!empty($data['category_id'])) {
                $cat = MockDataService::find('categories', (int)$data['category_id']);
                if ($cat) $catName = $cat['name'];
            }

            $stock = max(0, (int)round((float)($data['current_stock'] ?? $data['quantity'] ?? 0)));
            $newRow = [
                'id'              => $newId,
                'category_id'     => (int)($data['category_id'] ?? 1),
                'store_id'        => (int)($data['store_id'] ?? 1),
                'category_name'   => $catName,
                'name'            => trim($data['name'] ?? 'Yeni Kırtasiye Ürünü'),
                'description'     => $data['description'] ?? '',
                'sale_price'      => (float)($data['sale_price'] ?? $data['unit_price'] ?? 0),
                'current_stock'   => 0,
                'image_url'       => $data['image_url'] ?? '',
                'status'          => $data['status'] ?? 'active'
            ];

            $rows[] = $newRow;
            MockDataService::saveAll(self::TABLE, $rows);

            if ($stock > 0) {
                $this->adjustStock(
                    $newId,
                    $stock,
                    'purchase',
                    'manual',
                    null,
                    'Yeni ürün açılış stoğu',
                    null,
                    (int)$newRow['store_id']
                );
            }

            return $newId;
        }

        $sb = SupabaseClient::getInstance();
        $inserted = $sb->insert('urun', [
            'urun_adi'    => trim((string)($data['name'] ?? $data['urun_adi'] ?? 'Yeni Kırtasiye Ürünü')),
            'aciklama'    => (string)($data['description'] ?? $data['aciklama'] ?? ''),
            'gorsel_url'  => (string)($data['image_url'] ?? $data['gorsel_url'] ?? ''),
            'kategori_id' => !empty($data['category_id']) ? (int)$data['category_id'] : 1,
        ]);

        $row = $inserted[0] ?? $inserted;
        $newId = (int)($row['urun_id'] ?? 0);
        if ($newId <= 0) {
            throw new Exception('Supabase ürün oluşturulamadı.');
        }

        $storeId = $this->resolveDefaultStoreId($data['store_id'] ?? $data['kirtasiye_id'] ?? null);
        $stock = max(0, (int)round((float)($data['current_stock'] ?? $data['quantity'] ?? 0)));
        $price = (float)($data['sale_price'] ?? $data['unit_price'] ?? $data['fiyat'] ?? 0);

        if ($storeId > 0) {
            // Miktar gönderilmez: yeni satır veritabanında 0 ile başlar, miktar yalnızca stok_hareket ile gelir (011).
            $stockRow = $sb->upsert('stok', [
                'urun_id'       => $newId,
                'kirtasiye_id'  => $storeId,
                'fiyat'         => $price,
            ], 'urun_id,kirtasiye_id');
            if ($stockRow === []) {
                throw new Exception('Yeni ürün için şube stok kaydı oluşturulamadı.');
            }

            if ($stock > 0) {
                $this->adjustStock(
                    $newId,
                    $stock,
                    'purchase',
                    'manual',
                    null,
                    'Yeni ürün açılış stoğu',
                    null,
                    $storeId
                );
            }
        }

        return $newId;
    }

    public function update(int $id, array $data): bool
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            foreach ($rows as $index => $row) {
                if ((int)$row['id'] === $id) {
                    foreach (['category_id', 'name', 'description', 'sale_price', 'image_url', 'status'] as $f) {
                        if (array_key_exists($f, $data)) {
                            $rows[$index][$f] = $data[$f];
                        }
                    }
                    if (isset($data['category_id'])) {
                        $cat = MockDataService::find('categories', (int)$data['category_id']);
                        if ($cat) $rows[$index]['category_name'] = $cat['name'];
                    }
                    MockDataService::saveAll(self::TABLE, $rows);

                    if (array_key_exists('current_stock', $data) || array_key_exists('quantity', $data)) {
                        $currentStock = (float)($row['current_stock'] ?? 0);
                        $targetStock = max(0, (int)round((float)($data['current_stock'] ?? $data['quantity'])));
                        $delta = $targetStock - $currentStock;
                        if ($delta !== 0.0) {
                            $this->adjustStock(
                                $id,
                                $delta,
                                'adjustment',
                                'manual',
                                null,
                                'Stok sayımı düzeltmesi',
                                null,
                                (int)($row['store_id'] ?? 1)
                            );
                        }
                    }
                    return true;
                }
            }
            return false;
        }

        $sb = SupabaseClient::getInstance();
        $payload = [];
        if (isset($data['name']) || isset($data['urun_adi'])) {
            $payload['urun_adi'] = trim((string)($data['name'] ?? $data['urun_adi']));
        }
        if (array_key_exists('description', $data) || array_key_exists('aciklama', $data)) {
            $payload['aciklama'] = (string)($data['description'] ?? $data['aciklama']);
        }
        if (array_key_exists('image_url', $data) || array_key_exists('gorsel_url', $data)) {
            $payload['gorsel_url'] = (string)($data['image_url'] ?? $data['gorsel_url']);
        }
        if (isset($data['category_id']) || isset($data['kategori_id'])) {
            $payload['kategori_id'] = (int)($data['category_id'] ?? $data['kategori_id']);
        }

        // Stok ve fiyat ön kontrolü ürün alanları yazılmadan önce yapılır; hata olursa hiçbir şey yarım kalmaz.
        $hasStock = array_key_exists('current_stock', $data) || array_key_exists('quantity', $data);
        $hasPrice = array_key_exists('sale_price', $data) || array_key_exists('fiyat', $data);
        $storeId = 0;
        $stockFilters = [];
        $existingStock = null;
        if ($hasPrice || $hasStock) {
            $storeId = $this->resolveDefaultStoreId($data['store_id'] ?? $data['kirtasiye_id'] ?? null);
            if ($storeId <= 0) {
                throw new Exception('Ürün güncellemesi için geçerli bir kırtasiye şubesi bulunamadı.');
            }
            $stockFilters = [
                'urun_id'      => 'eq.' . $id,
                'kirtasiye_id' => 'eq.' . $storeId,
            ];
            $existingStock = $sb->findOne('stok', $stockFilters);
            // Stok satırı yoksa miktar hareketle eklenemez (011); satırı fiyat oluşturur.
            if ($hasStock && !$hasPrice && $existingStock === null) {
                throw new Exception('Bu ürünün seçili kırtasiyede stok kaydı yok; önce satış fiyatını girin.');
            }
        }

        if (!empty($payload)) {
            $sb->update('urun', ['urun_id' => 'eq.' . $id], $payload);
        }

        if ($hasPrice || $hasStock) {
            $currentStock = (int)($existingStock['mevcut_miktar'] ?? 0);

            if ($hasPrice) {
                $price = (float)($data['sale_price'] ?? $data['fiyat']);
                if ($existingStock !== null) {
                    $updated = $sb->update('stok', $stockFilters, ['fiyat' => $price], true);
                    if ($updated === []) {
                        throw new Exception('Ürün fiyatı güncellenemedi; lütfen tekrar deneyin.');
                    }
                } else {
                    // Miktar gönderilmez (011): çakışmada var olan stoğu sıfırlamaz, yeni satır 0 ile başlar.
                    $inserted = $sb->upsert('stok', [
                        'urun_id'       => $id,
                        'kirtasiye_id'  => $storeId,
                        'fiyat'         => $price,
                    ], 'urun_id,kirtasiye_id');
                    if ($inserted === []) {
                        throw new Exception('Ürün fiyatı kaydedilemedi.');
                    }
                }
            }

            if ($hasStock) {
                $targetStock = max(0, (int)round((float)($data['current_stock'] ?? $data['quantity'])));
                $delta = $targetStock - $currentStock;
                if ($delta !== 0) {
                    $this->adjustStock(
                        $id,
                        $delta,
                        'adjustment',
                        'manual',
                        null,
                        'Stok sayımı düzeltmesi',
                        null,
                        $storeId
                    );
                }
            }
        }

        return true;
    }

    public function delete(int $id, bool $softDelete = true): bool
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            if ($softDelete) {
                foreach ($rows as &$row) {
                    if ((int)$row['id'] === $id) {
                        $row['status'] = 'inactive';
                        MockDataService::saveAll(self::TABLE, $rows);
                        return true;
                    }
                }
                return false;
            }
            $rows = array_filter($rows, fn($r) => (int)$r['id'] !== $id);
            MockDataService::saveAll(self::TABLE, $rows);
            return true;
        }

        $sb = SupabaseClient::getInstance();
        $sb->delete('stok', ['urun_id' => 'eq.' . $id]);
        $sb->delete('urun', ['urun_id' => 'eq.' . $id]);
        return true;
    }

    public function adjustStock(int $productId, float $quantityChange, string $type, string $refType = 'manual', ?string $refId = null, ?string $notes = null, int|string|null $userId = null, ?int $storeId = null): bool
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            foreach ($rows as &$row) {
                if ((int)$row['id'] === $productId) {
                    $prev = (float)$row['current_stock'];
                    $next = $prev + $quantityChange;
                    if ($next < 0 && $type === 'sale') {
                        throw new Exception("Yetersiz stok! Mevcut: {$prev}, İstenen çıkış: " . abs($quantityChange));
                    }

                    (new StockMovement())->record([
                        'product_id'     => $productId,
                        'store_id'       => (int)($row['store_id'] ?? $storeId ?? 1),
                        'product_name'   => $row['name'],
                        'movement_type'  => $type,
                        'quantity'       => $quantityChange,
                        'prev_stock'     => $prev,
                        'next_stock'     => $row['current_stock'],
                        'reference_type' => $refType,
                        'reference_id'   => $refId,
                        'notes'          => $notes ?? ($quantityChange > 0 ? 'Stok girişi' : 'Stok çıkışı'),
                        'created_by'     => $userId
                    ]);
                    $row['current_stock'] = max(0, $next);
                    MockDataService::saveAll(self::TABLE, $rows);
                    return true;
                }
            }
            throw new Exception("Ürün bulunamadı (ID: {$productId})");
        }

        $resolvedStoreId = $this->resolveDefaultStoreId($storeId);
        if ($resolvedStoreId <= 0) {
            throw new Exception('Stok işlemi için geçerli bir kırtasiye şubesi bulunamadı.');
        }

        $movementId = (new StockMovement())->record([
            'product_id'    => $productId,
            'store_id'      => $resolvedStoreId,
            'movement_type' => $type,
            'quantity'      => (int)round($quantityChange),
            'reference_type'=> $refType,
            'reference_id'  => $refId,
            'user_id'       => is_string($userId) ? $userId : null,
            'notes'         => $notes ?? ($quantityChange >= 0 ? 'Stok girişi' : 'Stok çıkışı'),
        ]);
        if ($movementId <= 0) {
            throw new Exception('Stok hareketi kaydı kimliği alınamadı.');
        }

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

    public function count(array $filters = []): int
    {
        return count($this->getAll($filters));
    }

    private function resolveDefaultStoreId(mixed $storeId = null): int
    {
        if (!empty($storeId)) {
            return (int)$storeId;
        }
        if (!empty($_SESSION['user']['kirtasiye_id'])) {
            return (int)$_SESSION['user']['kirtasiye_id'];
        }
        $stores = SupabaseClient::getInstance()->select('kirtasiye', [
            'select' => 'kirtasiye_id',
            'order'  => 'kirtasiye_id.asc',
            'limit'  => 1,
        ]);
        return isset($stores[0]['kirtasiye_id']) ? (int)$stores[0]['kirtasiye_id'] : 0;
    }

    private function formatProduct(array $row): array
    {
        $stock = (float)($row['current_stock'] ?? 0);
        $min   = self::CRITICAL_STOCK_THRESHOLD;

        $row['current_stock']      = $stock;
        $row['quantity']           = $stock;
        $row['sale_price']         = (float)($row['sale_price'] ?? 0);
        $row['unit_price']         = $row['sale_price'];
        $row['image_path']         = $row['image_url'] ?? '';
        $row['stock_status_label'] = $stock <= 0 ? 'Tükendi' : ($stock <= $min ? 'Kritik' : 'Yeterli');
        $row['badge_class']        = $stock <= 0 ? 'bg-danger-subtle text-danger' : ($stock <= $min ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success');

        return $row;
    }
}

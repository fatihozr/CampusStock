<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;
use Exception;

/**
 * Ürün verisi Supabase'de: urun (ad, açıklama, görsel, kategori), kategori ve
 * stok (kırtasiye × ürün: fiyat, mevcut_miktar). Miktar yalnızca stok_hareket ile değişir (011).
 */
final class SupabaseProductRepository implements ProductRepository
{
    private const PRODUCT_CACHE_TTL = 60;
    private const CATEGORY_CACHE_TTL = 300;

    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function findAll(?int $storeId = null, ?int $categoryId = null, bool $lowestStockRow = false): array
    {
        $sb = $this->client();
        $productQuery = [
            'select' => 'urun_id,urun_adi,aciklama,gorsel_url,kategori_id',
            'order'  => 'urun_id.desc',
        ];
        if ($categoryId !== null) {
            $productQuery['kategori_id'] = 'eq.' . $categoryId;
        }

        // Tablolar sayfalı okunur; 1000 satır sınırında ürün veya stok satırı kaybolmaz.
        $products = $sb->selectAllPages('urun', $productQuery, self::PRODUCT_CACHE_TTL);
        $categories = $sb->selectAllPages(
            'kategori',
            ['select' => 'kategori_id,kategori_adi', 'order' => 'kategori_id.asc'],
            self::CATEGORY_CACHE_TTL
        );
        $stocks = $sb->selectAllPages('stok', $this->stockQuery('urun_id,kirtasiye_id,fiyat,mevcut_miktar', $storeId));

        $categoryNames = [];
        foreach ($categories as $category) {
            $categoryNames[(int)$category['kategori_id']] = trim((string)($category['kategori_adi'] ?? ''));
        }

        // Ürün bazlı stok ve fiyat özeti
        $stockByProduct = [];
        foreach ($stocks as $stock) {
            $productId = (int)$stock['urun_id'];
            if (!isset($stockByProduct[$productId])) {
                $stockByProduct[$productId] = [
                    'price'        => (float)($stock['fiyat'] ?? 0),
                    'quantity'     => 0,
                    'store_id'     => (int)($stock['kirtasiye_id'] ?? 0),
                    'lowest_qty'   => PHP_INT_MAX,
                    'lowest_price' => 0.0,
                    'lowest_store' => 0,
                ];
            }
            $quantity = (int)($stock['mevcut_miktar'] ?? 0);
            $stockByProduct[$productId]['quantity'] += $quantity;
            // Kritik stok kırtasiye × ürün bazındadır; en düşük stoklu şubenin satırı ayrıca tutulur.
            if ($quantity < $stockByProduct[$productId]['lowest_qty']) {
                $stockByProduct[$productId]['lowest_qty']   = $quantity;
                $stockByProduct[$productId]['lowest_price'] = (float)($stock['fiyat'] ?? 0);
                $stockByProduct[$productId]['lowest_store'] = (int)($stock['kirtasiye_id'] ?? 0);
            }
        }

        $rows = [];
        foreach ($products as $product) {
            $productId = (int)$product['urun_id'];
            if ($storeId !== null && !isset($stockByProduct[$productId])) {
                continue;
            }
            // Belirli bir şube istenmişse o şubenin fiyat ve stoğu gösterilir
            $shown = $stockByProduct[$productId] ?? ['price' => 0.0, 'quantity' => 0, 'store_id' => $storeId];
            if ($lowestStockRow && isset($stockByProduct[$productId])) {
                // Kritik listede, eşiğin altına düşen şubenin miktarı, fiyatı ve kimliği gösterilir;
                // böylece miktar, etiket ve filtre aynı stok satırına dayanır.
                $shown = [
                    'price'    => $stockByProduct[$productId]['lowest_price'],
                    'quantity' => $stockByProduct[$productId]['lowest_qty'],
                    'store_id' => $stockByProduct[$productId]['lowest_store'],
                ];
            }
            $categoryId = (int)($product['kategori_id'] ?? 0);

            $rows[] = [
                'id'            => $productId,
                'category_id'   => $categoryId,
                'category_name' => ($categoryNames[$categoryId] ?? '') !== '' ? $categoryNames[$categoryId] : null,
                'store_id'      => $shown['store_id'],
                'name'          => (string)($product['urun_adi'] ?? ''),
                'description'   => (string)($product['aciklama'] ?? ''),
                'sale_price'    => $shown['price'],
                'current_stock' => $shown['quantity'],
                'image_url'     => (string)($product['gorsel_url'] ?? ''),
            ];
        }

        return $rows;
    }

    public function stockSnapshot(int $storeId): array
    {
        $rows = $this->client()->selectAllPages('stok', $this->stockQuery('urun_id,mevcut_miktar', $storeId));

        $snapshot = [];
        foreach ($rows as $row) {
            $productId = (int)($row['urun_id'] ?? 0);
            if ($productId > 0) {
                $snapshot[$productId] = ($snapshot[$productId] ?? 0) + (int)($row['mevcut_miktar'] ?? 0);
            }
        }

        return array_map(fn (int $stock): int => max(0, $stock), $snapshot);
    }

    public function stockRows(array $storeIds): array
    {
        $storeIds = array_values(array_unique(array_filter(array_map('intval', $storeIds), fn (int $id): bool => $id > 0)));
        if ($storeIds === []) {
            return [];
        }

        // selectIn kimlikleri URL sınırını aşmayacak parçalara böler ve her parçayı sayfalayarak okur;
        // parçalar ayrı sıralandığı için sonuç yeniden ürün ve kırtasiyeye göre sıralanır.
        $rows = array_map(fn (array $row): array => [
            'product_id' => (int)$row['urun_id'],
            'store_id'   => (int)$row['kirtasiye_id'],
            'price'      => (float)$row['fiyat'],
            'quantity'   => max(0, (int)$row['mevcut_miktar']),
        ], $this->client()->selectIn('stok', 'urun_id,kirtasiye_id,fiyat,mevcut_miktar', 'kirtasiye_id', $storeIds, 'urun_id.asc,kirtasiye_id.asc'));
        usort($rows, static fn (array $a, array $b): int => [$a['product_id'], $a['store_id']] <=> [$b['product_id'], $b['store_id']]);

        return $rows;
    }

    public function inventoryValue(?int $storeId = null): float
    {
        $total = 0.0;
        foreach ($this->client()->selectAllPages('stok', $this->stockQuery('fiyat,mevcut_miktar', $storeId)) as $stock) {
            $total += (float)($stock['fiyat'] ?? 0) * (int)($stock['mevcut_miktar'] ?? 0);
        }
        return $total;
    }

    /**
     * Sayfalı okuma için kararlı sıralı stok sorgusu (stok'un anahtarı urun_id × kirtasiye_id).
     *
     * @return array<string, string>
     */
    private function stockQuery(string $columns, ?int $storeId): array
    {
        $query = ['select' => $columns, 'order' => 'urun_id.asc,kirtasiye_id.asc'];
        if ($storeId !== null) {
            $query['kirtasiye_id'] = 'eq.' . $storeId;
        }
        return $query;
    }

    public function create(array $product, ?array $listing = null): int
    {
        $sb = $this->client();
        $newId = (int)$sb->rpc('campusstock_create_product', [
            'p_ad'          => $product['name'],
            'p_aciklama'    => $product['description'],
            'p_gorsel_url'  => $product['image_url'],
            'p_kategori_id' => $product['category_id'],
            'p_kirtasiye_id' => $listing['store_id'] ?? null,
            'p_fiyat'       => $listing['price'] ?? null,
            'p_miktar'      => $listing['quantity'] ?? null,
            'p_yonetici_id' => $listing['manager_id'] ?? null,
        ]);
        $this->clearProductCaches();
        if ($newId <= 0) {
            throw new Exception('Supabase ürün oluşturulamadı.');
        }
        return $newId;
    }

    public function update(int $id, array $fields): bool
    {
        $columns = [
            'name'        => 'urun_adi',
            'description' => 'aciklama',
            'image_url'   => 'gorsel_url',
            'category_id' => 'kategori_id',
        ];
        $payload = [];
        foreach ($columns as $key => $column) {
            if (array_key_exists($key, $fields)) {
                $payload[$column] = $fields[$key];
            }
        }
        if ($payload === []) {
            return $this->client()->findOne('urun', ['urun_id' => 'eq.' . $id], 'urun_id') !== null;
        }
        return $this->client()->update('urun', ['urun_id' => 'eq.' . $id], $payload, true) !== [];
    }

    public function addToStore(int $productId, int $storeId, float $price, int $quantity, string $managerId): void
    {
        $this->client()->rpc('campusstock_add_product_to_store', [
            'p_urun_id'      => $productId,
            'p_kirtasiye_id' => $storeId,
            'p_fiyat'        => $price,
            'p_miktar'       => $quantity,
            'p_yonetici_id'  => $managerId,
        ]);
        $this->clearProductCaches();
    }

    public function updatePrice(int $productId, int $storeId, float $price): bool
    {
        $updated = $this->client()->update('stok', [
            'urun_id'      => 'eq.' . $productId,
            'kirtasiye_id' => 'eq.' . $storeId,
        ], ['fiyat' => $price], true);
        return $updated !== [];
    }

    public function sellerStoreIds(int $productId): array
    {
        $rows = $this->client()->selectAllPages('stok', [
            'select'  => 'kirtasiye_id',
            'urun_id' => 'eq.' . $productId,
            'order'   => 'kirtasiye_id.asc',
        ]);
        return array_map(fn (array $row): int => (int)$row['kirtasiye_id'], $rows);
    }

    public function delete(int $id): bool
    {
        try {
            $this->client()->rpc('campusstock_delete_product', ['p_urun_id' => $id]);
        } catch (Exception $e) {
            if (str_contains($e->getMessage(), 'urun_kullanimda')) {
                throw new RecordInUse('Ürünün stok hareketi, sipariş veya sepet kaydı var.', 409, $e);
            }
            if (str_contains($e->getMessage(), 'urun_bulunamadi')) {
                return false;
            }
            throw $e;
        } finally {
            $this->clearProductCaches();
        }
        return true;
    }

    /** RPC'ler tablo önbelleğini kendiliğinden temizlemez; liste bir sonraki istekte güncel okunur. */
    private function clearProductCaches(): void
    {
        $this->client()->clearCache('urun');
        $this->client()->clearCache('stok');
    }

    public function firstStoreId(): int
    {
        $stores = $this->client()->select('kirtasiye', [
            'select' => 'kirtasiye_id',
            'order'  => 'kirtasiye_id.asc',
            'limit'  => 1,
        ]);
        return isset($stores[0]['kirtasiye_id']) ? (int)$stores[0]['kirtasiye_id'] : 0;
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\StockMovement;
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
        $query = [
            'select' => 'urun_id,urun_adi,aciklama,gorsel_url,kategori_id',
            'order'  => 'urun_id.desc',
        ];
        if ($categoryId !== null) {
            $query['kategori_id'] = 'eq.' . $categoryId;
        }

        $urunler = $sb->select('urun', $query, true, self::PRODUCT_CACHE_TTL);
        $kategoriler = $sb->select(
            'kategori',
            ['select' => 'kategori_id,kategori_adi'],
            true,
            self::CATEGORY_CACHE_TTL
        );
        $stokQuery = ['select' => 'urun_id,kirtasiye_id,fiyat,mevcut_miktar'];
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

        $rows = [];
        foreach ($urunler as $u) {
            $uid = (int)$u['urun_id'];
            if ($storeId !== null && !isset($stokMap[$uid])) {
                continue;
            }
            // Belirli bir şube istenmişse o şubenin fiyat ve stoğu gösterilir
            $stokInfo = $stokMap[$uid] ?? ['fiyat' => 0.0, 'mevcut_miktar' => 0, 'kirtasiye_id' => $storeId ?? 1];
            if ($lowestStockRow && isset($stokMap[$uid])) {
                // Kritik listede, eşiğin altına düşen şubenin miktarı, fiyatı ve kimliği gösterilir;
                // böylece miktar, etiket ve filtre aynı stok satırına dayanır.
                $stokInfo = [
                    'fiyat'         => $stokMap[$uid]['min_fiyat'],
                    'mevcut_miktar' => $stokMap[$uid]['min_miktar'],
                    'kirtasiye_id'  => $stokMap[$uid]['min_kirtasiye'],
                ];
            }
            $catId = (int)($u['kategori_id'] ?? 0);

            $rows[] = [
                'id'            => $uid,
                'category_id'   => $catId,
                'category_name' => $catMap[$catId] ?? 'Genel Kırtasiye',
                'store_id'      => $stokInfo['kirtasiye_id'],
                'name'          => (string)($u['urun_adi'] ?? ''),
                'description'   => (string)($u['aciklama'] ?? ''),
                'sale_price'    => $stokInfo['fiyat'],
                'current_stock' => $stokInfo['mevcut_miktar'],
                'image_url'     => (string)($u['gorsel_url'] ?? ''),
                'status'        => 'active',
            ];
        }

        return $rows;
    }

    public function stockSnapshot(int $storeId): array
    {
        $rows = $this->client()->select('stok', [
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

        return array_map(fn(int $stock): int => max(0, $stock), $snapshot);
    }

    public function inventoryValue(?int $storeId = null): float
    {
        $query = ['select' => 'fiyat,mevcut_miktar'];
        if ($storeId !== null) {
            $query['kirtasiye_id'] = 'eq.' . $storeId;
        }
        $total = 0.0;
        foreach ($this->client()->select('stok', $query) as $s) {
            $total += (float)($s['fiyat'] ?? 0) * (int)($s['mevcut_miktar'] ?? 0);
        }
        return $total;
    }

    public function create(array $product): int
    {
        $inserted = $this->client()->insert('urun', [
            'urun_adi'    => $product['name'],
            'aciklama'    => $product['description'],
            'gorsel_url'  => $product['image_url'],
            'kategori_id' => $product['category_id'],
        ]);

        $row = $inserted[0] ?? $inserted;
        $newId = (int)($row['urun_id'] ?? 0);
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
        if ($payload !== []) {
            $this->client()->update('urun', ['urun_id' => 'eq.' . $id], $payload);
        }
        return true;
    }

    public function setPrice(int $productId, int $storeId, float $price): void
    {
        $sb = $this->client();
        $filters = [
            'urun_id'      => 'eq.' . $productId,
            'kirtasiye_id' => 'eq.' . $storeId,
        ];

        if ($sb->findOne('stok', $filters) !== null) {
            if ($sb->update('stok', $filters, ['fiyat' => $price], true) === []) {
                throw new Exception('Ürün fiyatı güncellenemedi; lütfen tekrar deneyin.');
            }
            return;
        }

        // Miktar gönderilmez (011): çakışmada var olan stoğu sıfırlamaz, yeni satır 0 ile başlar.
        $inserted = $sb->upsert('stok', [
            'urun_id'      => $productId,
            'kirtasiye_id' => $storeId,
            'fiyat'        => $price,
        ], 'urun_id,kirtasiye_id');
        if ($inserted === []) {
            throw new Exception('Ürün fiyatı kaydedilemedi.');
        }
    }

    public function delete(int $id): bool
    {
        $sb = $this->client();
        $sb->delete('stok', ['urun_id' => 'eq.' . $id]);
        $sb->delete('urun', ['urun_id' => 'eq.' . $id]);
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
        // Hareket, stok miktarını veritabanında aynı işlemde değiştirir (campusstock_record_*_stock_movement).
        $movementId = (new StockMovement())->record([
            'product_id'     => $productId,
            'store_id'       => $storeId,
            'movement_type'  => $type,
            'quantity'       => $quantity,
            'reference_type' => $referenceType,
            'reference_id'   => $referenceId,
            'user_id'        => $userId,
            'notes'          => $notes,
        ]);
        if ($movementId <= 0) {
            throw new Exception('Stok hareketi kaydı kimliği alınamadı.');
        }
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

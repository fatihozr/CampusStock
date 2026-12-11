<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Ürün (urun) ve kırtasiye × ürün stok satırlarına (stok) veri erişimi.
 *
 * Dönen satırların anahtarları İngilizcedir; Türkçe tablo/kolon adlarıyla eşleme
 * uygulamanın içinde (ör. SupabaseProductRepository) yapılır. Süzme (arama, kritik eşik,
 * sayfalama) ve görünüm alanları Product modelindedir.
 *
 * Ürün satırı: id, category_id, category_name, store_id, name, description,
 * sale_price, current_stock, image_url, status.
 */
interface ProductRepository
{
    /**
     * Ürünler, id'ye göre azalan sırada.
     *
     * $storeId verilirse yalnızca o kırtasiyede stok satırı olan ürünler, o satırın fiyatı ve
     * miktarıyla döner. Verilmezse miktar tüm kırtasiyelerin toplamıdır; $lowestStockRow true
     * ise en düşük stoklu kırtasiyenin fiyatı, miktarı ve kimliği döner (kritik stok listesi).
     *
     * @return list<array<string, mixed>>
     */
    public function findAll(?int $storeId = null, ?int $categoryId = null, bool $lowestStockRow = false): array;

    /**
     * Kırtasiyedeki ürünlerin mevcut miktarı.
     *
     * @return array<int, int> ürün kimliği => miktar (en az 0)
     */
    public function stockSnapshot(int $storeId): array;

    /** Her stok satırı kendi fiyatıyla çarpılıp toplanır. */
    public function inventoryValue(?int $storeId = null): float;

    /**
     * Yalnızca ürünü (ad, açıklama, görsel, kategori) oluşturur; stok satırını setPrice açar.
     *
     * @param array{name: string, description: string, image_url: string, category_id: int} $product
     */
    public function create(array $product): int;

    /**
     * Verilen ürün alanlarını günceller.
     *
     * @param array{name?: string, description?: string, image_url?: string, category_id?: int} $fields
     * @return bool ürün bulunamadıysa false
     */
    public function update(int $id, array $fields): bool;

    /**
     * Kırtasiyedeki satış fiyatını yazar. Stok satırı yoksa miktarı 0 olan yeni satır açar;
     * miktar burada hiçbir zaman yazılmaz (yalnızca stok hareketiyle değişir).
     */
    public function setPrice(int $productId, int $storeId, float $price): void;

    public function delete(int $id): bool;

    /**
     * Stok hareketi kaydeder; miktar yalnızca bu yolla değişir. Stok satırı olmayan üründe
     * veya miktar sıfırın altına düşecekse hata verir.
     */
    public function recordStockMovement(
        int $productId,
        int $storeId,
        int $quantity,
        string $type,
        string $referenceType,
        ?string $referenceId,
        string $notes,
        ?string $userId
    ): void;

    /** Kırtasiye belirtilmediğinde kullanılan ilk kırtasiye; yoksa 0. */
    public function firstStoreId(): int;
}

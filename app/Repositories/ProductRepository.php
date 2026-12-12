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
 * sale_price, current_stock, image_url. Stok satırı olmayan üründe store_id, kategorisi bulunamayan
 * üründe category_name null döner.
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

    /**
     * Verilen kırtasiyelerin stok satırları (stoğu 0 olanlar dahil), ürün ve kırtasiye kimliğine göre artan.
     * Mağazadaki en düşük fiyat ve satıcı listesi bu satırlardan hesaplanır.
     *
     * @param list<int> $storeIds boşsa boş liste döner
     * @return list<array{product_id: int, store_id: int, price: float, quantity: int}>
     */
    public function stockRows(array $storeIds): array;

    /** Her stok satırı kendi fiyatıyla çarpılıp toplanır. */
    public function inventoryValue(?int $storeId = null): float;

    /**
     * Ürünü oluşturur. $listing verilirse aynı işlemde ürün o kırtasiyede fiyatıyla satışa açılır ve
     * açılış stoğu (quantity > 0) "Giriş" hareketiyle yazılır (Supabase: campusstock_create_product).
     *
     * @param array{name: string, description: string, image_url: string, category_id: int} $product
     * @param array{store_id: int, price: float, quantity: int, manager_id: string}|null $listing
     */
    public function create(array $product, ?array $listing = null): int;

    /**
     * Verilen ürün alanlarını günceller.
     *
     * @param array{name?: string, description?: string, image_url?: string, category_id?: int} $fields
     * @return bool ürün bulunamadıysa false
     */
    public function update(int $id, array $fields): bool;

    /**
     * Katalogdaki ürünü kırtasiyede satışa açar: stok satırı fiyatla ve 0 miktarla açılır, açılış
     * stoğu varsa "Giriş" hareketi yazılır. Hepsi tek işlemdir (campusstock_add_product_to_store).
     */
    public function addToStore(int $productId, int $storeId, float $price, int $quantity, string $managerId): void;

    /**
     * Kırtasiyedeki satış fiyatını değiştirir; miktara dokunmaz.
     *
     * @return bool ürün bu kırtasiyede satılmıyorsa false
     */
    public function updatePrice(int $productId, int $storeId, float $price): bool;

    /**
     * Ürünü satan (stok satırı olan) kırtasiyeler.
     *
     * @return list<int>
     */
    public function sellerStoreIds(int $productId): array;

    /**
     * Ürünü ve stok satırlarını siler (campusstock_delete_product).
     *
     * @throws RecordInUse stok hareketi, sipariş kalemi veya sepet satırı varsa
     * @return bool ürün bulunamadıysa false
     */
    public function delete(int $id): bool;

    /** Kırtasiye belirtilmediğinde kullanılan ilk kırtasiye; yoksa 0. */
    public function firstStoreId(): int;
}

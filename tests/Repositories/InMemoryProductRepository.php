<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Models\StockMovement;
use App\Repositories\ProductRepository;
use Closure;
use Exception;

/**
 * Testler için bellek içi ürün verisi. Supabase şeması gibi ürün ve kırtasiye × ürün stok
 * satırlarını ayrı tutar; miktar yalnızca recordStockMovement ile değişir ve sıfırın altına inmez.
 */
final class InMemoryProductRepository implements ProductRepository
{
    /** @var array<int, array{name: string, description: string, image_url: string, category_id: int}> */
    private array $products = [];

    /** @var array<string, array{product_id: int, store_id: int, price: float, quantity: int}> "ürün:kırtasiye" => satır */
    private array $stocks = [];

    /**
     * @param Closure(): array<int, string>|null $categoryNames kategori kimliği => ad
     */
    public function __construct(private ?Closure $categoryNames = null)
    {
        $this->reset();
    }

    /** Tohum veriye döner: 1 numaralı kırtasiyede 10 ürün. */
    public function reset(): void
    {
        $this->products = [];
        $this->stocks = [];
        foreach (self::seed() as [$id, $categoryId, $name, $description, $price, $quantity]) {
            $this->products[$id] = [
                'name'        => $name,
                'description' => $description,
                'image_url'   => '',
                'category_id' => $categoryId,
            ];
            $this->stocks[$id . ':1'] = ['product_id' => $id, 'store_id' => 1, 'price' => $price, 'quantity' => $quantity];
        }
    }

    public function findAll(?int $storeId = null, ?int $categoryId = null, bool $lowestStockRow = false): array
    {
        $categoryNames = $this->categoryNames !== null ? ($this->categoryNames)() : [];

        $rows = [];
        foreach ($this->products as $id => $product) {
            if ($categoryId !== null && $product['category_id'] !== $categoryId) {
                continue;
            }

            $stockRows = array_values(array_filter(
                $this->stocks,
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
                'category_name' => $categoryNames[$product['category_id']] ?? 'Genel Kırtasiye',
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
        foreach ($this->stocks as $s) {
            if ($s['store_id'] === $storeId) {
                $snapshot[$s['product_id']] = max(0, $s['quantity']);
            }
        }
        return $snapshot;
    }

    public function inventoryValue(?int $storeId = null): float
    {
        $total = 0.0;
        foreach ($this->stocks as $s) {
            if ($storeId === null || $s['store_id'] === $storeId) {
                $total += $s['price'] * $s['quantity'];
            }
        }
        return $total;
    }

    public function create(array $product): int
    {
        $id = $this->products === [] ? 1 : max(array_keys($this->products)) + 1;
        $this->products[$id] = [
            'name'        => $product['name'],
            'description' => $product['description'],
            'image_url'   => $product['image_url'],
            'category_id' => $product['category_id'],
        ];
        return $id;
    }

    public function update(int $id, array $fields): bool
    {
        if (!isset($this->products[$id])) {
            return false;
        }
        foreach (['name', 'description', 'image_url', 'category_id'] as $key) {
            if (array_key_exists($key, $fields)) {
                $this->products[$id][$key] = $fields[$key];
            }
        }
        return true;
    }

    public function setPrice(int $productId, int $storeId, float $price): void
    {
        if (!isset($this->products[$productId])) {
            throw new Exception("Ürün bulunamadı (ID: {$productId})");
        }
        $key = $productId . ':' . $storeId;
        if (isset($this->stocks[$key])) {
            $this->stocks[$key]['price'] = $price;
            return;
        }
        $this->stocks[$key] = ['product_id' => $productId, 'store_id' => $storeId, 'price' => $price, 'quantity' => 0];
    }

    public function delete(int $id): bool
    {
        unset($this->products[$id]);
        $this->stocks = array_filter($this->stocks, fn(array $s): bool => $s['product_id'] !== $id);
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
        if (!isset($this->stocks[$key])) {
            throw new Exception("Ürünün bu kırtasiyede stok kaydı yok (ID: {$productId})");
        }

        $prev = $this->stocks[$key]['quantity'];
        $next = $prev + $quantity;
        if ($next < 0) {
            throw new Exception("Yetersiz stok! Mevcut: {$prev}, İstenen çıkış: " . abs($quantity));
        }

        (new StockMovement())->record([
            'product_id'     => $productId,
            'store_id'       => $storeId,
            'product_name'   => $this->products[$productId]['name'] ?? '',
            'movement_type'  => $type,
            'quantity'       => $quantity,
            'prev_stock'     => $prev,
            'next_stock'     => $next,
            'reference_type' => $referenceType,
            'reference_id'   => $referenceId,
            'notes'          => $notes,
            'created_by'     => $userId,
        ]);
        $this->stocks[$key]['quantity'] = $next;
    }

    public function firstStoreId(): int
    {
        $storeIds = array_column($this->stocks, 'store_id');
        return $storeIds === [] ? 1 : min($storeIds);
    }

    /** @return list<array{int, int, string, string, float, int}> id, kategori, ad, açıklama, fiyat, miktar */
    private static function seed(): array
    {
        return [
            [1, 1, 'Faber-Castell Grip 2011 0.7mm Versatil Kalem - Gece Mavisi', 'Ergonomik üçgen gövde, kaymaz grip noktaları ve gizlenebilir uç.', 185.00, 45],
            [2, 1, 'Rotring Tikky 0.7mm Mekanik Kurşun Kalem - Siyah', 'Teknik çizim ve günlük notlar için hassas pirinç mekanizma.', 160.00, 6],
            [3, 2, 'Gıpta A4 120 Yaprak PP Kapak Spiralli Kareli Defter', '80 gr 1. hamur kağıt, dayanıklı polipropilen kapak.', 115.00, 84],
            [4, 2, 'Mopak A4 80gr Fotokopi Kağıdı (500 Yaprak)', 'Lazer ve mürekkep püskürtmeli yazıcılar için yüksek beyazlık.', 175.00, 120],
            [5, 1, 'Stabilo Boss Original Pastel 6\'lı Fosforlu Kalem Seti', 'Kurumaya karşı 4 saat kapaksız koruma teknolojisi.', 270.00, 4],
            [6, 1, 'Bic Cristal Medium 1.0mm Tükenmez Kalem - Mavi', '2 km yazım uzunluğu, şeffaf altıgen gövde.', 22.50, 230],
            [7, 3, 'Faber-Castell 24\'lü Tam Boy Metal Kutu Kuru Boya', 'SV yapıştırma sistemi ile kırılmaya dirençli uç.', 345.00, 18],
            [8, 4, 'Leitz 1010 Geniş Plastik Klasör A4 - Lacivert', '180 derece açılabilen patentli mekanizma, 600 sayfa kapasite.', 145.00, 32],
            [9, 5, 'Casio FX-82MS 240 Fonksiyonlu Bilimsel Hesap Makinesi', 'Mühendislik sınavları onaylı 2 satır LCD ekranlı bilimsel hesap makinesi.', 750.00, 3],
            [10, 5, 'Faber-Castell Dust-Free Sınav Silgisi (Beyaz)', 'İz bırakmayan, PVC içermeyen tozsuz silgi.', 28.00, 140],
        ];
    }
}

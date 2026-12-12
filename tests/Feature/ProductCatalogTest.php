<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\University;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;
use Throwable;

/** Tohum veri: ürünler (okuma, ekleme, güncelleme, silme), yetersiz stok, kategoriler, üniversite ve kırtasiyeler. */
final class ProductCatalogTest extends TestCase
{
    private function createTestProduct(Product $productModel): int
    {
        return (int)$productModel->create(['name' => 'Test Kalem', 'category_id' => 1, 'sale_price' => 50, 'current_stock' => 10, 'store_id' => 1]);
    }

    #[TestDox('Kırtasiye Ürün Listesi')]
    public function testSeedProductList(): void
    {
        $allProds = (new Product())->getAll();
        $this->assertTrue(count($allProds) === 10, 'Toplam: ' . count($allProds));
    }

    #[TestDox("Ürün Stok Kapsamı Mağaza ID'sine Göre Filtrelenir")]
    public function testProductsAreScopedByStore(): void
    {
        $productModel = new Product();
        $this->assertTrue(
            count($productModel->getAll(['store_id' => 1])) === 10 &&
            count($productModel->getAll(['store_id' => 2])) === 0 &&
            $productModel->find(1, 2) === null
        );
    }

    #[TestDox('Stok anlık görüntüsü mağaza bazında ayrılır')]
    public function testStockSnapshotIsPerStore(): void
    {
        $productModel = new Product();
        $this->assertTrue(
            count($productModel->getStoreStockSnapshot(1)) === 10 &&
            $productModel->getStoreStockSnapshot(2) === []
        );
    }

    #[TestDox('Yeni ürünün açılış stoğu giriş hareketiyle kaydedilir')]
    public function testOpeningStockIsRecordedAsMovement(): void
    {
        $productModel = new Product();
        $newProdId = $this->createTestProduct($productModel);
        $newProductMovements = (new StockMovement())->getAll(['product_id' => $newProdId, 'store_id' => 1]);
        $this->assertTrue(
            (float)$productModel->find($newProdId, 1)['current_stock'] === 10.0 &&
            (float)($newProductMovements[0]['quantity'] ?? 0) === 10.0 &&
            ($newProductMovements[0]['movement_type'] ?? '') === 'Giriş' &&
            (new StockMovement())->getAll(['product_id' => $newProdId, 'store_id' => 2]) === []
        );
    }

    // Stok sayımı kapsam dışı: güncelleme miktarı değiştirmez, hareket yazmaz
    #[TestDox('Ürün güncellemesi ad ve fiyatı yazar, gelen miktarı yok sayar ve stok hareketi yazmaz')]
    public function testUpdateIgnoresQuantity(): void
    {
        $productModel = new Product();
        $newProdId = $this->createTestProduct($productModel);
        $updated = $productModel->update($newProdId, ['name' => 'Test Kalem 2', 'sale_price' => 60, 'current_stock' => 14, 'store_id' => 1]);
        $foundNew = $productModel->find($newProdId, 1);
        $this->assertTrue(
            $updated && $foundNew['name'] === 'Test Kalem 2' && (float)$foundNew['sale_price'] === 60.0 &&
            (float)$foundNew['current_stock'] === 10.0 &&
            count((new StockMovement())->getAll(['product_id' => $newProdId, 'store_id' => 1])) === 1 &&
            $productModel->update(999999, ['name' => 'Yok']) === false
        );
    }

    #[TestDox('Ürün CRUD (Silme)')]
    public function testDeleteProduct(): void
    {
        $productModel = new Product();
        $newProdId = $this->createTestProduct($productModel);
        $productModel->delete($newProdId);
        $this->assertTrue($productModel->find($newProdId) === null);
    }

    #[TestDox('Yetersiz Stok Hata Yönetimi')]
    public function testInsufficientStockIsRejected(): void
    {
        $insufficientCaught = false;
        try {
            (new Product())->adjustStock(1, -9999, 'sale');
        } catch (Throwable $e) {
            $insufficientCaught = str_contains($e->getMessage(), 'Yetersiz stok');
        }
        $this->assertTrue($insufficientCaught);
    }

    #[TestDox('Kırtasiye Kategorileri')]
    public function testSeedCategories(): void
    {
        $cats = (new Category())->getAll();
        $this->assertTrue(count($cats) === 5, 'Toplam: ' . count($cats));
    }

    #[TestDox('Üniversite & Kırtasiye Şubeleri')]
    public function testSeedUniversitiesAndStores(): void
    {
        $univs = (new University())->getAll();
        $stores = (new Store())->getAll();
        $this->assertTrue(count($univs) === 3 && count($stores) === 3, count($univs) . ' Üniversite / ' . count($stores) . ' Şube');
    }
}

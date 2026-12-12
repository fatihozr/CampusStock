<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\CustomerApiController;
use App\Controllers\CustomerController;
use App\Helpers\Validator;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\University;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Alan dışı kavramlar: üründe sahte alan, uydurma değer ve müşteri cari hesabı yok;
 * kritik stok, envanter değeri ve üye listesi gerçek veriden hesaplanır.
 */
final class DomainScopeTest extends TestCase
{
    /** @return list<int> tohum verideki kritik stoklu ürünler */
    private function expectedCriticalIds(): array
    {
        $expected = [];
        foreach ((new Product())->getAll() as $p) {
            if ((float)$p['current_stock'] <= Product::CRITICAL_STOCK_THRESHOLD) {
                $expected[] = (int)$p['id'];
            }
        }
        sort($expected);
        return $expected;
    }

    #[TestDox('Ürün çıktısında uydurma alanlar yok (barkod, alış/toptan fiyat, KDV, raf, birim, kod, min stok)')]
    public function testProductHasNoFakeFields(): void
    {
        $fakeProductKeys = ['code', 'barcode', 'unit', 'purchase_price', 'wholesale_price', 'tax_rate', 'min_stock', 'shelf_location'];
        $products = (new Product())->getAll();
        $leakedProductKeys = [];
        foreach ($products as $p) {
            $leakedProductKeys = array_merge($leakedProductKeys, array_intersect($fakeProductKeys, array_keys($p)));
        }
        $this->assertTrue($products !== [] && $leakedProductKeys === [], implode(', ', array_unique($leakedProductKeys)));
    }

    #[TestDox("Ürün sayısı sayfalamadan bağımsız (API'deki total sayfa boyutu değil, toplamdır)")]
    public function testProductCountIgnoresPaging(): void
    {
        $products = (new Product())->getAll();
        $this->assertTrue(
            (new Product())->count(['limit' => 2, 'offset' => 4]) === count($products) &&
            count((new Product())->getAll(['limit' => 2, 'offset' => 4])) === 2
        );
    }

    // Üründe uydurma değer yok: stok satırı yoksa kırtasiye, kategori bulunamazsa kategori adı null.
    #[TestDox("Ürün satırında uydurma değer yok (status, store_id 1, 'Genel Kırtasiye')")]
    public function testProductHasNoFabricatedValues(): void
    {
        $this->data->products[500] = ['id' => 500, 'name' => 'Stoksuz Ürün', 'description' => '', 'image_url' => '', 'category_id' => 999];
        $orphanProduct = (new Product())->find(500);
        $this->assertTrue(
            $orphanProduct !== null && !array_key_exists('status', $orphanProduct) &&
            $orphanProduct['store_id'] === null && $orphanProduct['category_name'] === null &&
            !array_key_exists('status', (new Product())->find(1) ?? ['status' => 1])
        );
    }

    // Kırtasiye ve üniversitede uydurma değer yok: bilinmeyen alan null döner.
    #[TestDox('Kırtasiye ve üniversitede uydurma alan yok (is_active, code, varsayılan saat); bilinmeyen alan null')]
    public function testStoreAndUniversityHaveNoFabricatedValues(): void
    {
        $bareStore = (new Store())->create(['university_id' => 1, 'name' => 'Saatsiz Şube']);
        $bareUniversity = (new University())->create(['name' => 'Adressiz Üniversite', 'city' => 'Sivas']);
        $this->assertTrue(
            !array_key_exists('is_active', $bareStore) && $bareStore['opens_at'] === null && $bareStore['closes_at'] === null &&
            $bareStore['address'] === null && $bareStore['phone'] === null && $bareStore['tax_number'] === null &&
            array_keys((new University())->find((int)$bareUniversity['id']) ?? []) === ['id', 'name', 'city', 'address', 'phone'] &&
            $bareUniversity['address'] === null && $bareUniversity['phone'] === null &&
            (new Store())->find(1)['opens_at'] !== null
        );
    }

    // Kategori yalnızca veritabanındaki alanları taşır; panel kartları uyarısız çizilir.
    #[TestDox('Kategori çıktısında uydurma alan yok (description, code, renk, simge); panel kartları uyarısız çizilir')]
    public function testCategoryRowsAndCardsAreClean(): void
    {
        $categoryRows = (new Category())->getAll();
        [, $categoryViewWarnings] = self::renderPanelView('category/index', ['categories' => $categoryRows]);
        $this->assertTrue(
            $categoryRows !== [] && array_keys($categoryRows[0]) === ['id', 'name', 'slug', 'product_count'] &&
            $categoryViewWarnings === [],
            implode(' | ', $categoryViewWarnings)
        );
    }

    // Aynı veri iki anahtarla gelmez: miktar current_stock, fiyat sale_price, görsel image_url.
    #[TestDox('Ürün çıktısında tekrar anahtar yok (quantity, unit_price, image_path)')]
    public function testProductHasNoAliasKeys(): void
    {
        $products = (new Product())->getAll();
        $leakedAliasKeys = array_intersect(['quantity', 'unit_price', 'image_path'], array_keys($products[0] ?? []));
        $this->assertTrue(
            $leakedAliasKeys === [] && array_key_exists('current_stock', $products[0]) &&
            array_key_exists('sale_price', $products[0]) && array_key_exists('image_url', $products[0]),
            implode(', ', $leakedAliasKeys)
        );
    }

    #[TestDox('Kritik stok filtresi tek sabit eşiği kullanır')]
    public function testCriticalStockUsesSingleThreshold(): void
    {
        $expectedCriticalIds = $this->expectedCriticalIds();
        $criticalIds = array_map(fn (array $p): int => (int)$p['id'], (new Product())->getCriticalStock(50));
        sort($criticalIds);
        $this->assertTrue(
            $expectedCriticalIds !== [] && $criticalIds === $expectedCriticalIds &&
            (new Product())->getCriticalStockCount() === count($expectedCriticalIds)
        );
    }

    // Dashboard kritik stok sayısı listedeki 10 satırlık sınırla kesilmemeli
    #[TestDox('Kritik stok sayısı listenin 10 satırlık sınırından bağımsız hesaplanır')]
    public function testCriticalStockCountIsNotLimited(): void
    {
        $expectedCriticalIds = $this->expectedCriticalIds();
        $criticalModel = new Product();
        for ($i = 0; $i < 12; $i++) {
            (new \App\Services\ProductCatalogService())->createProduct(
                new \App\Helpers\Actor('2', 'kadmin', [1]),
                1,
                ['name' => 'Kritik Test ' . $i, 'category_id' => '1', 'price' => '5', 'quantity' => '0']
            );
        }
        $allCriticalCount = $criticalModel->getCriticalStockCount();
        $this->assertTrue(
            count($criticalModel->getCriticalStock(10)) === 10 && $allCriticalCount > 10 &&
            $allCriticalCount === count($expectedCriticalIds) + 12,
            "Sayı: {$allCriticalCount}"
        );
    }

    #[TestDox('Envanter değeri her stok satırının kendi fiyatıyla hesaplanır')]
    public function testInventoryValueUsesEachStockPrice(): void
    {
        $inventoryProducts = (new Product())->getAll();
        $expectedInventoryValue = array_sum(array_map(fn (array $p): float => (float)$p['current_stock'] * (float)$p['sale_price'], $inventoryProducts));
        $this->assertTrue(
            abs((new Product())->getInventoryValue() - $expectedInventoryValue) < 0.001 &&
            (new Product())->getInventoryValue(2) === 0.0
        );
    }

    #[TestDox('Validator id kuralı pozitif tam sayı ve UUID kabul eder; dizi, sıfır ve rastgele metni reddeder')]
    public function testValidatorIdRule(): void
    {
        $idRule = fn (mixed $value): bool => !Validator::make(['id' => $value], ['id' => 'required|id'])->fails();
        $this->assertTrue(
            $idRule('5') && $idRule('3f2b8c1e-9a4d-4e2b-8c6f-1a2b3c4d5e6f') &&
            !$idRule(['1']) && !$idRule('0') && !$idRule('abc') && !$idRule('1 OR 1=1') && !$idRule(null)
        );
    }

    #[TestDox('Stok durumu etiketi kritik eşiğe göre hesaplanır')]
    public function testStockStatusLabel(): void
    {
        $threshold = Product::CRITICAL_STOCK_THRESHOLD;
        $labelsOk = true;
        foreach ((new Product())->getAll() as $p) {
            $stock = (float)$p['current_stock'];
            $expected = $stock <= 0 ? 'Tükendi' : ($stock <= $threshold ? 'Kritik' : 'Yeterli');
            $labelsOk = $labelsOk && $p['stock_status_label'] === $expected;
        }
        $this->assertTrue($labelsOk);
    }

    #[TestDox('Stok hareketinde alış maliyeti (unit_cost) tutulmaz')]
    public function testMovementHasNoUnitCost(): void
    {
        $movementId = (new StockMovement())->record(['product_id' => 1, 'store_id' => 1, 'movement_type' => 'adjustment', 'quantity' => 1]);
        $recordedMovement = array_column((new StockMovement())->getAll(['product_id' => 1, 'store_id' => 1]), null, 'id')[(int)$movementId] ?? null;
        $this->assertTrue($recordedMovement !== null && !array_key_exists('unit_cost', $recordedMovement));
    }

    #[TestDox('Üye çıktısında cari hesap alanları yok (bakiye, kredi limiti, iskonto, müşteri türü)')]
    public function testMemberHasNoAccountFields(): void
    {
        $members = (new Customer())->getAll();
        $expectedMemberKeys = ['id', 'first_name', 'last_name', 'university_id', 'university_name', 'email', 'phone', 'city', 'district', 'neighborhood', 'street', 'zip_code'];
        $memberKeysOk = $members !== [];
        foreach ($members as $m) {
            $memberKeysOk = $memberKeysOk && array_keys($m) === $expectedMemberKeys;
        }
        $this->assertTrue($memberKeysOk);
    }

    #[TestDox('Üye üniversite adı gerçek üniversite kaydından gelir')]
    public function testMemberUniversityNameComesFromUniversity(): void
    {
        $members = (new Customer())->getAll();
        $this->assertTrue(($members[0]['university_name'] ?? null) === (new University())->find(1)['name']);
    }

    #[TestDox('Üye araması üniversite adında da çalışır, find() üyeyi döndürür')]
    public function testMemberSearch(): void
    {
        $memberModel = new Customer();
        $members = $memberModel->getAll();
        $this->assertTrue(
            count($memberModel->getAll(['search' => 'teknik'])) === count($members) &&
            $memberModel->getAll(['search' => 'zeynep'])[0]['last_name'] === 'Yılmaz' &&
            ($memberModel->find(4)['first_name'] ?? null) === 'Zeynep' &&
            $memberModel->find(999) === null
        );
    }

    #[TestDox('Üye araması Türkçe İ harfini doğru eşler (istanbul → İstanbul)')]
    public function testMemberSearchHandlesTurkishI(): void
    {
        $memberModel = new Customer();
        $members = $memberModel->getAll();
        $this->assertTrue(
            count($memberModel->getAll(['search' => 'istanbul'])) === count($members) &&
            count($memberModel->getAll(['search' => 'İSTANBUL'])) === count($members)
        );
    }

    #[TestDox('Cari bakiye ve panelden müşteri ekleme metotları kaldırıldı')]
    public function testAccountBalanceMethodsAreRemoved(): void
    {
        $this->assertTrue(
            !method_exists(Customer::class, 'adjustBalance') &&
            !method_exists(Customer::class, 'create') &&
            !method_exists(CustomerController::class, 'handlePayment') &&
            !method_exists(CustomerController::class, 'store') &&
            !method_exists(CustomerApiController::class, 'payment') &&
            !method_exists(CustomerApiController::class, 'store')
        );
    }

    #[TestDox('Tahsilat ve müşteri ekleme rotaları kayıtlı değil, üye listesi rotaları duruyor')]
    public function testPaymentRoutesAreRemoved(): void
    {
        $registeredRoutes = self::routeKeys();
        $removedRoutes = ['POST /customers/store', 'POST /customers/payment', 'POST /api/v1/customers', 'POST /api/v1/customers/{id}/payment'];
        $this->assertTrue(
            array_intersect($removedRoutes, $registeredRoutes) === [] &&
            in_array('GET /customers', $registeredRoutes, true) &&
            in_array('GET /api/v1/customers', $registeredRoutes, true) &&
            in_array('GET /api/v1/customers/{id}', $registeredRoutes, true)
        );
    }
}

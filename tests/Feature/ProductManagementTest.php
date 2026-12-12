<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\ProductApiController;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Repositories\Repositories;
use App\Services\CatalogRejected;
use App\Services\ProductCatalogService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Repositories\InMemoryProductImageRepository;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Ürün kataloğu: ekleme, kırtasiyeye alma, fiyat, düzenleme, silme, görsel ve API uçları.
 * Tohum veri: Genel Admin '1', 1 numaralı kırtasiyenin yöneticisi '2', öğrenci '3'.
 */
final class ProductManagementTest extends TestCase
{
    /** 1x1 piksellik geçerli PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private Actor $admin;
    private Actor $manager;
    private ProductCatalogService $service;
    private InMemoryProductImageRepository $images;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new Actor('1', 'admin');
        $this->manager = new Actor('2', 'kadmin', [1]);
        $this->images = new InMemoryProductImageRepository();
        Repositories::useProductImages($this->images);
        $this->service = new ProductCatalogService();
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->tempFiles, 'is_file'));
        parent::tearDown();
    }

    /** @return array{tmp_path: string, size: int, error: int} */
    private function upload(string $bytes, ?int $size = null): array
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'gorsel');
        file_put_contents($path, $bytes);
        $this->tempFiles[] = $path;
        return ['tmp_path' => $path, 'size' => $size ?? strlen($bytes), 'error' => UPLOAD_ERR_OK];
    }

    /** @return array<string, string> */
    private static function input(string $name = 'Yeni Cetvel'): array
    {
        return ['name' => $name, 'category_id' => '1', 'description' => '30 cm', 'price' => '12,50', 'quantity' => '7'];
    }

    /** @return array{0: int, 1: array<string, string>}|null reddedildiyse kod ve alan hataları */
    private static function rejection(callable $call): ?array
    {
        try {
            $call();
            return null;
        } catch (CatalogRejected $e) {
            return [$e->getCode(), $e->fieldErrors];
        }
    }

    #[TestDox('Genel Admin kataloğa stoksuz ürün ekler; hiçbir kırtasiyede satışta değildir ve kritik stok sayılmaz')]
    public function testAdminAddsCatalogProduct(): void
    {
        $criticalBefore = (new Product())->getCriticalStockCount();
        $product = $this->service->createProduct($this->admin, null, self::input());
        $id = (int)$product['id'];

        $this->assertNull($product['store_id']);
        $this->assertSame('Satışta değil', $product['stock_status_label']);
        $this->assertNull((new Product())->find($id, 1));
        $this->assertSame($criticalBefore, (new Product())->getCriticalStockCount());
        $this->assertContains($id, array_column($this->service->catalogForStore($this->manager, 1, 'cetvel'), 'id'));
    }

    #[TestDox('KAdmin yeni ürünü fiyat ve açılış stoğuyla kendi kırtasiyesinde satışa açar')]
    public function testManagerAddsProductWithListing(): void
    {
        $product = $this->service->createProduct($this->manager, 1, self::input());
        $movements = (new StockMovement())->getAll(['product_id' => (int)$product['id']]);

        $this->assertSame(12.5, $product['sale_price']);
        $this->assertSame(7.0, $product['current_stock']);
        $this->assertCount(1, $movements);
        $this->assertSame('Giriş', $movements[0]['movement_type']);
    }

    #[TestDox('Hatalı girdi 422 ile alan alan reddedilir, aynı ad (Türkçe I/ı dahil) 409; hiçbiri yazılmaz')]
    public function testInvalidInputIsRejected(): void
    {
        $count = count((new Product())->getAll());
        $invalid = self::rejection(fn () => $this->service->createProduct($this->manager, 1, [
            'name' => '  ', 'category_id' => '999', 'price' => '-5', 'quantity' => '2.5',
        ]));
        $this->service->createProduct($this->admin, null, self::input('Işık Kalemi'));
        $duplicate = self::rejection(fn () => $this->service->createProduct($this->admin, null, self::input('  IŞIK KALEMİ ')));

        $this->assertSame(422, $invalid[0]);
        $this->assertSame(['name', 'category_id', 'price', 'quantity'], array_values(array_intersect(['name', 'category_id', 'price', 'quantity'], array_keys($invalid[1]))));
        $this->assertSame(409, $duplicate[0] ?? null);
        $this->assertCount($count + 1, (new Product())->getAll());
    }

    #[TestDox('Öğrenci, oturumsuz ve başka kırtasiyenin yöneticisi ürün ekleyemez; Genel Admin satışa açamaz')]
    public function testUnauthorizedActorsAreRejected(): void
    {
        $count = count((new Product())->getAll());
        $calls = [
            'öğrenci'           => fn () => $this->service->createProduct(new Actor('3', 'uye'), null, self::input()),
            'oturumsuz'         => fn () => $this->service->createProduct(null, null, self::input()),
            'başka kırtasiye'   => fn () => $this->service->createProduct($this->manager, 2, self::input()),
            'admin satışa açar' => fn () => $this->service->addToStore($this->admin, 1, 1, self::input()),
            'admin fiyat'       => fn () => $this->service->updatePrice($this->admin, 1, 1, ['price' => '1']),
        ];
        foreach ($calls as $label => $call) {
            $this->assertSame(403, self::rejection($call)[0] ?? null, $label);
        }
        $this->assertCount($count, (new Product())->getAll());
    }

    #[TestDox('Katalogdan ekleme ve fiyat değişikliği; zaten satışta 409, olmayan ürün 404')]
    public function testManagerListsCatalogProductAndChangesPrice(): void
    {
        $id = (int)$this->service->createProduct($this->admin, null, self::input())['id'];
        $listed = $this->service->addToStore($this->manager, 1, $id, ['price' => '20', 'quantity' => '0']);
        $priced = $this->service->updatePrice($this->manager, 1, $id, ['price' => '22.75']);

        $this->assertSame(0.0, $listed['current_stock']);
        $this->assertSame(22.75, $priced['sale_price']);
        $this->assertSame(409, self::rejection(fn () => $this->service->addToStore($this->manager, 1, $id, ['price' => '1', 'quantity' => '1']))[0] ?? null);
        $this->assertSame(404, self::rejection(fn () => $this->service->addToStore($this->manager, 1, 9999, ['price' => '1', 'quantity' => '1']))[0] ?? null);
    }

    #[TestDox('KAdmin yalnızca tek satıcısı olduğu ürünü düzenler; ikinci kırtasiye satınca yetki Genel Admin\'de')]
    public function testEditRightMovesToAdminWhenSecondStoreSells(): void
    {
        $id = (int)$this->service->createProduct($this->manager, 1, self::input())['id'];
        $edited = $this->service->updateProduct($this->manager, 1, $id, ['name' => 'Cetvel 30', 'category_id' => '2']);
        $this->data->stocks[$id . ':2'] = ['product_id' => $id, 'store_id' => 2, 'price' => 15.0, 'quantity' => 0];

        $this->assertSame('Cetvel 30', $edited['name']);
        $this->assertSame(12.5, $edited['sale_price']);
        $this->assertSame(403, self::rejection(fn () => $this->service->updateProduct($this->manager, 1, $id, self::input('Başka')))[0] ?? null);
        $this->assertSame('Admin Cetveli', $this->service->updateProduct($this->admin, null, $id, self::input('Admin Cetveli'))['name']);
    }

    #[TestDox('Silme: yalnızca Genel Admin; geçmişi olan ürün 409, olmayan 404')]
    public function testDeleteRules(): void
    {
        $this->assertSame(403, self::rejection(fn () => $this->service->deleteProduct($this->manager, 2))[0] ?? null);
        $this->assertSame(409, self::rejection(fn () => $this->service->deleteProduct($this->admin, 1))[0] ?? null);
        $this->assertSame(404, self::rejection(fn () => $this->service->deleteProduct($this->admin, 9999))[0] ?? null);
        $this->service->deleteProduct($this->admin, 2);
        $this->assertNull((new Product())->find(2));
        $this->assertNotNull((new Product())->find(1));
    }

    #[TestDox('Görsel: PNG kabul edilir, metin dosyası ve 2 MB üstü reddedilir; değiştirilen ve silinen görsel depodan kalkar')]
    public function testImageRules(): void
    {
        $png = (string)base64_decode(self::PNG, true);
        $text = self::rejection(fn () => $this->service->createProduct($this->admin, null, self::input(), $this->upload('<?php echo 1;')));
        $large = self::rejection(fn () => $this->service->createProduct($this->admin, null, self::input(), $this->upload($png, ProductCatalogService::MAX_IMAGE_BYTES + 1)));
        $this->assertSame(422, $text[0]);
        $this->assertArrayHasKey('image', $text[1]);
        $this->assertArrayHasKey('image', $large[1]);
        $this->assertSame([], $this->images->stored);

        $product = $this->service->createProduct($this->admin, null, self::input(), $this->upload($png));
        $first = (string)$product['image_url'];
        $second = (string)$this->service->updateProduct($this->admin, null, (int)$product['id'], self::input(), $this->upload($png))['image_url'];
        $this->assertSame([$second], array_keys($this->images->stored));
        $this->assertNotSame($first, $second);

        $removed = $this->service->updateProduct($this->admin, null, (int)$product['id'], self::input() + ['remove_image' => '1']);
        $this->assertSame('', (string)$removed['image_url']);
        $this->assertSame([], $this->images->stored);
    }

    /**
     * API ucunu verilen kullanıcı ve gövdeyle, süreci kesmeden çağırır.
     *
     * @param list<string> $args
     * @param array<string, mixed> $body
     * @return array{0: int, 1: mixed}
     */
    private static function api(?string $userId, string $method, array $args, array $body = []): array
    {
        $controller = new class () extends ProductApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
        $roles = ['1' => 'admin', '2' => 'kadmin', '3' => 'uye'];
        Auth::logout();
        if ($userId !== null) {
            Auth::login(['id' => $userId, 'email' => $userId . '@example.test', 'role_slug' => $roles[$userId], 'store_ids' => $userId === '2' ? [1] : []]);
        }
        $_POST = $body;
        try {
            $controller->$method(...$args);
            return [0, null];
        } catch (CapturedApiResponse $r) {
            return [$r->status, $r->data];
        } finally {
            $_POST = [];
        }
    }

    #[TestDox('API: POST 201, PUT 200, DELETE 200; 401, 403, 404, 409 ve 422 doğru kodlarla döner')]
    public function testProductApi(): void
    {
        [$created, $response] = self::api('1', 'store', [], self::input());
        $id = (string)($response['data']['id'] ?? 0);
        $this->assertSame(201, $created);
        $this->assertNull($response['data']['sale_price']);

        $this->assertSame(201, self::api('2', 'addToStore', ['1'], ['product_id' => $id, 'price' => '9', 'quantity' => '3'])[0]);
        $this->assertSame(200, self::api('2', 'updatePrice', ['1', $id], ['price' => '11'])[0]);
        $this->assertSame(200, self::api('1', 'update', [$id], self::input('API Cetveli'))[0]);
        $this->assertSame(409, self::api('1', 'destroy', [$id])[0]);
        $this->assertSame(200, self::api('1', 'destroy', ['2'])[0]);
        $this->assertSame(404, self::api('1', 'destroy', ['9999'])[0]);
        $this->assertSame(400, self::api('1', 'destroy', ['abc'])[0]);
        $this->assertSame(422, self::api('2', 'store', [], ['name' => ''])[0]);
        $this->assertSame(403, self::api('3', 'store', [], self::input('Öğrenci'))[0]);
        $this->assertSame(403, self::api('2', 'addToStore', ['2'], ['product_id' => $id, 'price' => '1', 'quantity' => '0'])[0]);
        $this->assertSame(401, self::api(null, 'store', [], self::input('Anonim'))[0]);
    }

    #[TestDox('Ekranlar uyarısız çizilir: fiyat alanları yalnızca KAdmin\'de, silme düğmesi yalnızca Genel Admin\'de, çıktı kaçışlı')]
    public function testProductScreens(): void
    {
        $vars = [
            'pageTitle' => 'Yeni ürün', 'categories' => (new Category())->getAll(), 'maxImageBytes' => ProductCatalogService::MAX_IMAGE_BYTES,
            'old' => ['name' => '<script>'], 'errors' => ['name' => 'Ürün adı zorunludur.'], 'flashSuccess' => null, 'flashError' => null,
        ];
        [$managerForm, $managerWarnings] = self::renderPanelView('products/form', $vars + ['product' => null, 'selectedStoreId' => 1, 'withListing' => true, 'canDelete' => false]);
        [$adminForm, $adminWarnings] = self::renderPanelView('products/form', $vars + ['product' => (new Product())->find(1), 'selectedStoreId' => null, 'withListing' => false, 'canDelete' => true]);
        [$catalog, $catalogWarnings] = self::renderPanelView('products/catalog', [
            'products' => [['id' => 5, 'name' => '<b>Ürün', 'description' => '', 'category_name' => null, 'image_url' => '']],
            'search' => '', 'selectedStoreId' => 1, 'old' => [], 'errors' => [], 'flashSuccess' => null, 'flashError' => null,
        ]);

        $this->assertSame([], array_merge($managerWarnings, $adminWarnings, $catalogWarnings));
        $this->assertStringContainsString('name="price"', $managerForm);
        $this->assertStringNotContainsString('deleteProductModal', $managerForm);
        $this->assertStringContainsString('&lt;script&gt;', $managerForm);
        $this->assertStringContainsString('_csrf_token', $managerForm);
        $this->assertStringNotContainsString('name="price"', $adminForm);
        $this->assertStringContainsString('deleteProductModal', $adminForm);
        $this->assertStringContainsString('&lt;b&gt;Ürün', $catalog);
        $this->assertStringContainsString('products/add-to-store', $catalog);
    }
}

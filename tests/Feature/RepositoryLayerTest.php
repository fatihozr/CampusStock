<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderSummary;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\University;
use App\Repositories\Repositories;
use App\Repositories\SupabaseCartRepository;
use App\Repositories\SupabaseCategoryRepository;
use App\Repositories\SupabaseOrderRepository;
use App\Repositories\SupabaseProductRepository;
use App\Repositories\SupabaseReturnRepository;
use App\Repositories\SupabaseStockMovementRepository;
use App\Repositories\SupabaseStoreRepository;
use App\Repositories\SupabaseUniversityRepository;
use App\Repositories\SupabaseUserRepository;
use App\Services\SupabaseClient;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;
use Throwable;

/** Repository katmanı: modeller veriyi yalnızca repository'den alır; kırtasiye × ürün, sipariş işlemi, saat dilimi ve sayfalı okuma. */
final class RepositoryLayerTest extends TestCase
{
    // model dosyası => [Repositories getter'ı, setter'ı, Supabase uygulaması]
    private const MIGRATED_MODELS = [
        'Product'       => ['products', 'useProducts', SupabaseProductRepository::class],
        'Category'      => ['categories', 'useCategories', SupabaseCategoryRepository::class],
        'University'    => ['universities', 'useUniversities', SupabaseUniversityRepository::class],
        'Store'         => ['stores', 'useStores', SupabaseStoreRepository::class],
        'StockMovement' => ['stockMovements', 'useStockMovements', SupabaseStockMovementRepository::class],
        'Cart'          => ['carts', 'useCarts', SupabaseCartRepository::class],
        'Order'         => ['orders', 'useOrders', SupabaseOrderRepository::class],
        'OrderSummary'  => ['orders', 'useOrders', SupabaseOrderRepository::class],
        'ReturnRequest' => ['returns', 'useReturns', SupabaseReturnRepository::class],
        'User'          => ['users', 'useUsers', SupabaseUserRepository::class],
        'Customer'      => ['users', 'useUsers', SupabaseUserRepository::class],
    ];

    #[TestDox("Taşınan modellerde Supabase/mock dalı ve doğrudan tablo çağrısı yok; uygulama varsayılan olarak Supabase repository'lerini kullanır, bellek içi repository'ler yalnızca testlerde")]
    public function testModelsUseRepositoriesOnly(): void
    {
        $modelProblems = [];
        foreach (self::MIGRATED_MODELS as $model => [$getter, $setter, $supabaseClass]) {
            $src = self::source('app/Models/' . $model . '.php');
            if (str_contains($src, 'isEnabled') || str_contains($src, 'SupabaseClient') || str_contains($src, 'MockDataService') ||
                preg_match('/->(select|insert|update|upsert|delete|findOne|rpc)\(\s*\x27/', $src)) {
                $modelProblems[] = $model . ': Supabase dalı veya doğrudan tablo çağrısı';
            }
            $testRepo = Repositories::$getter();
            Repositories::$setter(null);
            if (!(Repositories::$getter() instanceof $supabaseClass)) {
                $modelProblems[] = $model . ': varsayılan repository Supabase değil';
            }
            Repositories::$setter($testRepo);
        }
        $appRefsToInMemory = [];
        foreach (self::filesIn('app') as $phpFile) {
            if ($phpFile->getExtension() === 'php' && str_contains((string)file_get_contents($phpFile->getPathname()), 'InMemory')) {
                $appRefsToInMemory[] = basename($phpFile->getPathname());
            }
        }
        $universityOne = (new University())->find(1);
        $this->assertTrue(
            $modelProblems === [] && !str_contains(self::source('app/Models/Product.php'), 'Stok sayımı') &&
            !str_contains(self::source('app/Controllers/Api/CategoryApiController.php'), 'getTree') &&
            !array_key_exists('kategori_id', (new Category())->getAll()[0] ?? []) &&
            !array_key_exists('kirtasiye_id', (new Store())->find(1) ?? ['kirtasiye_id' => 1]) && (new Store())->find(1)['university_name'] === (new University())->find(1)['name'] &&
            $universityOne !== null && !array_key_exists('ad', $universityOne) && count((new Store())->getAll(1)) === 2 &&
            array_keys((new StockMovement())->getRecent(1)[0] ?? []) === ['id', 'product_id', 'product_name', 'store_id', 'store_name', 'movement_type', 'quantity', 'notes', 'created_at'] &&
            str_contains(self::source('app/Repositories/SupabaseProductRepository.php'), "'urun_adi'") && $appRefsToInMemory === [],
            implode(', ', array_merge($modelProblems, $appRefsToInMemory))
        );
    }

    // Kırtasiye × ürün: aynı ürün iki kırtasiyede; toplam, kırtasiye ve kritik satır doğru gelir
    #[TestDox('Stok satırı olmayan kırtasiyede hareket reddedilir; fiyat satırı açar; toplam, kırtasiye ve kritik satır ayrı hesaplanır; miktar hiçbir hareketle sıfırın altına inmez')]
    public function testStoreTimesProduct(): void
    {
        $productModel = new Product();
        $noStockRowCaught = false;
        try {
            $productModel->adjustStock(1, 5, 'purchase', 'manual', null, null, null, 2);
        } catch (Throwable $e) {
            $noStockRowCaught = str_contains($e->getMessage(), 'stok kaydı yok');
        }
        $this->data->stocks['1:2'] = ['product_id' => 1, 'store_id' => 2, 'price' => 190.0, 'quantity' => 0];
        $productModel->adjustStock(1, 2, 'purchase', 'manual', null, null, null, 2);
        $critical = array_column($productModel->getCriticalStock(50), null, 'id');
        $negativeCaught = false;
        try {
            $productModel->adjustStock(1, -3, 'adjustment', 'manual', null, null, null, 2);
        } catch (Throwable $e) {
            $negativeCaught = str_contains($e->getMessage(), 'Yetersiz stok');
        }
        $this->assertTrue(
            $noStockRowCaught && $negativeCaught &&
            (float)$productModel->find(1)['current_stock'] === 47.0 &&
            (float)$productModel->find(1, 1)['current_stock'] === 45.0 && (float)$productModel->find(1, 1)['sale_price'] === 185.0 &&
            (float)$productModel->find(1, 2)['current_stock'] === 2.0 && (float)$productModel->find(1, 2)['sale_price'] === 190.0 &&
            (int)($critical[1]['store_id'] ?? 0) === 2 && (float)($critical[1]['current_stock'] ?? -1) === 2.0 &&
            $productModel->getStoreStockSnapshot(2) === [1 => 2] &&
            abs($productModel->getInventoryValue(2) - 380.0) < 0.001 &&
            count((new Category())->getAll()) === 5 && (int)(array_column((new Category())->getAll(), null, 'id')[1]['product_count'] ?? 0) === 4
        );
    }

    // Sipariş tek işlemdir: fiyat değiştiyse (409) veya stok yetmiyorsa (422) hiçbir şey yazılmaz
    #[TestDox('Sipariş tek işlemde yazılır: fiyat değiştiyse 409, stok yetmiyorsa 422 ve hiçbir şey yazılmaz; iptal stoğu geri ekler')]
    public function testOrderIsAtomic(): void
    {
        $order = new Order();
        $orderPayload = [
            'student_id' => '3', 'store_id' => 1, 'subtotal' => 185.0 * 2, 'shipping_fee' => 0.0,
            'delivery_type' => DeliveryType::Pickup, 'payment_method' => PaymentMethod::PayOnDelivery,
            'clear_cart' => false, 'card_holder' => null, 'card_last4' => null,
        ];
        $ordersBefore = count($this->data->orders);
        $movementsBefore = count($this->data->movements);
        $stockBefore = $this->data->stocks['1:1']['quantity'];
        $orderErrors = [];
        foreach ([
            [['subtotal' => 999.0] + $orderPayload, [['product_id' => 1, 'quantity' => 2]]],
            [['subtotal' => 185.0 + 160.0 * 7] + $orderPayload, [['product_id' => 1, 'quantity' => 1], ['product_id' => 2, 'quantity' => 7]]],
        ] as [$payload, $items]) {
            try {
                $order->createOrder($payload, $items);
            } catch (DomainException $e) {
                $orderErrors[] = $e->getCode();
            }
        }
        $placed = $order->createOrder($orderPayload, [['product_id' => 1, 'quantity' => 2]]);
        $order->changeStatus((int)$placed['id'], OrderStatus::Cancelled, null);
        $this->assertTrue(
            $orderErrors === [409, 422] &&
            count($this->data->orders) === $ordersBefore + 1 && count($this->data->movements) === $movementsBefore + 2 &&
            $this->data->stocks['1:1']['quantity'] === $stockBefore &&
            ($placed['order_no'] ?? null) === 'SIP-' . str_pad((string)$placed['id'], 5, '0', STR_PAD_LEFT) &&
            ($placed['pickup_code'] ?? null) !== null && (float)$placed['total_amount'] === 370.0
        );
    }

    #[TestDox("Günlük özet İstanbul gece yarısından sayar (00:30'daki sipariş o güne girer); Supabase'e sınırlar ofsetli ve tırnaklı gider")]
    public function testDayBoundariesUseIstanbulTime(): void
    {
        $tzOrder = static fn (int $id, string $createdAt): array => ['id' => $id, 'student_id' => '3', 'store_id' => 2, 'order_status' => 'Teslim edildi',
            'payment_method' => 'Gel-Al (Teslimde)', 'payment_status' => 'Ödendi', 'card_holder' => null, 'card_last4' => null,
            'shipping_fee' => null, 'shipment_status' => null, 'total_amount' => 10.0, 'created_at' => $createdAt, 'items' => []];
        $this->data->orders[201] = $tzOrder(201, '2026-03-14 23:59:59');
        $this->data->orders[202] = $tzOrder(202, '2026-03-15 00:30:00'); // UTC'de hâlâ 14 Mart (21:30)
        $this->data->orders[203] = $tzOrder(203, '2026-03-15 02:59:00');
        $this->data->orders[204] = $tzOrder(204, '2026-03-16 00:00:00');
        $tzSummary = new OrderSummary();
        $tzDaily = $tzSummary->getDailySummary('2026-03-15', 2);
        $tzMonthly = $tzSummary->getMonthlySummary('2026-03', 2);
        $istanbul = new DateTimeZone('Europe/Istanbul');
        $tzFilter = SupabaseOrderRepository::dateRangeFilter(
            new DateTimeImmutable('2026-03-15 00:00:00', $istanbul),
            new DateTimeImmutable('2026-03-16 00:00:00', $istanbul)
        );
        $badCalendarDate = false;
        try {
            $tzSummary->getDailySummary('2026-02-30');
        } catch (InvalidArgumentException) {
            $badCalendarDate = true;
        }
        $this->assertTrue(
            $tzDaily['total_orders_count'] === 2 && $tzMonthly['total_orders_count'] === 4 &&
            $tzFilter === ['and' => '(tarih.gte."2026-03-15T00:00:00+03:00",tarih.lt."2026-03-16T00:00:00+03:00")'] &&
            SupabaseOrderRepository::dateRangeFilter(new DateTimeImmutable('2026-03-15 00:00:00', $istanbul), null) === ['tarih' => 'gte.2026-03-15T00:00:00+03:00'] &&
            $badCalendarDate && date_default_timezone_get() === 'Europe/Istanbul',
            'gün: ' . $tzDaily['total_orders_count'] . ', ay: ' . $tzMonthly['total_orders_count']
        );
    }

    #[TestDox("1000'den fazla satır sayfalarla eksiksiz okunur; ürün, stok, kategori sayımı, kullanıcı ve iade okumaları sayfalı")]
    public function testLargeTablesAreReadInPages(): void
    {
        $client = SupabaseClient::getInstance();
        $client->clearCache();
        $builder = new ReflectionMethod(SupabaseClient::class, 'buildQueryString');
        $requestCache = new ReflectionProperty(SupabaseClient::class, 'requestCache');
        $query = ['select' => 'urun_id', 'order' => 'urun_id.asc'];
        $rows = [];
        foreach ([[0, 1000], [1000, 5]] as [$pageOffset, $pageSize]) {
            $pageKey = 'urun:' . hash('sha256', $builder->invoke($client, $query + ['limit' => SupabaseClient::PAGE_SIZE, 'offset' => $pageOffset]));
            $rows[$pageKey] = array_map(static fn (int $i): array => ['urun_id' => $i], range($pageOffset + 1, $pageOffset + $pageSize));
        }
        $requestCache->setValue($client, $rows);
        $pagedRows = $client->selectAllPages('urun', $query, 0, true);
        $client->clearCache();
        $unpagedReads = [];
        foreach ((array)glob(self::root() . '/app/Repositories/Supabase*Repository.php') as $repoFile) {
            if (preg_match_all("/->select\(\s*'(urun|stok|kategori|kullanici|yonetici|genel_admin|kadmin|iade)'/", (string)file_get_contents((string)$repoFile), $m)) {
                $unpagedReads[] = basename((string)$repoFile) . ': ' . implode(',', $m[1]);
            }
        }
        $this->assertTrue(
            count($pagedRows) === 1005 && $pagedRows[1004]['urun_id'] === 1005 &&
            $unpagedReads === ['SupabaseUserRepository.php: kadmin'], // yalnızca tek yöneticinin atamaları (managerStoreIds)
            implode('; ', $unpagedReads)
        );
    }
}

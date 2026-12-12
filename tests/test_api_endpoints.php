<?php

declare(strict_types=1);

/**
 * CampusStock Kırtasiye API ve Güvenlik Test Süiti (bellek içi repository'lerle)
 * (docs/er-diyagrami.drawio sınırlarıyla uyumlu)
 */

$autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
} else {
    spl_autoload_register(function (string $class): void {
        $prefixes = ['App\\' => dirname(__DIR__) . '/app/', 'Tests\\' => __DIR__ . '/'];
        foreach ($prefixes as $prefix => $baseDir) {
            $len = strlen($prefix);
            if (strncmp($prefix, $class, $len) !== 0) continue;
            $file = $baseDir . str_replace('\\', '/', substr($class, $len)) . '.php';
            if (file_exists($file)) require_once $file;
            return;
        }
    });

    $helpersFile = dirname(__DIR__) . '/app/Helpers/functions.php';
    if (file_exists($helpersFile)) require_once $helpersFile;
}

use App\Helpers\Csrf;
use App\Helpers\Auth;
use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\CategoryController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\OrderController;
use App\Controllers\ReportController;
use App\Controllers\ReturnController;
use App\Controllers\ShopController;
use App\Controllers\StockController;
use App\Controllers\StoreController;
use App\Controllers\UserController;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Category;
use App\Models\Role;
use App\Models\University;
use App\Models\Store;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\SupabaseClient;
use App\Services\DashboardService;
use App\Services\AccountService;
use App\Repositories\Repositories;
use Tests\Repositories\InMemoryCartRepository;
use Tests\Repositories\InMemoryCategoryRepository;
use Tests\Repositories\InMemoryData;
use Tests\Repositories\InMemoryOrderRepository;
use Tests\Repositories\InMemoryProductRepository;
use Tests\Repositories\InMemoryReturnRepository;
use Tests\Repositories\InMemoryStockMovementRepository;
use Tests\Repositories\InMemoryStoreRepository;
use Tests\Repositories\InMemoryUniversityRepository;
use Tests\Repositories\InMemoryUserRepository;

// Uygulama gibi Europe/Istanbul saatinde çalışılır (App::init da aynısını yapar).
date_default_timezone_set(\App\Config\App::TIMEZONE);
// Testler yalnızca bellek içi repository'lerle çalışır; Supabase'e bağlanılmaz.
$inMemoryData = new InMemoryData();
Repositories::useProducts(new InMemoryProductRepository($inMemoryData));
Repositories::useCategories(new InMemoryCategoryRepository($inMemoryData));
Repositories::useUniversities(new InMemoryUniversityRepository($inMemoryData));
Repositories::useStores(new InMemoryStoreRepository($inMemoryData));
Repositories::useStockMovements(new InMemoryStockMovementRepository($inMemoryData));
Repositories::useCarts(new InMemoryCartRepository($inMemoryData));
Repositories::useOrders(new InMemoryOrderRepository($inMemoryData));
Repositories::useReturns(new InMemoryReturnRepository($inMemoryData));
Repositories::useUsers(new InMemoryUserRepository($inMemoryData));

function resetTestData(): void
{
    global $inMemoryData;
    $inMemoryData->reset();
}

resetTestData();
Auth::init();

echo "===============================================\n";
echo "  CAMPUSSTOCK KIRTASİYE KAPSAMLI TEST SUITE\n";
echo "===============================================\n\n";

$testsPassed = 0;
$testsFailed = 0;

function assertTest(string $name, bool $condition, ?string $extra = null): void
{
    global $testsPassed, $testsFailed;
    if ($condition) {
        $testsPassed++;
        echo " [✓ PASS] {$name}" . ($extra ? " ({$extra})" : "") . "\n";
    } else {
        $testsFailed++;
        echo " [✗ FAIL] {$name}" . ($extra ? " - {$extra}" : "") . "\n";
    }
}

// 1. Tohum veri & Ürünler (Read)
$productModel = new Product();
$allProds = $productModel->getAll();
assertTest("Kırtasiye Ürün Listesi", count($allProds) === 10, "Toplam: " . count($allProds));
assertTest(
    "Ürün Stok Kapsamı Mağaza ID'sine Göre Filtrelenir",
    count($productModel->getAll(['store_id' => 1])) === 10 &&
    count($productModel->getAll(['store_id' => 2])) === 0 &&
    $productModel->find(1, 2) === null
);
assertTest(
    "Stok anlık görüntüsü mağaza bazında ayrılır",
    count($productModel->getStoreStockSnapshot(1)) === 10 &&
    $productModel->getStoreStockSnapshot(2) === []
);

// 2. Ürün CRUD (Create -> Update -> Delete); açılış stoğu giriş hareketidir
$newProdId = $productModel->create(['name' => 'Test Kalem', 'category_id' => 1, 'sale_price' => 50, 'current_stock' => 10, 'store_id' => 1]);
$newProductMovements = (new StockMovement())->getAll(['product_id' => $newProdId, 'store_id' => 1]);
assertTest(
    "Yeni ürünün açılış stoğu giriş hareketiyle kaydedilir",
    (float)$productModel->find($newProdId, 1)['current_stock'] === 10.0 &&
    (float)($newProductMovements[0]['quantity'] ?? 0) === 10.0 &&
    ($newProductMovements[0]['movement_type'] ?? '') === 'Giriş' &&
    (new StockMovement())->getAll(['product_id' => $newProdId, 'store_id' => 2]) === []
);
// Stok sayımı kapsam dışı (7. aşama): güncelleme miktarı değiştirmez, hareket yazmaz
$updated = $productModel->update($newProdId, ['name' => 'Test Kalem 2', 'sale_price' => 60, 'current_stock' => 14, 'store_id' => 1]);
$foundNew = $productModel->find($newProdId, 1);
assertTest(
    "Ürün güncellemesi ad ve fiyatı yazar, gelen miktarı yok sayar ve stok hareketi yazmaz",
    $updated && $foundNew['name'] === 'Test Kalem 2' && (float)$foundNew['sale_price'] === 60.0 &&
    (float)$foundNew['current_stock'] === 10.0 &&
    count((new StockMovement())->getAll(['product_id' => $newProdId, 'store_id' => 1])) === 1 &&
    $productModel->update(999999, ['name' => 'Yok']) === false
);
$productModel->delete($newProdId);
assertTest("Ürün CRUD (Silme)", $productModel->find($newProdId) === null);

// 3. Yetersiz Stok Hata Yönetimi (Negative Case)
$insufficientCaught = false;
try {
    $productModel->adjustStock(1, -9999, 'sale');
} catch (Throwable $e) {
    $insufficientCaught = str_contains($e->getMessage(), 'Yetersiz stok');
}
assertTest("Yetersiz Stok Hata Yönetimi", $insufficientCaught);

// 4. Kategoriler
$cats = (new Category())->getAll();
assertTest("Kırtasiye Kategorileri", count($cats) === 5, "Toplam: " . count($cats));

$productOne = $productModel->find(1);

// 5a. Student Cart Persistence & Store Scoping
$cartModel = new Cart();
$cartUserId = 'cart-test-student';
$cartModel->clearStore($cartUserId, 1);
$cartModel->addItem($cartUserId, 1, 1, 2);
$storedCart = (new Cart())->getForStore($cartUserId, 1);
assertTest(
    "Öğrenci sepeti yeniden yüklemede korunur",
    (int)($storedCart['items'][1]['quantity'] ?? 0) === 2 &&
    (float)$storedCart['total'] === round((float)$productOne['sale_price'] * 2, 2)
);
$cartModel->setQuantity($cartUserId, 1, 1, 3);
$cartAfterUpdate = $cartModel->getForStore($cartUserId, 1);
$cartOtherStore = $cartModel->getForStore($cartUserId, 2);
assertTest(
    "Sepet miktarı güncellenir ve kırtasiye bazında ayrılır",
    (int)($cartAfterUpdate['items'][1]['quantity'] ?? 0) === 3 && empty($cartOtherStore['items'])
);
$cartModel->removeItem($cartUserId, 1, 1);
assertTest("Sepetten ürün çıkarma", empty($cartModel->getForStore($cartUserId, 1)['items']));
$overstockCartCaught = false;
try {
    $currentProduct = $productModel->find(1, 1);
    $cartModel->addItem($cartUserId, 1, 1, (int)$currentProduct['current_stock'] + 1);
} catch (Throwable $e) {
    $overstockCartCaught = str_contains($e->getMessage(), 'Yetersiz stok');
}
assertTest("Sepete stok üstü miktar eklenemez", $overstockCartCaught);

// 6. Üniversite & Kırtasiye Şubeleri
$univs = (new University())->getAll();
$stores = (new Store())->getAll();
assertTest("Üniversite & Kırtasiye Şubeleri", count($univs) === 3 && count($stores) === 3, count($univs) . " Üniversite / " . count($stores) . " Şube");

// 7. Kimlik Doğrulama & Parola Hash Kontrolü
$userModel = new User();
$admin = $userModel->authenticate(' Admin@Kampus.test ', 'Test.1234');
assertTest("Admin Doğru Şifre ile Giriş", ($admin['role_slug'] ?? null) === 'admin' && (string)$admin['id'] === '1');
assertTest(
    "Yanlış şifre, kullanıcı adı ve boş e-posta ile giriş reddedilir",
    $userModel->authenticate('admin@kampus.test', '123456') === null &&
    $userModel->authenticate('admin', 'Test.1234') === null &&
    $userModel->authenticate('', '') === null
);
$createdKadmin = $userModel->storeUser([
    'username'       => 'test-kadmin',
    'email'          => 'test-kadmin@example.test',
    'password'       => 'Yonetici.2026',
    'role_id'        => 2,
    'first_name'     => 'Test',
    'last_name'      => 'Manager',
    'store_ids'  => [1, 2],
]);
assertTest(
    "Kırtasiye yöneticisi birden fazla şubeye atanabilir",
    ($createdKadmin['store_ids'] ?? []) === [1, 2]
        && !array_key_exists('store_id', $createdKadmin)
);
$invalidStoreRejected = false;
try {
    $userModel->storeUser(['email' => 'gecersiz-sube@kampus.test', 'password' => 'Yonetici.2026', 'role_id' => 2, 'first_name' => 'A', 'last_name' => 'B', 'store_ids' => [1, 999]]);
} catch (RuntimeException $e) {
    $invalidStoreRejected = str_contains($e->getMessage(), 'bulunamadı');
}
$noStoreRejected = false;
try {
    $userModel->storeUser(['email' => 'subesiz@kampus.test', 'password' => 'Yonetici.2026', 'role_id' => 2, 'first_name' => 'A', 'last_name' => 'B']);
} catch (RuntimeException $e) {
    $noStoreRejected = str_contains($e->getMessage(), 'en az bir');
}
assertTest(
    "KAdmin olmayan kırtasiyeye veya kırtasiyesiz atanamaz; hesap açılmaz",
    $invalidStoreRejected && $noStoreRejected && !$userModel->emailExists('gecersiz-sube@kampus.test') && !$userModel->emailExists('subesiz@kampus.test')
);
$passwordErrors = [];
foreach (['', '   ', 'kisa1', 'sadeceharf', '12345678', str_repeat('a1', 37)] as $badPassword) {
    try {
        $userModel->storeUser(['email' => 'zayif-sifre@kampus.test', 'password' => $badPassword, 'role_id' => 3, 'first_name' => 'A', 'last_name' => 'B']);
        $passwordErrors[] = 'kabul edildi: ' . strlen($badPassword);
    } catch (RuntimeException) {
    }
}
$paddedRegistration = (new \App\Services\RegistrationService())->register([
    'first_name' => 'Ada', 'last_name' => 'Kırp', 'email' => 'Kirpma@Kampus.test',
    'password' => " abc12345\t", 'password_confirmation' => 'abc12345 ', 'phone' => '05321234567',
    'university_id' => (string)array_key_first($inMemoryData->universities), 'city' => 'Ankara', 'district' => 'Çankaya',
    'neighborhood' => 'Merkez', 'street' => 'Bir sokak', 'zipcode' => '06100',
]);
$registrationTrimmed = ($inMemoryData->users[$paddedRegistration['id']]['password'] ?? null) === 'abc12345'
    && $paddedRegistration['email'] === 'kirpma@kampus.test';
$trimMismatch = [];
foreach ([' abc1234', 'abc12345 ', "\tabc12345\n", ' 1234567a'] as $i => $padded) {
    $apiAccepts = !\App\Helpers\Validator::make(['password' => trim($padded)], ['password' => 'required|' . User::PASSWORD_RULE])->fails();
    try {
        $created = $userModel->storeUser(['email' => "bosluk$i@kampus.test", 'password' => $padded, 'role_id' => 3, 'first_name' => 'A', 'last_name' => 'B']);
        $modelAccepts = $inMemoryData->users[$created['id']]['password'] === trim($padded);
    } catch (RuntimeException) {
        $modelAccepts = false;
    }
    if ($apiAccepts !== $modelAccepts) {
        $trimMismatch[] = json_encode($padded);
    }
}
assertTest(
    "Kayıt şifreyi kırpıp doğrular: başında/sonunda boşluk olan şifrede API ve model aynı kararı verir (500 değil 422), kırpılmış hali saklanır",
    $trimMismatch === [] && $registrationTrimmed,
    implode(', ', $trimMismatch) ?: null
);
$shortUpdateRejected = false;
try {
    $userModel->updateUser($createdKadmin['id'], ['password' => 'kisa1', 'store_ids' => [1, 2]]);
} catch (RuntimeException $e) {
    $shortUpdateRejected = str_contains($e->getMessage(), 'Şifre');
}
assertTest(
    "Panelden hesap şifresiz veya zayıf şifreyle açılamaz (sabit ilk şifre yok); düzenlemede kısa şifre reddedilir",
    $passwordErrors === [] && !$userModel->emailExists('zayif-sifre@kampus.test') && $shortUpdateRejected &&
    $inMemoryData->users[$createdKadmin['id']]['password'] === 'Yonetici.2026' &&
    !defined(User::class . '::DEFAULT_PASSWORD') &&
    str_contains((string)file_get_contents(__DIR__ . '/../app/Services/RegistrationService.php'), "'required|' . User::PASSWORD_RULE"),
    implode(', ', $passwordErrors) ?: null
);
$kadminUpdated = $userModel->updateUser($createdKadmin['id'], ['first_name' => 'Yeni', 'email' => 'TEST-KADMIN@example.test', 'store_ids' => [2]]);
$emailChangeRejected = false;
try {
    $userModel->updateUser($createdKadmin['id'], ['email' => 'baska@example.test']);
} catch (RuntimeException) {
    $emailChangeRejected = true;
}
$updatedKadmin = $userModel->find($createdKadmin['id']);
assertTest(
    "KAdmin güncellemesi şube atamalarını değiştirir; e-posta panelden değişmez",
    $kadminUpdated && $emailChangeRejected && ($updatedKadmin['first_name'] ?? null) === 'Yeni' &&
    ($updatedKadmin['store_ids'] ?? null) === [2] && $userModel->managerStoreIds($createdKadmin['id']) === [2]
);
assertTest(
    "Kullanıcı silinince profili kalmaz, bilinmeyen kullanıcı silinmez",
    $userModel->deleteUser($createdKadmin['id']) && $userModel->find($createdKadmin['id']) === null &&
    !$userModel->deleteUser('yok-boyle-kullanici')
);

// 8. CSRF Token Doğrulama
$csrfToken = Csrf::token();
assertTest("CSRF Token Üretme & Doğrulama", Csrf::verify($csrfToken) && !Csrf::verify('gecersiz-token'));

// 9. İadeler & Siparişler (sipariş özetleri: OrderSummary)
$returns = (new \App\Models\ReturnRequest())->getAll();
$summaryModel = new \App\Models\OrderSummary();
$orderRows = $summaryModel->getAll();
assertTest("Tohum İade & Sipariş Kayıtları", count($returns) >= 1 && count($orderRows) === 2);
$currentMonth = date('Y-m');
$monthlySummary = $summaryModel->getMonthlySummary($currentMonth, 1);
$storeOneOrders = array_filter($orderRows, fn(array $o): bool => $o['store_id'] === 1 && str_starts_with((string)$o['created_at'], $currentMonth));
assertTest(
    "Aylık sipariş özeti kırtasiye bazında sayım ve tutarı toplar",
    $monthlySummary['total_orders_count'] === count($storeOneOrders)
        && abs($monthlySummary['total_revenue'] - array_sum(array_column($storeOneOrders, 'total_amount'))) < 0.001
        && $summaryModel->getMonthlySummary($currentMonth, 2)['total_orders_count'] === 0
);
$inMemoryData->orders[99] = ['id' => 99, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'İptal edildi', 'payment_method' => 'Kart (Demo)',
    'payment_status' => 'İade edildi', 'card_holder' => null, 'card_last4' => null, 'shipping_fee' => null, 'shipment_status' => null,
    'total_amount' => 1000.0, 'created_at' => date('Y-m-d 12:00:00'), 'items' => [['product_id' => 1, 'quantity' => 5, 'unit_price' => 200.0]]];
$dailyWithCancelled = $summaryModel->getDailySummary();
$topWithCancelled = array_column($summaryModel->getProductTotals(), 'total_sold_qty', 'product_id');
assertTest(
    "İptal edilen sipariş günlük/aylık ciroya ve en çok satanlara katılmaz",
    $dailyWithCancelled['total_orders_count'] === 2 && abs($dailyWithCancelled['total_revenue'] - 1050.0) < 0.001 &&
    ($topWithCancelled[1] ?? 0) == 1
);
assertTest(
    "Sipariş özetinde alan dışı alan yok (KDV, kargo, POS müşterisi, fiş no)",
    array_intersect(['tax_total', 'cargo_company', 'cargo_fee', 'receipt_no', 'customer_name', 'sale_type'], array_keys($orderRows[0])) === [] &&
    !in_array('Peşin Kasa Müşterisi', array_column($orderRows, 'student_name'), true) &&
    !class_exists('App\\Models\\Sale')
);
resetTestData();
// 10. Role Mapping & Fail-Closed Authentication
$roleModel = new Role();
assertTest("Bilinmeyen Rol Yetkisiz Kalır", $roleModel->findBySlug('unknown-role') === null);
$universityUpdated = $userModel->updateUniversity(3, 2);
assertTest(
    "Öğrenci üniversite seçimi profilinde saklanır",
    $universityUpdated && (int)($userModel->find(3)['university_id'] ?? 0) === 2 &&
    !$userModel->updateUniversity(1, 2)
);
$multiStoreManager = $userModel->storeUser([
    'email'         => 'cok-subeli@kampus.test',
    'password'      => 'Yonetici.2026',
    'role_id'       => 2,
    'first_name'    => 'Çok',
    'last_name'     => 'Şubeli',
    'store_ids'     => [2, 1],
]);
Auth::login($multiStoreManager);
assertTest(
    "Kırtasiye yöneticisi yalnızca atanmış şubeleri seçebilir",
    Auth::storeIds() === [1, 2]
        && Auth::resolveStoreId(2) === 2
        && Auth::resolveStoreId(3) === null
        && Auth::canAdjustStoreStock() && Auth::canAdjustStoreStock(2) && !Auth::canAdjustStoreStock(3)
);
$stockKadmin = new \App\Helpers\Actor('k1', 'kadmin', [1]);
$stockAdmin = new \App\Helpers\Actor('a1', 'admin');
$stockMember = new \App\Helpers\Actor('3', 'uye', [1]);
$stockControllerSrc = (string)file_get_contents(__DIR__ . '/../app/Controllers/StockController.php');
assertTest(
    "Stok giriş/çıkışı yetkisi tek yerde (StockService → Actor::canAdjustStock): yalnızca atanmış KAdmin; Genel Admin ve üye yapamaz",
    $stockKadmin->canAdjustStock(1) && !$stockKadmin->canAdjustStock(2) && !$stockKadmin->canAdjustStock(null) &&
    !$stockAdmin->canAdjustStock(1) && !$stockAdmin->canAdjustStock(null) && !$stockMember->canAdjustStock(1) &&
    substr_count($stockControllerSrc, 'canAdjustStock(') === 0 &&
    substr_count((string)file_get_contents(__DIR__ . '/../app/Services/StockService.php'), 'canAdjustStock(') === 1 &&
    !str_contains($stockControllerSrc, "requireRole('kadmin')") && !str_contains($stockControllerSrc, "requirePermission('stocks')")
);
Auth::login([
    'id'        => 999,
    'email'     => 'unknown@example.test',
    'role_slug' => 'unknown-role',
    'role_id'   => 1,
]);
assertTest("Bilinmeyen Rol Admin Yetkisi Alamaz", Auth::hasRole('uye') && !Auth::isAdmin() && !Auth::hasPermission('admin'));

// 11. Supabase Oturum Önbelleği
$supabaseClient = SupabaseClient::getInstance();
$supabaseClient->clearCache();
$baseUrlProperty = new ReflectionProperty(SupabaseClient::class, 'baseUrl');
$baseUrlProperty->setAccessible(true);
$baseUrlProperty->setValue($supabaseClient, 'http://127.0.0.1:1');

$cacheQuery = ['select' => 'universite_id,ad'];
$queryBuilder = new ReflectionMethod(SupabaseClient::class, 'buildQueryString');
$queryBuilder->setAccessible(true);
$cacheKey = 'universite:' . hash('sha256', $queryBuilder->invoke($supabaseClient, $cacheQuery));
$_SESSION['campusstock_supabase_select_cache'][$cacheKey] = [
    'expires_at' => time() + 60,
    'data'       => [['universite_id' => 999, 'ad' => 'Önbellek Testi']],
];
$cachedUniversities = $supabaseClient->select('universite', $cacheQuery, true, 60);
assertTest(
    "Sabit Supabase verisi oturum önbelleğinden okunur",
    ($cachedUniversities[0]['ad'] ?? '') === 'Önbellek Testi'
);

$supabaseClient->clearCache('universite');
assertTest(
    "Supabase önbelleği tablo bazında temizlenir",
    !isset($_SESSION['campusstock_supabase_select_cache'][$cacheKey])
);

$sessionCacheReader = new ReflectionMethod(SupabaseClient::class, 'getSessionCache');
$sessionCacheReader->setAccessible(true);
$_SESSION['campusstock_supabase_select_cache'][$cacheKey] = [
    'expires_at' => time() - 1,
    'data'       => [['universite_id' => 999, 'ad' => 'Süresi Dolmuş']],
];
assertTest(
    "Süresi dolan Supabase oturum verisi kullanılmaz",
    $sessionCacheReader->invoke($supabaseClient, $cacheKey) === null
);
$supabaseClient->clearCache();

// 12. Alan dışı kavramlar (Aşama 3): sahte ürün alanları ve müşteri cari hesabı yok
resetTestData();
$fakeProductKeys = ['code', 'barcode', 'unit', 'purchase_price', 'wholesale_price', 'tax_rate', 'min_stock', 'shelf_location'];
$phase3Products = (new Product())->getAll();
$leakedProductKeys = [];
foreach ($phase3Products as $p) {
    $leakedProductKeys = array_merge($leakedProductKeys, array_intersect($fakeProductKeys, array_keys($p)));
}
assertTest(
    "Ürün çıktısında uydurma alanlar yok (barkod, alış/toptan fiyat, KDV, raf, birim, kod, min stok)",
    $phase3Products !== [] && $leakedProductKeys === [],
    implode(', ', array_unique($leakedProductKeys))
);
assertTest(
    "Ürün sayısı sayfalamadan bağımsız (API'deki total sayfa boyutu değil, toplamdır)",
    (new Product())->count(['limit' => 2, 'offset' => 4]) === count($phase3Products) &&
    count((new Product())->getAll(['limit' => 2, 'offset' => 4])) === 2
);
// Üründe uydurma değer yok: stok satırı yoksa kırtasiye, kategori bulunamazsa kategori adı null.
$inMemoryData->products[500] = ['id' => 500, 'name' => 'Stoksuz Ürün', 'description' => '', 'image_url' => '', 'category_id' => 999];
$orphanProduct = (new Product())->find(500);
assertTest(
    "Ürün satırında uydurma değer yok (status, store_id 1, 'Genel Kırtasiye')",
    $orphanProduct !== null && !array_key_exists('status', $orphanProduct) &&
    $orphanProduct['store_id'] === null && $orphanProduct['category_name'] === null &&
    !array_key_exists('status', (new Product())->find(1) ?? ['status' => 1])
);
resetTestData();
// Kırtasiye ve üniversitede uydurma değer yok: bilinmeyen alan null döner.
$bareStore = (new Store())->create(['university_id' => 1, 'name' => 'Saatsiz Şube']);
$bareUniversity = (new University())->create(['name' => 'Adressiz Üniversite', 'city' => 'Sivas']);
assertTest(
    "Kırtasiye ve üniversitede uydurma alan yok (is_active, code, varsayılan saat); bilinmeyen alan null",
    !array_key_exists('is_active', $bareStore) && $bareStore['opens_at'] === null && $bareStore['closes_at'] === null &&
    $bareStore['address'] === null && $bareStore['phone'] === null && $bareStore['tax_number'] === null &&
    array_keys((new University())->find((int)$bareUniversity['id']) ?? []) === ['id', 'name', 'city', 'address', 'phone'] &&
    $bareUniversity['address'] === null && $bareUniversity['phone'] === null &&
    (new Store())->find(1)['opens_at'] !== null
);
resetTestData();
// Kategori yalnızca veritabanındaki alanları taşır; panel kartları uyarısız çizilir.
/**
 * Bir panel görünümünü üst bilgi, menü ve alt bilgi olmadan çizer.
 *
 * @param array<string, mixed> $vars
 * @return array{0: string, 1: list<string>} HTML ve PHP uyarıları
 */
function renderPanelView(string $view, array $vars): array
{
    $warnings = [];
    set_error_handler(function (int $no, string $msg) use (&$warnings): bool {
        $warnings[] = $msg;
        return true;
    });
    $viewFile = __DIR__ . '/../app/Views/' . $view . '.php';
    $code = preg_replace(
        "#<\?php include dirname\(__DIR__\) \. '/partials/[a-z]+\.php'; \?>|include dirname\(__DIR__\) \. '/partials/[a-z]+\.php';#",
        '',
        (string)file_get_contents($viewFile)
    );
    // Geçici dosyaya kopyalandığı için view'ın kendi partial'ları (__DIR__ . '/partials/...') asıl klasörden okunur.
    $code = str_replace('__DIR__', var_export(dirname((string)realpath($viewFile)), true), (string)$code);
    $tmp = tempnam(sys_get_temp_dir(), 'panelview');
    file_put_contents($tmp, $code);
    $html = (static function (string $__file, array $__vars): string {
        extract($__vars);
        ob_start();
        include $__file;
        return (string)ob_get_clean();
    })($tmp, $vars);
    unlink($tmp);
    restore_error_handler();
    return [$html, $warnings];
}

$categoryRows = (new Category())->getAll();
[, $categoryViewWarnings] = renderPanelView('category/index', ['categories' => $categoryRows]);
assertTest(
    "Kategori çıktısında uydurma alan yok (description, code, renk, simge); panel kartları uyarısız çizilir",
    $categoryRows !== [] && array_keys($categoryRows[0]) === ['id', 'name', 'slug', 'product_count'] &&
    $categoryViewWarnings === [],
    implode(' | ', $categoryViewWarnings)
);
// Aynı veri iki anahtarla gelmez: miktar current_stock, fiyat sale_price, görsel image_url.
$aliasProductKeys = ['quantity', 'unit_price', 'image_path'];
$leakedAliasKeys = array_intersect($aliasProductKeys, array_keys($phase3Products[0] ?? []));
assertTest(
    "Ürün çıktısında tekrar anahtar yok (quantity, unit_price, image_path)",
    $leakedAliasKeys === [] && array_key_exists('current_stock', $phase3Products[0]) &&
    array_key_exists('sale_price', $phase3Products[0]) && array_key_exists('image_url', $phase3Products[0]),
    implode(', ', $leakedAliasKeys)
);

$threshold = Product::CRITICAL_STOCK_THRESHOLD;
$expectedCriticalIds = [];
foreach ($phase3Products as $p) {
    if ((float)$p['current_stock'] <= $threshold) {
        $expectedCriticalIds[] = (int)$p['id'];
    }
}
$criticalIds = array_map(fn(array $p): int => (int)$p['id'], (new Product())->getCriticalStock(50));
sort($expectedCriticalIds);
sort($criticalIds);
assertTest(
    "Kritik stok filtresi tek sabit eşiği kullanır",
    $expectedCriticalIds !== [] && $criticalIds === $expectedCriticalIds &&
    (new Product())->getCriticalStockCount() === count($expectedCriticalIds)
);
// Dashboard kritik stok sayısı listedeki 10 satırlık sınırla kesilmemeli
$criticalModel = new Product();
for ($i = 0; $i < 12; $i++) {
    $criticalModel->create(['name' => 'Kritik Test ' . $i, 'category_id' => 1, 'sale_price' => 5, 'current_stock' => 0, 'store_id' => 1]);
}
$allCriticalCount = $criticalModel->getCriticalStockCount();
assertTest(
    "Kritik stok sayısı listenin 10 satırlık sınırından bağımsız hesaplanır",
    count($criticalModel->getCriticalStock(10)) === 10 && $allCriticalCount > 10 &&
    $allCriticalCount === count($expectedCriticalIds) + 12,
    "Sayı: {$allCriticalCount}"
);
resetTestData();

$inventoryProducts = (new Product())->getAll();
$expectedInventoryValue = array_sum(array_map(fn(array $p): float => (float)$p['current_stock'] * (float)$p['sale_price'], $inventoryProducts));
assertTest(
    "Envanter değeri her stok satırının kendi fiyatıyla hesaplanır",
    abs((new Product())->getInventoryValue() - $expectedInventoryValue) < 0.001 &&
    (new Product())->getInventoryValue(2) === 0.0
);

$idRule = fn(mixed $value): bool => !\App\Helpers\Validator::make(['id' => $value], ['id' => 'required|id'])->fails();
assertTest(
    "Validator id kuralı pozitif tam sayı ve UUID kabul eder; dizi, sıfır ve rastgele metni reddeder",
    $idRule('5') && $idRule('3f2b8c1e-9a4d-4e2b-8c6f-1a2b3c4d5e6f') &&
    !$idRule(['1']) && !$idRule('0') && !$idRule('abc') && !$idRule('1 OR 1=1') && !$idRule(null)
);

$labelsOk = true;
foreach ($phase3Products as $p) {
    $stock = (float)$p['current_stock'];
    $expected = $stock <= 0 ? 'Tükendi' : ($stock <= $threshold ? 'Kritik' : 'Yeterli');
    $labelsOk = $labelsOk && $p['stock_status_label'] === $expected;
}
assertTest("Stok durumu etiketi kritik eşiğe göre hesaplanır", $labelsOk);

$movementId = (new StockMovement())->record(['product_id' => 1, 'store_id' => 1, 'movement_type' => 'adjustment', 'quantity' => 1]);
$recordedMovement = array_column((new StockMovement())->getAll(['product_id' => 1, 'store_id' => 1]), null, 'id')[(int)$movementId] ?? null;
assertTest(
    "Stok hareketinde alış maliyeti (unit_cost) tutulmaz",
    $recordedMovement !== null && !array_key_exists('unit_cost', $recordedMovement)
);

$memberModel = new \App\Models\Customer();
$members = $memberModel->getAll();
$expectedMemberKeys = ['id', 'first_name', 'last_name', 'university_id', 'university_name', 'email', 'phone', 'city', 'district', 'neighborhood', 'street', 'zip_code'];
$memberKeysOk = $members !== [];
foreach ($members as $m) {
    $memberKeysOk = $memberKeysOk && array_keys($m) === $expectedMemberKeys;
}
assertTest("Üye çıktısında cari hesap alanları yok (bakiye, kredi limiti, iskonto, müşteri türü)", $memberKeysOk);
assertTest(
    "Üye üniversite adı gerçek üniversite kaydından gelir",
    ($members[0]['university_name'] ?? null) === (new University())->find(1)['name']
);
assertTest(
    "Üye araması üniversite adında da çalışır, find() üyeyi döndürür",
    count($memberModel->getAll(['search' => 'teknik'])) === count($members) &&
    $memberModel->getAll(['search' => 'zeynep'])[0]['last_name'] === 'Yılmaz' &&
    ($memberModel->find(4)['first_name'] ?? null) === 'Zeynep' &&
    $memberModel->find(999) === null
);
assertTest(
    "Üye araması Türkçe İ harfini doğru eşler (istanbul → İstanbul)",
    count($memberModel->getAll(['search' => 'istanbul'])) === count($members) &&
    count($memberModel->getAll(['search' => 'İSTANBUL'])) === count($members)
);
assertTest(
    "Cari bakiye ve panelden müşteri ekleme metotları kaldırıldı",
    !method_exists(\App\Models\Customer::class, 'adjustBalance') &&
    !method_exists(\App\Models\Customer::class, 'create') &&
    !method_exists(\App\Controllers\CustomerController::class, 'handlePayment') &&
    !method_exists(\App\Controllers\CustomerController::class, 'store') &&
    !method_exists(\App\Controllers\Api\CustomerApiController::class, 'payment') &&
    !method_exists(\App\Controllers\Api\CustomerApiController::class, 'store')
);

require_once dirname(__DIR__) . '/routes/web.php';
$registeredRoutes = array_map(
    fn(array $r): string => $r['method'] . ' ' . $r['path'],
    \App\Config\Router::getRoutes()
);
$removedRoutes = ['POST /customers/store', 'POST /customers/payment', 'POST /api/v1/customers', 'POST /api/v1/customers/{id}/payment'];
assertTest(
    "Tahsilat ve müşteri ekleme rotaları kayıtlı değil, üye listesi rotaları duruyor",
    array_intersect($removedRoutes, $registeredRoutes) === [] &&
    in_array('GET /customers', $registeredRoutes, true) &&
    in_array('GET /api/v1/customers', $registeredRoutes, true) &&
    in_array('GET /api/v1/customers/{id}', $registeredRoutes, true)
);

// 13. Aşama 4: sipariş bazlı iade ve sipariş durum geçişleri
resetTestData();

/** Testler için bellek içi sipariş kaynağı (ortak test verisine dokunmaz). */
final class InMemoryOrderForTests extends \App\Models\Order
{
    /** @var list<array{0:int, 1:\App\Enums\OrderStatus, 2:?string}> */
    public array $changes = [];

    public function __construct(public array $orders)
    {
    }

    public function findById(int $id): ?array
    {
        return $this->orders[$id] ?? null;
    }

    public function changeStatus(int $id, \App\Enums\OrderStatus $next, ?string $managerId): void
    {
        $this->orders[$id]['order_status'] = $next->value;
        $this->changes[] = [$id, $next, $managerId];
    }
}

function expectDomainError(callable $fn, int $code, ?string $message = null): bool
{
    try {
        $fn();
    } catch (DomainException $e) {
        return $e->getCode() === $code && ($message === null || $e->getMessage() === $message);
    }
    return false;
}

$returnOrders = new InMemoryOrderForTests([
    10 => ['id' => 10, 'student_id' => '3', 'student_full_name' => 'Ali Kaya', 'store_id' => 1, 'order_status' => 'Teslim edildi',
           'items' => [['product_id' => 1, 'quantity' => 2, 'unit_price' => 185.0, 'product_name' => 'Kalem'],
                       ['product_id' => 3, 'quantity' => 1, 'unit_price' => 115.0, 'product_name' => 'Defter']]],
    11 => ['id' => 11, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'Hazırlanıyor',
           'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 185.0]]],
    12 => ['id' => 12, 'student_id' => '99', 'store_id' => 1, 'order_status' => 'Teslim edildi',
           'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 185.0]]],
    13 => ['id' => 13, 'student_id' => '3', 'store_id' => 2, 'order_status' => 'Teslim edildi',
           'items' => [['product_id' => 4, 'quantity' => 1, 'unit_price' => 175.0]]],
]);
// İade deposu tutarı ve kırtasiyeyi veritabanındaki siparişten okur: sahte siparişler bellek içi veriye de yazılır.
foreach ($returnOrders->orders as $fakeOrderId => $fakeOrder) {
    $inMemoryData->orders[$fakeOrderId] = [
        'id' => $fakeOrderId, 'student_id' => $fakeOrder['student_id'], 'store_id' => $fakeOrder['store_id'],
        'order_status' => $fakeOrder['order_status'], 'payment_method' => 'Gel-Al (Teslimde)', 'payment_status' => 'Bekliyor',
        'card_holder' => null, 'card_last4' => null, 'shipping_fee' => null, 'shipment_status' => null,
        'total_amount' => array_sum(array_map(fn(array $i): float => $i['quantity'] * $i['unit_price'], $fakeOrder['items'])),
        'created_at' => date('Y-m-d H:i:s'),
        'items' => array_map(fn(array $i): array => ['product_id' => $i['product_id'], 'quantity' => $i['quantity'], 'unit_price' => $i['unit_price']], $fakeOrder['items']),
    ];
}
$returnService = new \App\Services\ReturnService(new \App\Models\ReturnRequest(), $returnOrders);
$studentActor = new \App\Helpers\Actor('3', 'uye');
$otherStudent = new \App\Helpers\Actor('99', 'uye');
$kadminActor = new \App\Helpers\Actor('2', 'kadmin', [1]);
$otherKadmin = new \App\Helpers\Actor('7', 'kadmin', [2]);
$adminActor = new \App\Helpers\Actor('1', 'admin');

$newReturnId = $returnService->createRequest($studentActor, 10, 1, '  Kalem ucu kırık geldi  ');
$createdReturn = (new \App\Models\ReturnRequest())->findById($newReturnId);
$createdRow = array_values(array_filter((new \App\Models\ReturnRequest())->getAll(), fn(array $r): bool => $r['id'] === $newReturnId))[0] ?? [];
assertTest(
    "Öğrenci kendi teslim edilmiş siparişindeki satır için iade talebi açar (satırın tamamı)",
    $createdReturn !== null && $createdReturn['status'] === 'Talep edildi' && $createdReturn['store_id'] === 1 &&
    abs((float)($createdRow['return_amount'] ?? 0) - 370.0) < 0.001 && ($createdRow['reason'] ?? '') === 'Kalem ucu kırık geldi'
);
assertTest(
    "Öğrenci başkasının siparişine iade açamaz (sipariş bulunamadı, 404)",
    expectDomainError(fn() => $returnService->createRequest($studentActor, 12, 1, 'Deneme'), 404) &&
    expectDomainError(fn() => $returnService->createRequest($otherStudent, 10, 3, 'Deneme'), 404)
);
assertTest(
    "Teslim edilmemiş siparişe iade açılamaz",
    expectDomainError(fn() => $returnService->createRequest($studentActor, 11, 1, 'Deneme'), 422)
);
assertTest(
    "Siparişte olmayan ürüne ve olmayan siparişe iade açılamaz",
    expectDomainError(fn() => $returnService->createRequest($studentActor, 10, 9, 'Deneme'), 404) &&
    expectDomainError(fn() => $returnService->createRequest($studentActor, 999, 1, 'Deneme'), 404)
);
assertTest(
    "Aynı satır için ikinci iade talebi açılamaz",
    expectDomainError(fn() => $returnService->createRequest($studentActor, 10, 1, 'Tekrar'), 422)
);
assertTest(
    "İade nedeni boş veya 500 karakterden uzun olamaz",
    expectDomainError(fn() => $returnService->createRequest($studentActor, 10, 3, '   '), 422) &&
    expectDomainError(fn() => $returnService->createRequest($studentActor, 10, 3, str_repeat('a', 501)), 422)
);
assertTest(
    "Yönetici hesabı öğrenci adına iade talebi açamaz",
    expectDomainError(fn() => $returnService->createRequest($kadminActor, 10, 3, 'Deneme'), 403)
);
assertTest(
    "Öğrencinin siparişlerindeki iade durumları sipariş ve ürün bazında döner",
    ($returnService->statusesForOrders([['id' => 10], ['id' => 11]])[10][1] ?? null) === 'Talep edildi' &&
    !isset($returnService->statusesForOrders([['id' => 11]])[11])
);

$stockBefore = (float)(new Product())->find(1)['current_stock'];
assertTest(
    "Başka kırtasiyenin KAdmin'i ve öğrenci iadeyi onaylayamaz",
    expectDomainError(fn() => $returnService->approve($otherKadmin, $newReturnId), 404) &&
    expectDomainError(fn() => $returnService->approve($studentActor, $newReturnId), 403) &&
    (float)(new Product())->find(1)['current_stock'] === $stockBefore
);
$returnService->decide($kadminActor, $newReturnId, 'Onaylandı');
$stockAfter = (float)(new Product())->find(1)['current_stock'];
assertTest(
    "KAdmin kendi kırtasiyesinin iadesini onaylar; satırın tamamı stoğa eklenir",
    (new \App\Models\ReturnRequest())->findById($newReturnId)['status'] === 'Onaylandı' && $stockAfter === $stockBefore + 2,
    "Stok: {$stockBefore} → {$stockAfter}"
);
assertTest(
    "Onaylanmış iade ikinci kez onaylanamaz veya reddedilemez; stok bir kez artar",
    expectDomainError(fn() => $returnService->approve($kadminActor, $newReturnId), 422) &&
    expectDomainError(fn() => $returnService->reject($adminActor, $newReturnId), 422) &&
    (float)(new Product())->find(1)['current_stock'] === $stockAfter
);

$rejectId = $returnService->createRequest($studentActor, 10, 3, 'Vazgeçtim');
$defterStock = (float)(new Product())->find(3)['current_stock'];
$returnService->decide($adminActor, $rejectId, 'Reddedildi');
assertTest(
    "Reddedilen iade stoğu değiştirmez ve aynı satıra yeniden talep açılamaz",
    (new \App\Models\ReturnRequest())->findById($rejectId)['status'] === 'Reddedildi' &&
    (float)(new Product())->find(3)['current_stock'] === $defterStock &&
    expectDomainError(fn() => $returnService->createRequest($studentActor, 10, 3, 'Tekrar'), 422)
);
assertTest(
    "Panelden yalnızca Onaylandı veya Reddedildi kararı verilebilir",
    expectDomainError(fn() => $returnService->decide($adminActor, $rejectId, 'Tamamlandı'), 422) &&
    expectDomainError(fn() => $returnService->decide($adminActor, $rejectId, 'Beklemede'), 422)
);

// Sipariş durum geçişleri
$statusService = new \App\Services\OrderStatusService($returnOrders);
$statusService->changeStatus($kadminActor, 11, 'Teslim edildi');
assertTest(
    "KAdmin kendi kırtasiyesinin siparişini Hazırlanıyor → Teslim edildi yapar",
    $returnOrders->orders[11]['order_status'] === 'Teslim edildi' &&
    end($returnOrders->changes) == [11, \App\Enums\OrderStatus::Delivered, '2']
);
$changesBefore = count($returnOrders->changes);
assertTest(
    "Geçersiz geçiş reddedilir (Teslim edildi → Hazırlanıyor, Teslim edildi → İptal edildi)",
    expectDomainError(fn() => $statusService->changeStatus($kadminActor, 11, 'Hazırlanıyor'), 422) &&
    expectDomainError(fn() => $statusService->changeStatus($kadminActor, 11, 'İptal edildi'), 422) &&
    count($returnOrders->changes) === $changesBefore
);
assertTest(
    "KAdmin başka kırtasiyenin siparişini değiştiremez; öğrenci hiç değiştiremez",
    expectDomainError(fn() => $statusService->changeStatus($kadminActor, 13, 'İptal edildi'), 404) &&
    expectDomainError(fn() => $statusService->changeStatus($studentActor, 11, 'Teslim edildi'), 403) &&
    count($returnOrders->changes) === $changesBefore
);
assertTest(
    "Tanımsız durum metni reddedilir (eski 'delivered' / 'Teslim Edildi' dahil)",
    expectDomainError(fn() => $statusService->changeStatus($adminActor, 12, 'delivered'), 422) &&
    expectDomainError(fn() => $statusService->changeStatus($adminActor, 12, 'Teslim Edildi'), 422)
);
$returnOrders->orders[14] = ['id' => 14, 'student_id' => '3', 'store_id' => 2, 'order_status' => 'Hazırlanıyor', 'delivery_type' => 'shipping', 'items' => []];
$statusService->changeStatus($adminActor, 14, 'Kargoya verildi');
assertTest(
    "Genel Admin her kırtasiyenin siparişini değiştirir; RPC'ye yönetici kimliği gönderilmez",
    end($returnOrders->changes) == [14, \App\Enums\OrderStatus::Shipped, null]
);

$sqlFile = file_get_contents(dirname(__DIR__) . '/database/supabase/007_order_status_and_returns.sql');
preg_match_all("/when '([^']+)'\s+then p_yeni_durum (?:in \(([^)]*)\)|= '([^']+)')/u", $sqlFile, $sqlRules, PREG_SET_ORDER);
$sqlTransitions = [];
foreach ($sqlRules as $rule) {
    $targets = isset($rule[3]) && $rule[3] !== '' ? [$rule[3]] : array_map(fn(string $t): string => trim($t, " '"), explode(',', $rule[2]));
    sort($targets);
    $sqlTransitions[$rule[1]] = $targets;
}
$phpTransitions = [];
foreach (\App\Enums\OrderStatus::cases() as $case) {
    if (!$case->isFinal()) {
        $targets = array_map(fn(\App\Enums\OrderStatus $c): string => $c->value, $case->allowedNext());
        sort($targets);
        $phpTransitions[$case->value] = $targets;
    }
}
ksort($sqlTransitions);
ksort($phpTransitions);
assertTest(
    "PHP'deki sipariş geçişleri 007 betiğindeki SQL fonksiyonuyla aynı",
    $sqlTransitions !== [] && $sqlTransitions === $phpTransitions
);

$renderReturnItem = function (array $order, array $item, ?string $returnStatus): string {
    ob_start();
    include dirname(__DIR__) . '/app/Views/account/partials/return-item.php';
    return (string)ob_get_clean();
};
$csrfToken = Csrf::token();
$formHtml = $renderReturnItem(['id' => 10], ['product_id' => 1, 'product_name' => 'Kalem', 'quantity' => 2, 'line_total' => 370], null);
assertTest(
    "İade talebi formu CSRF alanı, ürün kimliği ve etiketli neden alanı içerir",
    str_contains($formHtml, 'name="_csrf_token" value="' . $csrfToken . '"') &&
    str_contains($formHtml, 'account/orders/10/returns') &&
    str_contains($formHtml, 'name="product_id" value="1"') &&
    str_contains($formHtml, '<label for="return-reason-10-1"') && str_contains($formHtml, 'id="return-reason-10-1"')
);
$statusHtml = $renderReturnItem(['id' => 10], ['product_id' => 1, 'product_name' => 'Kalem', 'quantity' => 2, 'line_total' => 370], 'Talep edildi');
assertTest(
    "İade talebi açılmış satırda buton yerine iade durumu gösterilir",
    str_contains($statusHtml, 'İade: Talep edildi') && !str_contains($statusHtml, '<form') && !str_contains($statusHtml, 'İade talebi</summary>')
);
$phase4Routes = array_map(fn(array $r): string => $r['method'] . ' ' . $r['path'], \App\Config\Router::getRoutes());
assertTest(
    "İade talebi rotaları kayıtlı (web formu ve API)",
    in_array('POST /account/orders/{id}/returns', $phase4Routes, true) &&
    in_array('POST /api/v1/orders/{id}/returns', $phase4Routes, true) &&
    in_array('POST /returns/status', $phase4Routes, true)
);

assertTest(
    "POS kaldırıldı: sınıflar ve rotalar yok, Siparişler ekranı rotaları kayıtlı",
    !class_exists(\App\Services\PosService::class) && !class_exists(\App\Controllers\PosController::class) &&
    !class_exists(\App\Controllers\SaleController::class) && !class_exists(\App\Controllers\Api\PosApiController::class) &&
    array_filter($phase4Routes, fn(string $r): bool => str_contains($r, "/pos") || str_contains($r, " /sales")) === [] &&
    in_array("GET /orders", $phase4Routes, true) && in_array("GET /orders/detail", $phase4Routes, true) &&
    in_array("POST /orders/status", $phase4Routes, true)
);
// --- 4. aşama code-review düzeltmeleri ---
$authVersion = (new ReflectionClassConstant(\App\Helpers\Auth::class, 'SESSION_VERSION'))->getValue();
$savedSession = $_SESSION ?? [];
$savedGet = $_GET;
$_SESSION['user'] = ['id' => 'admin-test', 'role_slug' => 'admin', 'auth_version' => $authVersion];
$_GET = ['store_id' => '2'];
$orderControllerRef = new ReflectionClass(\App\Controllers\OrderController::class);
$resolveStore = $orderControllerRef->getMethod('resolveStoreId');
$adminFiltered = $resolveStore->invoke($orderControllerRef->newInstanceWithoutConstructor());
$_GET = [];
$adminUnfiltered = $resolveStore->invoke($orderControllerRef->newInstanceWithoutConstructor());
$_SESSION = $savedSession;
$_GET = $savedGet;
assertTest(
    "Genel Admin /orders?store_id=2 bağlantısında yalnızca o kırtasiyeye süzülür, parametresizse hepsini görür",
    $adminFiltered === 2 && $adminUnfiltered === null
);

$returnControllerSrc = file_get_contents(__DIR__ . '/../app/Controllers/ReturnController.php');
$chunkSize = \App\Services\SupabaseClient::IN_CHUNK_SIZE;
assertTest(
    "İade kararı yetkisi serviste (Actor::canManageOrders) aranır, controller'da herkese kapalı kontrol yok; in.() sorguları parçalanır",
    !str_contains($returnControllerSrc, 'canWriteManagementData') &&
    str_contains((string)file_get_contents(__DIR__ . '/../app/Services/ReturnService.php'), '$actor->canManageOrders(') &&
    method_exists(\App\Services\SupabaseClient::class, 'selectIn') && $chunkSize <= 100
);

// --- 4b. Merkezi CSRF koruması (CsrfGuard + Router) ---
$csrfGuard = \App\Helpers\CsrfGuard::class;
$savedCsrfSession = $_SESSION ?? [];
$goodToken = \App\Helpers\Csrf::token();
$acceptBearer = fn(string $t): bool => $t === 'gecerli-token';

assertTest(
    "CSRF: güvenli yöntemler (GET/HEAD/OPTIONS) belirteçsiz geçer",
    $csrfGuard::allows('GET', '/products', [], []) && $csrfGuard::allows('HEAD', '/products', [], []) &&
    $csrfGuard::allows('OPTIONS', '/api/v1/orders', [], [])
);
assertTest(
    "CSRF: belirteçsiz ve yanlış belirteçli POST reddedilir",
    !$csrfGuard::allows('POST', '/categories/store', [], []) &&
    !$csrfGuard::allows('POST', '/categories/store', [], ['_csrf_token' => 'yanlis']) &&
    !$csrfGuard::allows('POST', '/categories/store', ['HTTP_X_CSRF_TOKEN' => 'yanlis'], []) &&
    !$csrfGuard::allows('POST', '/categories/store', [], ['_csrf_token' => ['dizi']])
);
assertTest(
    "CSRF: doğru belirteç form alanıyla veya X-CSRF-Token başlığıyla kabul edilir",
    $csrfGuard::allows('POST', '/categories/store', [], ['_csrf_token' => $goodToken]) &&
    $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_X_CSRF_TOKEN' => $goodToken], [])
);
assertTest(
    "CSRF: PUT, PATCH ve DELETE de (form _method ile gelse bile) doğrulanır",
    !$csrfGuard::allows('PUT', '/api/v1/categories/{id}', [], []) &&
    !$csrfGuard::allows('PATCH', '/api/v1/categories/{id}', [], []) &&
    !$csrfGuard::allows('DELETE', '/api/v1/categories/{id}', [], ['_method' => 'DELETE']) &&
    $csrfGuard::allows('DELETE', '/api/v1/categories/{id}', [], ['_csrf_token' => $goodToken])
);
assertTest(
    "CSRF: yalnızca geçerli Bearer token ile gelen API isteği muaf; geçersiz token veya web rotası muaf değil",
    $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer gecerli-token'], [], $acceptBearer) &&
    !$csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer sahte'], [], $acceptBearer) &&
    $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer sahte', 'HTTP_X_CSRF_TOKEN' => $goodToken], [], $acceptBearer) &&
    !$csrfGuard::allows('POST', '/categories/store', ['HTTP_AUTHORIZATION' => 'Bearer gecerli-token'], [], $acceptBearer)
);
$_SESSION = [];
assertTest(
    "CSRF: oturumda belirteç yokken hiçbir belirteç kabul edilmez",
    !$csrfGuard::allows('POST', '/categories/store', [], ['_csrf_token' => $goodToken])
);
$_SESSION = $savedCsrfSession;

$unprotected = [];
foreach (\App\Config\Router::getRoutes() as $route) {
    if ($csrfGuard::requiresCheck($route['method']) && $csrfGuard::allows($route['method'], $route['path'], [], [])) {
        $unprotected[] = $route['method'] . ' ' . $route['path'];
    }
}
assertTest(
    "CSRF: durum değiştiren tüm rotalar korunur; muafiyetler yalnızca API girişi ve token yenileme",
    $unprotected === ['POST /api/v1/auth/login', 'POST /api/v1/auth/refresh'] &&
    $csrfGuard::EXEMPT_ROUTES === ['POST /api/v1/auth/login', 'POST /api/v1/auth/refresh']
);

$routerSrc = file_get_contents(__DIR__ . '/../app/Config/Router.php');
$perControllerChecks = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app/Controllers', FilesystemIterator::SKIP_DOTS)) as $file) {
    if (str_contains((string)file_get_contents($file->getPathname()), 'Csrf::verify')) {
        $perControllerChecks[] = $file->getFilename();
    }
}
$formsWithoutToken = [];
$postFormTotal = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app/Views', FilesystemIterator::SKIP_DOTS)) as $file) {
    // Her POST formu ayrı ayrı: açılış etiketinden </form>'a kadar Csrf::field() olmalı (tırnak ve satır sonu fark etmez).
    // PHP etiketi kendi kapanış işaretini aşamaz; aşsaydı aynı dosyadaki bir GET formu geri izleme sınırını
    // doldurur ve preg_match_all false döndürüp dosyayı sessizce atlardı.
    $postFormCount = preg_match_all('/<form\b(?:<\?(?:(?!\?>).)*+\?>|[^>])*?method\s*=\s*["\']?post\b.*?<\/form>/is', (string)file_get_contents($file->getPathname()), $postForms);
    if ($postFormCount === false) {
        $formsWithoutToken[] = $file->getFilename() . ' (taranamadı: ' . preg_last_error_msg() . ')';
        continue;
    }
    $postFormTotal += $postFormCount;
    foreach ($postForms[0] as $i => $formHtml) {
        if (!str_contains($formHtml, 'Csrf::field()')) {
            $formsWithoutToken[] = $file->getFilename() . '#' . ($i + 1);
        }
    }
}
$authApiSrc = (string)file_get_contents(__DIR__ . '/../app/Controllers/Api/AuthApiController.php');
preg_match('/public function login\(\).*?\n    \}\n/s', $authApiSrc, $loginBody);
assertTest(
    "CSRF: Router merkezi kontrolü çağırır, controller'larda tekil kontrol kalmadı, her POST formunda belirteç var",
    str_contains($routerSrc, 'CsrfGuard::allows(') && $perControllerChecks === [] && $formsWithoutToken === [] && $postFormTotal >= 18,
    implode(', ', $formsWithoutToken) . ' (POST formu: ' . $postFormTotal . ')'
);
assertTest(
    "CSRF: Bearer token korumayla controller'da aynı okunur (Apache başlık yedeği, büyük/küçük harf, ek boşluk)",
    $csrfGuard::bearerToken(['HTTP_AUTHORIZATION' => 'Bearer abc']) === 'abc' &&
    $csrfGuard::bearerToken(['REDIRECT_HTTP_AUTHORIZATION' => 'bearer abc ']) === 'abc' &&
    $csrfGuard::bearerToken([], ['authorization' => 'Bearer xyz']) === 'xyz' &&
    $csrfGuard::bearerToken([], []) === null && $csrfGuard::bearerToken(['HTTP_AUTHORIZATION' => 'Basic abc']) === null &&
    str_contains((string)file_get_contents(__DIR__ . '/../app/Controllers/Api/BaseApiController.php'), 'CsrfGuard::bearerToken($_SERVER)')
);
assertTest(
    "CSRF: _method yalnızca PUT/PATCH/DELETE'e çevirir (GET ile atlatılamaz); geri dönüş bağlantısı başka siteye gitmez",
    preg_match("/in_array\(strtoupper\(\\\$override\), \['PUT', 'PATCH', 'DELETE'\], true\)/", $routerSrc) === 1 &&
    $csrfGuard::sameOriginReferer(['HTTP_HOST' => 'kampus.test', 'HTTP_REFERER' => 'http://kampus.test/products?x=1']) === '/products?x=1' &&
    $csrfGuard::sameOriginReferer(['HTTP_HOST' => 'kampus.test', 'HTTP_REFERER' => 'http://kampus.test//kotu.example/p']) === base_url('/') &&
    $csrfGuard::sameOriginReferer(['HTTP_HOST' => 'kampus.test', 'HTTP_REFERER' => 'http://kotu.example/p']) === base_url('/')
);
$getRoutes = array_values(array_filter(\App\Config\Router::getRoutes(), fn(array $r): bool => $r['method'] === 'GET'));
$getLogout = array_values(array_filter($getRoutes, fn(array $r): bool => $r['path'] === '/logout'))[0] ?? null;
$getLogoutSrc = '';
if ($getLogout !== null && $getLogout['handler'] instanceof Closure) {
    $closureRef = new ReflectionFunction($getLogout['handler']);
    $routeLines = file($closureRef->getFileName());
    $getLogoutSrc = implode('', array_slice($routeLines, $closureRef->getStartLine() - 1, $closureRef->getEndLine() - $closureRef->getStartLine() + 1));
}
$stateChangingGet = array_filter($getRoutes, fn(array $r): bool => is_array($r['handler']) &&
    preg_match('/^(delete|destroy|remove|store|update|approve|reject|logout|install|setup|cancel)(?![a-z])/', $r['handler'][1]) === 1);
$logoutLinks = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app/Views', FilesystemIterator::SKIP_DOTS)) as $file) {
    if (preg_match("/href=\"<\?= *(e\()?base_url\('logout'\)/", (string)file_get_contents($file->getPathname()))) {
        $logoutLinks[] = $file->getFilename();
    }
}
$allRouteKeys = array_map(fn(array $r): string => $r['method'] . ' ' . $r['path'], \App\Config\Router::getRoutes());
assertTest(
    "GET durum değiştirmez: çıkış POST /logout (CSRF), GET /logout yalnızca yönlendirir, /setup kaldırıldı, çıkış bağlantısı kalmadı",
    in_array('POST /logout', $allRouteKeys, true) &&
    str_contains($getLogoutSrc, "redirect('/login')") && !str_contains($getLogoutSrc, 'logout(') &&
    !in_array('GET /setup', $allRouteKeys, true) &&
    $stateChangingGet === [] && $logoutLinks === [] &&
    !$csrfGuard::allows('POST', '/logout', [], [])
);
assertTest(
    "CSRF: header meta etiketi basar; muaf API girişi oturum açmaz",
    str_contains((string)file_get_contents(__DIR__ . '/../app/Views/partials/header.php'), '<meta name="csrf-token"') &&
    isset($loginBody[0]) && !str_contains($loginBody[0], 'Auth::login(')
);

// --- 5. aşama: API girişi Supabase Auth oturum token'ıyla (BearerAuth + ApiAuthService) ---

/** Testler için sahte Supabase Auth: token'lar bellekte, yenileme token'ı tek kullanımlık. */
final class FakeAuthServerForTests implements \App\Services\AuthServer
{
    public int $getUserCalls = 0;
    public int $signInCalls = 0;
    public bool $failNetwork = false;
    /** @var array<string, array<string, mixed>> erişim token'ı => Auth kullanıcısı */
    private array $sessions = [];
    /** @var array<string, array<string, mixed>> yenileme token'ı => Auth kullanıcısı */
    private array $refreshTokens = [];

    public function __construct(private array $accounts) {}

    public static function jwt(int $exp): string
    {
        $b64 = fn(array $d): string => rtrim(strtr(base64_encode(json_encode($d)), '+/', '-_'), '=');
        return $b64(['alg' => 'HS256', 'typ' => 'JWT']) . '.' . $b64(['exp' => $exp, 'jti' => bin2hex(random_bytes(4))]) . '.imza';
    }

    public function signInWithPassword(string $email, string $password): ?array
    {
        $this->signInCalls++;
        $account = $this->accounts[$email] ?? null;
        return $account !== null && $account['password'] === $password ? $this->newSession($account['user']) : null;
    }

    public function refreshSession(string $refreshToken): ?array
    {
        $user = $this->refreshTokens[$refreshToken] ?? null;
        unset($this->refreshTokens[$refreshToken]);
        return $user === null ? null : $this->newSession($user);
    }

    public function getUser(string $accessToken): ?array
    {
        $this->getUserCalls++;
        if ($this->failNetwork) {
            throw new RuntimeException('Supabase bağlantı hatası: zaman aşımı');
        }
        return $this->sessions[$accessToken] ?? null;
    }

    public function signOut(string $accessToken): void
    {
        unset($this->sessions[$accessToken]);
    }

    /** @var list<array{token: string, email: string}> */
    public array $emailUpdates = [];

    public function updateEmail(string $accessToken, string $newEmail): bool
    {
        if (!isset($this->sessions[$accessToken]) || $newEmail === 'alinmis@example.com') {
            return false;
        }
        $this->emailUpdates[] = ['token' => $accessToken, 'email' => $newEmail];
        return true;
    }

    private function newSession(array $user): array
    {
        $access = self::jwt(time() + 3600);
        $refresh = 'yenile-' . bin2hex(random_bytes(6));
        $this->sessions[$access] = $user;
        $this->refreshTokens[$refresh] = $user;
        return ['access_token' => $access, 'refresh_token' => $refresh, 'expires_in' => 3600, 'expires_at' => time() + 3600, 'user' => $user];
    }
}

resetTestData();
$savedApiSession = $_SESSION ?? [];
$apiCsrfToken = \App\Helpers\Csrf::token();
$bearerAuth = \App\Services\BearerAuth::class;

$authApiSrc = (string)file_get_contents(__DIR__ . '/../app/Controllers/Api/AuthApiController.php');
$baseApiSrc = (string)file_get_contents(__DIR__ . '/../app/Controllers/Api/BaseApiController.php');
assertTest(
    "Bearer girişinde yerel mod yolu yok: kimlik sunucusu her zaman Supabase Auth, 503 dalı kaldırıldı",
    !defined($bearerAuth . '::DISABLED') && !defined($bearerAuth . '::MESSAGE_DISABLED') &&
    !method_exists($bearerAuth, 'isAvailable') && !method_exists(\App\Services\ApiAuthService::class, 'isAvailable') &&
    !method_exists(\App\Controllers\Api\BaseApiController::class, 'requireApiAuthAvailable') &&
    !str_contains($authApiSrc, 'requireApiAuthAvailable') && !str_contains($baseApiSrc, '503') &&
    (new ReflectionMethod($bearerAuth, 'server'))->getReturnType()?->allowsNull() === false
);

// Supabase modu (sahte Auth sunucusu)
$fakeAuth = new FakeAuthServerForTests([
    'ogrenci@kampus.test' => ['password' => 'Dogru.123', 'user' => ['id' => '3', 'email' => 'ogrenci@kampus.test']],
]);
$bearerAuth::useServer($fakeAuth);
$apiAuth = \App\Services\ApiAuthService::fromEnvironment();

$login = $apiAuth->login('ogrenci@kampus.test', 'Dogru.123');
$wrongPassword = $apiAuth->login('ogrenci@kampus.test', 'yanlis');
$callsBefore = $fakeAuth->signInCalls;
$notEmail = $apiAuth->login('ogrenci', 'Dogru.123');
assertTest(
    "API girişi: doğru şifre Supabase oturum token'ı, yenileme token'ı ve kullanıcıyı döndürür; yanlış şifre ve kullanıcı adı reddedilir",
    is_array($login) && $login['token_type'] === 'Bearer' && $bearerAuth::isUnexpiredJwt($login['token'], time()) &&
    str_starts_with($login['refresh_token'], 'yenile-') && $login['expires_in'] === 3600 &&
    DateTimeImmutable::createFromFormat(DATE_ATOM, $login['expires_at']) !== false &&
    (string)$login['user']['id'] === '3' && $login['user']['email'] === 'ogrenci@kampus.test' &&
    !array_key_exists('password_hash', $login['user']) &&
    $wrongPassword === null && $notEmail === null && $fakeAuth->signInCalls === $callsBefore
);
// Kullanıcı profili, oturum ve API giriş yanıtı yalnızca İngilizce anahtar taşır.
$turkishProfileKeys = ['kirtasiye_id', 'kirtasiye_ids', 'universite_id', 'il', 'ilce', 'mahalle', 'sokak', 'zipcode', 'ad', 'soyad', 'telefon'];
$leakedProfileKeys = [];
foreach ((new User())->getAllUsers() as $profileRow) {
    $leakedProfileKeys = array_merge($leakedProfileKeys, array_intersect($turkishProfileKeys, array_keys($profileRow)));
}
$memberProfile = (new User())->find(3) ?? [];
Auth::login($memberProfile);
$sessionProfileKeys = array_keys($_SESSION['user'] ?? []);
Auth::logout();
assertTest(
    "Profil, oturum ve API girişinde Türkçe anahtar yok (store_ids, university_id, city...)",
    $leakedProfileKeys === [] && array_intersect($turkishProfileKeys, $sessionProfileKeys) === [] &&
    array_intersect($turkishProfileKeys, array_keys($login['user'])) === [] &&
    array_key_exists('store_ids', $login['user']) && array_key_exists('university_id', $memberProfile) &&
    array_key_exists('city', $memberProfile) && in_array('university_id', $sessionProfileKeys, true),
    implode(', ', array_unique($leakedProfileKeys))
);
$profileRows = (new User())->getAllUsers();
$managerRows = array_values(array_filter($profileRows, fn(array $u): bool => $u['user_type'] === 'yonetici'));
assertTest(
    "Profilde uydurma değer yok: hesap durumu (status) kalktı, yöneticinin telefonu null",
    $profileRows !== [] && $managerRows !== [] &&
    array_filter($profileRows, fn(array $u): bool => array_key_exists('status', $u)) === [] &&
    array_filter($managerRows, fn(array $u): bool => $u['phone'] !== null) === []
);
// Sayfa Genel Admin oturumuyla çizilir (kullanıcı formu yalnızca ona görünür).
$adminForUserPage = array_values(array_filter($managerRows, fn(array $u): bool => $u['role_slug'] === 'admin'))[0];
Auth::login($adminForUserPage);
[$userPageHtml, $userPageWarnings] = renderPanelView('user/index', [
    'currentUser' => ['id' => 'admin-test'], 'activeTab' => 'users', 'usersList' => $profileRows,
    'stores' => (new Store())->getAll(), 'rolesList' => (new Role())->getAll(), 'allModules' => Role::getAvailableModules(),
    'flashSuccess' => null, 'flashError' => null,
]);
Auth::logout();
assertTest(
    "Kullanıcı sayfasında rotası olmayan formlar yok (rol yetkisi kaydetme, SMTP); rol matrisi salt okunur",
    str_contains($userPageHtml, 'id="userFormModal"') && $userPageWarnings === [] && str_contains($userPageHtml, 'id="roles-pane"') &&
    !str_contains($userPageHtml, 'roles/permissions') && !str_contains($userPageHtml, 'settings/smtp') &&
    !str_contains($userPageHtml, 'smtp') && !str_contains($userPageHtml, 'name="permissions[]"') &&
    !str_contains($userPageHtml, 'name="status"'),
    implode(' | ', $userPageWarnings)
);
// Düzenleme verisi düğmenin data-user özniteliğinde kaçışlı JSON; inline betik ve on* işleyicisi yok.
$userEditPayloads = preg_match_all('#data-user="([^"]*)"#', $userPageHtml, $userEditMatches)
    ? array_map(fn(string $raw): mixed => json_decode(html_entity_decode($raw, ENT_QUOTES, 'UTF-8'), true), $userEditMatches[1])
    : [];
assertTest(
    "Kullanıcı sayfası: betik users.js'te, düzenleme verisi yalnızca formun alanlarını taşır",
    count($userEditPayloads) === count($profileRows)
        && array_filter($userEditPayloads, fn(mixed $p): bool => !is_array($p)
            || array_keys($p) !== ['id', 'username', 'email', 'role_id', 'store_ids', 'first_name', 'last_name']) === []
        && !str_contains($userPageHtml, '<script')
        && preg_match('#\son[a-z]+=#', $userPageHtml) === 0
        && str_contains($userPageHtml, 'data-slug="kadmin"')
        && str_contains($userPageHtml, 'data-bs-target="#deleteUserModal"')
);

// API controller'ı exit etmeden çağırmak için yanıt bir istisnayla yakalanır.
final class CapturedApiResponse extends RuntimeException
{
    public function __construct(public mixed $data, public int $status)
    {
        parent::__construct('API yanıtı');
    }
}
final class CapturingStoreApi extends \App\Controllers\Api\StoreApiController
{
    protected function json(mixed $data, int $statusCode = 200): never
    {
        throw new CapturedApiResponse($data, $statusCode);
    }
}
/** @return array{0: int, 1: mixed} durum kodu ve yanıt */
function captureStoreProducts(array $query): array
{
    $savedGet = $_GET;
    $_GET = $query;
    $warnings = [];
    set_error_handler(function (int $no, string $msg) use (&$warnings): bool {
        $warnings[] = $msg;
        return true;
    });
    try {
        (new CapturingStoreApi())->products('1');
        $result = [0, null];
    } catch (CapturedApiResponse $r) {
        $result = [$r->status, $r->data];
    } finally {
        restore_error_handler();
        $_GET = $savedGet;
    }
    $result[] = $warnings;
    return $result;
}
Auth::login($adminForUserPage);
[$pageStatus, $page1, $storeApiWarnings] = captureStoreProducts(['per_page' => '3', 'page' => '1']);
[, $page2] = captureStoreProducts(['per_page' => '3', 'page' => '2']);
[, $allPage] = captureStoreProducts([]);
Auth::logout();
$page1Ids = array_column($page1['data']['products'] ?? [], 'id');
$page2Ids = array_column($page2['data']['products'] ?? [], 'id');
assertTest(
    "Mağaza ürünleri API'si page/per_page ile sayfalar; yanıtta var olmayan slug yok ve uyarı çıkmaz",
    $pageStatus === 200 && count($page1Ids) === 3 && count($page2Ids) === 3 && array_intersect($page1Ids, $page2Ids) === [] &&
    count($allPage['data']['products'] ?? []) === min(20, count((new Product())->getAll(['store_id' => 1]))) &&
    array_keys($page1['data']['store'] ?? []) === ['id', 'name'] && $storeApiWarnings === [],
    implode(' | ', $storeApiWarnings)
);

$accessToken = $login['token'];
$bearerServer = ['HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken];
$fakeAuth->getUserCalls = 0;
$exemptWithToken = $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', $bearerServer, []);
$meUser = $bearerAuth::user($accessToken);
assertTest(
    "API me: geçerli token kullanıcıyı verir; CsrfGuard ve controller aynı sonucu kullanır, token istekte bir kez doğrulanır",
    $exemptWithToken && is_array($meUser) && (string)$meUser['id'] === '3' && $fakeAuth->getUserCalls === 1
);

$expiredJwt = FakeAuthServerForTests::jwt(time() - 10);
$unknownJwt = FakeAuthServerForTests::jwt(time() + 3600);
$fakeAuth->getUserCalls = 0;
$expiredExempt = $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer ' . $expiredJwt], []);
$oldTokenExempt = $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer cs_' . str_repeat('a', 64)], []);
$callsForLocalReject = $fakeAuth->getUserCalls;
$unknownExempt = $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer ' . $unknownJwt], []);
assertTest(
    "CSRF: süresi dolmuş, eski (cs_) veya Supabase'in tanımadığı token muaf değil; süresi dolmuş ve bozuk token Supabase'e sorulmaz",
    !$expiredExempt && !$oldTokenExempt && $callsForLocalReject === 0 && !$unknownExempt && $fakeAuth->getUserCalls === 1 &&
    $bearerAuth::user($expiredJwt) === null &&
    $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer ' . $expiredJwt, 'HTTP_X_CSRF_TOKEN' => $apiCsrfToken], []) &&
    !$bearerAuth::isUnexpiredJwt('a.b', time()) && !$bearerAuth::isUnexpiredJwt('a..c', time())
);

$fakeAuth->failNetwork = true;
$networkJwt = FakeAuthServerForTests::jwt(time() + 3600);
$networkServer = ['HTTP_AUTHORIZATION' => 'Bearer ' . $networkJwt];
$networkExempt = $csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', $networkServer, []);
$fakeAuth->failNetwork = false;
assertTest(
    "Supabase Auth'a ulaşılamazsa token kabul edilmez (CSRF muafiyeti yok) ama reddedilmiş de sayılmaz: 401 değil 502",
    !$networkExempt && $bearerAuth::user($networkJwt) === null &&
    $bearerAuth::status($networkJwt) === $bearerAuth::UNAVAILABLE &&
    $csrfGuard::rejection('/api/v1/orders/{id}/returns', $networkServer) === [502, $bearerAuth::MESSAGE_UNAVAILABLE] &&
    $bearerAuth::status($expiredJwt) === $bearerAuth::REJECTED && $bearerAuth::status($unknownJwt) === $bearerAuth::REJECTED &&
    $csrfGuard::rejection('/api/v1/orders/{id}/returns', ['HTTP_AUTHORIZATION' => 'Bearer ' . $expiredJwt])[0] === 403 &&
    str_contains($baseApiSrc, '=== \App\Services\BearerAuth::UNAVAILABLE) {') &&
    str_contains($baseApiSrc, '$this->error(\App\Services\BearerAuth::MESSAGE_UNAVAILABLE, 502)')
);

$refreshed = $apiAuth->refresh($login['refresh_token']);
$reused = $apiAuth->refresh($login['refresh_token']);
assertTest(
    "API refresh: yenileme token'ı yeni token çifti verir, aynı yenileme token'ı ikinci kez kullanılamaz, boş token reddedilir",
    is_array($refreshed) && $refreshed['token'] !== $accessToken && $refreshed['refresh_token'] !== $login['refresh_token'] &&
    (string)$refreshed['user']['id'] === '3' && $bearerAuth::user($refreshed['token']) !== null &&
    $reused === null && $apiAuth->refresh('   ') === null
);

$apiAuth->logout($accessToken);
$fakeAuth->getUserCalls = 0;
assertTest(
    "API logout: oturum kapanır, aynı token aynı istekte bile artık geçerli değil ve CSRF muafiyeti sağlamaz; diğer oturum açık kalır",
    $bearerAuth::user($accessToken) === null && $fakeAuth->getUserCalls === 1 &&
    !$csrfGuard::allows('POST', '/api/v1/orders/{id}/returns', $bearerServer, []) &&
    $bearerAuth::user($refreshed['token']) !== null
);

preg_match('/public function logout\(\): void\s*\{(.*?)\n    \}/s', $authApiSrc, $logoutBody);
assertTest(
    "API logout PHP oturumunu Supabase çağrısından önce kapatır; API girişi parolayı web girişi gibi kırpar",
    isset($logoutBody[1]) && strpos($logoutBody[1], 'Auth::logout()') < strpos($logoutBody[1], '->logout($token)') &&
    str_contains($authApiSrc, "? trim(\$body['password']) : ''")
);

$allRouteKeys = array_map(fn(array $r): string => $r['method'] . ' ' . $r['path'], \App\Config\Router::getRoutes());
assertTest(
    "API girişi yerel veritabanına bağlı değil: ApiToken yok, refresh rotası kayıtlı, giriş oturum açmaz",
    !class_exists('App\Models\ApiToken') && in_array('POST /api/v1/auth/refresh', $allRouteKeys, true) &&
    !str_contains($authApiSrc, 'Auth::login(') && !str_contains($authApiSrc, 'ApiToken') &&
    !str_contains((string)file_get_contents(__DIR__ . '/../app/Helpers/CsrfGuard.php'), 'ApiToken')
);

$bearerAuth::reset();
$_SESSION = $savedApiSession;

// --- 5. aşama: siparişler tek kaynaktan (repository) okunur ---
resetTestData();
$localOrders = new \App\Models\Order();
$listed = $localOrders->getAll();
$summaryIds = array_column((new \App\Models\OrderSummary())->getAll(), 'id');
$firstOrder = $localOrders->findById(1);
assertTest(
    "/orders, /account/orders ve raporlar aynı siparişleri gösterir",
    array_column($listed, 'id') === $summaryIds && $summaryIds === [2, 1] &&
    $listed[0]['order_no'] === 'SIP-00002' && $listed[0]['pickup_code'] === 'CS-0002' &&
    is_array($firstOrder) && count($firstOrder['items']) === 2 && $firstOrder['student_full_name'] === 'Ali Kaya' &&
    $firstOrder['student_email'] === 'ali.kaya@itu.edu.tr' && $firstOrder['order_status'] === 'Teslim edildi' &&
    $localOrders->findByOrderNo('SIP-00001')['id'] === 1 && $localOrders->findByPickupCode('CS-0002')['id'] === 2 &&
    $localOrders->findById(999) === null && $localOrders->getOrderItems(999) === []
);
assertTest(
    "Öğrenci yalnızca kendi siparişlerini görür; boş öğrenci kimliği hiçbir sipariş döndürmez",
    array_column($localOrders->getAll(['student_id' => 3]), 'id') === [1] &&
    array_column($localOrders->getAll(['student_id' => '3']), 'id') === [1] &&
    $localOrders->getAll(['student_id' => '']) === [] &&
    array_column($localOrders->getAll(['order_status' => 'Hazırlanıyor']), 'id') === [2] &&
    $localOrders->getAll(['store_id' => 2]) === []
);
$orderApiSrc = (string)file_get_contents(__DIR__ . '/../app/Controllers/Api/OrderApiController.php');
assertTest(
    "KAdmin yalnızca atandığı kırtasiyelerin siparişlerini görür: çoklu atama süzülür, boş atama hiçbir sipariş döndürmez",
    array_column($localOrders->getAll(['store_ids' => [1, 2]]), 'id') === [2, 1] &&
    $localOrders->getAll(['store_ids' => [2]]) === [] && $localOrders->getAll(['store_ids' => []]) === [] &&
    $localOrders->getAll(['store_ids' => [0]]) === [] &&
    str_contains($orderApiSrc, "\$filters['store_ids'] = \$requestedStore !== null ? [\$requestedStore] : \$actor->storeIds;") &&
    str_contains($orderApiSrc, '$actor->storeIds === [] || ($requestedStore !== null && !$actor->canManageStore($requestedStore))') &&
    str_contains($orderApiSrc, '$managesStore = $actor->canManageStore(') &&
    !str_contains($orderApiSrc, "'search'")
);

$stockBefore = (float)(new Product())->find(1, 1)['current_stock'];
$created = (new \App\Services\OrderService())->createOrder(
    '3',
    1,
    [['product_id' => 1, 'quantity' => 2, 'unit_price' => 0.01, 'line_total' => 0.02]],
    \App\Enums\DeliveryType::Pickup,
    \App\Enums\PaymentMethod::PayOnDelivery
);
$stockAfterOrder = (float)(new Product())->find(1, 1)['current_stock'];
$createdId = (int)$created['id'];
$catalogPrice = (float)(new Product())->find(1, 1)['sale_price'];
assertTest(
    "Yeni sipariş repository'ye yazılır, 'Hazırlanıyor' ile başlar, stok düşer, fiyat istekten değil stoktan gelir; her ekranda görünür",
    $created['order_status'] === 'Hazırlanıyor' && $created['payment_method'] === 'Gel-Al (Teslimde)' &&
    $created['payment_status'] === 'Bekliyor' && $stockAfterOrder === $stockBefore - 2 &&
    (float)$created['items'][0]['unit_price'] === $catalogPrice && (float)$created['final_amount'] === round($catalogPrice * 2, 2) &&
    in_array($createdId, array_column($localOrders->getAll(['student_id' => 3]), 'id'), true) &&
    in_array($createdId, array_column((new \App\Models\OrderSummary())->getAll(), 'id'), true)
);
assertTest(
    "Sipariş kaleminde ürün kimliği tek anahtarda (product_id; tekrar eden id yok)",
    !array_key_exists('id', $created['items'][0]) && (int)$created['items'][0]['product_id'] === 1
);
$unknownStatusOrder = ['order_status' => 'Kayıp Durum', 'payment_method' => null, 'payment_status' => null, 'store_name' => null] + $created;
[$unknownStatusHtml, $unknownStatusWarnings] = renderPanelView('orders/detail', [
    'order' => $unknownStatusOrder, 'nextStatuses' => [], 'statusKnown' => false, 'canWrite' => true,
]);
[$finalStatusHtml] = renderPanelView('orders/detail', [
    'order' => ['order_status' => 'Teslim edildi'] + $created, 'nextStatuses' => [], 'statusKnown' => true, 'canWrite' => true,
]);
$supabaseRepoSources = implode("\n", array_map(
    fn(string $f): string => (string)file_get_contents(__DIR__ . '/../app/Repositories/' . $f . '.php'),
    ['SupabaseOrderRepository', 'SupabaseProductRepository', 'SupabaseStoreRepository', 'SupabaseUniversityRepository', 'SupabaseCategoryRepository', 'SupabaseStockMovementRepository', '../Models/Cart']
));
$fabricatedLiterals = ['Misafir Kullanıcı', "?? 'Nakit'", "?? 'Bekliyor'", "?? 'Hazırlanıyor'", "?? date(", "?? 1)", 'Şube #', 'Genel Kırtasiye', "'08:30'", 'Bağımsız Şube', "'is_active'", "'status'        => 'active'", 'Ürün #'];
$foundLiterals = array_values(array_filter($fabricatedLiterals, fn(string $l): bool => str_contains($supabaseRepoSources, $l)));
assertTest(
    "Siparişte uydurma varsayılan yok; tanınmayan durum 'son durumda' değil ayrı belirtilir, bilinmeyen alan '—'",
    $foundLiterals === [] && $unknownStatusWarnings === [] &&
    str_contains($unknownStatusHtml, 'Sipariş durumu tanınmıyor') && !str_contains($unknownStatusHtml, 'son durumunda') &&
    str_contains($unknownStatusHtml, '— · —') &&
    str_contains($finalStatusHtml, 'son durumunda') && !str_contains($finalStatusHtml, 'tanınmıyor'),
    implode(', ', $foundLiterals) . implode(' | ', $unknownStatusWarnings)
);

(new \App\Services\OrderStatusService())->changeStatus($kadminActor, $createdId, 'İptal edildi');
$cancelledSummary = array_values(array_filter((new \App\Models\OrderSummary())->getAll(), fn(array $o): bool => $o['id'] === $createdId))[0] ?? [];
assertTest(
    "Sipariş durum değişikliği kalıcıdır ve iptalde stok geri eklenir (önceki SQLite 'received' sorunu yok)",
    $localOrders->findById($createdId)['order_status'] === 'İptal edildi' &&
    ($cancelledSummary['order_status'] ?? null) === 'İptal edildi' &&
    (float)(new Product())->find(1, 1)['current_stock'] === $stockBefore &&
    expectDomainError(fn() => (new \App\Services\OrderStatusService())->changeStatus($kadminActor, $createdId, 'Hazırlanıyor'), 422)
);

$localReturnId = (new \App\Services\ReturnService())->createRequest($studentActor, 1, 1, 'Ucu kırık geldi');
assertTest(
    "Teslim edilmiş siparişte iade açılır; başkasının siparişi bulunamaz",
    $localReturnId > 0 &&
    expectDomainError(fn() => (new \App\Services\ReturnService())->createRequest($otherStudent, 1, 3, 'Deneme'), 404)
);

$orderSrc = (string)file_get_contents(__DIR__ . '/../app/Models/Order.php');
assertTest(
    "Order yerel veritabanı kullanmaz (PDO, Database, ensureTableExists yok)",
    !str_contains($orderSrc, 'PDO') && !str_contains($orderSrc, 'Database') && !str_contains($orderSrc, 'ensureTableExists')
);
resetTestData();

// --- 5. aşama: yerel veritabanı katmanı kaldırıldı ---
$root = dirname(__DIR__);
$removedPaths = ['app/Config/Database.php', 'app/Models/ApiToken.php', 'database/schema.sql', 'database/seeders',
    'database/install.php', 'database.sqlite', 'database/schema.drawio', 'CampusStokDb.drawio'];
$pdoUsers = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app', FilesystemIterator::SKIP_DOTS)) as $file) {
    if (preg_match('/\bnew PDO\b|\bPDO::|App\\\\Config\\\\Database|Database::getConnection/', (string)file_get_contents($file->getPathname()))) {
        $pdoUsers[] = $file->getFilename();
    }
}
assertTest(
    "Yerel veritabanı dosyaları silindi, app/ içinde PDO kullanan kod yok, ER diyagramı tek kopya (docs/er-diyagrami.drawio)",
    array_filter($removedPaths, fn(string $p): bool => file_exists($root . '/' . $p)) === [] && $pdoUsers === [] &&
    file_exists($root . '/docs/er-diyagrami.drawio') &&
    !preg_match('/^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=/m', (string)file_get_contents($root . '/.env.example'))
);

// --- 6a. aşama: mağaza sunucu tarafı (ShopService, teslimat türü, fiyatın sunucuda belirlenmesi, yetki) ---
resetTestData();
$inMemoryData->carts = [];
use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Services\ShopService;

assertTest(
    "Kargo ücreti sunucuda: Gel-Al ücretsiz, kargo 49,90 TL, 500 TL ve üstü ücretsiz",
    DeliveryType::Pickup->feeFor(100.0) === 0.0 && DeliveryType::Shipping->feeFor(100.0) === 49.90 &&
    DeliveryType::Shipping->feeFor(499.99) === 49.90 && DeliveryType::Shipping->feeFor(500.0) === 0.0 &&
    DeliveryType::Shipping->feeFor(750.0) === 0.0
);
assertTest(
    "Ödeme yöntemi adları ve başlangıç durumları tek yerde (PaymentMethod) ve 008 ile aynı",
    PaymentMethod::PayOnDelivery->recordedName(DeliveryType::Pickup) === 'Gel-Al (Teslimde)' &&
    PaymentMethod::PayOnDelivery->recordedName(DeliveryType::Shipping) === 'Kapıda Ödeme' &&
    PaymentMethod::CardDemo->recordedName(DeliveryType::Shipping) === 'Kart (Demo)' &&
    PaymentMethod::PayOnDelivery->initialStatus() === 'Bekliyor' && PaymentMethod::CardDemo->initialStatus() === 'Ödendi' &&
    PaymentMethod::tryFrom('cash_pickup') === null
);

$shop = new ShopService();
$studentA = '3';
$studentB = '99';
$uni1 = 1;
$uni2 = 2;
$price1 = (float)(new Product())->find(1, 1)['sale_price'];
$stock1 = (int)(new Product())->find(1, 1)['current_stock'];

// Kırtasiye yetkisi: başka üniversitenin kırtasiyesi (3, üniversite 2) ve var olmayan kırtasiye
assertTest(
    "Öğrenci başka üniversitenin kırtasiyesinde sepete ekleyemez, sipariş veremez, stok göremez, mağazasını açamaz",
    expectDomainError(fn() => $shop->addToCart($studentA, $uni2, 1, 1, 1), 403) &&
    expectDomainError(fn() => $shop->addToCart($studentA, $uni1, 3, 1, 1), 403) &&
    expectDomainError(fn() => $shop->checkout($studentA, $uni1, 3, DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 403) &&
    expectDomainError(fn() => $shop->stockSnapshot($uni1, 3), 403) &&
    expectDomainError(fn() => $shop->stockSnapshot($uni1, 999), 403) &&
    expectDomainError(fn() => $shop->storefront($studentA, $uni1, 3), 403) &&
    $shop->authorizedStore(0, 1) === null && $shop->authorizedStore($uni1, 1) !== null
);

// Sepet yalıtımı: her işlem parametredeki öğrencinin kendi sepetinde yapılır
$shop->addToCart($studentA, $uni1, 1, 1, 2);
$shop->removeFromCart($studentB, $uni1, 1, 1);
$shop->updateCart($studentB, $uni1, 1, 1, 1);
$cartA = (new Cart())->getForStore($studentA, 1);
$cartB = (new Cart())->getForStore($studentB, 1);
assertTest(
    "Öğrenci başkasının sepetini göremez ve değiştiremez (çıkarma/güncelleme yalnızca kendi sepetine uygulanır)",
    (int)($cartA['items'][1]['quantity'] ?? 0) === 2 && (int)($cartB['items'][1]['quantity'] ?? 0) === 1 &&
    (int)($shop->storefront($studentB, $uni1, 1)['cart']['items'][1]['quantity'] ?? 0) === 1
);
$shop->removeFromCart($studentB, $uni1, 1, 1);
assertTest(
    "Başka öğrencinin boş sepetiyle sipariş verilemez; A'nın sepeti etkilenmez",
    expectDomainError(fn() => $shop->checkout($studentB, $uni1, 1, DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
    (int)((new Cart())->getForStore($studentA, 1)['items'][1]['quantity'] ?? 0) === 2
);

// Sepetten kargolu sipariş: ücret sunucuda, sepet temizlenir, sipariş öğrencinin kendisine yazılır
$shippingOrder = $shop->checkout($studentA, $uni1, 1, DeliveryType::Shipping, PaymentMethod::PayOnDelivery);
$expectedSubtotal = round($price1 * 2, 2);
$expectedFee = DeliveryType::Shipping->feeFor($expectedSubtotal);
assertTest(
    "Kargolu sipariş: ücret sunucuda eklenir, Gel-Al kodu yoktur, ödeme 'Kapıda Ödeme', sepet temizlenir, stok düşer",
    $shippingOrder['delivery_type'] === 'shipping' && $shippingOrder['pickup_code'] === null &&
    (float)$shippingOrder['shipping_fee'] === $expectedFee && (float)$shippingOrder['total_amount'] === $expectedSubtotal &&
    (float)$shippingOrder['final_amount'] === round($expectedSubtotal + $expectedFee, 2) &&
    $shippingOrder['payment_method'] === 'Kapıda Ödeme' && $shippingOrder['student_id'] === $studentA &&
    empty((new Cart())->getForStore($studentA, 1)['items']) &&
    (int)(new Product())->find(1, 1)['current_stock'] === $stock1 - 2 &&
    (new \App\Models\Order())->findByPickupCode('CS-' . str_pad((string)$shippingOrder['id'], 4, '0', STR_PAD_LEFT)) === null
);
assertTest(
    "Öğrenci başkasının siparişini göremez: liste yalnızca kendi siparişleri, iade talebi 'bulunamadı'",
    !in_array($shippingOrder['id'], array_column((new \App\Models\Order())->getAll(['student_id' => $studentB]), 'id'), true) &&
    in_array($shippingOrder['id'], array_column((new \App\Models\Order())->getAll(['student_id' => $studentA]), 'id'), true) &&
    expectDomainError(fn() => (new \App\Services\ReturnService())->createRequest(new \App\Helpers\Actor($studentB, 'uye'), (int)$shippingOrder['id'], 1, 'Deneme'), 404)
);

// Gel-Al + demo kart
$shop->addToCart($studentA, $uni1, 1, 1, 1);
$cardErrors = expectDomainError(fn() => $shop->checkout($studentA, $uni1, 1, DeliveryType::Pickup, PaymentMethod::CardDemo), 422, 'Kart üzerindeki adı girin (en fazla 100 karakter).') &&
    expectDomainError(fn() => $shop->checkout($studentA, $uni1, 1, DeliveryType::Pickup, PaymentMethod::CardDemo, '  ', '1111'), 422, 'Kart üzerindeki adı girin (en fazla 100 karakter).') &&
    expectDomainError(fn() => $shop->checkout($studentA, $uni1, 1, DeliveryType::Pickup, PaymentMethod::CardDemo, 'Ali Kaya', '4111111111111111'), 422, 'Kart numarasını kontrol edin.') &&
    expectDomainError(fn() => $shop->checkout($studentA, $uni1, 1, DeliveryType::Pickup, PaymentMethod::CardDemo, 'Ali Kaya', null), 422, 'Kart numarasını kontrol edin.') &&
    expectDomainError(fn() => $shop->checkout($studentA, $uni1, 1, DeliveryType::Pickup, PaymentMethod::CardDemo, str_repeat('a', 101), '1111'), 422, 'Kart üzerindeki adı girin (en fazla 100 karakter).');
$shop->removeFromCart($studentA, $uni1, 1, 1);
$shop->addToCart($studentA, $uni1, 1, 1, 1);
$pickupOrder = $shop->checkout($studentA, $uni1, 1, DeliveryType::Pickup, PaymentMethod::CardDemo, '  Ali Kaya ', '1111');
assertTest(
    "Gel-Al siparişi ücretsizdir, Gel-Al kodu vardır; demo kart 'Kart (Demo)' / 'Ödendi' yazılır",
    $pickupOrder['delivery_type'] === 'pickup' && (float)$pickupOrder['shipping_fee'] === 0.0 &&
    $pickupOrder['pickup_code'] === 'CS-' . str_pad((string)$pickupOrder['id'], 4, '0', STR_PAD_LEFT) &&
    (float)$pickupOrder['final_amount'] === round($price1, 2) &&
    $pickupOrder['payment_method'] === 'Kart (Demo)' && $pickupOrder['payment_status'] === 'Ödendi'
);

// İstekte fiyat/tutar değiştirilirse sunucu kabul etmez
$tampered = (new \App\Services\OrderService())->createOrder('3', 1, [
    ['product_id' => 1, 'quantity' => 1, 'unit_price' => 0.01, 'line_total' => 0.01, 'sale_price' => 0.01],
    ['product_id' => 1, 'quantity' => 1, 'unit_price' => 0],
], DeliveryType::Shipping, PaymentMethod::PayOnDelivery);
assertTest(
    "İstekte fiyat, tutar veya kargo değiştirilemez: birim fiyat stoktan, aynı ürün tek kalemde birleşir",
    count($tampered['items']) === 1 && (int)$tampered['items'][0]['quantity'] === 2 &&
    (float)$tampered['items'][0]['unit_price'] === $price1 &&
    (float)$tampered['final_amount'] === round($price1 * 2 + DeliveryType::Shipping->feeFor($price1 * 2), 2)
);
$orderService = new \App\Services\OrderService();
assertTest(
    "Sipariş girdisi sunucuda doğrulanır: boş, sıfır/negatif/ondalık miktar, bilinmeyen ürün, stok üstü, başka kırtasiye, boş öğrenci",
    expectDomainError(fn() => $orderService->createOrder('3', 1, [], DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
    expectDomainError(fn() => $orderService->createOrder('3', 1, [['product_id' => 1, 'quantity' => 0]], DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
    expectDomainError(fn() => $orderService->createOrder('3', 1, [['product_id' => 1, 'quantity' => -2]], DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
    expectDomainError(fn() => $orderService->createOrder('3', 1, [['product_id' => 1, 'quantity' => 1.5]], DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
    expectDomainError(fn() => $orderService->createOrder('3', 1, [['product_id' => 9999, 'quantity' => 1]], DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
    expectDomainError(fn() => $orderService->createOrder('3', 1, [['product_id' => 1, 'quantity' => 100000]], DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
    expectDomainError(fn() => $orderService->createOrder('3', 2, [['product_id' => 1, 'quantity' => 1]], DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 422) &&
    expectDomainError(fn() => $orderService->createOrder(' ', 1, [['product_id' => 1, 'quantity' => 1]], DeliveryType::Pickup, PaymentMethod::PayOnDelivery), 403)
);

// Sipariş durumu ve iade kararı yetkisi tek yerde (Actor::canManageOrders: rol yetkisi + kırtasiye ataması)
$statusService = new \App\Services\OrderStatusService();
$ownOrderId = (int)$pickupOrder['id'];
assertTest(
    "Sipariş/iade yönetimi: Genel Admin her kırtasiye, KAdmin yalnızca atandığı; öğrenci hiçbiri",
    $adminActor->canManageOrders(1) && $adminActor->canManageOrders(3) &&
    $kadminActor->canManageOrders(1) && !$kadminActor->canManageOrders(2) && !$kadminActor->canManageOrders(null) &&
    !$studentActor->canManageOrders(1) && !(new \App\Helpers\Actor('5', 'kadmin', []))->canManageOrders(1)
);
assertTest(
    "KAdmin başka kırtasiyenin siparişini değiştiremez; öğrenci hiçbir siparişi değiştiremez (kendi siparişi dahil)",
    expectDomainError(fn() => $statusService->changeStatus($otherKadmin, $ownOrderId, 'İptal edildi'), 404) &&
    expectDomainError(fn() => $statusService->changeStatus(new \App\Helpers\Actor($studentA, 'uye'), $ownOrderId, 'İptal edildi'), 403) &&
    (new \App\Models\Order())->findById($ownOrderId)['order_status'] === 'Hazırlanıyor'
);
$statusService->changeStatus($kadminActor, $ownOrderId, 'Teslim edildi');
$panelReturnId = (new \App\Services\ReturnService())->createRequest(new \App\Helpers\Actor($studentA, 'uye'), $ownOrderId, 1, 'Ucu kırık');
assertTest(
    "KAdmin kendi kırtasiyesinin siparişini günceller; başka kırtasiyenin KAdmin'i ve öğrenci iade kararı veremez",
    (new \App\Models\Order())->findById($ownOrderId)['order_status'] === 'Teslim edildi' &&
    expectDomainError(fn() => (new \App\Services\ReturnService())->decide($otherKadmin, $panelReturnId, 'Onaylandı'), 404) &&
    expectDomainError(fn() => (new \App\Services\ReturnService())->decide(new \App\Helpers\Actor($studentA, 'uye'), $panelReturnId, 'Onaylandı'), 403) &&
    (new \App\Models\ReturnRequest())->findById($panelReturnId)['status'] === 'Talep edildi'
);
$roleModel = new Role();
assertTest(
    "Yetki Role.php'de tanımlı: 'order_management' Genel Admin ve KAdmin'de var, Üye'de yok; panel ve API herkese kapalı kontrolü kullanmaz",
    in_array('order_management', $roleModel->findBySlug('admin')['permissions'], true) &&
    in_array('order_management', $roleModel->findBySlug('kadmin')['permissions'], true) &&
    !in_array('order_management', $roleModel->findBySlug('uye')['permissions'], true) &&
    !str_contains((string)file_get_contents(__DIR__ . '/../app/Controllers/OrderController.php'), 'canWriteManagementData') &&
    !str_contains((string)file_get_contents(__DIR__ . '/../app/Views/returns/index.php'), 'canWriteManagementData')
);

$orderApiSrc = (string)file_get_contents(__DIR__ . '/../app/Controllers/Api/OrderApiController.php');
preg_match('/public function updateStatus\(.*?\n    \}\n/s', $orderApiSrc, $updateStatusBody);
preg_match('/public function store\(\).*?\n    \}\n/s', $orderApiSrc, $storeBody);
assertTest(
    "PUT /api/v1/orders/{id}/status OrderStatusService ile açıldı; POST /api/v1/orders teslimat türünü alır, kırtasiye yetkisi ShopService'te",
    isset($updateStatusBody[0]) && str_contains($updateStatusBody[0], "requireRoleUser(['admin', 'kadmin'])") &&
    str_contains($updateStatusBody[0], 'OrderStatusService') && !str_contains($updateStatusBody[0], 'denyManagementWrite') &&
    isset($storeBody[0]) && str_contains($storeBody[0], 'DeliveryType::tryFrom') && str_contains($storeBody[0], 'authorizedStore(') &&
    !str_contains($storeBody[0], '$e->getMessage(), 400')
);

$shopControllerSrc = (string)file_get_contents(__DIR__ . '/../app/Controllers/ShopController.php');
$orderModelSrc = (string)file_get_contents(__DIR__ . '/../app/Models/Order.php');
$supabaseOrderSrc = (string)file_get_contents(__DIR__ . '/../app/Repositories/SupabaseOrderRepository.php');
$orderServiceSrc = (string)file_get_contents(__DIR__ . '/../app/Services/OrderService.php');
assertTest(
    "ShopController ince: model veya OrderService'e doğrudan erişmez; servisler oturum okumaz; dağınık ödeme metinleri kalmadı",
    !preg_match('/use App\\\\Models\\\\|new (Cart|Product|Store|OrderService)\(/', $shopControllerSrc) &&
    !str_contains($orderServiceSrc, '$_SESSION') && !str_contains((string)file_get_contents(__DIR__ . '/../app/Services/ShopService.php'), '$_SESSION') &&
    !str_contains($orderModelSrc, "'cash_pickup'") && !str_contains($orderServiceSrc, "'cash_pickup'") &&
    !str_contains($shopControllerSrc, "'cash_pickup'")
);
assertTest(
    "Supabase siparişi geçersiz öğrenci kimliğiyle yazılmaz (ilk kullanıcıya düşme kalktı); öğrenci süzgeci UUID değilse liste boş",
    str_contains($supabaseOrderSrc, 'requireUuid($order[\'student_id\'])') && !str_contains($supabaseOrderSrc, 'resolveKullaniciUuid') &&
    !str_contains($supabaseOrderSrc, "select('kullanici', ['select' => 'kullanici_id', 'limit' => 1])") &&
    str_contains($supabaseOrderSrc, "if (!self::isUuid(\$filters['student_id'])) {") &&
    (new \App\Models\Order())->getAll(['student_id' => 'yok']) === []
);
$returnOrders->orders[15] = ['id' => 15, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'Hazırlanıyor', 'delivery_type' => 'pickup', 'items' => []];
$returnOrders->orders[16] = ['id' => 16, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'Hazırlanıyor', 'items' => []];
$pickupStatusService = new \App\Services\OrderStatusService($returnOrders);
assertTest(
    "Gel-Al siparişi (veya teslimat türü bilinmeyen sipariş) 'Kargoya verildi' yapılamaz; teslim edildi yapılabilir",
    expectDomainError(fn() => $pickupStatusService->changeStatus($kadminActor, 15, 'Kargoya verildi'), 422) &&
    expectDomainError(fn() => $pickupStatusService->changeStatus($kadminActor, 16, 'Kargoya verildi'), 422) &&
    $pickupStatusService->changeStatus($kadminActor, 15, 'Teslim edildi') === \App\Enums\OrderStatus::Delivered
);
assertTest(
    "Atanmamış yönetici (genel_admin kaydı ve kırtasiye ataması yok) Genel Admin olmaz, hiçbir kırtasiyeyi yönetemez",
    \App\Models\User::managerRole(true, [])[1] === 'admin' &&
    \App\Models\User::managerRole(false, [1])[1] === 'kadmin' &&
    \App\Models\User::managerRole(false, [])[1] === 'kadmin' &&
    !\App\Helpers\Actor::fromUser(['id' => 'm1', 'role_slug' => \App\Models\User::managerRole(false, [])[1], 'store_ids' => []])->canManageOrders(1)
);
preg_match('/public function store\(\).*?\n    \}\n/s', $orderApiSrc, $storeBody2);
assertTest(
    "POST /api/v1/orders: metin olmayan delivery_type Gel-Al'a düşmez (422); sipariş yazıldıktan sonraki okuma hatası başarısızlık sayılmaz",
    isset($storeBody2[0]) && str_contains($storeBody2[0], '$delivery = is_string($rawDelivery) ? DeliveryType::tryFrom($rawDelivery) : null;') &&
    str_contains($orderModelSrc, "oluşturuldu ama okunamadı")
);
$sql008 = (string)file_get_contents(__DIR__ . '/../database/supabase/008_order_delivery_and_cart.sql');
assertTest(
    "008: fiyat RPC'de kilitli stok satırından okunur, ara toplam doğrulanır, kargo ve sepet temizliği aynı işlemde",
    str_contains($sql008, 'drop function if exists public.campusstock_create_student_order(uuid, bigint, jsonb, text, numeric)') &&
    preg_match('/select fiyat\s+into v_fiyat\s+from public\.stok.*?for update/s', $sql008) === 1 &&
    str_contains($sql008, 'CS_PRICE_CHANGED') && str_contains($sql008, 'is distinct from') && str_contains($sql008, 'if v_fiyat is null') &&
    str_contains($sql008, 'insert into public.kargo') &&
    str_contains($sql008, 'delete from public.sepet_urun') && !str_contains($sql008, "'unit_price'") &&
    preg_match('/public function create\(.*?\n    \}\n/s', $supabaseOrderSrc, $orderCreateBody) === 1 &&
    str_contains($orderCreateBody[0], "'p_expected_subtotal'") && !str_contains($orderCreateBody[0], 'unit_price')
);
$inMemoryData->carts = [];
resetTestData();

// --- 6b. aşama: shop/index.php partial'lara bölündü, satır içi JS/CSS dosyalara taşındı, Sesli Oku eklendi ---
$shopViewDir = $root . '/app/Views/shop';
$shopPartials = ['topbar', 'hero', 'store-list', 'cart', 'cart-item', 'checkout-form', 'product-list', 'product-card', 'cart-fab'];
$shopViewSources = array_map(fn(string $p): string => (string)file_get_contents($p), array_merge(
    [$shopViewDir . '/index.php'],
    array_map(fn(string $n): string => $shopViewDir . '/partials/' . $n . '.php', $shopPartials)
));
$shopJs = (string)file_get_contents($root . '/public/assets/js/shop.js');
// Kart numarası ve güvenlik kodu alanları: öznitelik sırasından bağımsız olarak hiçbir input etiketinde name yok
preg_match_all('/<input\b[^>]*>/i', (string)file_get_contents($shopViewDir . '/partials/checkout-form.php'), $checkoutInputs);
$cardInputs = array_values(array_filter($checkoutInputs[0], fn(string $tag): bool => (bool)preg_match('/\bid="demo-card-(number|cvc)"/', $tag)));
$cardInputsHaveNoName = count($cardInputs) === 2
    && array_filter($cardInputs, fn(string $tag): bool => (bool)preg_match('/\sname\s*=/i', $tag)) === [];
$shopCss = (string)file_get_contents($root . '/public/assets/css/shop.css');
assertTest(
    "/shop görünümü partial'lara bölündü; satır içi <style>, <script> ve style özniteliği yok; index 100 satırın altında",
    array_filter($shopPartials, fn(string $n): bool => !is_file($shopViewDir . '/partials/' . $n . '.php')) === [] &&
    array_filter($shopViewSources, fn(string $s): bool => (bool)preg_match('/<style|<script|\sstyle="/i', $s)) === [] &&
    count(file($shopViewDir . '/index.php')) < 100 &&
    is_file($root . '/public/assets/css/shop.css') && str_contains($shopCss, '.shop-hero') &&
    preg_match_all('/^\.shop-cart-fab \{/m', $shopCss) === 1 && preg_match_all('/^\.shop-cart-count \{/m', $shopCss) === 1
);
assertTest(
    "shop.js ES modülü: sunucu isteği yalnızca api.js üzerinden (doğrudan fetch yok), Sesli Oku bağlı; kart numarası/CVV alanlarının name'i yok",
    str_contains($shopJs, 'import { api } from "./api.js";') && str_contains($shopJs, 'import { sesliOkuKur } from "./sesli-oku.js";') &&
    !str_contains($shopJs, 'fetch(') && str_contains($shopJs, 'api("shop/stock-snapshot?store_id="') &&
    $cardInputsHaveNoName
);
$headerSrc = (string)file_get_contents($root . '/app/Views/partials/header.php');
$footerSrc = (string)file_get_contents($root . '/app/Views/partials/footer.php');
assertTest(
    "Layout sayfaya özel stil/modül alır ve api.js için app-base meta etiketini basar",
    str_contains($headerSrc, '<meta name="app-base"') && str_contains($headerSrc, '$pageStyles ?? []') &&
    str_contains($footerSrc, '$pageModules ?? []') && str_contains($footerSrc, 'type="module"') &&
    str_contains($footerSrc, 'type="importmap"')
);
assertTest(
    "Kırtasiye seçiminde adı/adresi olmayan kırtasiye için uydurma metin yok ('—')",
    !str_contains($shopViewSources[3] ?? '', 'Kampüs Kırtasiyesi') && !str_contains((string)file_get_contents($shopViewDir . '/partials/store-list.php'), 'Adres bilgisi bulunmuyor')
);

// Görünüm örnek veriyle çizilir: uyarı yok, davranışın bağlı olduğu kimlikler ve Sesli Oku yerinde
$renderShop = function (array $vars) use ($shopViewDir): array {
    $warnings = [];
    set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$warnings): bool {
        $warnings[] = $msg . ' @ ' . basename($file) . ':' . $line;
        return true;
    });
    $code = preg_replace("#include dirname\(__DIR__\) \. '/partials/(header|footer)\.php';#", '', (string)file_get_contents($shopViewDir . '/index.php'));
    $code = str_replace("__DIR__ . '/partials/", "'" . $shopViewDir . "/partials/", $code);
    $tmp = tempnam(sys_get_temp_dir(), 'shopview');
    file_put_contents($tmp, $code);
    extract($vars);
    ob_start();
    include $tmp;
    $html = (string)ob_get_clean();
    unlink($tmp);
    restore_error_handler();
    return [$html, $warnings];
};
[$shopHtml, $shopWarnings] = $renderShop([
    'currentUser' => ['id' => '3', 'university_id' => 1],
    'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => 'A']],
    'selectedStore' => ['id' => 1, 'name' => 'Merkez'],
    'products' => [['id' => 1, 'name' => 'Kalem', 'category_name' => 'Yazı', 'image_url' => '', 'sale_price' => 25.5, 'current_stock' => 7]],
    'cart' => ['cart_id' => 9, 'total' => 51.0, 'quantity' => 2, 'items' => [
        1 => ['id' => 1, 'name' => 'Kalem', 'image_url' => '', 'sale_price' => 25.5, 'current_stock' => 7, 'quantity' => 2, 'line_total' => 51.0, 'available' => true],
    ]],
    'deliveryOptions' => (new ShopService())->deliveryOptions(51.0),
    'shopFlash' => null,
]);
$requiredIds = ['main-content', 'store-select-heading', 'cart', 'cart-total', 'cart-unsaved-warning', 'cart-stock-warning',
    'checkout-form', 'demo-card-fields', 'demo-payment-confirmed', 'checkout-total', 'checkout-submit', 'products',
    'shop-search', 'shop-product-count', 'stock-sync-status', 'shop-filter-empty', 'cart-quantity-1', 'add-quantity-1'];
assertTest(
    "/shop örnek veriyle uyarısız çizilir; JS'in kullandığı kimlikler, formlar ve Sesli Oku yerinde",
    $shopWarnings === [] &&
    array_filter($requiredIds, fn(string $id): bool => !str_contains($shopHtml, 'id="' . $id . '"')) === [] &&
    str_contains($shopHtml, 'data-store-id="1"') && str_contains($shopHtml, 'data-sesli-oku') &&
    str_contains($shopHtml, 'data-sesli-metin="25,50 Türk lirası"') && substr_count($shopHtml, 'name="_csrf_token"') >= 4 &&
    preg_match('/name="delivery_type"\s+value="shipping"/', $shopHtml) === 1 && str_contains($shopHtml, '/logout'),
    implode('; ', array_merge(
        array_slice($shopWarnings, 0, 3),
        array_map(fn(string $id): string => 'eksik #' . $id, array_values(array_filter($requiredIds, fn(string $id): bool => !str_contains($shopHtml, 'id="' . $id . '"')))),
        str_contains($shopHtml, 'data-sesli-metin="25,50 Türk lirası"') ? [] : ['fiyat okuma metni yok'],
        substr_count($shopHtml, 'name="_csrf_token"') >= 4 ? [] : ['csrf alanı ' . substr_count($shopHtml, 'name="_csrf_token"')],
        str_contains($shopHtml, '/logout') ? [] : ['çıkış formu yok']
    )) ?: null
);

// --- 6c. aşama: kart sahibi ve son 4 hane, erişilebilirlik ---
resetTestData();
$inMemoryData->carts = [];
$shop6c = new ShopService();
$shop6c->addToCart('3', 1, 1, 1, 1);
$cardOrder = $shop6c->checkout('3', 1, 1, DeliveryType::Shipping, PaymentMethod::CardDemo, ' Ali Kaya ', '4242');
$cardRow = $inMemoryData->orders[(int)$cardOrder['id']] ?? [];
$shop6c->addToCart('3', 1, 1, 1, 1);
$cashOrder = $shop6c->checkout('3', 1, 1, DeliveryType::Pickup, PaymentMethod::PayOnDelivery, 'Ali Kaya', '4242');
$cashRow = $inMemoryData->orders[(int)$cashOrder['id']] ?? [];
assertTest(
    "Demo kartta kart sahibi (kırpılmış) ve son 4 hane kaydedilir; teslimde ödemede kart bilgisi kaydedilmez; eksik/uzun/tam numara reddedilir",
    $cardErrors && ($cardRow['card_holder'] ?? null) === 'Ali Kaya' && ($cardRow['card_last4'] ?? null) === '4242' &&
    !array_key_exists('card_number', $cardRow) && array_key_exists('card_holder', $cashRow) && $cashRow['card_holder'] === null &&
    array_key_exists('card_last4', $cashRow) && $cashRow['card_last4'] === null
);
$checkoutFormSrc = (string)file_get_contents($shopViewDir . '/partials/checkout-form.php');
preg_match_all('/<input\b[^>]*>/i', $checkoutFormSrc, $checkoutInputs6c);
$namedCardInputs = array_values(array_filter($checkoutInputs6c[0], fn(string $tag): bool => (bool)preg_match('/\sname="card_/', $tag)));
$shopJs6c = (string)file_get_contents($root . '/public/assets/js/shop.js');
$sql009 = (string)file_get_contents($root . '/database/supabase/009_order_card_details.sql');
assertTest(
    "Formdan yalnızca card_holder ve card_last4 gider (JS son 4 rakamı yazar); 009 RPC'si bunları doğrulayıp odeme'ye yazar, 008 imzasını kaldırır",
    count($namedCardInputs) === 2 && str_contains($checkoutFormSrc, 'name="card_holder"') && str_contains($checkoutFormSrc, 'name="card_last4"') &&
    $cardInputsHaveNoName && str_contains($shopJs6c, '.replace(/\D/g, "").slice(-4)') &&
    str_contains($sql009, 'drop function if exists public.campusstock_create_student_order(uuid, bigint, jsonb, numeric, text, numeric, text, boolean);') &&
    str_contains($sql009, "p_card_last4 !~ '^[0-9]{4}$'") && str_contains($sql009, 'kart_sahibi, kart_son4)') &&
    str_contains($sql009, "elsif p_card_holder is not null or p_card_last4 is not null then") &&
    str_contains((string)file_get_contents($root . '/app/Repositories/SupabaseOrderRepository.php'), "'p_card_last4'") &&
    str_contains($checkoutFormSrc, 'pattern="[ ]*([0-9][ ]*){4,}"')
);
// 009 çalıştırılmadan kod yayınlansa da teslimde ödeme 008 imzasıyla çalışır: kart anahtarları yalnızca kartla ödemede gider
$withCard = new ReflectionMethod(\App\Repositories\SupabaseOrderRepository::class, 'withCardDetails');
$baseParams = ['p_clear_cart' => true];
$cashParams = $withCard->invoke(null, ['payment_method' => PaymentMethod::PayOnDelivery, 'card_holder' => null, 'card_last4' => null], $baseParams);
$cardParams = $withCard->invoke(null, ['payment_method' => PaymentMethod::CardDemo, 'card_holder' => 'Ali Kaya', 'card_last4' => '4242'], $baseParams);
assertTest(
    "RPC'ye kart parametreleri yalnızca kartla ödemede eklenir; 009'da varsayılanları null, odeme kolonları ve kargo_id korumayla denetlenir",
    $cashParams === $baseParams &&
    $cardParams === $baseParams + ['p_card_holder' => 'Ali Kaya', 'p_card_last4' => '4242'] &&
    str_contains($sql009, 'p_card_holder text default null') && str_contains($sql009, 'p_card_last4 text default null') &&
    str_contains($sql009, "column_name in ('kart_sahibi', 'kart_son4')") && !str_contains($sql009, '008 uygulanmadı')
);

// 010: ödeme durumları Supabase'deki odeme_durumu_check ile uyumlu (Simülasyon kısıtı ihlal ediyordu)
$allowedPaymentStatuses = ['Bekliyor', 'Ödendi', 'Başarısız', 'İade edildi'];
$sql010 = (string)file_get_contents($root . '/database/supabase/010_card_payment_status.sql');
$sql010Body = substr($sql010, (int)strpos($sql010, 'create or replace function'));
$mockPaymentStatuses = array_unique(array_column($inMemoryData->orders, 'payment_status'));
assertTest(
    "Ödeme durumları odeme_durumu_check'e uyar: enum, örnek veri ve 010 RPC'si 'Simülasyon' yazmaz",
    in_array(PaymentMethod::CardDemo->initialStatus(), $allowedPaymentStatuses, true) &&
    in_array(PaymentMethod::PayOnDelivery->initialStatus(), $allowedPaymentStatuses, true) &&
    array_diff($mockPaymentStatuses, $allowedPaymentStatuses) === [] &&
    str_contains($sql010Body, "then 'Ödendi' else 'Bekliyor' end") && !str_contains($sql010Body, 'Simülasyon') &&
    str_contains($sql010Body, 'p_card_holder text default null') &&
    str_contains($sql010, "conname = 'odeme_durumu_check'"),
    implode(', ', array_diff($mockPaymentStatuses, $allowedPaymentStatuses)) ?: null
);

// 011: stok miktarı yalnızca stok_hareket ile değişir; uygulama miktarı hiçbir yerde doğrudan yazmaz
$sql011 = (string)file_get_contents($root . '/database/supabase/011_stock_quantity_only_via_movements.sql');
$directStockWrites = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app', FilesystemIterator::SKIP_DOTS)) as $phpFile) {
    if ($phpFile->getExtension() !== 'php') {
        continue;
    }
    $code = (string)file_get_contents($phpFile->getPathname());
    // stok tablosuna yazan her çağrının gövdesinde mevcut_miktar geçmemeli
    if (preg_match_all("/->(?:update|upsert|insert)\\(\\s*'stok'.*?\\);/s", $code, $writes)) {
        foreach ($writes[0] as $write) {
            if (str_contains($write, 'mevcut_miktar')) {
                $directStockWrites[] = basename($phpFile->getPathname());
            }
        }
    }
}
assertTest(
    "Stok miktarı yalnızca hareketle değişir: 011 doğrudan UPDATE'i reddeder, uygulama stok yazarken mevcut_miktar göndermez",
    $directStockWrites === [] &&
    str_contains($sql011, 'before update on public.stok') &&
    str_contains($sql011, "current_setting('campusstock.stok_hareketten', true)") &&
    substr_count($sql011, "set_config('campusstock.stok_hareketten', '', true)") === 2 &&
    str_contains($sql011, 'if not found then') && str_contains($sql011, 'drop trigger if exists stok_miktar_yalniz_hareketle_trg') &&
    str_contains((string)file_get_contents($root . '/CLAUDE.md'), 'Stok miktarı hiçbir zaman doğrudan değiştirilmez'),
    implode(', ', $directStockWrites) ?: null
);

// 012: sipariş durumu kargo kaydına aynı işlemde yansır; değerler kargo_durumu_check'e uyar
$sql012 = (string)file_get_contents($root . '/database/supabase/012_order_status_updates_shipment.sql');
$sql012Body = substr($sql012, (int)strpos($sql012, 'create or replace function'));
$allowedShipmentStatuses = ['Hazırlanıyor', 'Kargoya verildi', 'Dağıtımda', 'Teslim edildi', 'Teslim edilemedi'];
preg_match_all("/when '[^']+'\\s+then '([^']+)'\\s*\\n/u", substr($sql012Body, (int)strpos($sql012Body, 'set kargo_durumu')), $shipmentValues);
assertTest(
    "012: durum değişikliği kargo kaydına yansır (Kargoya verildi, Teslim edildi, İptal → Teslim edilemedi), Gel-Al atlanır ve kargoya verilemez",
    $shipmentValues[1] === ['Kargoya verildi', 'Teslim edildi', 'Teslim edilemedi'] &&
    array_diff($shipmentValues[1], $allowedShipmentStatuses) === [] &&
    str_contains($sql012Body, 'if v_kargolu and p_yeni_durum in') &&
    str_contains($sql012Body, "raise exception 'Gel-Al siparişi kargoya verilemez.'") &&
    strpos($sql012Body, 'update public.siparis') < strpos($sql012Body, 'update public.kargo') &&
    str_contains($sql012Body, "'Sipariş iptali #' || p_siparis_id") &&
    str_contains($sql012, 'grant execute on function public.campusstock_update_order_status(bigint, text, uuid) to service_role'),
    implode(', ', $shipmentValues[1]) ?: null
);

// 013: sipariş durumu ödemeye yansır; kargo 'Hazırlanıyor' ile başlar; stok koruması yalnızca trigger içinden açılır
$sql013 = (string)file_get_contents($root . '/database/supabase/013_review_fixes_payment_shipment_stock.sql');
$orderModel013 = new \App\Models\Order();
$orderModel013->changeStatus((int)$cardOrder['id'], \App\Enums\OrderStatus::Cancelled, null);
$orderModel013->changeStatus((int)$cashOrder['id'], \App\Enums\OrderStatus::Delivered, null);
$mockOrders013 = $inMemoryData->orders;
assertTest(
    "013: teslim edilen teslimde ödeme 'Ödendi', iptal edilen ödenmiş sipariş 'İade edildi'; kargo 'Hazırlanıyor' başlar; stok koruması pg_trigger_depth ister",
    PaymentMethod::statusAfterOrderChange(\App\Enums\OrderStatus::Delivered, 'Bekliyor') === 'Ödendi' &&
    PaymentMethod::statusAfterOrderChange(\App\Enums\OrderStatus::Cancelled, 'Ödendi') === 'İade edildi' &&
    PaymentMethod::statusAfterOrderChange(\App\Enums\OrderStatus::Cancelled, 'Bekliyor') === 'Bekliyor' &&
    PaymentMethod::statusAfterOrderChange(\App\Enums\OrderStatus::Shipped, 'Ödendi') === 'Ödendi' &&
    ($mockOrders013[$cardOrder['id']]['payment_status'] ?? null) === 'İade edildi' &&
    ($mockOrders013[$cashOrder['id']]['payment_status'] ?? null) === 'Ödendi' &&
    str_contains($sql013, "set odeme_durumu = 'Ödendi'") && str_contains($sql013, "and odeme_durumu = 'Bekliyor';") &&
    str_contains($sql013, "set odeme_durumu = 'İade edildi'") && str_contains($sql013, "and odeme_durumu = 'Ödendi';") &&
    str_contains($sql013, "values (v_siparis_id, p_shipping_fee, 'Hazırlanıyor');") &&
    str_contains($sql013, 'and pg_trigger_depth() > 1') &&
    str_contains($sql013, "when 'İptal edildi'    then 'Teslim edilemedi'") &&
    str_contains($sql013, "then 'Ödendi' else 'Bekliyor' end") && !str_contains($sql013, 'Simülasyon') &&
    substr_count($sql013, 'grant execute on function') === 2 && str_ends_with(trim($sql013), 'commit;'),
    json_encode([$mockOrders013[$cardOrder['id']]['payment_status'] ?? null, $mockOrders013[$cashOrder['id']]['payment_status'] ?? null])
);
// 7. aşama: taşınan modellerin verisi yalnızca repository'den gelir.
// model dosyası => [Repositories getter'ı, setter'ı, Supabase uygulaması]
$migratedModels7 = [
    'Product'  => ['products', 'useProducts', \App\Repositories\SupabaseProductRepository::class],
    'Category' => ['categories', 'useCategories', \App\Repositories\SupabaseCategoryRepository::class],
    'University' => ['universities', 'useUniversities', \App\Repositories\SupabaseUniversityRepository::class],
    'Store'    => ['stores', 'useStores', \App\Repositories\SupabaseStoreRepository::class],
    'StockMovement' => ['stockMovements', 'useStockMovements', \App\Repositories\SupabaseStockMovementRepository::class],
    'Cart'     => ['carts', 'useCarts', \App\Repositories\SupabaseCartRepository::class],
    'Order'    => ['orders', 'useOrders', \App\Repositories\SupabaseOrderRepository::class],
    'OrderSummary' => ['orders', 'useOrders', \App\Repositories\SupabaseOrderRepository::class],
    'ReturnRequest' => ['returns', 'useReturns', \App\Repositories\SupabaseReturnRepository::class],
    'User'     => ['users', 'useUsers', \App\Repositories\SupabaseUserRepository::class],
    'Customer' => ['users', 'useUsers', \App\Repositories\SupabaseUserRepository::class],
];
resetTestData();
$modelProblems7 = [];
foreach ($migratedModels7 as $model7 => [$getter7, $setter7, $supabaseClass7]) {
    $src7 = (string)file_get_contents($root . '/app/Models/' . $model7 . '.php');
    if (str_contains($src7, 'isEnabled') || str_contains($src7, 'SupabaseClient') || str_contains($src7, 'MockDataService') ||
        preg_match('/->(select|insert|update|upsert|delete|findOne|rpc)\(\s*\x27/', $src7)) {
        $modelProblems7[] = $model7 . ': Supabase dalı veya doğrudan tablo çağrısı';
    }
    $testRepo7 = Repositories::$getter7();
    Repositories::$setter7(null);
    if (!(Repositories::$getter7() instanceof $supabaseClass7)) {
        $modelProblems7[] = $model7 . ': varsayılan repository Supabase değil';
    }
    Repositories::$setter7($testRepo7);
}
$productSrc7 = (string)file_get_contents($root . '/app/Models/Product.php');
$supabaseProductSrc7 = (string)file_get_contents($root . '/app/Repositories/SupabaseProductRepository.php');
$appRefsToInMemory7 = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app', FilesystemIterator::SKIP_DOTS)) as $phpFile) {
    if ($phpFile->getExtension() === 'php' && str_contains((string)file_get_contents($phpFile->getPathname()), 'InMemory')) {
        $appRefsToInMemory7[] = basename($phpFile->getPathname());
    }
}
assertTest(
    "Taşınan modellerde Supabase/mock dalı ve doğrudan tablo çağrısı yok; uygulama varsayılan olarak Supabase repository'lerini kullanır, bellek içi repository'ler yalnızca testlerde",
    $modelProblems7 === [] && !str_contains($productSrc7, 'Stok sayımı') &&
    !str_contains((string)file_get_contents($root . '/app/Controllers/Api/CategoryApiController.php'), 'getTree') &&
    !array_key_exists('kategori_id', (new Category())->getAll()[0] ?? []) &&
    !array_key_exists('kirtasiye_id', (new Store())->find(1) ?? ['kirtasiye_id' => 1]) && (new Store())->find(1)['university_name'] === (new University())->find(1)['name'] &&
    !array_key_exists('ad', (new University())->find(1) ?? ['ad' => 1]) && count((new Store())->getAll(1)) === 2 &&
    array_keys((new StockMovement())->getRecent(1)[0] ?? []) === ['id', 'product_id', 'product_name', 'store_id', 'store_name', 'movement_type', 'quantity', 'notes', 'created_at'] &&
    str_contains($supabaseProductSrc7, "'urun_adi'") && $appRefsToInMemory7 === [],
    implode(', ', array_merge($modelProblems7, $appRefsToInMemory7)) ?: null
);
// Kırtasiye × ürün: aynı ürün iki kırtasiyede; toplam, kırtasiye ve kritik satır doğru gelir
$productModel7 = new Product();
$noStockRowCaught7 = false;
try {
    $productModel7->adjustStock(1, 5, 'purchase', 'manual', null, null, null, 2);
} catch (Throwable $e) {
    $noStockRowCaught7 = str_contains($e->getMessage(), 'stok kaydı yok');
}
$productModel7->update(1, ['sale_price' => 190, 'store_id' => 2]);
$productModel7->adjustStock(1, 2, 'purchase', 'manual', null, null, null, 2);
$critical7 = array_column($productModel7->getCriticalStock(50), null, 'id');
$negativeCaught7 = false;
try {
    $productModel7->adjustStock(1, -3, 'adjustment', 'manual', null, null, null, 2);
} catch (Throwable $e) {
    $negativeCaught7 = str_contains($e->getMessage(), 'Yetersiz stok');
}
assertTest(
    "Stok satırı olmayan kırtasiyede hareket reddedilir; fiyat satırı açar; toplam, kırtasiye ve kritik satır ayrı hesaplanır; miktar hiçbir hareketle sıfırın altına inmez",
    $noStockRowCaught7 && $negativeCaught7 &&
    (float)$productModel7->find(1)['current_stock'] === 47.0 &&
    (float)$productModel7->find(1, 1)['current_stock'] === 45.0 && (float)$productModel7->find(1, 1)['sale_price'] === 185.0 &&
    (float)$productModel7->find(1, 2)['current_stock'] === 2.0 && (float)$productModel7->find(1, 2)['sale_price'] === 190.0 &&
    (int)($critical7[1]['store_id'] ?? 0) === 2 && (float)($critical7[1]['current_stock'] ?? -1) === 2.0 &&
    $productModel7->getStoreStockSnapshot(2) === [1 => 2] &&
    abs($productModel7->getInventoryValue(2) - 380.0) < 0.001 &&
    count((new Category())->getAll()) === 5 && (int)(array_column((new Category())->getAll(), null, 'id')[1]['product_count'] ?? 0) === 4
);
resetTestData();
// Sipariş tek işlemdir: fiyat değiştiyse (409) veya stok yetmiyorsa (422) hiçbir şey yazılmaz
$order7 = new \App\Models\Order();
$orderPayload7 = [
    'student_id' => '3', 'store_id' => 1, 'subtotal' => 185.0 * 2, 'shipping_fee' => 0.0,
    'delivery_type' => DeliveryType::Pickup, 'payment_method' => PaymentMethod::PayOnDelivery,
    'clear_cart' => false, 'card_holder' => null, 'card_last4' => null,
];
$ordersBefore7 = count($inMemoryData->orders);
$movementsBefore7 = count($inMemoryData->movements);
$stockBefore7 = $inMemoryData->stocks['1:1']['quantity'];
$orderErrors7 = [];
foreach ([
    [['subtotal' => 999.0] + $orderPayload7, [['product_id' => 1, 'quantity' => 2]]],
    [['subtotal' => 185.0 + 160.0 * 7] + $orderPayload7, [['product_id' => 1, 'quantity' => 1], ['product_id' => 2, 'quantity' => 7]]],
] as [$payload7, $items7]) {
    try {
        $order7->createOrder($payload7, $items7);
    } catch (DomainException $e) {
        $orderErrors7[] = $e->getCode();
    }
}
$placed7 = $order7->createOrder($orderPayload7, [['product_id' => 1, 'quantity' => 2]]);
$order7->changeStatus((int)$placed7['id'], \App\Enums\OrderStatus::Cancelled, null);
assertTest(
    "Sipariş tek işlemde yazılır: fiyat değiştiyse 409, stok yetmiyorsa 422 ve hiçbir şey yazılmaz; iptal stoğu geri ekler",
    $orderErrors7 === [409, 422] &&
    count($inMemoryData->orders) === $ordersBefore7 + 1 && count($inMemoryData->movements) === $movementsBefore7 + 2 &&
    $inMemoryData->stocks['1:1']['quantity'] === $stockBefore7 &&
    ($placed7['order_no'] ?? null) === 'SIP-' . str_pad((string)$placed7['id'], 5, '0', STR_PAD_LEFT) &&
    ($placed7['pickup_code'] ?? null) !== null && (float)$placed7['total_amount'] === 370.0
);
resetTestData();

// Erişilebilirlik: çizilen sayfada etiketler, alt metinleri, gruplar ve bağlantı hedefleri
[$a11yHtml, $a11yWarnings] = $renderShop([
    'currentUser' => ['id' => '3', 'university_id' => 1],
    'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => null], ['id' => 2, 'name' => 'Kuzey', 'address' => 'B']],
    'selectedStore' => ['id' => 1, 'name' => 'Merkez'],
    'products' => [['id' => 1, 'name' => 'Kalem', 'category_name' => 'Yazı', 'image_url' => 'k.jpg', 'sale_price' => 25.5, 'current_stock' => 7]],
    'cart' => ['cart_id' => 9, 'total' => 25.5, 'quantity' => 1, 'items' => [
        1 => ['id' => 1, 'name' => 'Kalem', 'image_url' => 'k.jpg', 'sale_price' => 25.5, 'current_stock' => 7, 'quantity' => 1, 'line_total' => 25.5, 'available' => true],
    ]],
    'deliveryOptions' => (new ShopService())->deliveryOptions(25.5),
    'shopFlash' => null,
]);
preg_match_all('/<(input|select)\b[^>]*>/i', $a11yHtml, $formFields);
$unlabelled = [];
foreach ($formFields[0] as $field) {
    if (preg_match('/type="(hidden|radio)"/', $field)) {
        continue; // radyolar <label> içinde; gizli alanlar görünmez
    }
    $id = preg_match('/\bid="([^"]+)"/', $field, $m) ? $m[1] : null;
    if ($id === null || (!str_contains($a11yHtml, 'for="' . $id . '"') && !str_contains($field, 'aria-label'))) {
        $unlabelled[] = $field;
    }
}
preg_match_all('/<img\b[^>]*>/i', $a11yHtml, $images);
preg_match_all('/href="#([^"]+)"/', $a11yHtml, $anchors);
$brokenAnchors = array_values(array_filter(array_unique($anchors[1]), fn(string $id): bool => !str_contains($a11yHtml, 'id="' . $id . '"')));
assertTest(
    "Erişilebilirlik: her görünür alanın etiketi var, görsellerin alt özniteliği var, sayfa içi bağlantılar var olan yere gider, gruplar fieldset/legend",
    $a11yWarnings === [] && $unlabelled === [] && count($images[0]) >= 2 &&
    array_filter($images[0], fn(string $img): bool => !str_contains($img, 'alt=')) === [] &&
    $brokenAnchors === [] && substr_count($a11yHtml, '<legend') === 2 && str_contains($a11yHtml, 'aria-current="true"') &&
    preg_match('/<button[^>]*data-shop-filter="\*"[^>]*aria-pressed="true"/', $a11yHtml) === 1 &&
    str_contains($a11yHtml, 'ürününü sepetten çıkar'),
    implode('; ', array_merge(array_map(fn(string $f): string => 'etiketsiz: ' . substr($f, 0, 60), $unlabelled), array_map(fn(string $a): string => 'kırık #' . $a, $brokenAnchors)))  ?: null
);
[$noStoreHtml] = $renderShop([
    'currentUser' => ['id' => '3', 'university_id' => 1], 'stores' => [], 'selectedStore' => null, 'products' => [],
    'cart' => ['cart_id' => null, 'items' => [], 'total' => 0.0, 'quantity' => 0], 'deliveryOptions' => [], 'shopFlash' => null,
]);
assertTest(
    // Üniversitesi olmayan öğrenci görünüme gelmez; ShopController onu /account/university'ye yönlendirir.
    "Kırtasiyesi olmayan öğrencide karşılama bağlantısı var olmayan #store-select-heading'e gitmez; görünür son kontrol saati canlı bölgenin dışında",
    !str_contains($noStoreHtml, '#store-select-heading') &&
    str_contains((string)file_get_contents($root . '/app/Controllers/ShopController.php'), "redirect('/account/university')") &&
    preg_match('#aria-live="polite">[^<]*</div>\s*<small id="stock-sync-time"#', $shopHtml) === 1 &&
    str_contains($shopJs6c, 'lastCheck.textContent')
);
$inMemoryData->carts = [];
resetTestData();

// --- 7. aşama: gün sınırları Europe/Istanbul saatinde, ofsetli gönderilir ---
$tzOrder = static fn(int $id, string $createdAt): array => ['id' => $id, 'student_id' => '3', 'store_id' => 2, 'order_status' => 'Teslim edildi',
    'payment_method' => 'Gel-Al (Teslimde)', 'payment_status' => 'Ödendi', 'card_holder' => null, 'card_last4' => null,
    'shipping_fee' => null, 'shipment_status' => null, 'total_amount' => 10.0, 'created_at' => $createdAt, 'items' => []];
$inMemoryData->orders[201] = $tzOrder(201, '2026-03-14 23:59:59');
$inMemoryData->orders[202] = $tzOrder(202, '2026-03-15 00:30:00'); // UTC'de hâlâ 14 Mart (21:30)
$inMemoryData->orders[203] = $tzOrder(203, '2026-03-15 02:59:00');
$inMemoryData->orders[204] = $tzOrder(204, '2026-03-16 00:00:00');
$tzSummary = new \App\Models\OrderSummary();
$tzDaily = $tzSummary->getDailySummary('2026-03-15', 2);
$tzMonthly = $tzSummary->getMonthlySummary('2026-03', 2);
$tzIstanbul = new DateTimeZone('Europe/Istanbul');
$tzFilter = \App\Repositories\SupabaseOrderRepository::dateRangeFilter(
    new DateTimeImmutable('2026-03-15 00:00:00', $tzIstanbul),
    new DateTimeImmutable('2026-03-16 00:00:00', $tzIstanbul)
);
$badCalendarDate = false;
try {
    $tzSummary->getDailySummary('2026-02-30');
} catch (InvalidArgumentException) {
    $badCalendarDate = true;
}
assertTest(
    "Günlük özet İstanbul gece yarısından sayar (00:30'daki sipariş o güne girer); Supabase'e sınırlar ofsetli ve tırnaklı gider",
    $tzDaily['total_orders_count'] === 2 && $tzMonthly['total_orders_count'] === 4 &&
    $tzFilter === ['and' => '(tarih.gte."2026-03-15T00:00:00+03:00",tarih.lt."2026-03-16T00:00:00+03:00")'] &&
    \App\Repositories\SupabaseOrderRepository::dateRangeFilter(new DateTimeImmutable('2026-03-15 00:00:00', $tzIstanbul), null) === ['tarih' => 'gte.2026-03-15T00:00:00+03:00'] &&
    $badCalendarDate && date_default_timezone_get() === 'Europe/Istanbul',
    'gün: ' . $tzDaily['total_orders_count'] . ', ay: ' . $tzMonthly['total_orders_count']
);
resetTestData();

// --- 7. aşama (code-review): büyük tablolar 1000 satır sınırına takılmadan sayfalı okunur ---
$pagingClient = SupabaseClient::getInstance();
$pagingClient->clearCache();
$pagingBuilder = new ReflectionMethod(SupabaseClient::class, 'buildQueryString');
$pagingBuilder->setAccessible(true);
$pagingCache = new ReflectionProperty(SupabaseClient::class, 'requestCache');
$pagingCache->setAccessible(true);
$pagingQuery = ['select' => 'urun_id', 'order' => 'urun_id.asc'];
$pagingRows = [];
foreach ([[0, 1000], [1000, 5]] as [$pageOffset, $pageSize]) {
    $pageKey = 'urun:' . hash('sha256', $pagingBuilder->invoke($pagingClient, $pagingQuery + ['limit' => SupabaseClient::PAGE_SIZE, 'offset' => $pageOffset]));
    $pagingRows[$pageKey] = array_map(static fn(int $i): array => ['urun_id' => $i], range($pageOffset + 1, $pageOffset + $pageSize));
}
$pagingCache->setValue($pagingClient, $pagingRows);
$pagedRows = $pagingClient->selectAllPages('urun', $pagingQuery, 0, true);
$pagingClient->clearCache();
$unpagedReads = [];
foreach (glob($root . '/app/Repositories/Supabase*Repository.php') as $repoFile) {
    if (preg_match_all("/->select\(\s*'(urun|stok|kategori|kullanici|yonetici|genel_admin|kadmin|iade)'/", (string)file_get_contents($repoFile), $m)) {
        $unpagedReads[] = basename($repoFile) . ': ' . implode(',', $m[1]);
    }
}
assertTest(
    "1000'den fazla satır sayfalarla eksiksiz okunur; ürün, stok, kategori sayımı, kullanıcı ve iade okumaları sayfalı",
    count($pagedRows) === 1005 && $pagedRows[1004]['urun_id'] === 1005 &&
    $unpagedReads === ['SupabaseUserRepository.php: kadmin'], // yalnızca tek yöneticinin atamaları (managerStoreIds)
    implode('; ', $unpagedReads) ?: null
);

// --- 7. aşama (K7): yerel mod yok; Supabase ayarı eksikse uygulama açılmaz ---
$savedSupabaseUrl = getenv('SUPABASE_URL');
$savedSupabaseKey = getenv('SUPABASE_SERVICE_KEY');
putenv('SUPABASE_URL=');
putenv('SUPABASE_SERVICE_KEY=');
$missingBoth = SupabaseClient::missingSettings();
putenv('SUPABASE_URL=https://xxxxxxxxxxxx.supabase.co');
putenv('SUPABASE_SERVICE_KEY=sb_secret_test');
$placeholderUrl = SupabaseClient::missingSettings();
putenv('SUPABASE_URL=https://ornek.supabase.co');
$configComplete = SupabaseClient::missingSettings();
putenv($savedSupabaseUrl === false ? 'SUPABASE_URL' : 'SUPABASE_URL=' . $savedSupabaseUrl);
putenv($savedSupabaseKey === false ? 'SUPABASE_SERVICE_KEY' : 'SUPABASE_SERVICE_KEY=' . $savedSupabaseKey);
unset($savedSupabaseKey);
$indexSrcK7 = (string)file_get_contents($root . '/index.php');
$bootCheckAt = strpos($indexSrcK7, 'SupabaseClient::missingSettings()');
$localModeRefs = [];
foreach (['app', 'routes'] as $dirK7) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dirK7, FilesystemIterator::SKIP_DOTS)) as $fileK7) {
        $srcK7 = (string)file_get_contents($fileK7->getPathname());
        if (preg_match('/MockDataService|isEnabled\(\)|DB_CONNECTION/', $srcK7) === 1) {
            $localModeRefs[] = substr($fileK7->getPathname(), strlen($root) + 1);
        }
    }
}
assertTest(
    "Yerel mod yok: Supabase ayarı eksikse uygulama 503 ve açıklayıcı mesajla açılmaz; MockDataService ve isEnabled() dalları kalmadı",
    $missingBoth === ['SUPABASE_URL', 'SUPABASE_SERVICE_KEY'] && $placeholderUrl === ['SUPABASE_URL'] && $configComplete === [] &&
    $bootCheckAt !== false && $bootCheckAt < strpos($indexSrcK7, 'session_start()') && $bootCheckAt < strpos($indexSrcK7, 'routes/web.php') &&
    str_contains($indexSrcK7, 'http_response_code(503)') && str_contains($indexSrcK7, "header('Content-Type: application/json; charset=utf-8')") && !str_contains($indexSrcK7, 'SUPABASE_SERVICE_KEY\')') &&
    !class_exists('App\\Services\\MockDataService') && !method_exists(SupabaseClient::class, 'isEnabled') && $localModeRefs === [] &&
    !str_contains((string)file_get_contents($root . '/.env.example'), 'DB_CONNECTION'),
    implode(', ', $localModeRefs) ?: null
);

// Duman testi: panel ve hesap sayfaları her rolde controller üzerinden, bellek içi veriyle
// uyarısız ve TypeError'sız çizilir (view'lar strict_types ile çalışır).
resetTestData();
$smokeUsers = [];
foreach ((new User())->getAllUsers() as $smokeProfile) {
    $smokeUsers[$smokeProfile['role_slug']] ??= $smokeProfile;
}
$smokeUsers['uye'] = (new User())->find(3);
$smokePages = [
    null    => [['/login', AuthController::class, 'login', []], ['/register', AuthController::class, 'register', []]],
    'uye'   => [
        ['/dashboard', DashboardController::class, 'index', []], ['/shop', ShopController::class, 'index', ['store_id' => '1']],
        ['/account/orders', AccountController::class, 'orders', []], ['/account/university', AccountController::class, 'university', []],
        ['/account/email', AccountController::class, 'email', []],
    ],
    'kadmin' => [
        ['/dashboard', DashboardController::class, 'index', []], ['/products', StockController::class, 'index', []],
        ['/products?tab=critical', StockController::class, 'index', ['tab' => 'critical']],
        ['/products/detail', StockController::class, 'detail', ['id' => '1']], ['/products/movements', StockController::class, 'movements', []],
        ['/orders', OrderController::class, 'index', []], ['/orders/detail', OrderController::class, 'detail', ['id' => '1']],
        ['/reports', ReportController::class, 'index', []], ['/reports/pdf', ReportController::class, 'pdf', []],
        ['/returns', ReturnController::class, 'index', []],
    ],
    'admin' => [
        ['/dashboard', DashboardController::class, 'index', []], ['/products', StockController::class, 'index', []],
        ['/products/detail', StockController::class, 'detail', ['id' => '1']], ['/products/movements', StockController::class, 'movements', []],
        ['/orders', OrderController::class, 'index', []], ['/orders/detail', OrderController::class, 'detail', ['id' => '2']],
        ['/categories', CategoryController::class, 'index', []], ['/customers', CustomerController::class, 'index', []],
        ['/reports', ReportController::class, 'index', []], ['/reports/pdf', ReportController::class, 'pdf', []],
        ['/stores', StoreController::class, 'index', []], ['/returns', ReturnController::class, 'index', []],
        ['/users', UserController::class, 'index', []],
    ],
];
$smokeProblems = [];
$smokeRendered = 0;
$savedSmokeGet = $_GET;
foreach ($smokePages as $smokeRole => $pages) {
    foreach ($pages as [$smokePath, $smokeClass, $smokeMethod, $smokeQuery]) {
        Auth::logout();
        if ($smokeRole !== '') {
            Auth::login($smokeUsers[$smokeRole]);
        }
        $_GET = $smokeQuery;
        $label = ($smokeRole !== '' ? $smokeRole : 'misafir') . ' ' . $smokePath;
        set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$smokeProblems, $label): bool {
            $smokeProblems[] = "{$label}: {$msg} @ " . basename($file) . ":{$line}";
            return true;
        });
        ob_start();
        try {
            (new $smokeClass())->$smokeMethod();
            $html = (string)ob_get_clean();
            if (!str_contains($html, '</html>')) {
                $smokeProblems[] = "{$label}: sayfa tamamlanmadı";
            }
            $smokeRendered++;
        } catch (Throwable $e) {
            ob_end_clean();
            $smokeProblems[] = "{$label}: " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
        }
        restore_error_handler();
    }
}
Auth::logout();
$_GET = $savedSmokeGet;
assertTest(
    "Duman testi: {$smokeRendered} panel/hesap sayfası her rolde uyarısız ve TypeError'sız çizilir",
    $smokeProblems === [] && $smokeRendered === array_sum(array_map('count', $smokePages)),
    implode("\n   ", array_slice(array_unique($smokeProblems), 0, 25)) ?: null
);

// Pano mantığı DashboardService'te: ay etiketleri art arda son üç ay, kategori grafiği
// ürünü olan kategoriler, arama en az iki karakter, kırtasiye özeti yalnızca o kırtasiye.
resetTestData();
$dashboardService = new DashboardService();
$adminOverview = $dashboardService->adminOverview();
$expectedMonths = [];
for ($back = 2; $back >= 0; $back--) {
    $expectedMonths[] = (new DateTimeImmutable('first day of this month'))->modify("-{$back} months")->format('Y-m');
}
$storeOverview = $dashboardService->storeOverview(1, null);
$otherStoreOverview = $dashboardService->storeOverview(999, null);
$searchResults = $dashboardService->searchProducts('  k ', null);
$firstProductName = (string)((new Product())->getAll()[0]['name'] ?? '');
$searchHits = $dashboardService->searchProducts(mb_substr($firstProductName, 0, 4), 1);
assertTest(
    "Pano verisi DashboardService'ten gelir; aylar art arda, arama en az 2 karakter, kırtasiye özeti kırtasiyeye özel",
    $adminOverview['chartTrendLabels'] === $expectedMonths
        && count($adminOverview['chartTrendData']) === 3
        && count($adminOverview['chartCategoryLabels']) === count($adminOverview['chartCategoryData'])
        && !in_array(0, $adminOverview['chartCategoryData'], true)
        && array_keys($adminOverview['stats']) === ['total_stock_items', 'critical_stock', 'member_count', 'daily_order_count', 'daily_revenue']
        && count($adminOverview['recentActivities']) <= DashboardService::RECENT_MOVEMENT_LIMIT
        && $storeOverview['stats']['total_stock_items'] > 0
        && $otherStoreOverview['stats']['total_stock_items'] === 0
        && $otherStoreOverview['recentActivities'] === []
        && $searchResults === []
        && $firstProductName !== '' && $searchHits !== []
        && array_keys($searchHits[0]) === ['type', 'title', 'subtitle', 'url']
);

// Hesap işlemleri AccountService'te: üniversite seçimi listede olmalı; e-posta değişikliği
// şifreyle yeniden doğrular, başka kullanıcının bilgisini ve kullanılamayan adresi reddeder.
resetTestData();
$accountAuth = new FakeAuthServerForTests([
    'ogrenci@kampus.test' => ['password' => 'Dogru.123', 'user' => ['id' => '3', 'email' => 'ogrenci@kampus.test']],
    'diger@kampus.test'   => ['password' => 'Dogru.123', 'user' => ['id' => '4', 'email' => 'diger@kampus.test']],
]);
$accountService = new AccountService(authServer: $accountAuth);
$accountMessage = static function (callable $call): ?string {
    try {
        $call();
        return null;
    } catch (DomainException $e) {
        return $e->getMessage();
    }
};
$universityIdForAccount = (int)((new University())->getAll()[0]['id'] ?? 0);
$accountChecks = [
    'geçersiz üniversite'   => $accountMessage(fn() => $accountService->changeUniversity('3', ['1'], [])) === 'Lütfen listeden geçerli bir üniversite seçin.',
    'listede olmayan'       => $accountMessage(fn() => $accountService->changeUniversity('3', '99999', [])) === 'Seçilen üniversite listede bulunamadı. Lütfen tekrar seçin.',
    'geçerli üniversite'    => $universityIdForAccount > 0 && $accountService->changeUniversity('3', (string)$universityIdForAccount, []) === $universityIdForAccount,
    'aynı e-posta'          => $accountMessage(fn() => $accountService->requestEmailChange('3', 'ogrenci@kampus.test', 'Dogru.123', 'OGRENCI@kampus.test')) === 'Yeni e-posta mevcut e-postadan farklı olmalıdır.',
    'yanlış şifre'          => $accountMessage(fn() => $accountService->requestEmailChange('3', 'ogrenci@kampus.test', 'yanlis', 'yeni@kampus.test')) === 'Mevcut e-posta veya şifre doğrulanamadı.',
    'başka kullanıcı'       => $accountMessage(fn() => $accountService->requestEmailChange('3', 'diger@kampus.test', 'Dogru.123', 'yeni@kampus.test')) === 'Girilen bilgiler oturum açmış kullanıcıya ait değil.',
    'kullanılamayan adres'  => $accountMessage(fn() => $accountService->requestEmailChange('3', 'ogrenci@kampus.test', 'Dogru.123', 'alinmis@example.com')) === 'Yeni e-posta adresi kullanılamıyor veya başka bir hesaba bağlı.',
    'hiç güncelleme olmadı' => $accountAuth->emailUpdates === [],
    'başarılı istek'        => $accountMessage(fn() => $accountService->requestEmailChange('3', ' ogrenci@kampus.test ', 'Dogru.123', 'yeni@kampus.test')) === null
        && count($accountAuth->emailUpdates) === 1 && $accountAuth->emailUpdates[0]['email'] === 'yeni@kampus.test',
];
$accountControllerSource = (string)file_get_contents(__DIR__ . '/../app/Controllers/AccountController.php');
assertTest(
    "Hesap işlemleri AccountService'te; controller SupabaseClient'ı doğrudan kullanmaz",
    !in_array(false, $accountChecks, true) && !str_contains($accountControllerSource, 'SupabaseClient'),
    implode(', ', array_keys(array_filter($accountChecks, fn(bool $ok): bool => !$ok)))
);

// Kayıt RegistrationService'te: eksik alanlar 422 + alan hataları, listede olmayan üniversite 422,
// kayıtlı e-posta (büyük/küçük harf farkıyla) 409; controller yalnızca yanıtı yazar.
resetTestData();
$registrationBase = [
    'first_name' => 'Deniz', 'last_name' => 'Kaya', 'email' => 'deniz@kampus.test',
    'password' => 'abc12345', 'password_confirmation' => 'abc12345', 'phone' => '05321234568',
    'university_id' => '1', 'city' => 'Ankara', 'district' => 'Çankaya',
    'neighborhood' => 'Merkez', 'street' => 'Bir sokak', 'zipcode' => '06100',
];
$registrationRejection = static function (array $input): ?\App\Services\RegistrationRejected {
    try {
        (new \App\Services\RegistrationService())->register($input);
        return null;
    } catch (\App\Services\RegistrationRejected $e) {
        return $e;
    }
};
$missingFields = $registrationRejection(['email' => 'x']);
$unknownUniversity = $registrationRejection(['university_id' => '99999'] + $registrationBase);
$firstRegistration = $registrationRejection($registrationBase);
$repeatRegistration = $registrationRejection(['email' => 'DENIZ@kampus.test'] + $registrationBase);
assertTest(
    "Kayıt RegistrationService'te: 422 alan hataları, listede olmayan üniversite 422, kayıtlı e-posta 409",
    $missingFields?->getCode() === 422 && isset($missingFields->fieldErrors['first_name'], $missingFields->fieldErrors['email'])
        && $unknownUniversity?->getCode() === 422 && array_keys($unknownUniversity->fieldErrors) === ['university_id']
        && $firstRegistration === null
        && $repeatRegistration?->getCode() === 409 && array_keys($repeatRegistration->fieldErrors) === ['email']
        && !str_contains((string)file_get_contents(__DIR__ . '/../app/Controllers/Api/AuthApiController.php'), 'Validator::make')
);

// Stok ekranı StockService'te: özet sayılar, sekme süzmesi ve elle stok hareketi kuralları.
// Elle hareket yalnızca atanmış KAdmin'le, pozitif miktarla, kırtasiyedeki ürüne yapılır ve
// stok_hareket kaydı oluşturur. Dönüş adresi yalnızca uygulamanın kendi sayfası olabilir.
resetTestData();
$stockService = new \App\Services\StockService();
$stockOverview = $stockService->overview(1, '', '', \App\Services\StockService::TAB_ALL);
$outOfStockOverview = $stockService->overview(1, '', '', \App\Services\StockService::TAB_OUT_OF_STOCK);
$stockProductId = (int)($stockOverview['products'][0]['id'] ?? 0);
$stockBefore = (float)((new Product())->find($stockProductId, 1)['current_stock'] ?? 0);
$movementCountBefore = count((new StockMovement())->getAll(['product_id' => $stockProductId, 'store_id' => 1]));
$stockRule = static function (callable $call): int|string {
    try {
        $call();
        return 'ok';
    } catch (DomainException $e) {
        return $e->getCode() === 403 ? 403 : $e->getMessage();
    }
};
$stockManager = new \App\Helpers\Actor('k1', 'kadmin', [1]);
$stockRules = [
    'oturum yok'          => $stockRule(fn() => $stockService->recordManualMovement(null, 1, $stockProductId, '2', 1, 'not')) === 403,
    'genel admin'         => $stockRule(fn() => $stockService->recordManualMovement(new \App\Helpers\Actor('a1', 'admin'), 1, $stockProductId, '2', 1, 'not')) === 403,
    'atanmamış kırtasiye' => $stockRule(fn() => $stockService->recordManualMovement($stockManager, 2, $stockProductId, '2', 1, 'not')) === 403,
    'sıfır miktar'        => $stockRule(fn() => $stockService->recordManualMovement($stockManager, 1, $stockProductId, '0', 1, 'not')) === 'Miktar 1 veya daha büyük bir tam sayı olmalıdır.',
    'sayı olmayan miktar' => $stockRule(fn() => $stockService->recordManualMovement($stockManager, 1, $stockProductId, 'iki', 1, 'not')) === 'Miktar 1 veya daha büyük bir tam sayı olmalıdır.',
    'bilinmeyen ürün'     => $stockRule(fn() => $stockService->recordManualMovement($stockManager, 1, 99999, '2', 1, 'not')) === 'Bu ürün seçili kırtasiyede bulunamadı.',
    'giriş'               => $stockRule(fn() => $stockService->recordManualMovement($stockManager, 1, $stockProductId, '3', 1, 'Elle giriş')) === 'ok',
    'çıkış'               => $stockRule(fn() => $stockService->recordManualMovement($stockManager, 1, $stockProductId, '1', -1, 'Elle çıkış')) === 'ok',
];
$stockAfter = (float)((new Product())->find($stockProductId, 1)['current_stock'] ?? 0);
$movementCountAfter = count((new StockMovement())->getAll(['product_id' => $stockProductId, 'store_id' => 1]));
// Dönüş adresi isteğin sunucusuyla karşılaştırılır; APP_URL'deki adres farklı olabilir (localhost / 127.0.0.1).
$savedHttpHost = $_SERVER['HTTP_HOST'] ?? null;
$_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
$returnBasePath = rtrim('/' . trim((string)parse_url(base_url(), PHP_URL_PATH), '/'), '/');
$returnOrigin = 'http://127.0.0.1:8000' . $returnBasePath;
$returnChecks = [
    'aynı sunucu'      => StockController::localReturnPath($returnOrigin . '/products/detail?id=3&store_id=2', '/products') === '/products/detail?id=3&store_id=2',
    'başka site'       => StockController::localReturnPath('https://kotu.example/products', '/products') === '/products',
    'başka port'       => StockController::localReturnPath('http://127.0.0.1:9999' . $returnBasePath . '/products/detail?id=3', '/products') === '/products',
    'çift eğik çizgi'  => StockController::localReturnPath($returnOrigin . '//kotu.example', '/products') === '/products',
    'dizi'             => StockController::localReturnPath(['dizi'], '/products') === '/products',
    'yok'              => StockController::localReturnPath(null, '/products') === '/products',
];
$_SERVER['HTTP_HOST'] = '';
$returnChecks['sunucu bilinmiyor'] = StockController::localReturnPath($returnOrigin . '/products/detail?id=3', '/products') === '/products';
if ($savedHttpHost === null) {
    unset($_SERVER['HTTP_HOST']);
} else {
    $_SERVER['HTTP_HOST'] = $savedHttpHost;
}
$stockRules['kesirli miktar'] = $stockRule(fn() => $stockService->recordManualMovement($stockManager, 1, $stockProductId, '2.5', 1, 'not')) === 'Miktar 1 veya daha büyük bir tam sayı olmalıdır.';
$stockRules['yetersiz stok'] = str_starts_with((string)$stockRule(fn() => $stockService->recordManualMovement($stockManager, 1, $stockProductId, (string)((int)$stockAfter + 1), -1, 'not')), 'Yetersiz stok: ');
assertTest(
    "Stok ekranı StockService'te: özet ve sekme doğru; elle hareket kuralları, stok_hareket kaydı ve yerel dönüş adresi",
    $stockProductId > 0
        && $stockOverview['totalProductCount'] === count($stockOverview['products'])
        && count($outOfStockOverview['products']) === $stockOverview['outOfStockCount']
        && !in_array(false, $stockRules, true)
        && abs($stockAfter - ($stockBefore + 2)) < 0.001
        && $movementCountAfter === $movementCountBefore + 2
        && !in_array(false, $returnChecks, true),
    implode(', ', array_keys(array_filter($stockRules + $returnChecks, fn(bool $ok): bool => !$ok))) ?: null
);

// API'de kırtasiye/üniversite erişimi tek yerde (StoreAccessService): birden fazla kırtasiyeye
// atanmış KAdmin hepsini görür (yalnızca birincisini değil); öğrenci kendi üniversitesini.
resetTestData();
$storeAccess = new \App\Services\StoreAccessService();
$multiManager = \App\Helpers\Actor::fromUser(['id' => 'k9', 'role_slug' => 'kadmin', 'store_ids' => [1, 3]]);
$accessStudent = \App\Helpers\Actor::fromUser(['id' => '3', 'role_slug' => 'uye', 'university_id' => 2]);
$accessAdmin = \App\Helpers\Actor::fromUser(['id' => 'a1', 'role_slug' => 'admin']);
$storeIdsOf = static fn(array $stores): array => array_map(fn(array $s): int => (int)$s['id'], $stores);
$managedError = static function (callable $call): ?int {
    try {
        $call();
        return null;
    } catch (DomainException $e) {
        return $e->getCode();
    }
};
$apiControllerSources = implode('', array_map('file_get_contents', glob(__DIR__ . '/../app/Controllers/Api/*.php') ?: []));
$accessChecks = [
    'kadmin kırtasiyeleri'   => $storeIdsOf($storeAccess->visibleStores($multiManager)) === [1, 3],
    'kadmin süzgeçli'        => $storeIdsOf($storeAccess->visibleStores($multiManager, 2)) === [3],
    'kadmin ikinci kırtasiye' => $storeAccess->canViewStore($multiManager, ['id' => 3, 'university_id' => 2])
        && !$storeAccess->canViewStore($multiManager, ['id' => 2, 'university_id' => 1]),
    'kadmin üniversiteleri'  => $storeAccess->visibleUniversityIds($multiManager) === [1, 2],
    'öğrenci kırtasiyeleri'  => $storeIdsOf($storeAccess->visibleStores($accessStudent)) === [3]
        && $storeAccess->visibleStores($accessStudent, 1) === [],
    'öğrenci üniversitesi'   => $storeAccess->canViewUniversity($accessStudent, 2) && !$storeAccess->canViewUniversity($accessStudent, 1),
    'admin hepsi'            => count($storeAccess->visibleStores($accessAdmin)) === 3 && $storeAccess->visibleUniversityIds($accessAdmin) === null,
    'yönetim kırtasiyesi'    => $storeAccess->managedStoreId($multiManager, null) === 1
        && $storeAccess->managedStoreId($multiManager, 3) === 3
        && $managedError(fn() => $storeAccess->managedStoreId($multiManager, 2)) === 403
        && $managedError(fn() => $storeAccess->managedStoreId(\App\Helpers\Actor::fromUser(['id' => 'k0', 'role_slug' => 'kadmin']), null)) === 403
        && $managedError(fn() => $storeAccess->managedStoreId($accessStudent, null)) === 403
        && $storeAccess->managedStoreId($accessAdmin, null) === null,
    'controller\'da rol dalı yok' => !str_contains($apiControllerSources, "(\$user['store_id'] ?? 0)")
        && !str_contains($apiControllerSources, 'function assignedStoreId')
        && !str_contains($apiControllerSources, 'function getAllowedUniversityId'),
];
assertTest(
    "API kırtasiye/üniversite erişimi StoreAccessService'te; çok kırtasiyeli KAdmin hepsini görür",
    !in_array(false, $accessChecks, true),
    implode(', ', array_keys(array_filter($accessChecks, fn(bool $ok): bool => !$ok))) ?: null
);

// API (code-review düzeltmeleri): KAdmin atamaları oturumdaki kopyadan değil depodan okunur;
// geçersiz ?store_id= 400 döner; /universities/{id}/stores KAdmin'e yalnızca atandığı kırtasiyeleri verir.
resetTestData();
$captureApi = static function (object $controller, string $method, array $args, array $query): array {
    $savedGet = $_GET;
    $_GET = $query;
    try {
        $controller->$method(...$args);
        return [0, null];
    } catch (CapturedApiResponse $r) {
        return [$r->status, $r->data];
    } finally {
        $_GET = $savedGet;
    }
};
$capturingProductApi = new class extends \App\Controllers\Api\ProductApiController {
    protected function json(mixed $data, int $statusCode = 200): never
    {
        throw new CapturedApiResponse($data, $statusCode);
    }
};
$capturingUniversityApi = new class extends \App\Controllers\Api\UniversityApiController {
    protected function json(mixed $data, int $statusCode = 200): never
    {
        throw new CapturedApiResponse($data, $statusCode);
    }
};
$apiManager = (new User())->storeUser([
    'email' => 'api-kadmin@example.test', 'password' => 'Yonetici.2026', 'role_id' => 2,
    'first_name' => 'Api', 'last_name' => 'Yonetici', 'store_ids' => [1, 3],
]);
Auth::login((new User())->find($apiManager['id']));
[$beforeRevokeStatus] = $captureApi($capturingProductApi, 'index', [], ['store_id' => '3']);
(new User())->updateUser($apiManager['id'], ['first_name' => 'Api', 'last_name' => 'Yonetici', 'store_ids' => [1]]);
[$afterRevokeStatus] = $captureApi($capturingProductApi, 'index', [], ['store_id' => '3']);
[$zeroStoreStatus] = $captureApi($capturingProductApi, 'index', [], ['store_id' => '0']);
[$textStoreStatus] = $captureApi($capturingProductApi, 'index', [], ['store_id' => 'abc']);
[$ownStoreStatus] = $captureApi($capturingProductApi, 'index', [], ['store_id' => '1']);
[$universityStoresStatus, $universityStores] = $captureApi($capturingUniversityApi, 'stores', ['1'], []);
Auth::logout();
$universityStoreIds = array_map(fn(array $s): int => (int)$s['id'], $universityStores['data'] ?? []);
assertTest(
    "API: geri alınan KAdmin ataması hemen geçerli, geçersiz store_id 400, üniversitenin kırtasiyeleri KAdmin'e süzülür",
    $beforeRevokeStatus === 200 && $afterRevokeStatus === 403
        && $zeroStoreStatus === 400 && $textStoreStatus === 400 && $ownStoreStatus === 200
        && $universityStoresStatus === 200 && $universityStoreIds === [1],
    json_encode([$beforeRevokeStatus, $afterRevokeStatus, $zeroStoreStatus, $textStoreStatus, $ownStoreStatus, $universityStoresStatus, $universityStoreIds])
);

// Pano: grafik verisi inline script yerine canvas özniteliklerinde, kaçışlı JSON olarak gelir;
// sayaç ve grafikler public/assets/js/dashboard.js modülündedir.
[$dashboardHtml, $dashboardWarnings] = renderPanelView('dashboard/index', [
    'stats'               => ['total_stock_items' => 3],
    'recentActivities'    => [['type' => 'in', 'product_name' => null, 'description' => null, 'quantity' => 2, 'created_at' => null]],
    'criticalStocks'      => [],
    'criticalThreshold'   => 5,
    'chartTrendLabels'    => ['2026-10', '2026-11'],
    'chartTrendData'      => [1, 4],
    'chartCategoryLabels' => ['Defter "A4"</script>'],
    'chartCategoryData'   => [7],
]);
$dashboardCategoryAttr = preg_match('#<canvas id="categoryChart" data-labels="([^"]*)"#', $dashboardHtml, $dashboardMatch)
    ? json_decode(html_entity_decode($dashboardMatch[1], ENT_QUOTES, 'UTF-8'), true)
    : null;
assertTest(
    'Pano: grafik verisi data özniteliğinde kaçışlı JSON, inline script yok, bilinmeyen ürün adı "—"',
    $dashboardWarnings === []
        && $dashboardCategoryAttr === ['Defter "A4"</script>']
        && str_contains($dashboardHtml, 'data-values="[1,4]"')
        && !str_contains($dashboardHtml, '<script')
        && !str_contains($dashboardHtml, '</script>"')
        && str_contains($dashboardHtml, 'me-1" aria-hidden="true"></i>—')
        && str_contains($dashboardHtml, 'data-count="3"'),
    implode("\n   ", $dashboardWarnings) ?: null
);

// View'lar 300 satırı geçmez; inline <style>, gövdeli <script> ve on* işleyicisi yoktur.
// Tek istisna footer'daki importmap'tir (betik değil, modül adreslerini veren JSON).
$viewProblems = [];
$viewIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app/Views', FilesystemIterator::SKIP_DOTS));
foreach ($viewIterator as $viewFileInfo) {
    if ($viewFileInfo->getExtension() !== 'php') {
        continue;
    }
    $viewName = str_replace('\\', '/', substr($viewFileInfo->getPathname(), strlen(__DIR__ . '/../app/Views/')));
    $viewSource = (string)file_get_contents($viewFileInfo->getPathname());
    if (substr_count($viewSource, "\n") > 300) {
        $viewProblems[] = "{$viewName}: 300 satırı geçiyor";
    }
    if (preg_match('#<style\b#i', $viewSource)) {
        $viewProblems[] = "{$viewName}: inline <style>";
    }
    if (preg_match_all('#<script\b([^>]*)>#i', $viewSource, $scriptTags)) {
        foreach ($scriptTags[1] as $scriptAttributes) {
            if (!str_contains($scriptAttributes, 'src=') && !str_contains($scriptAttributes, 'type="importmap"')) {
                $viewProblems[] = "{$viewName}: gövdeli <script>";
            }
        }
    }
    if (preg_match('#<[a-z][^>]*\son[a-z]+\s*=#i', $viewSource)) {
        $viewProblems[] = "{$viewName}: on* işleyicisi";
    }
}
assertTest(
    "View'lar 300 satırın altında; inline stil, betik ve on* işleyicisi yok",
    $viewProblems === [],
    implode("\n   ", $viewProblems) ?: null
);

// Yetki kontrolü tek yerde: constructor'da Auth::requireRole/requireAuth yapan controller,
// metotlarında bunu tekrarlamaz (denyManagementWrite rol değil yazma izni kontrolüdür, sayılmaz).
$doubleAuthProblems = [];
foreach (glob(__DIR__ . '/../app/Controllers/*.php') ?: [] as $controllerFile) {
    $controllerSource = (string)file_get_contents($controllerFile);
    if (!preg_match('#function __construct\(\)[^{]*\{(.*?)\n    \}#s', $controllerSource, $constructorMatch)
        || !preg_match('#Auth::require(Role|Auth)\(#', $constructorMatch[1])) {
        continue;
    }
    $methodsSource = str_replace($constructorMatch[0], '', $controllerSource);
    if (preg_match_all('#Auth::require(Role|Auth)\(#', $methodsSource) > 0) {
        $doubleAuthProblems[] = basename($controllerFile);
    }
}
assertTest(
    "Controller'larda çift yetki kontrolü yok (constructor'da rol kontrolü varsa metotlarda tekrarlanmaz)",
    $doubleAuthProblems === [],
    implode(', ', $doubleAuthProblems) ?: null
);

// ==========================================================
// Katalog yazma (K10): kategori, üniversite ve kırtasiyeyi yalnızca Genel Admin ekler ve
// düzenler; yetki tek yerde (Role 'catalog' → Actor::canManageCatalog → CatalogService).
// Ürün ekleme, düzenleme ve silme panelde ve API'de yok.
// ==========================================================
resetTestData();
$catalogAdmin = new \App\Helpers\Actor('admin-k10', 'admin');
$catalogManager = new \App\Helpers\Actor('kadmin-k10', 'kadmin', [1]);
$catalogStudent = new \App\Helpers\Actor('uye-k10', 'uye', [], 1);
$catalogRejection = static function (callable $call): ?array {
    try {
        $call();
        return null;
    } catch (\App\Services\CatalogRejected $e) {
        return [$e->getCode(), $e->fieldErrors];
    }
};
$catalog = new \App\Services\CatalogService();

$appSources = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app', FilesystemIterator::SKIP_DOTS)) as $file) {
    $appSources .= (string)file_get_contents($file->getPathname());
}
assertTest(
    "Katalog yetkisi tek kaynakta: yalnızca Genel Admin'in rolünde 'catalog' var; canWriteManagementData ve manage_catalog kalmadı",
    $catalogAdmin->canManageCatalog() && !$catalogManager->canManageCatalog() && !$catalogStudent->canManageCatalog() &&
    array_key_exists('catalog', Role::getAvailableModules()) &&
    !method_exists(Auth::class, 'canWriteManagementData') && !method_exists(Auth::class, 'denyManagementWrite') &&
    !str_contains($appSources, 'canWriteManagementData') && !str_contains($appSources, 'manage_catalog')
);

$createdCategory = $catalog->createCategory($catalogAdmin, ['name' => '  Sanat Malzemeleri ']);
$renamedCategory = $catalog->updateCategory($catalogAdmin, (int)$createdCategory['id'], ['name' => 'Sanat & Hobi']);
$categoryChecks = [
    'ekleme' => $createdCategory['name'] === 'Sanat Malzemeleri' && (new Category())->find((int)$createdCategory['id']) !== null,
    'düzenleme' => $renamedCategory['name'] === 'Sanat & Hobi' && (new Category())->find((int)$createdCategory['id'])['name'] === 'Sanat & Hobi',
    'kendi adını korur' => ($catalog->updateCategory($catalogAdmin, 1, ['name' => 'Kalem & Yazı Gereçleri'])['name'] ?? null) === 'Kalem & Yazı Gereçleri',
    'boş ad 422' => $catalogRejection(fn() => $catalog->createCategory($catalogAdmin, ['name' => '   ']))[0] === 422,
    'uydurma varsayılan ad yok' => !str_contains($appSources, 'Yeni Kategori\''),
    'büyük/küçük harf farkıyla aynı ad 409' => $catalogRejection(fn() => $catalog->createCategory($catalogAdmin, ['name' => 'sanat & hobi']))
        === [409, ['name' => 'Bu adla bir kategori zaten var.']],
    'başka kategorinin adı 409' => $catalogRejection(fn() => $catalog->updateCategory($catalogAdmin, 2, ['name' => 'Kalem & Yazı Gereçleri']))[0] === 409,
    'olmayan kategori 404' => $catalogRejection(fn() => $catalog->updateCategory($catalogAdmin, 999, ['name' => 'Yok']))[0] === 404,
    'KAdmin 403' => $catalogRejection(fn() => $catalog->createCategory($catalogManager, ['name' => 'KAdmin Kategorisi']))[0] === 403,
    'öğrenci 403' => $catalogRejection(fn() => $catalog->updateCategory($catalogStudent, 1, ['name' => 'Öğrenci']))[0] === 403,
    'oturumsuz 403' => $catalogRejection(fn() => $catalog->createCategory(null, ['name' => 'Oturumsuz']))[0] === 403,
    'reddedilen yazma yok' => count((new Category())->getAll()) === 6,
];
// Ön kontrolden sonra oluşan tekillik ihlali (aynı anda iki istek) 409'a çevrilir; yabancı anahtar 409'u çevrilmez.
$raceCategories = new Category(new class implements \App\Repositories\CategoryRepository {
    public string $failure = 'duplicate key value violates unique constraint "kategori_kategori_adi_key"';
    public function findAll(): array { return []; }
    public function find(int $id): ?array { return null; }
    public function create(string $name): int { throw new RuntimeException('Supabase Hatası (409): ' . $this->failure, 409); }
    public function update(int $id, string $name): ?array { return null; }
});
$categoryChecks['yarışta UNIQUE ihlali 409'] = $catalogRejection(fn() => (new \App\Services\CatalogService($raceCategories))->createCategory($catalogAdmin, ['name' => 'Aynı anda']))[0] === 409;
try {
    $raceStores = new Store(new class implements \App\Repositories\StoreRepository {
        public function findAll(?int $universityId = null): array { return []; }
        public function find(int $id): ?array { return null; }
        public function create(array $store): array { throw new RuntimeException('Supabase Hatası (409): insert or update on table "kirtasiye" violates foreign key constraint "kirtasiye_universite_id_fkey"', 409); }
        public function update(int $id, array $store): ?array { return null; }
    });
    (new \App\Services\CatalogService(new Category(), new University(), $raceStores))->createStore($catalogAdmin, ['university_id' => '1', 'name' => 'FK Şube']);
    $categoryChecks['yabancı anahtar 409 tekillik sayılmaz'] = false;
} catch (\App\Services\CatalogRejected $e) {
    $categoryChecks['yabancı anahtar 409 tekillik sayılmaz'] = false;
} catch (RuntimeException $e) {
    $categoryChecks['yabancı anahtar 409 tekillik sayılmaz'] = $e->getCode() === 409;
}
assertTest(
    "Kategori: Genel Admin ekler ve düzenler; boş ad 422, aynı ad 409 (yarışta da), olmayan 404; KAdmin, öğrenci ve oturumsuz 403",
    !in_array(false, $categoryChecks, true),
    implode(', ', array_keys(array_filter($categoryChecks, fn(bool $ok): bool => !$ok))) ?: null
);

resetTestData();
$createdUniversity = $catalog->createUniversity($catalogAdmin, ['name' => 'Ege Üniversitesi', 'city' => 'İzmir', 'address' => '', 'phone' => '0232 311 10 10']);
$updatedUniversity = $catalog->updateUniversity($catalogAdmin, (int)$createdUniversity['id'], ['name' => 'Ege Üniversitesi', 'city' => 'İzmir', 'address' => 'Bornova', 'phone' => '']);
$universityChecks = [
    'ekleme' => $createdUniversity['city'] === 'İzmir' && $createdUniversity['address'] === null && $createdUniversity['phone'] === '0232 311 10 10',
    'düzenleme' => $updatedUniversity['address'] === 'Bornova' && $updatedUniversity['phone'] === null,
    'il zorunlu 422' => ($catalogRejection(fn() => $catalog->createUniversity($catalogAdmin, ['name' => 'İlsiz']))[1]['city'] ?? null) === 'İl zorunludur.',
    'dizi alan 422' => $catalogRejection(fn() => $catalog->createUniversity($catalogAdmin, ['name' => ['dizi'], 'city' => 'Sivas']))[0] === 422,
    'olmayan üniversite 404' => $catalogRejection(fn() => $catalog->updateUniversity($catalogAdmin, 999, ['name' => 'Yok', 'city' => 'Yok']))[0] === 404,
    'KAdmin 403' => $catalogRejection(fn() => $catalog->createUniversity($catalogManager, ['name' => 'X', 'city' => 'Y']))[0] === 403,
    'öğrenci 403' => $catalogRejection(fn() => $catalog->updateUniversity($catalogStudent, 1, ['name' => 'X', 'city' => 'Y']))[0] === 403,
    'reddedilen yazma yok' => count((new University())->getAll()) === 4 && (new University())->find(1)['name'] === 'İstanbul Teknik Üniversitesi (İTÜ)',
];
assertTest(
    "Üniversite: Genel Admin ekler ve düzenler (ad ve il zorunlu, boş adres/telefon null); KAdmin ve öğrenci 403",
    !in_array(false, $universityChecks, true),
    implode(', ', array_keys(array_filter($universityChecks, fn(bool $ok): bool => !$ok))) ?: null
);

resetTestData();
$createdStore = $catalog->createStore($catalogAdmin, [
    'university_id' => '3', 'name' => 'Boğaziçi Kuzey Kırtasiye', 'address' => 'Kuzey Kampüs', 'phone' => '0212 359 00 00',
    'tax_number' => '5554443332', 'opens_at' => '09:00', 'closes_at' => '17:30',
]);
$updatedStore = $catalog->updateStore($catalogAdmin, (int)$createdStore['id'], [
    'university_id' => '1', 'name' => 'Boğaziçi Kuzey Kırtasiye', 'tax_number' => '5554443332', 'opens_at' => '08:00', 'closes_at' => '',
]);
$storeChecks = [
    'ekleme' => $createdStore['university_name'] === 'Boğaziçi Üniversitesi' && $createdStore['opens_at'] === '09:00' && $createdStore['closes_at'] === '17:30',
    'düzenleme' => $updatedStore['university_id'] === 1 && $updatedStore['university_name'] === 'İstanbul Teknik Üniversitesi (İTÜ)'
        && $updatedStore['opens_at'] === '08:00' && $updatedStore['closes_at'] === null && $updatedStore['address'] === null,
    'olmayan üniversite 422' => ($catalogRejection(fn() => $catalog->createStore($catalogAdmin, ['university_id' => '99', 'name' => 'Sahipsiz']))[1]['university_id'] ?? null) === 'Seçilen üniversite bulunamadı.',
    'üniversite zorunlu 422' => isset($catalogRejection(fn() => $catalog->createStore($catalogAdmin, ['name' => 'Üniversitesiz']))[1]['university_id']),
    'saat biçimi 422' => isset($catalogRejection(fn() => $catalog->createStore($catalogAdmin, ['university_id' => '1', 'name' => 'Saatli', 'opens_at' => '25:00']))[1]['opens_at']),
    'başka kırtasiyenin vergi no 409' => $catalogRejection(fn() => $catalog->createStore($catalogAdmin, ['university_id' => '1', 'name' => 'Kopya', 'tax_number' => '1234567890']))
        === [409, ['tax_number' => 'Bu vergi numarası başka bir kırtasiyede kayıtlı.']],
    'düzenlemede başkasının vergi no 409' => $catalogRejection(fn() => $catalog->updateStore($catalogAdmin, 1, ['university_id' => '1', 'name' => 'İTÜ', 'tax_number' => '9876543210']))[0] === 409,
    'olmayan kırtasiye 404' => $catalogRejection(fn() => $catalog->updateStore($catalogAdmin, 999, ['university_id' => '1', 'name' => 'Yok']))[0] === 404,
    'KAdmin kendi kırtasiyesini de düzenleyemez 403' => $catalogRejection(fn() => $catalog->updateStore($catalogManager, 1, ['university_id' => '1', 'name' => 'KAdmin']))[0] === 403,
    'öğrenci 403' => $catalogRejection(fn() => $catalog->createStore($catalogStudent, ['university_id' => '1', 'name' => 'Öğrenci']))[0] === 403,
    'reddedilen yazma yok' => count((new Store())->getAll()) === 4 && (new Store())->find(1)['name'] === 'İTÜ Ayazağa Merkez Kırtasiye',
];
assertTest(
    "Kırtasiye: Genel Admin ekler ve düzenler (üniversite var olmalı, saat SS:DD, vergi no tekil 409); KAdmin ve öğrenci 403",
    !in_array(false, $storeChecks, true),
    implode(', ', array_keys(array_filter($storeChecks, fn(bool $ok): bool => !$ok))) ?: null
);

// API: aynı servis; Genel Admin 201/200, KAdmin ve öğrenci 403, oturumsuz 401, geçersiz kimlik 400.
resetTestData();
$catalogApi = static function (string $controllerClass, string $method, array $args, array $body): array {
    $controller = new class ($controllerClass) {
        public function __construct(private string $class)
        {
        }
        public function call(string $method, array $args): void
        {
            $api = match ($this->class) {
                'category' => new class extends \App\Controllers\Api\CategoryApiController {
                    protected function json(mixed $data, int $statusCode = 200): never { throw new CapturedApiResponse($data, $statusCode); }
                },
                'university' => new class extends \App\Controllers\Api\UniversityApiController {
                    protected function json(mixed $data, int $statusCode = 200): never { throw new CapturedApiResponse($data, $statusCode); }
                },
                'store' => new class extends \App\Controllers\Api\StoreApiController {
                    protected function json(mixed $data, int $statusCode = 200): never { throw new CapturedApiResponse($data, $statusCode); }
                },
            };
            $api->$method(...$args);
        }
    };
    $savedPost = $_POST;
    $_POST = $body;
    try {
        $controller->call($method, $args);
        return [0, null];
    } catch (CapturedApiResponse $r) {
        return [$r->status, $r->data];
    } finally {
        $_POST = $savedPost;
    }
};
$apiCatalogUsers = [
    'admin'  => ['id' => 'admin-k10', 'email' => 'admin-k10@example.test', 'role_slug' => 'admin'],
    'kadmin' => ['id' => 'kadmin-k10', 'email' => 'kadmin-k10@example.test', 'role_slug' => 'kadmin', 'store_ids' => [1]],
    'uye'    => ['id' => 'uye-k10', 'email' => 'uye-k10@example.test', 'role_slug' => 'uye'],
];
$apiCatalogResults = [];
Auth::logout();
$apiCatalogResults['oturumsuz kategori'] = $catalogApi('category', 'store', [], ['name' => 'Oturumsuz'])[0] === 401;
Auth::login($apiCatalogUsers['admin']);
[$status, $response] = $catalogApi('category', 'store', [], ['name' => 'API Kategorisi']);
$apiCatalogResults['admin kategori ekler 201'] = $status === 201 && ($response['data']['name'] ?? null) === 'API Kategorisi';
$apiCategoryId = (int)($response['data']['id'] ?? 0);
[$status, $response] = $catalogApi('category', 'update', [(string)$apiCategoryId], ['name' => 'API Kategorisi 2']);
$apiCatalogResults['admin kategori düzenler 200'] = $status === 200 && ($response['data']['name'] ?? null) === 'API Kategorisi 2';
[$status, $response] = $catalogApi('category', 'store', [], ['name' => 'API Kategorisi 2']);
$apiCatalogResults['aynı ad 409 alan hatasıyla'] = $status === 409 && isset($response['errors']['name']);
$apiCatalogResults['geçersiz kimlik 400'] = $catalogApi('category', 'update', ['abc'], ['name' => 'X'])[0] === 400;
[$status, $response] = $catalogApi('university', 'store', [], ['name' => 'API Üniversitesi', 'city' => 'Eskişehir']);
$apiCatalogResults['admin üniversite ekler 201'] = $status === 201 && ($response['data']['city'] ?? null) === 'Eskişehir';
$apiCatalogResults['admin üniversite düzenler 200'] = $catalogApi('university', 'update', ['1'], ['name' => 'İTÜ', 'city' => 'İstanbul'])[0] === 200
    && (new University())->find(1)['name'] === 'İTÜ';
[$status, $response] = $catalogApi('university', 'store', [], ['name' => 'İlsiz']);
$apiCatalogResults['eksik il 422'] = $status === 422 && isset($response['errors']['city']);
[$status, $response] = $catalogApi('store', 'store', [], ['university_id' => '2', 'name' => 'API Şube', 'opens_at' => '10:00', 'closes_at' => '16:00']);
$apiCatalogResults['admin kırtasiye ekler 201'] = $status === 201 && ($response['data']['university_name'] ?? null) === 'Orta Doğu Teknik Üniversitesi (ODTÜ)';
$apiCatalogResults['admin kırtasiye düzenler 200'] = $catalogApi('store', 'update', ['3'], ['university_id' => '2', 'name' => 'ODTÜ Çarşı'])[0] === 200
    && (new Store())->find(3)['name'] === 'ODTÜ Çarşı';
foreach (['kadmin', 'uye'] as $role) {
    Auth::logout();
    Auth::login($apiCatalogUsers[$role]);
    $apiCatalogResults[$role . ' 403'] = $catalogApi('category', 'store', [], ['name' => $role . ' kategorisi'])[0] === 403
        && $catalogApi('category', 'update', ['1'], ['name' => $role])[0] === 403
        && $catalogApi('university', 'store', [], ['name' => $role, 'city' => 'X'])[0] === 403
        && $catalogApi('university', 'update', ['1'], ['name' => $role, 'city' => 'X'])[0] === 403
        && $catalogApi('store', 'store', [], ['university_id' => '1', 'name' => $role])[0] === 403
        && $catalogApi('store', 'update', ['1'], ['university_id' => '1', 'name' => $role])[0] === 403;
}
Auth::logout();
$apiCatalogResults['reddedilenler yazılmadı'] = count((new Category())->getAll()) === 6 && (new Category())->find(1)['name'] === 'Kalem & Yazı Gereçleri'
    && (new Store())->find(1)['name'] === 'İTÜ Ayazağa Merkez Kırtasiye';
assertTest(
    "API: kategori, üniversite ve kırtasiye ekleme (201) ve düzenleme (200) Genel Admin'e açık; KAdmin ve öğrenci 403, oturumsuz 401",
    !in_array(false, $apiCatalogResults, true),
    implode(', ', array_keys(array_filter($apiCatalogResults, fn(bool $ok): bool => !$ok))) ?: null
);

$routeKeys = array_map(fn(array $r): string => $r['method'] . ' ' . $r['path'], \App\Config\Router::getRoutes());
$removedProductRoutes = ['GET /products/create', 'POST /products/store', 'POST /products/update', 'POST /products/delete',
    'POST /api/v1/products', 'PUT /api/v1/products/{id}', 'POST /api/v1/products/update', 'DELETE /api/v1/products/{id}'];
$catalogRoutes = ['POST /categories/store', 'POST /categories/update', 'POST /universities/store', 'POST /universities/update',
    'POST /stores/store', 'POST /stores/update', 'POST /api/v1/categories', 'PUT /api/v1/categories/{id}',
    'POST /api/v1/universities', 'PUT /api/v1/universities/{id}', 'POST /api/v1/stores', 'PUT /api/v1/stores/{id}'];
$productApiMethods = get_class_methods(\App\Controllers\Api\ProductApiController::class);
$stockMethods = get_class_methods(StockController::class);
assertTest(
    "Ürün yazma rotaları ve uçları yok (adjust-stock kalır); katalog yazma rotaları kayıtlı",
    array_intersect($removedProductRoutes, $routeKeys) === [] && array_diff($catalogRoutes, $routeKeys) === [] &&
    in_array('POST /api/v1/products/adjust-stock', $routeKeys, true) && in_array('POST /api/v1/orders/verify-pickup', $routeKeys, true) &&
    array_intersect(['store', 'update', 'destroy'], $productApiMethods) === [] &&
    array_intersect(['create', 'store', 'update', 'delete'], $stockMethods) === [] &&
    !file_exists(__DIR__ . '/../app/Views/stock/create.php') && !file_exists(__DIR__ . '/../app/Views/dashboard/partials/quick-action-modal.php'),
    implode(', ', array_merge(array_intersect($removedProductRoutes, $routeKeys), array_diff($catalogRoutes, $routeKeys))) ?: null
);

// Panel: ekleme/düzenleme pencereleri yalnızca Genel Admin'e çizilir; ürün yazma öğeleri hiç yok.
resetTestData();
Auth::login($apiCatalogUsers['admin']);
[$adminCategoryHtml, $adminCategoryWarnings] = renderPanelView('category/index', ['categories' => (new Category())->getAll()]);
[$adminStoresHtml, $adminStoresWarnings] = renderPanelView('stores/index', [
    'universities' => (new University())->getAll(), 'stores' => (new Store())->getAll(), 'flashSuccess' => null, 'flashError' => 'Uyarı <b>',
]);
Auth::logout();
Auth::login($apiCatalogUsers['kadmin']);
[$managerCategoryHtml] = renderPanelView('category/index', ['categories' => (new Category())->getAll()]);
[$managerStoresHtml] = renderPanelView('stores/index', ['universities' => (new University())->getAll(), 'stores' => (new Store())->getAll()]);
Auth::logout();
$stockViewsSource = (string)file_get_contents(__DIR__ . '/../app/Views/stock/index.php') . (string)file_get_contents(__DIR__ . '/../app/Views/stock/detail.php')
    . (string)file_get_contents(__DIR__ . '/../app/Views/dashboard/index.php') . (string)file_get_contents(__DIR__ . '/../public/assets/js/products.js');
$catalogJs = (string)file_get_contents(__DIR__ . '/../public/assets/js/catalog.js');
$panelCatalogChecks = [
    'uyarısız' => $adminCategoryWarnings === [] && $adminStoresWarnings === [],
    'kategori penceresi ve düzenle düğmeleri' => str_contains($adminCategoryHtml, 'id="categoryFormModal"')
        && substr_count($adminCategoryHtml, 'data-bs-target="#categoryFormModal" data-record=') === 5
        && str_contains($adminCategoryHtml, 'categories/update'),
    'üniversite ve kırtasiye pencereleri' => str_contains($adminStoresHtml, 'id="universityFormModal"') && str_contains($adminStoresHtml, 'id="storeFormModal"')
        && substr_count($adminStoresHtml, 'data-bs-target="#storeFormModal" data-record=') === 3
        && substr_count($adminStoresHtml, 'data-bs-target="#universityFormModal" data-record=') === 3
        && str_contains($adminStoresHtml, 'universities/update') && str_contains($adminStoresHtml, 'stores/update'),
    'flash kaçışlı' => str_contains($adminStoresHtml, 'Uyarı &lt;b&gt;'),
    'KAdmin pencere görmez' => !str_contains($managerCategoryHtml, 'categoryFormModal') && !str_contains($managerStoresHtml, 'FormModal'),
    'ürün yazma öğesi yok' => !preg_match('/addProductModal|editProductModal|quickActionModal|products\/(create|store|update|delete)\b/', $stockViewsSource),
    'catalog.js metni value ile yazar' => !str_contains($catalogJs, 'innerHTML') && str_contains($catalogJs, "querySelectorAll('[data-catalog-modal]')"),
];
assertTest(
    "Panel: kategori, üniversite ve kırtasiye ekleme/düzenleme pencereleri yalnızca Genel Admin'e; ürün ekleme/düzenleme/silme öğesi yok",
    !in_array(false, $panelCatalogChecks, true),
    implode(', ', array_keys(array_filter($panelCatalogChecks, fn(bool $ok): bool => !$ok))) ?: null
);

// Code review düzeltmeleri: eski biçimli saatler SS:DD'ye çevrilir (düzenlemede kaybolmaz),
// kategori tekilliği Türkçe I/ı ve İ/i'yi tanır, kategori yanıtı liste biçimindedir,
// düzenleme uçlarında oturum kontrolü yol kimliğinden önce gelir.
resetTestData();
$splitHours = new ReflectionMethod(\App\Repositories\SupabaseStoreRepository::class, 'splitHours');
$hourCases = [
    '9-18'          => ['09:00', '18:00'],
    '08:30 - 19:30' => ['08:30', '19:30'],
    '9.30 - 18'     => ['09:30', '18:00'],
    'Hafta içi'     => ['Hafta içi', null],
    '25-18'         => ['25', '18:00'],
    ''              => [null, null],
];
$hourProblems = [];
foreach ($hourCases as $input => $expected) {
    $actual = $splitHours->invoke(null, $input);
    if ($actual !== $expected) {
        $hourProblems[] = $input . ' → ' . json_encode($actual, JSON_UNESCAPED_UNICODE);
    }
}
$reviewCatalog = new \App\Services\CatalogService();
$turkishCategory = $reviewCatalog->createCategory($catalogAdmin, ['name' => 'Işık Kalem']);
$reviewChecks = [
    'saatler SS:DD' => $hourProblems === [],
    'SS:DD saat düzenlemede geçerli' => ($reviewCatalog->updateStore($catalogAdmin, 1, [
        'university_id' => '1', 'name' => 'İTÜ Ayazağa Merkez Kırtasiye', 'tax_number' => '1234567890', 'opens_at' => '09:00', 'closes_at' => '18:00',
    ])['opens_at'] ?? null) === '09:00',
    'ışık kalem 409' => $catalogRejection(fn() => $reviewCatalog->createCategory($catalogAdmin, ['name' => 'ışık kalem']))[0] === 409,
    'ince uç / İnce Uç 409' => $reviewCatalog->createCategory($catalogAdmin, ['name' => 'İnce Uç']) !== []
        && $catalogRejection(fn() => $reviewCatalog->createCategory($catalogAdmin, ['name' => 'ince uç']))[0] === 409,
    'ekleme yanıtında product_count' => array_key_exists('product_count', $turkishCategory) && $turkishCategory['product_count'] === 0,
    'düzenleme yanıtında product_count' => ($reviewCatalog->updateCategory($catalogAdmin, 1, ['name' => 'Kalem & Yazı Gereçleri'])['product_count'] ?? null) === 4,
];
Auth::logout();
$reviewChecks['oturumsuz geçersiz kimlik 401'] = $catalogApi('store', 'update', ['abc'], ['name' => 'X'])[0] === 401
    && $catalogApi('category', 'update', ['abc'], ['name' => 'X'])[0] === 401
    && $catalogApi('university', 'update', ['abc'], ['name' => 'X'])[0] === 401;
assertTest(
    "Katalog: eski saatler (9-18) SS:DD olur; Türkçe I/ı ve İ/i aynı kategori sayılır; kategori yanıtı liste biçiminde; oturumsuz PUT 401",
    !in_array(false, $reviewChecks, true),
    implode(', ', array_merge(array_keys(array_filter($reviewChecks, fn(bool $ok): bool => !$ok)), $hourProblems)) ?: null
);

echo "\n-----------------------------------------------\n";
echo "SONUÇ:{$testsPassed} BAŞARILI, {$testsFailed} HATALI\n";
echo "===============================================\n";

exit($testsFailed > 0 ? 1 : 0);

<?php

/**
 * CampusStock Kırtasiye API, Güvenlik & Mock Veri Test Süiti
 * (CampusStockDb.drawio sınırlarıyla %100 uyumlu)
 */

$autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
} else {
    spl_autoload_register(function ($class) {
        $prefix = 'App\\';
        $baseDir = dirname(__DIR__) . '/app/';
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) return;
        $file = $baseDir . str_replace('\\', '/', substr($class, $len)) . '.php';
        if (file_exists($file)) require_once $file;
    });

    $helpersFile = dirname(__DIR__) . '/app/Helpers/functions.php';
    if (file_exists($helpersFile)) require_once $helpersFile;
}

use App\Helpers\Csrf;
use App\Helpers\Auth;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Category;
use App\Models\Role;
use App\Models\University;
use App\Models\Store;
use App\Models\Sale;
use App\Models\User;
use App\Services\PosService;
use App\Services\MockDataService;

MockDataService::reset();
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

// 1. Mock Data & Ürünler (Read)
$productModel = new Product();
$allProds = $productModel->getAll();
assertTest("Kırtasiye Mock Ürün Listesi", count($allProds) === 10, "Toplam: " . count($allProds));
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

// 2. Ürün CRUD (Create -> Update -> Stock Adjust -> Delete)
$newProdId = $productModel->create(['name' => 'Test Kalem', 'category_id' => 1, 'sale_price' => 50, 'current_stock' => 10]);
$updated = $productModel->update($newProdId, ['sale_price' => 60]);
$foundNew = $productModel->find($newProdId);
assertTest("Ürün CRUD (Ekleme & Güncelleme)", $updated && (float)$foundNew['sale_price'] === 60.0);
$productModel->delete($newProdId, false);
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

// 5. POS Sepet & Boş Sepet Hata Kontrolü
$posService = new PosService();
$productOne = $productModel->find(1);
$cart = $posService->calculateCart([['product_id' => 1, 'quantity' => 2, 'unit_price' => 0.01]]);
$expectedCartTotal = round((float)$productOne['sale_price'] * 2, 2);
assertTest(
    "POS Sepet Hesaplama Veritabanı Fiyatını Kullanır",
    $cart['subtotal'] === $expectedCartTotal && $cart['grand_total'] === $expectedCartTotal && !isset($cart['tax_total']) && !isset($cart['discount_total']),
    "Toplam: {$cart['grand_total']} TL"
);

$insufficientCartCaught = false;
try {
    $posService->calculateCart([['product_id' => 1, 'quantity' => (float)$productOne['current_stock'] + 1]]);
} catch (Throwable $e) {
    $insufficientCartCaught = str_contains($e->getMessage(), 'Yetersiz stok');
}
assertTest("POS Sepetinde Stok Üstü Miktar Engellenir", $insufficientCartCaught);

$duplicateStockCaught = false;
try {
    $posService->calculateCart([
        ['product_id' => 1, 'quantity' => (int)$productOne['current_stock']],
        ['product_id' => 1, 'quantity' => 1],
    ]);
} catch (Throwable $e) {
    $duplicateStockCaught = str_contains($e->getMessage(), 'Yetersiz stok');
}
assertTest("POS Yinelenen Kalemlerde Toplam Stoku Doğrular", $duplicateStockCaught);

$unsupportedPaymentCaught = false;
try {
    $posService->checkout([
        'items' => [['product_id' => 1, 'quantity' => 1]],
        'payment_method' => 'open_account',
    ], 1);
} catch (Throwable $e) {
    $unsupportedPaymentCaught = str_contains($e->getMessage(), 'Desteklenmeyen ödeme yöntemi');
}
assertTest("POS Supabase Dışı Ödeme Yöntemlerini Reddeder", $unsupportedPaymentCaught);

$checkout = $posService->checkout([
    'items' => [['product_id' => 1, 'quantity' => 1]],
    'payment_method' => 'cash',
], 1);
$stockAfterCheckout = $productModel->find(1);
assertTest(
    "POS Nakit Satışı Oluşturur ve Stoğu Düşer",
    $checkout['success'] && $checkout['sale_id'] > 0 && $checkout['grand_total'] > 0 &&
    (float)$stockAfterCheckout['current_stock'] === (float)$productOne['current_stock'] - 1
);

$emptyCartCaught = false;
try {
    $posService->checkout(['items' => []], 1);
} catch (Throwable $e) {
    $emptyCartCaught = true;
}
assertTest("Boş Sepet Checkout Engelleme", $emptyCartCaught);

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
$admin = $userModel->findByUsernameOrEmail('admin');
assertTest("Admin Doğru Şifre Doğrulama", $admin !== null && $userModel->verifyPassword('admin123', $admin['password_hash']));
assertTest("Admin Yanlış Şifre Reddi (123456 dahil)", $admin !== null && !$userModel->verifyPassword('123456', $admin['password_hash']));

// 8. CSRF Token Doğrulama
$csrfToken = Csrf::token();
assertTest("CSRF Token Üretme & Doğrulama", Csrf::verify($csrfToken) && !Csrf::verify('gecersiz-token'));

// 9. İadeler & Siparişler
$returns = MockDataService::all('returns');
$sales = (new Sale())->getAll();
assertTest("Mock İade & Sipariş Kayıtları", count($returns) >= 1 && count($sales) >= 3);

// 10. Role Mapping & Fail-Closed Authentication
$roleModel = new Role();
assertTest("Bilinmeyen Rol Yetkisiz Kalır", $roleModel->findBySlug('unknown-role') === null);
$universityUpdated = $userModel->updateUniversity(3, 1);
assertTest(
    "Öğrenci üniversite seçimi profilinde saklanır",
    $universityUpdated && (int)($userModel->find(3)['universite_id'] ?? 0) === 1
);
Auth::login([
    'id'        => 999,
    'email'     => 'unknown@example.test',
    'role_slug' => 'unknown-role',
    'role_id'   => 1,
]);
assertTest("Bilinmeyen Rol Admin Yetkisi Alamaz", Auth::hasRole('uye') && !Auth::isAdmin() && !Auth::hasPermission('admin'));

echo "\n-----------------------------------------------\n";
echo "SONUÇ: {$testsPassed} BAŞARILI, {$testsFailed} HATALI\n";
echo "===============================================\n";

exit($testsFailed > 0 ? 1 : 0);

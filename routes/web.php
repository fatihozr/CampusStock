<?php

declare(strict_types=1);

use App\Config\Router;
use App\Controllers\AuthController;
use App\Controllers\AccountController;
use App\Controllers\DashboardController;
use App\Controllers\HomeController;
use App\Controllers\OrderController;
use App\Controllers\StockController;
use App\Controllers\ProductController;
use App\Controllers\CategoryController;
use App\Controllers\CustomerController;
use App\Controllers\ReportController;
use App\Controllers\UserController;
use App\Controllers\StoreController;
use App\Controllers\ReturnController;
use App\Controllers\ShopController;
use App\Controllers\StoreApplicationController;
// API Controllers
use App\Controllers\Api\ProductApiController;
use App\Controllers\Api\CartApiController;
use App\Controllers\Api\ReviewApiController;
use App\Controllers\Api\ShopApiController;
use App\Controllers\Api\CategoryApiController;
use App\Controllers\Api\CustomerApiController;
use App\Controllers\Api\ReportApiController;
use App\Controllers\Api\AuthApiController;
use App\Controllers\Api\UniversityApiController;
use App\Controllers\Api\StoreApiController;
use App\Controllers\Api\OrderApiController;
use App\Controllers\Api\StoreApplicationApiController;
use App\Controllers\Api\StockMovementApiController;

// ==========================================================
// 1. KULLANICI KİMLİK DOĞRULAMA (AUTH) ROTALARI
// ==========================================================
Router::get('/login', [AuthController::class, 'login']);
Router::get('/register', [AuthController::class, 'register']);

Router::post('/login', [AuthController::class, 'handleLogin']);
Router::post('/logout', [AuthController::class, 'logout']);
// Eski GET bağlantıları/yer imleri: hiçbir şey yapmadan girişe yönlendirir (GET durum değiştirmez).
Router::get('/logout', function (): void {
    redirect('/login');
});
Router::get('/account/email', [AccountController::class, 'email']);
Router::post('/account/email', [AccountController::class, 'requestEmailChange']);
Router::get('/account/university', [AccountController::class, 'university']);
Router::post('/account/university', [AccountController::class, 'updateUniversity']);
Router::get('/account/orders', [AccountController::class, 'orders']);
Router::post('/account/orders/{id}/returns', [AccountController::class, 'requestReturn']);
Router::post('/account/orders/{id}/reviews', [AccountController::class, 'saveReview']);
Router::post('/account/orders/{id}/reviews/delete', [AccountController::class, 'deleteReview']);

// Herkese açık ana sayfa: oturum gerekmez; oturum açmış kullanıcıya "Panele git" bağlantısı gösterilir.
Router::get('/', [HomeController::class, 'index']);
Router::get('/kvkk', [HomeController::class, 'privacy']);
// Arama motorları için: adresler APP_URL'den üretilir (canlı adres değişince dosya düzenlenmez).
Router::get('/robots.txt', [HomeController::class, 'robots']);
Router::get('/sitemap.xml', [HomeController::class, 'sitemap']);

// ==========================================================
// 2. YÖNETİM PANELİ VE RAPORLAMA ROTALARI
// ==========================================================
Router::get('/dashboard', [DashboardController::class, 'index']);
Router::get('/api/global-search', [DashboardController::class, 'globalSearch']);
Router::get('/shop', [ShopController::class, 'index']);
Router::get('/shop/products/{id}', [ShopController::class, 'product']);
Router::get('/shop/stock-snapshot', [ShopController::class, 'stockSnapshot']);
Router::post('/shop/cart/add', [ShopController::class, 'addToCart']);
Router::post('/shop/cart/update', [ShopController::class, 'updateCart']);
Router::post('/shop/cart/remove', [ShopController::class, 'removeFromCart']);
Router::post('/shop/checkout', [ShopController::class, 'checkout']);

// ==========================================================
// 3. PANEL: ÖĞRENCİ SİPARİŞLERİ
// ==========================================================
Router::get('/orders', [OrderController::class, 'index']);
Router::get('/orders/detail', [OrderController::class, 'detail']);
Router::get('/orders/pickup', [OrderController::class, 'pickup']);
Router::post('/orders/pickup/find', [OrderController::class, 'findPickup']);
Router::post('/orders/pickup', [OrderController::class, 'deliverPickup']);
Router::post('/orders/status', [OrderController::class, 'updateStatus']);
Router::post('/orders/ship', [OrderController::class, 'ship']);

// ==========================================================
// 4. KIRTASİYE ÜRÜN VE STOK YÖNETİMİ ROTALARI
// ==========================================================
Router::get('/products', [StockController::class, 'index']);
Router::get('/products/detail', [StockController::class, 'detail']);
Router::post('/products/stock-in', [StockController::class, 'stockIn']);
Router::post('/products/stock-out', [StockController::class, 'stockOut']);
Router::get('/products/movements', [StockController::class, 'movements']);
// Ürün kataloğu (yetki ve kurallar ProductCatalogService'te)
Router::get('/products/create', [ProductController::class, 'create']);
Router::post('/products/store', [ProductController::class, 'store']);
Router::get('/products/edit', [ProductController::class, 'edit']);
Router::post('/products/update', [ProductController::class, 'update']);
Router::post('/products/delete', [ProductController::class, 'delete']);
Router::get('/products/catalog', [ProductController::class, 'catalog']);
Router::post('/products/add-to-store', [ProductController::class, 'addToStore']);
Router::post('/products/price', [ProductController::class, 'updatePrice']);

// ==========================================================
// 5. KATEGORİ VE MÜŞTERİ (CARİ) ROTALARI
// ==========================================================
Router::get('/categories', [CategoryController::class, 'index']);
Router::post('/categories/store', [CategoryController::class, 'store']);
Router::post('/categories/update', [CategoryController::class, 'update']);
Router::post('/categories/delete', [CategoryController::class, 'delete']);

Router::get('/customers', [CustomerController::class, 'index']);

// Raporlar & Dışa Aktarım
Router::get('/reports', [ReportController::class, 'index']);
Router::get('/reports/export', [ReportController::class, 'export']);
Router::get('/reports/pdf', [ReportController::class, 'pdf']);

// Üniversiteler & Kırtasiye Şubeleri
Router::get('/stores', [StoreController::class, 'index']);
Router::post('/stores/store', [StoreController::class, 'storeBranch']);
Router::post('/stores/update', [StoreController::class, 'updateBranch']);
Router::post('/stores/delete', [StoreController::class, 'deleteBranch']);

// Kırtasiye başvurusu: öğrenci başvurur, Genel Admin onaylar veya reddeder
Router::get('/store-application', [StoreApplicationController::class, 'form']);
Router::post('/store-application', [StoreApplicationController::class, 'store']);
Router::post('/store-application/withdraw', [StoreApplicationController::class, 'withdraw']);
Router::get('/store-applications', [StoreApplicationController::class, 'index']);
Router::post('/store-applications/approve', [StoreApplicationController::class, 'approve']);
Router::post('/store-applications/reject', [StoreApplicationController::class, 'reject']);
Router::post('/universities/store', [StoreController::class, 'storeUniversity']);
Router::post('/universities/update', [StoreController::class, 'updateUniversity']);
Router::post('/universities/delete', [StoreController::class, 'deleteUniversity']);

// İade Talepleri
Router::get('/returns', [ReturnController::class, 'index']);
Router::post('/returns/status', [ReturnController::class, 'updateStatus']);

// Kullanıcılar
Router::get('/users', [UserController::class, 'index']);
Router::post('/users/store', [UserController::class, 'storeUser']);
Router::post('/users/update', [UserController::class, 'updateUser']);
Router::post('/users/delete', [UserController::class, 'deleteUser']);

// ==========================================================
// 6. FRONTEND İÇİN RESTFUL JSON API (V1) ROTALARI
// ==========================================================

// Sistem Sağlık Kontrolü (Healthcheck)
Router::get('/api/health', function (): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'durum'     => 'çalışıyor',
        'service'   => 'CampusStock Backend',
        'database'  => 'supabase',
        'timestamp' => date('c')
    ], JSON_UNESCAPED_UNICODE);
    exit;
});

// Kimlik Doğrulama & Kullanıcı API (Auth)
Router::post('/api/v1/auth/login', [AuthApiController::class, 'login']);
Router::post('/api/v1/auth/refresh', [AuthApiController::class, 'refresh']);
Router::post('/api/v1/auth/register', [AuthApiController::class, 'register']);
Router::get('/api/v1/auth/me', [AuthApiController::class, 'me']);
Router::post('/api/v1/auth/logout', [AuthApiController::class, 'logout']);

// Üniversiteler & Kampüsler API
Router::get('/api/v1/universities', [UniversityApiController::class, 'index']);
Router::post('/api/v1/universities', [UniversityApiController::class, 'store']);
Router::get('/api/v1/universities/{id}', [UniversityApiController::class, 'show']);
Router::put('/api/v1/universities/{id}', [UniversityApiController::class, 'update']);
Router::delete('/api/v1/universities/{id}', [UniversityApiController::class, 'destroy']);
Router::get('/api/v1/universities/{id}/stores', [UniversityApiController::class, 'stores']);

// Kampüs Mağazaları API
Router::get('/api/v1/stores', [StoreApiController::class, 'index']);
Router::post('/api/v1/stores', [StoreApiController::class, 'store']);
Router::get('/api/v1/stores/{id}', [StoreApiController::class, 'show']);
Router::put('/api/v1/stores/{id}', [StoreApiController::class, 'update']);
Router::delete('/api/v1/stores/{id}', [StoreApiController::class, 'destroy']);
Router::get('/api/v1/stores/{id}/products', [StoreApiController::class, 'products']);

// Öğrenci Gel-Al Siparişleri API
Router::get('/api/v1/orders', [OrderApiController::class, 'index']);
Router::post('/api/v1/orders', [OrderApiController::class, 'store']);
Router::post('/api/v1/orders/verify-pickup', [OrderApiController::class, 'verifyPickup']);
Router::post('/api/v1/orders/pickup/lookup', [OrderApiController::class, 'findPickup']);
Router::get('/api/v1/orders/{id}', [OrderApiController::class, 'show']);
Router::post('/api/v1/orders/{id}/returns', [OrderApiController::class, 'createReturn']);
Router::put('/api/v1/orders/{id}/status', [OrderApiController::class, 'updateStatus']);
Router::post('/api/v1/orders/{id}/status', [OrderApiController::class, 'updateStatus']);

// Ürün API
Router::get('/api/v1/products', [ProductApiController::class, 'index']);
Router::get('/api/v1/products/{id}', [ProductApiController::class, 'show']);
Router::post('/api/v1/products/adjust-stock', [ProductApiController::class, 'adjustStock']);
Router::post('/api/v1/products', [ProductApiController::class, 'store']);
Router::put('/api/v1/products/{id}', [ProductApiController::class, 'update']);
Router::delete('/api/v1/products/{id}', [ProductApiController::class, 'destroy']);
Router::post('/api/v1/stores/{id}/products', [ProductApiController::class, 'addToStore']);
Router::put('/api/v1/stores/{id}/products/{productId}', [ProductApiController::class, 'updatePrice']);

// Stok hareketleri API (salt okunur; süzme ve sayfalama)
Router::get('/api/v1/stock-movements', [StockMovementApiController::class, 'index']);

// Sepet API (öğrenci; mağaza sayfası sepeti bunlarla sayfa yenilenmeden değiştirir)
Router::get('/api/v1/cart', [CartApiController::class, 'index']);
Router::post('/api/v1/cart/items', [CartApiController::class, 'store']);
Router::put('/api/v1/cart/items/{productId}', [CartApiController::class, 'update']);
Router::delete('/api/v1/cart/items/{productId}', [CartApiController::class, 'destroy']);
Router::post('/api/v1/cart/checkout', [CartApiController::class, 'checkout']);

// Öğrenci mağazası: ürünü stokta tutan kampüs kırtasiyeleri, fiyata göre artan
Router::get('/api/v1/products/{id}/stores', [ShopApiController::class, 'productStores']);
Router::get('/api/v1/products/{id}/reviews', [ReviewApiController::class, 'productReviews']);
Router::put('/api/v1/orders/{id}/items/{productId}/review', [ReviewApiController::class, 'save']);
Router::delete('/api/v1/orders/{id}/items/{productId}/review', [ReviewApiController::class, 'destroy']);

// Kırtasiye başvuruları
Router::get('/api/v1/store-applications', [StoreApplicationApiController::class, 'index']);
Router::post('/api/v1/store-applications', [StoreApplicationApiController::class, 'store']);
Router::get('/api/v1/store-applications/{id}', [StoreApplicationApiController::class, 'show']);
Router::put('/api/v1/store-applications/{id}', [StoreApplicationApiController::class, 'update']);
Router::delete('/api/v1/store-applications/{id}', [StoreApplicationApiController::class, 'destroy']);

// Kategori API
Router::get('/api/v1/categories', [CategoryApiController::class, 'index']);
Router::post('/api/v1/categories', [CategoryApiController::class, 'store']);
Router::put('/api/v1/categories/{id}', [CategoryApiController::class, 'update']);
Router::delete('/api/v1/categories/{id}', [CategoryApiController::class, 'destroy']);

// Üyeler API
Router::get('/api/v1/customers', [CustomerApiController::class, 'index']);
Router::get('/api/v1/customers/{id}', [CustomerApiController::class, 'show']);

// Rapor API
Router::get('/api/v1/reports/daily-z-report', [ReportApiController::class, 'dailyZReport']);
Router::get('/api/v1/reports/top-selling', [ReportApiController::class, 'topSelling']);
Router::get('/api/v1/reports/inventory-valuation', [ReportApiController::class, 'inventoryValuation']);

// Kısayol Yönlendirmeleri
Router::get('/stock', function (): void {
    redirect('/products');
});
Router::get('/stocks', function (): void {
    redirect('/products');
});

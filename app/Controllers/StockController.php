<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Product;
use App\Models\Category;
use App\Models\StockMovement;
use App\Services\InvalidFilter;
use App\Services\ProductCatalogService;
use App\Services\StockMovementService;
use App\Services\StockService;
use DomainException;
use Throwable;

class StockController
{
    private Product $productModel;
    private Category $categoryModel;
    private StockMovement $movementModel;

    public function __construct()
    {
        Auth::requireRole(['admin', 'kadmin']);
        $this->productModel = new Product();
        $this->categoryModel = new Category();
        $this->movementModel = new StockMovement();
    }

    public function index(): void
    {
        $search    = self::inputString($_GET, 'search');
        $category  = self::inputString($_GET, 'category');
        $statusTab = self::inputString($_GET, 'tab', StockService::TAB_ALL);
        $storeId   = $this->selectedStoreId();

        view('stock.index', [
            'pageTitle'        => 'Kırtasiye Ürünleri & Stok',
            'currentUser'      => Auth::user(),
            'categories'       => $this->categoryModel->getAll(),
            'search'           => $search,
            'selectedCategory' => $category,
            'statusTab'        => $statusTab,
            'selectedStoreId'  => $storeId,
            'assignedStores'   => $this->assignedStores(),
            'flashSuccess'     => $_SESSION['flash_success'] ?? null,
            'flashError'       => $_SESSION['flash_error'] ?? null,
        ] + (new StockService($this->productModel))->overview($storeId, $search, $category, $statusTab));

        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
    }

    public function detail(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $storeId = $this->selectedStoreId();
        $product = $this->productModel->find($id, $storeId);

        if (!$product) {
            redirect('/products');
        }

        $movementFilters = ['product_id' => $id];
        if ($storeId !== null) {
            $movementFilters['store_id'] = $storeId;
        }
        $movements = $this->movementModel->getAll($movementFilters);

        view('stock.detail', [
            'pageTitle'    => $product['name'],
            'currentUser'  => Auth::user(),
            'product'      => $product,
            'selectedStoreId' => $storeId,
            'movements'    => $movements,
            'canEdit'      => (new ProductCatalogService())->canEdit(Actor::fromAuth(), $storeId, $id),
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'flashError'   => $_SESSION['flash_error'] ?? null
        ]);

        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
    }

    public function stockIn(): void
    {
        $this->recordManualMovement(1, 'Stok Girişi', 'Stok girişi başarıyla kaydedildi.');
    }

    public function stockOut(): void
    {
        $this->recordManualMovement(-1, 'Stok Çıkışı', 'Stok çıkışı başarıyla kaydedildi.');
    }

    /** Panelden elle stok giriş/çıkışı (Admin Hareket); kural ve yetki StockService'te. */
    private function recordManualMovement(int $sign, string $defaultNote, string $successMessage): void
    {
        try {
            (new StockService($this->productModel))->recordManualMovement(
                Actor::fromAuth(),
                $this->selectedStoreId(),
                (int)self::inputString($_POST, 'product_id', '0'),
                self::inputString($_POST, 'quantity'),
                $sign,
                self::inputString($_POST, 'notes', self::inputString($_POST, 'description', $defaultNote))
            );
            $_SESSION['flash_success'] = $successMessage;
        } catch (DomainException $e) {
            if ($e->getCode() === 403) {
                http_response_code(403);
                echo '403 - ' . e($e->getMessage());
                exit;
            }
            $_SESSION['flash_error'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Elle stok hareketi kaydedilemedi: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'Stok hareketi kaydedilemedi. Lütfen daha sonra tekrar deneyin.';
        }

        redirect(self::localReturnPath($_SERVER['HTTP_REFERER'] ?? null, '/products'));
    }

    /**
     * Formun geldiği sayfaya dönüş adresi (redirect() için uygulama köküne göre yol).
     * Referer isteğin geldiği sunucudan (HTTP_HOST) ve uygulamanın klasöründen değilse
     * (açık yönlendirme) varsayılan sayfaya dönülür. APP_URL'deki adres farklı olsa da
     * (ör. localhost ile 127.0.0.1) karşılaştırma isteğin kendi sunucusuyla yapılır.
     */
    public static function localReturnPath(mixed $referer, string $fallback): string
    {
        $parts = is_string($referer) ? parse_url($referer) : false;
        if (!is_array($parts) || !isset($parts['host'])) {
            return $fallback;
        }
        $refererHost = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $requestHost = is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : '';
        if ($requestHost === '' || strcasecmp($refererHost, $requestHost) !== 0) {
            return $fallback;
        }

        $path = $parts['path'] ?? '/';
        $basePath = rtrim('/' . trim((string)parse_url(base_url(), PHP_URL_PATH), '/'), '/');
        if ($basePath !== '') {
            if ($path !== $basePath && !str_starts_with($path, $basePath . '/')) {
                return $fallback;
            }
            $path = substr($path, strlen($basePath)) ?: '/';
        }
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $fallback;
        }

        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /**
     * GET /products/movements: süzgeç ve sayfalama StockMovementService'te. Geçersiz süzgeçte yalnızca
     * hatalı alanlar atılır; kırtasiye ve doğru girilen alanlar korunur, hata mesajla gösterilir.
     */
    public function movements(): void
    {
        $actor = Actor::fromAuth();
        if ($actor === null) {
            redirect('/login');
        }
        $service = new StockMovementService($this->movementModel);
        $fieldErrors = [];
        try {
            try {
                $result = $service->search($actor, $_GET);
            } catch (InvalidFilter $e) {
                $fieldErrors = $e->fieldErrors;
                $result = $service->search($actor, array_diff_key($_GET, $fieldErrors));
            }
        } catch (DomainException $e) {
            http_response_code(403);
            echo '403 - ' . e($e->getMessage());
            exit;
        }

        $storeId = $result['filters']['store_id'];
        view('stock.movements', $result + [
            'pageTitle'       => 'Kırtasiye Stok Hareketleri',
            'currentUser'     => Auth::user(),
            'fieldErrors'     => $fieldErrors,
            'movementTypes'   => StockMovement::TYPES,
            'products'        => $this->productModel->getAll($storeId !== null ? ['store_id' => $storeId] : []),
            'stores'          => Auth::hasRole('admin') ? (new \App\Models\Store())->getAll() : [],
            'selectedStoreId' => Auth::hasRole('kadmin') ? $storeId : null,
        ]);
    }

    /** İstekten metin alanı: yoksa veya metin değilse (ör. dizi) varsayılan döner. */
    private static function inputString(array $input, string $key, string $default = ''): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : $default;
    }

    private function selectedStoreId(): ?int
    {
        if (!Auth::hasRole('kadmin')) {
            return null;
        }

        $rawId = $_POST['store_id'] ?? $_GET['store_id'] ?? null;
        $requestedId = $rawId !== null ? (int)$rawId : null;
        return Auth::requireAssignedStoreId($requestedId);
    }

    private function assignedStores(): array
    {
        if (!Auth::hasRole('kadmin')) {
            return [];
        }
        $storeIds = Auth::storeIds();
        return array_values(array_filter(
            (new \App\Models\Store())->getAll(),
            fn (array $store): bool => in_array((int)$store['id'], $storeIds, true)
        ));
    }
}

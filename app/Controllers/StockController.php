<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Product;
use App\Models\Category;
use App\Models\StockMovement;
use App\Services\StockService;
use DomainException;
use Exception;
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

    public function create(): void
    {
        Auth::denyManagementWrite();

        view('stock.create', [
            'pageTitle'   => 'Yeni Kırtasiye Ürünü Ekle',
            'currentUser' => Auth::user(),
            'categories'  => $this->categoryModel->getAll(),
            'flashError'  => $_SESSION['flash_error'] ?? null
        ]);
        unset($_SESSION['flash_error']);
    }

    public function store(): void
    {
        Auth::denyManagementWrite();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('/products');
            return;
        }

        try {
            $name = self::inputString($_POST, 'name');
            if ($name === '') {
                throw new Exception("Ürün adı zorunludur.");
            }

            $this->productModel->create([
                'name'           => $name,
                'category_id'    => (int)($_POST['category_id'] ?? 1),
                'sale_price'     => (float)($_POST['sale_price'] ?? $_POST['unit_price'] ?? 0),
                'current_stock'  => (float)($_POST['current_stock'] ?? $_POST['quantity'] ?? 0),
                'description'    => self::inputString($_POST, 'description'),
                'image_url'      => self::inputString($_POST, 'image_url')
            ]);

            $_SESSION['flash_success'] = "Kırtasiye ürünü '{$name}' başarıyla eklendi.";
        } catch (Exception $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        redirect('/products');
    }

    public function detail(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $storeId = $this->selectedStoreId();
        $product = $this->productModel->find($id, $storeId);

        if (!$product) {
            redirect('/products');
            return;
        }

        $movementFilters = ['product_id' => $id];
        if ($storeId !== null) $movementFilters['store_id'] = $storeId;
        $movements = $this->movementModel->getAll($movementFilters);

        view('stock.detail', [
            'pageTitle'    => $product['name'],
            'currentUser'  => Auth::user(),
            'product'      => $product,
            'selectedStoreId' => $storeId,
            'categories'   => $this->categoryModel->getAll(),
            'movements'    => $movements,
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'flashError'   => $_SESSION['flash_error'] ?? null
        ]);

        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
    }

    public function update(): void
    {
        Auth::denyManagementWrite();
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {
            $this->productModel->update($id, [
                'name'           => self::inputString($_POST, 'name'),
                'category_id'    => (int)($_POST['category_id'] ?? 1),
                'sale_price'     => (float)($_POST['sale_price'] ?? $_POST['unit_price'] ?? 0),
                'description'    => self::inputString($_POST, 'description'),
                'image_url'      => self::inputString($_POST, 'image_url')
            ]);
            $_SESSION['flash_success'] = "Ürün bilgileri güncellendi.";
        }

        redirect('/products/detail?id=' . $id);
    }

    public function delete(): void
    {
        Auth::denyManagementWrite();
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        if ($id > 0) {
            $this->productModel->delete($id);
            $_SESSION['flash_success'] = "Ürün sistemden silindi.";
        }
        redirect('/products');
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
     * Formun geldiği sayfaya dönüş adresi. Yalnızca uygulamanın kendi sayfaları kabul edilir;
     * Referer başka bir siteyi gösteriyorsa (açık yönlendirme) varsayılan sayfaya dönülür.
     */
    public static function localReturnPath(mixed $referer, string $fallback): string
    {
        $base = rtrim(base_url(), '/') . '/';
        if (!is_string($referer) || !str_starts_with($referer, $base)) {
            return $fallback;
        }
        $path = '/' . substr($referer, strlen($base));
        return str_starts_with($path, '//') ? $fallback : $path;
    }

    public function movements(): void
    {
        $storeId = $this->selectedStoreId();
        $selectedId = !empty($_GET['product_id']) ? (int)$_GET['product_id'] : null;
        $filters = $selectedId ? ['product_id' => $selectedId] : [];
        if ($storeId !== null) $filters['store_id'] = $storeId;
        $movements = $this->movementModel->getAll($filters);

        view('stock.movements', [
            'pageTitle'   => 'Kırtasiye Stok Hareketleri',
            'currentUser' => Auth::user(),
            'movements'   => $movements,
            'products'    => $this->productModel->getAll($storeId !== null ? ['store_id' => $storeId] : []),
            'selectedId'  => $selectedId,
            'selectedStoreId' => $storeId,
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
            fn(array $store): bool => in_array((int)$store['id'], $storeIds, true)
        ));
    }
}

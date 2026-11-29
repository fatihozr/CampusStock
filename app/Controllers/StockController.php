<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Product;
use App\Models\Category;
use App\Models\StockMovement;
use Exception;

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
        Auth::requireAuth();

        $search    = trim($_GET['search'] ?? '');
        $category  = trim($_GET['category'] ?? '');
        $statusTab = trim($_GET['tab'] ?? 'all');

        $storeId = $this->selectedStoreId();
        $storeFilters = $storeId !== null ? ['store_id' => $storeId] : [];
        $allProducts = $this->productModel->getAll($storeFilters);
        $totalProductCount = count($allProducts);
        $outOfStockCount = count(array_filter($allProducts, fn($p) => (float)$p['current_stock'] <= 0));
        $totalQuantity = array_sum(array_map(fn($p) => (float)$p['current_stock'], $allProducts));
        $inventoryValue = array_sum(array_map(fn($p) => (float)$p['current_stock'] * (float)$p['sale_price'], $allProducts));

        $filters = [];
        if ($search !== '') $filters['search'] = $search;
        if ($category !== '') $filters['category_id'] = (int)$category;
        if ($statusTab === 'critical') $filters['low_stock'] = true;
        if ($storeId !== null) $filters['store_id'] = $storeId;

        $products = $this->productModel->getAll($filters);
        if ($statusTab === 'out_of_stock') {
            $products = array_values(array_filter($products, fn($p) => (float)$p['current_stock'] <= 0));
        }
        $categories = $this->categoryModel->getAll();

        view('stock.index', [
            'pageTitle'         => 'Kırtasiye Ürünleri & Stok',
            'currentUser'       => Auth::user(),
            'products'          => $products,
            'categories'        => $categories,
            'search'            => $search,
            'selectedCategory'  => $category,
            'statusTab'         => $statusTab,
            'selectedStoreId'   => $storeId,
            'assignedStores'    => $this->assignedStores(),
            'totalProductCount' => $totalProductCount,
            'outOfStockCount'   => $outOfStockCount,
            'totalQuantity'     => $totalQuantity,
            'inventoryValue'    => $inventoryValue,
            'flashSuccess'      => $_SESSION['flash_success'] ?? null,
            'flashError'        => $_SESSION['flash_error'] ?? null
        ]);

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
            $name = trim($_POST['name'] ?? '');
            if ($name === '') {
                throw new Exception("Ürün adı zorunludur.");
            }

            $this->productModel->create([
                'name'           => $name,
                'category_id'    => (int)($_POST['category_id'] ?? 1),
                'sale_price'     => (float)($_POST['sale_price'] ?? $_POST['unit_price'] ?? 0),
                'current_stock'  => (float)($_POST['current_stock'] ?? $_POST['quantity'] ?? 0),
                'description'    => trim($_POST['description'] ?? ''),
                'image_url'      => trim($_POST['image_url'] ?? '')
            ]);

            $_SESSION['flash_success'] = "Kırtasiye ürünü '{$name}' başarıyla eklendi.";
        } catch (Exception $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        redirect('/products');
    }

    public function detail(): void
    {
        Auth::requireAuth();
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
                'name'           => trim($_POST['name'] ?? ''),
                'category_id'    => (int)($_POST['category_id'] ?? 1),
                'sale_price'     => (float)($_POST['sale_price'] ?? $_POST['unit_price'] ?? 0),
                'description'    => trim($_POST['description'] ?? ''),
                'image_url'      => trim($_POST['image_url'] ?? '')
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
            $this->productModel->delete($id, false);
            $_SESSION['flash_success'] = "Ürün sistemden silindi.";
        }
        redirect('/products');
    }

    public function stockIn(): void
    {
        Auth::requireRole('kadmin');
        Auth::requirePermission('stocks');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('/products');
            return;
        }

        try {
            $productId = (int)($_POST['product_id'] ?? 0);
            $quantity  = (float)($_POST['quantity'] ?? 0);
            $notes     = trim($_POST['notes'] ?? $_POST['description'] ?? 'Stok Girişi');
            $storeId = $this->selectedStoreId();

            if ($quantity <= 0) {
                throw new Exception("Miktar 0'dan büyük olmalıdır.");
            }
            if ($productId <= 0 || !$this->productModel->find($productId, $storeId)) {
                throw new Exception('Bu ürün seçili kırtasiyede bulunamadı.');
            }

            $this->productModel->adjustStock($productId, $quantity, 'purchase', 'manual', null, $notes, Auth::user()['id'] ?? null, $storeId);
            $_SESSION['flash_success'] = "Stok girişi başarıyla kaydedildi.";
        } catch (Exception $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        redirect($_SERVER['HTTP_REFERER'] ?? '/products');
    }

    public function stockOut(): void
    {
        Auth::requireRole('kadmin');
        Auth::requirePermission('stocks');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('/products');
            return;
        }

        try {
            $productId = (int)($_POST['product_id'] ?? 0);
            $quantity  = (float)($_POST['quantity'] ?? 0);
            $notes     = trim($_POST['notes'] ?? $_POST['description'] ?? 'Stok Çıkışı');
            $storeId = $this->selectedStoreId();

            if ($quantity <= 0) {
                throw new Exception("Miktar 0'dan büyük olmalıdır.");
            }
            if ($productId <= 0 || !$this->productModel->find($productId, $storeId)) {
                throw new Exception('Bu ürün seçili kırtasiyede bulunamadı.');
            }

            $this->productModel->adjustStock($productId, -$quantity, 'sale', 'manual', null, $notes, Auth::user()['id'] ?? null, $storeId);
            $_SESSION['flash_success'] = "Stok çıkışı başarıyla kaydedildi.";
        } catch (Exception $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        redirect($_SERVER['HTTP_REFERER'] ?? '/products');
    }

    public function movements(): void
    {
        Auth::requireAuth();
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

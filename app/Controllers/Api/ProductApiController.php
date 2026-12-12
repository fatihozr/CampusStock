<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\Product;
use Exception;

class ProductApiController extends BaseApiController
{
    private Product $productModel;

    public function __construct()
    {
        $this->productModel = new Product();
    }

    /**
     * GET /api/v1/products
     * Filter by product name or description (q) and category_id
     */
    public function index(): void
    {
        $authUser = $this->requireRoleUser(['admin', 'kadmin']);
        $filters = [
            'search'      => is_string($_GET['q'] ?? null) ? $_GET['q'] : (is_string($_GET['search'] ?? null) ? $_GET['search'] : null),
            'category_id' => !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null,
            'limit'       => !empty($_GET['limit']) ? (int)$_GET['limit'] : 100,
            'offset'      => !empty($_GET['offset']) ? (int)$_GET['offset'] : 0,
        ];
        $storeId = $this->managedStoreId($authUser);
        if ($storeId !== null) {
            $filters['store_id'] = $storeId;
        }

        $products = array_map(
            fn(array $product): array => $this->toApiProduct($product),
            $this->productModel->getAll($filters)
        );
        $totalCount = $this->productModel->count($filters);

        $this->success([
            'products' => $products,
            'total'    => $totalCount,
            'limit'    => $filters['limit'],
            'offset'   => $filters['offset']
        ], 'Ürünler başarıyla listelendi');
    }

    /**
     * GET /api/v1/products/{id}
     */
    public function show(?string $id = null): void
    {
        $authUser = $this->requireRoleUser(['admin', 'kadmin']);
        $productId = $this->getParamInt($id, 'id');
        if (!$productId) {
            $this->error('Geçersiz ürün kimliği (ID)', 400);
        }

        $product = $this->productModel->find($productId, $this->managedStoreId($authUser));
        if (!$product) {
            $this->error('Ürün bulunamadı', 404);
        }

        $this->success($this->toApiProduct($product), 'Ürün detayları getirildi');
    }

    /**
     * POST /api/v1/products
     * Add new stationery item
     */
    public function store(): void
    {
        $this->denyManagementWrite();

    }

    /**
     * PUT /api/v1/products/{id} or POST /api/v1/products/update
     */
    public function update(?string $id = null): void
    {
        $this->denyManagementWrite();
    }

    /**
     * DELETE /api/v1/products/{id}
     */
    public function destroy(?string $id = null): void
    {
        $this->denyManagementWrite();
    }

    /**
     * POST /api/v1/products/adjust-stock
     * Manual stock increment/decrement
     */
    public function adjustStock(): void
    {
        $this->denyManagementWrite();
    }

    private function toApiProduct(array $product): array
    {
        return [
            'id'            => (int)$product['id'],
            'name'          => (string)$product['name'],
            'description'   => (string)($product['description'] ?? ''),
            'category_id'   => (int)$product['category_id'],
            'category_name' => $product['category_name'],
            'image_url'     => (string)($product['image_url'] ?? ''),
            'store_id'      => $product['store_id'] !== null ? (int)$product['store_id'] : null,
            'sale_price'    => (float)$product['sale_price'],
            'current_stock' => (float)$product['current_stock'],
        ];
    }


}


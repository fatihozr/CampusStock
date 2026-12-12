<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Actor;
use App\Helpers\UploadedImage;
use App\Models\Product;
use App\Services\CatalogRejected;
use App\Services\ProductCatalogService;
use Throwable;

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
            fn (array $product): array => $this->toApiProduct($product),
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
     * POST /api/v1/products (Genel Admin veya KAdmin). JSON ya da multipart/form-data (image).
     * KAdmin için price ve quantity zorunludur; ürün aynı işlemde kırtasiyesinde satışa açılır.
     */
    public function store(): void
    {
        $actor = $this->actor($this->requireAuthUser());
        $body = $this->getJsonBody();
        $storeId = $actor->isStoreManager() ? $this->bodyStoreId($body, $actor) : null;
        $this->respond(
            fn (ProductCatalogService $service): array
                => $this->toApiProduct($service->createProduct($actor, $storeId, $body, UploadedImage::fromRequest())),
            'Ürün eklendi.',
            201
        );
    }

    /**
     * PUT /api/v1/products/{id}: ad, açıklama ve kategori (tam güncelleme); remove_image görseli kaldırır.
     */
    public function update(mixed $id = null): void
    {
        $actor = $this->actor($this->requireAuthUser()); // oturumsuz istek, kimlik geçersiz olsa da 401 alır
        $productId = $this->requirePathId($id, 'Geçersiz ürün kimliği.');
        $body = $this->getJsonBody();
        if (!empty($body['remove_image'])) {
            $body['remove_image'] = '1';
        }
        $storeId = $actor->isStoreManager() ? $this->bodyStoreId($body, $actor) : null;
        $this->respond(
            fn (ProductCatalogService $service): array
                => $this->toApiProduct($service->updateProduct($actor, $storeId, $productId, $body)),
            'Ürün güncellendi.'
        );
    }

    /**
     * DELETE /api/v1/products/{id} (yalnızca Genel Admin)
     */
    public function destroy(mixed $id = null): void
    {
        $actor = $this->actor($this->requireAuthUser());
        $productId = $this->requirePathId($id, 'Geçersiz ürün kimliği.');
        $this->respond(
            function (ProductCatalogService $service) use ($actor, $productId): array {
                $service->deleteProduct($actor, $productId);
                return ['id' => $productId];
            },
            'Ürün silindi.'
        );
    }

    /**
     * POST /api/v1/stores/{id}/products: katalogdaki ürünü kırtasiyede satışa açar (KAdmin).
     */
    public function addToStore(mixed $id = null): void
    {
        $actor = $this->actor($this->requireAuthUser());
        $storeId = $this->requirePathId($id, 'Geçersiz kırtasiye kimliği.');
        $body = $this->getJsonBody();
        $productId = $this->getParamInt($body['product_id'] ?? null);
        $this->respond(
            fn (ProductCatalogService $service): array
                => $this->toApiProduct($service->addToStore($actor, $storeId, $productId, $body)),
            'Ürün kırtasiyede satışa açıldı.',
            201
        );
    }

    /**
     * PUT /api/v1/stores/{id}/products/{productId}: kırtasiyedeki satış fiyatı (KAdmin).
     */
    public function updatePrice(mixed $id = null, mixed $productId = null): void
    {
        $actor = $this->actor($this->requireAuthUser());
        $storeId = $this->requirePathId($id, 'Geçersiz kırtasiye kimliği.');
        $product = $this->requirePathId($productId, 'Geçersiz ürün kimliği.');
        $body = $this->getJsonBody();
        $this->respond(
            fn (ProductCatalogService $service): array
                => $this->toApiProduct($service->updatePrice($actor, $storeId, $product, $body)),
            'Satış fiyatı güncellendi.'
        );
    }

    /**
     * POST /api/v1/products/adjust-stock
     * Manual stock increment/decrement
     */
    public function adjustStock(): void
    {
        $this->denyManagementWrite();
    }

    /** İşlemi servise yaptırır; yetki, alan hataları ve çakışma CatalogRejected'in koduyla döner. */
    private function respond(callable $action, string $message, int $status = 200): never
    {
        try {
            $result = $action(new ProductCatalogService());
        } catch (CatalogRejected $e) {
            $this->error($e->getMessage(), $e->getCode(), $e->fieldErrors !== [] ? $e->fieldErrors : null);
        } catch (Throwable $e) {
            error_log('Ürün kaydı yazılamadı: ' . $e->getMessage());
            $this->error('Kayıt şu anda kaydedilemedi. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success($result, $message, $status);
    }

    /** KAdmin'in kırtasiyesi: gövdede store_id yoksa ilk ataması. Atanmadığı kırtasiyeyi servis reddeder. */
    private function bodyStoreId(array $body, Actor $actor): ?int
    {
        $requested = $this->getParamInt($body['store_id'] ?? null);
        return $requested > 0 ? $requested : ($actor->storeIds[0] ?? null);
    }

    private function toApiProduct(array $product): array
    {
        return [
            'id'            => (int)$product['id'],
            'name'          => (string)$product['name'],
            'description'   => (string)($product['description'] ?? ''),
            'category_id'   => (int)$product['category_id'],
            'category_name' => $product['category_name'] ?? null,
            'image_url'     => (string)($product['image_url'] ?? ''),
            'store_id'      => isset($product['store_id']) ? (int)$product['store_id'] : null,
            // Hiçbir kırtasiyede satılmayan ürünün fiyatı yoktur.
            'sale_price'    => isset($product['store_id']) ? (float)($product['sale_price'] ?? 0) : null,
            'current_stock' => (float)($product['current_stock'] ?? 0),
        ];
    }


}

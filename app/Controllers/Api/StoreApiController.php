<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Actor;
use App\Models\Store;
use App\Services\CatalogService;
use App\Services\StoreAccessService;

class StoreApiController extends BaseApiController
{
    private Store $storeModel;

    public function __construct()
    {
        $this->storeModel = new Store();
    }

    /**
     * GET /api/v1/stores
     */
    public function index(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $rawUniversityId = $_GET['university_id'] ?? null;
        $universityId = is_scalar($rawUniversityId) && (int)$rawUniversityId > 0 ? (int)$rawUniversityId : null;
        $stores = (new StoreAccessService($this->storeModel))->visibleStores($this->actor($user), $universityId);

        $this->success($stores, 'Kampüs mağazaları başarıyla listelendi.');
    }

    /**
     * GET /api/v1/stores/{id}
     */
    public function show(mixed $id = null): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $storeId = $this->getParamInt($id, 'id');
        if ($storeId <= 0) {
            $this->error('Geçersiz mağaza kimliği.', 400);
        }

        $store = $this->storeModel->find($storeId);
        if (!$store) {
            $this->error('Mağaza bulunamadı.', 404);
        }
        $this->ensureStoreAccess($user, $store);

        $this->success($store, 'Mağaza detayları.');
    }

    /**
     * GET /api/v1/stores/{id}/products
     */
    public function products(mixed $id = null): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $storeId = $this->getParamInt($id, 'id');
        if ($storeId <= 0) {
            $this->error('Geçersiz mağaza kimliği.', 400);
        }

        $store = $this->storeModel->find($storeId);
        if (!$store) {
            $this->error('Mağaza bulunamadı.', 404);
        }
        $this->ensureStoreAccess($user, $store);

        // Product::getAll sayfalamayı limit/offset ile yapar; page/per_page buna çevrilir.
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));
        $filters = [
            'search'      => is_string($_GET['search'] ?? null) ? $_GET['search'] : '',
            'category_id' => !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null,
            'limit'       => $perPage,
            'offset'      => ($page - 1) * $perPage,
        ];

        $products = $this->storeModel->getStoreProducts($storeId, $filters);

        $this->success([
            'store'    => [
                'id'   => $store['id'],
                'name' => $store['name'],
            ],
            'products' => $products
        ], 'Mağaza ürünleri listelendi.');
    }

    /**
     * POST /api/v1/stores (yalnızca Genel Admin)
     */
    public function store(): void
    {
        $body = $this->getJsonBody();
        $this->catalogWrite(
            fn (CatalogService $catalog, Actor $actor): array => $catalog->createStore($actor, $body),
            'Kırtasiye eklendi.',
            201
        );
    }

    /**
     * PUT /api/v1/stores/{id} (yalnızca Genel Admin)
     */
    public function update(mixed $id = null): void
    {
        $this->requireAuthUser(); // oturumsuz istek, kimlik geçersiz olsa da 401 alır
        $storeId = $this->requirePathId($id, 'Geçersiz mağaza kimliği.');
        $body = $this->getJsonBody();
        $this->catalogWrite(
            fn (CatalogService $catalog, Actor $actor): array => $catalog->updateStore($actor, $storeId, $body),
            'Kırtasiye güncellendi.'
        );
    }

    /**
     * DELETE /api/v1/stores/{id} (yalnızca Genel Admin; stok, sipariş veya yönetici kaydı varsa 409)
     */
    public function destroy(mixed $id = null): void
    {
        $this->requireAuthUser();
        $storeId = $this->requirePathId($id, 'Geçersiz mağaza kimliği.');
        $this->catalogWrite(
            function (CatalogService $catalog, Actor $actor) use ($storeId): array {
                $catalog->deleteStore($actor, $storeId);
                return ['id' => $storeId];
            },
            'Kırtasiye silindi.'
        );
    }

    private function ensureStoreAccess(array $user, array $store): void
    {
        if (!(new StoreAccessService($this->storeModel))->canViewStore($this->actor($user), $store)) {
            $this->error('Bu mağazayı görüntüleme yetkiniz bulunmamaktadır.', 404);
        }
    }
}

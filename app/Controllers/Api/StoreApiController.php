<?php

namespace App\Controllers\Api;

use App\Models\Store;
use App\Models\Product;

class StoreApiController extends BaseApiController
{
    private Store $storeModel;
    private Product $productModel;

    public function __construct()
    {
        $this->storeModel = new Store();
        $this->productModel = new Product();
    }

    /**
     * GET /api/v1/stores
     */
    public function index(): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $universityId = isset($_GET['university_id']) ? (int)$_GET['university_id'] : null;
        $role = strtolower((string)($user['role_slug'] ?? ''));
        if ($role === 'student' || $role === 'customer') $role = 'uye';

        if ($role === 'kadmin') {
            $storeId = (int)($user['kirtasiye_id'] ?? 0);
            $store = $storeId > 0 ? $this->storeModel->find($storeId) : null;
            $stores = $store ? [$store] : [];
        } elseif ($role === 'uye') {
            $studentUniversityId = (int)($user['universite_id'] ?? 0);
            $stores = $studentUniversityId > 0
                ? $this->storeModel->getAll($studentUniversityId)
                : [];
        } else {
            $stores = $this->storeModel->getAll($universityId);
        }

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

        $filters = [
            'search'      => $_GET['search'] ?? '',
            'category_id' => !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null,
            'page'        => max(1, (int)($_GET['page'] ?? 1)),
            'per_page'    => min(100, max(1, (int)($_GET['per_page'] ?? 20)))
        ];

        $products = $this->storeModel->getStoreProducts($storeId, $filters);

        $this->success([
            'store'    => [
                'id'   => $store['id'],
                'name' => $store['name'],
                'slug' => $store['slug']
            ],
            'products' => $products
        ], 'Mağaza ürünleri listelendi.');
    }

    private function ensureStoreAccess(array $user, array $store): void
    {
        $role = strtolower((string)($user['role_slug'] ?? ''));
        if (in_array($role, ['student', 'customer'], true)) $role = 'uye';

        if ($role === 'admin') {
            return;
        }

        if (
            ($role === 'kadmin' && (int)($user['kirtasiye_id'] ?? 0) === (int)$store['id']) ||
            ($role === 'uye' && (int)($user['universite_id'] ?? 0) > 0 &&
                (int)($user['universite_id'] ?? 0) === (int)($store['university_id'] ?? 0))
        ) {
            return;
        }

        $this->error('Bu mağazayı görüntüleme yetkiniz bulunmamaktadır.', 404);
    }
}

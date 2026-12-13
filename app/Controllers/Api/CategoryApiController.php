<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Actor;
use App\Models\Category;
use App\Services\CatalogService;

class CategoryApiController extends BaseApiController
{
    private Category $categoryModel;

    public function __construct()
    {
        $this->categoryModel = new Category();
    }

    /**
     * GET /api/v1/categories
     */
    public function index(): void
    {
        // Kategoriler düzdür (alan modelinde üst kategori yok); eski ?tree parametresi yok sayılır.
        $this->success($this->categoryModel->getAll(), 'Kategoriler listelendi');
    }

    /**
     * POST /api/v1/categories (yalnızca Genel Admin)
     */
    public function store(): void
    {
        $body = $this->getJsonBody();
        $this->catalogWrite(
            fn (CatalogService $catalog, Actor $actor): array => $catalog->createCategory($actor, $body),
            'Kategori eklendi.',
            201
        );
    }

    /**
     * PUT /api/v1/categories/{id} (yalnızca Genel Admin)
     */
    public function update(mixed $id = null): void
    {
        $this->requireAuthUser(); // oturumsuz istek, kimlik geçersiz olsa da 401 alır
        $categoryId = $this->requirePathId($id, 'Geçersiz kategori kimliği.');
        $body = $this->getJsonBody();
        $this->catalogWrite(
            fn (CatalogService $catalog, Actor $actor): array => $catalog->updateCategory($actor, $categoryId, $body),
            'Kategori güncellendi.'
        );
    }

    /**
     * DELETE /api/v1/categories/{id} (yalnızca Genel Admin; kategoride ürün varsa 409)
     */
    public function destroy(mixed $id = null): void
    {
        $this->requireAuthUser();
        $categoryId = $this->requirePathId($id, 'Geçersiz kategori kimliği.');
        $this->catalogWrite(
            function (CatalogService $catalog, Actor $actor) use ($categoryId): array {
                $catalog->deleteCategory($actor, $categoryId);
                return ['id' => $categoryId];
            },
            'Kategori silindi.'
        );
    }
}

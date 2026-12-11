<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\Category;
use Exception;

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
     * POST /api/v1/categories
     */
    public function store(): void
    {
        $this->denyManagementWrite();
    }
}


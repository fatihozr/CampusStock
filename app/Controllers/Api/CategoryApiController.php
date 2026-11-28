<?php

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
        $asTree = isset($_GET['tree']) ? filter_var($_GET['tree'], FILTER_VALIDATE_BOOLEAN) : false;

        $categories = $asTree 
            ? $this->categoryModel->getTree()
            : $this->categoryModel->getAll(true);

        $this->success($categories, 'Kategoriler listelendi');
    }

    /**
     * POST /api/v1/categories
     */
    public function store(): void
    {
        $this->denyManagementWrite();
    }
}


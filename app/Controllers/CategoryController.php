<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Category;
use App\Services\CatalogService;

class CategoryController
{
    use HandlesCatalogWrites;

    private Category $categoryModel;

    public function __construct()
    {
        Auth::requireRole('admin');
        $this->categoryModel = new Category();
    }

    /**
     * Display Categories Page
     */
    public function index(): void
    {
        $categories = $this->categoryModel->getAll();

        view('category.index', [
            'pageTitle'    => 'Kırtasiye Kategorileri',
            'currentUser'  => Auth::user(),
            'categories'   => $categories,
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'flashError'   => $_SESSION['flash_error'] ?? null
        ]);

        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
    }

    /** POST /categories/store: yeni kategori (yetki ve doğrulama CatalogService'te). */
    public function store(): void
    {
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor): array => $catalog->createCategory($actor, $_POST),
            'Yeni kategori eklendi.',
            '/categories'
        );
    }

    /** POST /categories/update: kategori adını değiştirir. */
    public function update(): void
    {
        $id = self::postedId();
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor): array => $catalog->updateCategory($actor, $id, $_POST),
            'Kategori güncellendi.',
            '/categories'
        );
    }

    /** POST /categories/delete: ürünü olan kategori silinmez, nedeni mesajla söylenir. */
    public function delete(): void
    {
        $id = self::postedId();
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor) => $catalog->deleteCategory($actor, $id),
            'Kategori silindi.',
            '/categories'
        );
    }
}

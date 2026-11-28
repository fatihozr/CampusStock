<?php

namespace App\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Customer;
use App\Helpers\Auth;

class PosController
{
    private Product $productModel;
    private Category $categoryModel;
    private Customer $customerModel;

    public function __construct()
    {
        Auth::requireRole(['admin', 'kadmin']);
        $this->productModel = new Product();
        $this->categoryModel = new Category();
        $this->customerModel = new Customer();
    }

    /**
     * Display POS Quick Cashier Terminal
     */
    public function index(): void
    {
        Auth::denyManagementWrite();
        $currentUser = Auth::user();
        $storeId = !empty($currentUser['kirtasiye_id']) ? (int)$currentUser['kirtasiye_id'] : 1;
        $categories = $this->categoryModel->getAll(true);
        $customers = $this->customerModel->getAll();
        $featuredProducts = $this->productModel->getAll(['store_id' => $storeId, 'limit' => 24]);

        view('pos.index', [
            'pageTitle'        => 'Kırtasiye Hızlı Satış (POS)',
            'categories'       => $categories,
            'customers'        => $customers,
            'featuredProducts' => $featuredProducts,
            'storeId'          => $storeId,
        ]);
    }
}


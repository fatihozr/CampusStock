<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Category;
use App\Models\Product;
use App\Models\Order;
use App\Services\OrderService;
use App\Helpers\Csrf;

class StoreFrontController
{
    public function index(): void
    {
        $productModel = new Product();
        $categoryModel = new Category();

        view('store.index', [
            'pageTitle' => 'CampusStock Mağaza',
            'currentUser' => Auth::user(),
            'products' => $productModel->getAll(['status' => 'active']),
            'categories' => $categoryModel->getAll()
        ]);
    }

    public function placeOrder(): void
    {
        Auth::requireAuth();

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $_SESSION['flash_error'] = 'Sipariş güvenlik doğrulaması başarısız oldu. Lütfen sayfayı yenileyin.';
            redirect('/store');
        }

        $productId = (int) ($_POST['product_id'] ?? 0);
        $quantity = max(1, (float) ($_POST['quantity'] ?? 1));

        if ($productId <= 0) {
            $_SESSION['flash_error'] = 'Geçerli bir ürün seçilmedi.';
            redirect('/store');
        }

        try {
            $order = (new OrderService())->createOrder((int) Auth::user()['id'], [
                'store_id' => 1,
                'payment_method' => 'cash_pickup',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => $quantity
                ]]
            ]);
            $_SESSION['flash_success'] = 'Siparişiniz alındı. Gel-Al kodunuz: ' . ($order['pickup_code'] ?? '-');
        } catch (\Throwable $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        redirect('/store/orders');
    }

    public function myOrders(): void
    {
        Auth::requireAuth();

        $orders = (new Order())->getAll([
            'student_id' => (int) Auth::user()['id']
        ]);

        view('store.orders', [
            'pageTitle' => 'Siparişlerim',
            'currentUser' => Auth::user(),
            'orders' => $orders,
            'stationeryMode' => false
        ]);
    }

    public function stationeryOrders(): void
    {
        Auth::requireStationeryAdmin();

        $orders = (new Order())->getAll();

        view('store.orders', [
            'pageTitle' => 'Gel-Al Siparişleri',
            'currentUser' => Auth::user(),
            'orders' => $orders,
            'stationeryMode' => true
        ]);
    }

    public function approveOrder(mixed $id = null): void
    {
        Auth::requireStationeryAdmin();

        $orderId = (int) $id;
        if ($orderId <= 0) {
            $_SESSION['flash_error'] = 'Geçersiz sipariş.';
            redirect('/stationery-orders');
        }

        $orderModel = new Order();
        if (!$orderModel->findById($orderId)) {
            $_SESSION['flash_error'] = 'Sipariş bulunamadı.';
            redirect('/stationery-orders');
        }

        if ($orderModel->updateStatus($orderId, 'approved')) {
            $_SESSION['flash_success'] = 'Sipariş onaylandı.';
        } else {
            $_SESSION['flash_error'] = 'Sipariş durumu güncellenemedi.';
        }

        redirect('/stationery-orders');
    }
}

<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Store;
use App\Services\OrderService;
use Throwable;

class ShopController
{
    public function index(): void
    {
        Auth::requireRole('uye');

        $user = Auth::user() ?? [];
        $universityId = (int)($user['universite_id'] ?? 0);
        if ($universityId <= 0) {
            redirect('/account/university');
        }
        $stores = $universityId > 0 ? (new Store())->getAll($universityId) : [];
        $requestedStoreId = isset($_GET['store_id']) && is_scalar($_GET['store_id']) && ctype_digit((string)$_GET['store_id'])
            ? (int)$_GET['store_id']
            : 0;
        $selectedStore = null;

        foreach ($stores as $store) {
            if ((int)$store['id'] === $requestedStoreId) {
                $selectedStore = $store;
                break;
            }
        }

        if ($requestedStoreId > 0 && $selectedStore === null) {
            $this->redirectWithMessage('Bu kırtasiyeye erişim yetkiniz bulunmuyor.');
        }

        $products = [];
        if ($selectedStore !== null) {
            $products = array_values(array_filter(
                (new Product())->getAll(['store_id' => (int)$selectedStore['id'], 'status' => 'active']),
                static fn(array $product): bool => ($product['status'] ?? 'active') === 'active'
                    && (float)($product['current_stock'] ?? 0) > 0
            ));
        }
        $cart = $selectedStore !== null
            ? (new Cart())->getForStore($user['id'], (int)$selectedStore['id'])
            : ['cart_id' => null, 'items' => [], 'total' => 0.0, 'quantity' => 0];

        $shopFlash = $_SESSION['shop_flash'] ?? null;
        unset($_SESSION['shop_flash']);

        view('shop.index', [
            'pageTitle'     => 'Kampüs Mağazası | CampusStock',
            'currentUser'   => $user,
            'stores'        => $stores,
            'selectedStore' => $selectedStore,
            'products'      => $products,
            'cart'          => $cart,
            'shopFlash'     => $shopFlash,
        ]);
    }

    public function stockSnapshot(): void
    {
        if (!Auth::check()) {
            $this->sendJson(['message' => 'Oturum süresi doldu. Lütfen yeniden giriş yapın.'], 401);
        }
        if (!Auth::hasRole('uye')) {
            $this->sendJson(['message' => 'Bu stok bilgilerine erişim yetkiniz bulunmuyor.'], 403);
        }

        $user = Auth::user() ?? [];
        $storeId = isset($_GET['store_id']) && is_scalar($_GET['store_id']) && ctype_digit((string)$_GET['store_id'])
            ? (int)$_GET['store_id']
            : 0;
        $store = $storeId > 0 ? (new Store())->find($storeId) : null;
        if (
            !$store ||
            (int)($store['university_id'] ?? 0) !== (int)($user['universite_id'] ?? 0) ||
            (int)($store['is_active'] ?? 1) !== 1
        ) {
            $this->sendJson(['message' => 'Bu kırtasiyenin stok bilgilerine erişim yetkiniz bulunmuyor.'], 403);
        }

        try {
            $stocks = (new Product())->getStoreStockSnapshot($storeId);
            $snapshot = [];
            foreach ($stocks as $productId => $stock) {
                $snapshot[] = ['id' => (int)$productId, 'stock' => (int)$stock];
            }

            $this->sendJson([
                'products'   => $snapshot,
                'updated_at' => date(DATE_ATOM),
            ]);
        } catch (Throwable $e) {
            error_log('Mağaza stok anlık görüntüsü alınamadı: ' . $e->getMessage());
            $this->sendJson(['message' => 'Stok bilgileri şu anda yenilenemiyor.'], 500);
        }
    }

    public function addToCart(): void
    {
        Auth::requireRole('uye');

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithMessage('Oturum doğrulaması başarısız oldu. Lütfen tekrar deneyin.');
        }

        $user = Auth::user() ?? [];
        $storeId = $this->postedInt('store_id');
        $productId = $this->postedInt('product_id');
        $quantity = $this->postedInt('quantity');
        $store = $this->getAuthorizedStore($storeId, $user);
        if ($store === null || $productId <= 0 || $quantity <= 0) {
            $this->redirectWithMessage('Ürün, kırtasiye veya miktar bilgisi geçersiz.', $storeId);
        }

        try {
            (new Cart())->addItem($user['id'], $storeId, $productId, $quantity);
        } catch (Throwable $e) {
            error_log('Öğrenci sepetine ürün eklenemedi: ' . $e->getMessage());
            $this->redirectWithMessage('Ürün sepete eklenemedi. Stok ve ürün bilgilerini kontrol edip tekrar deneyin.', $storeId);
        }

        redirect('/shop?store_id=' . $storeId . '#products');
    }

    public function updateCart(): void
    {
        Auth::requireRole('uye');
        $user = Auth::user() ?? [];
        $storeId = $this->postedInt('store_id');

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithMessage('Oturum doğrulaması başarısız oldu. Lütfen tekrar deneyin.', $storeId);
        }

        $store = $this->getAuthorizedStore($storeId, $user);
        $productId = $this->postedInt('product_id');
        $quantity = $this->postedInt('quantity');
        if ($store === null || $productId <= 0 || $quantity < 0) {
            $this->redirectWithMessage('Sepet veya miktar bilgisi geçersiz.', $storeId);
        }

        try {
            (new Cart())->setQuantity($user['id'], $storeId, $productId, $quantity);
        } catch (Throwable $e) {
            error_log('Öğrenci sepeti güncellenemedi: ' . $e->getMessage());
            $this->redirectWithMessage('Sepet güncellenemedi. Stok ve ürün bilgilerini kontrol edip tekrar deneyin.', $storeId);
        }

        $message = $quantity === 0 ? 'Ürün sepetten çıkarıldı.' : 'Sepetiniz güncellendi.';
        $this->redirectWithMessage($message, $storeId, 'success');
    }

    public function removeFromCart(): void
    {
        Auth::requireRole('uye');
        $user = Auth::user() ?? [];
        $storeId = $this->postedInt('store_id');

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithMessage('Oturum doğrulaması başarısız oldu. Lütfen tekrar deneyin.', $storeId);
        }

        if ($this->getAuthorizedStore($storeId, $user) === null) {
            $this->redirectWithMessage('Yalnızca kendi üniversitenizdeki aktif kırtasiyelerin sepetini değiştirebilirsiniz.');
        }

        $productId = $this->postedInt('product_id');
        if ($productId <= 0) {
            $this->redirectWithMessage('Sepetten çıkarılacak ürün geçersiz.', $storeId);
        }

        try {
            (new Cart())->removeItem($user['id'], $storeId, $productId);
        } catch (Throwable $e) {
            error_log('Öğrenci sepetinden ürün çıkarılamadı: ' . $e->getMessage());
            $this->redirectWithMessage('Ürün sepetten çıkarılamadı. Lütfen tekrar deneyin.', $storeId);
        }

        $this->redirectWithMessage('Ürün sepetten çıkarıldı.', $storeId, 'success');
    }

    public function checkout(): void
    {
        Auth::requireRole('uye');
        $user = Auth::user() ?? [];
        $storeId = $this->postedInt('store_id');

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithMessage('Oturum doğrulaması başarısız oldu. Lütfen tekrar deneyin.', $storeId);
        }

        $store = $this->getAuthorizedStore($storeId, $user);
        if ($store === null) {
            $this->redirectWithMessage('Yalnızca kendi üniversitenizdeki aktif kırtasiyeden sipariş verebilirsiniz.');
        }

        $paymentMethod = (string)($_POST['payment_method'] ?? '');
        if (!in_array($paymentMethod, ['cash_pickup', 'online_card_demo'], true)) {
            $this->redirectWithMessage('Lütfen geçerli bir ödeme yöntemi seçin.', $storeId);
        }
        if ($paymentMethod === 'online_card_demo' && ($_POST['demo_payment_confirmed'] ?? '') !== '1') {
            $this->redirectWithMessage('Demo kart alanlarını doldurup tekrar deneyin.', $storeId);
        }

        $cart = new Cart();
        $cartSummary = $cart->getForStore($user['id'], $storeId);
        if (empty($cartSummary['items'])) {
            $this->redirectWithMessage('Sepetiniz boş. Önce ürün ekleyin.', $storeId);
        }

        $items = [];
        foreach ($cartSummary['items'] as $item) {
            if (empty($item['available']) || (int)$item['quantity'] > (int)$item['current_stock']) {
                $this->redirectWithMessage('Sepetinizde stokta olmayan veya miktarı yetersiz bir ürün var. Sepeti güncelleyip tekrar deneyin.', $storeId);
            }
            $items[] = [
                'product_id' => (int)$item['id'],
                'quantity'   => (int)$item['quantity'],
            ];
        }

        try {
            $order = (new OrderService())->createOrder($user['id'], [
                'store_id'       => $storeId,
                'items'          => $items,
                'payment_method' => $paymentMethod,
            ]);
        } catch (Throwable $e) {
            error_log('Öğrenci siparişi oluşturulamadı: ' . $e->getMessage());
            $message = str_starts_with($e->getMessage(), 'Yetersiz stok:')
                ? $e->getMessage()
                : 'Sipariş oluşturulamadı. Lütfen tekrar deneyin.';
            $this->redirectWithMessage($message, $storeId);
        }

        $orderNumber = $order['order_no'] ?? $order['siparis_id'] ?? $order['id'] ?? null;
        $message = $paymentMethod === 'online_card_demo'
            ? 'Demo kart adımı tamamlandı; gerçek tahsilat yapılmadı.'
            : 'Ödeme, siparişinizi kırtasiyeden teslim alırken yapılacak.';
        if ($orderNumber) {
            $message .= ' Sipariş numaranız: ' . $orderNumber . '.';
        }

        try {
            $cart->clearStore($user['id'], $storeId);
            $_SESSION['orders_flash'] = ['type' => 'success', 'message' => 'Siparişiniz alındı. ' . $message];
        } catch (Throwable $e) {
            error_log('Sipariş sonrası sepet temizlenemedi: ' . $e->getMessage());
            $_SESSION['orders_flash'] = [
                'type' => 'warning',
                'message' => 'Siparişiniz alındı. ' . $message . ' Ancak sepet temizlenemedi; aynı siparişi tekrar oluşturmayın.',
            ];
        }
        redirect('/account/orders');
    }

    public function placeOrder(): void
    {
        Auth::requireRole('uye');
        $user = Auth::user() ?? [];
        $storeId = $this->postedInt('store_id');

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithMessage('Oturum doğrulaması başarısız oldu. Lütfen tekrar deneyin.', $storeId);
        }
        if ($this->getAuthorizedStore($storeId, $user) === null) {
            $this->redirectWithMessage('Yalnızca kendi üniversitenizdeki aktif kırtasiyeden sipariş verebilirsiniz.');
        }

        $submittedItems = $_POST['items'] ?? null;
        if (!is_array($submittedItems)) {
            $this->redirectWithMessage('Sepetiniz boş. Sipariş için ürün miktarı seçin.', $storeId);
        }

        $quantities = [];
        foreach ($submittedItems as $rawProductId => $rawQuantity) {
            $productId = is_scalar($rawProductId) && ctype_digit((string)$rawProductId) ? (int)$rawProductId : 0;
            $quantity = is_scalar($rawQuantity) ? filter_var((string)$rawQuantity, FILTER_VALIDATE_INT) : false;
            if ($productId <= 0 || $quantity === false || $quantity < 0) {
                $this->redirectWithMessage('Sepette geçersiz ürün veya miktar bilgisi var.', $storeId);
            }
            $quantities[$productId] = $quantity;
        }

        $cart = new Cart();
        $existingCart = $cart->getForStore($user['id'], $storeId);
        try {
            foreach ($quantities as $productId => $quantity) {
                if ($quantity === 0) {
                    $cart->removeItem($user['id'], $storeId, $productId);
                } elseif (isset($existingCart['items'][$productId])) {
                    $cart->setQuantity($user['id'], $storeId, $productId, $quantity);
                } else {
                    $cart->addItem($user['id'], $storeId, $productId, $quantity);
                }
            }
        } catch (Throwable $e) {
            error_log('Eski sipariş formu sepeti güncelleyemedi: ' . $e->getMessage());
            $this->redirectWithMessage('Sepet güncellenemedi. Stok bilgilerini kontrol edip tekrar deneyin.', $storeId);
        }

        $_POST['payment_method'] = 'cash_pickup';
        $_POST['demo_payment_confirmed'] = '0';
        $this->checkout();
    }

    private function redirectWithMessage(string $message, ?int $storeId = null, string $type = 'danger'): void
    {
        $_SESSION['shop_flash'] = ['message' => $message, 'type' => $type];
        $path = $storeId !== null && $storeId > 0 ? '/shop?store_id=' . $storeId : '/shop';
        redirect($path);
    }

    private function sendJson(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function getAuthorizedStore(int $storeId, array $user): ?array
    {
        $universityId = (int)($user['universite_id'] ?? 0);
        if ($universityId <= 0) {
            redirect('/account/university');
        }

        $store = $storeId > 0 ? (new Store())->find($storeId) : null;
        if (
            !$store ||
            (int)($store['university_id'] ?? 0) !== $universityId ||
            (int)($store['is_active'] ?? 1) !== 1
        ) {
            return null;
        }
        return $store;
    }

    private function postedInt(string $key): int
    {
        $value = $_POST[$key] ?? null;
        if (!is_scalar($value)) {
            return -1;
        }
        $parsed = filter_var((string)$value, FILTER_VALIDATE_INT);
        return $parsed === false ? -1 : (int)$parsed;
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Helpers\Auth;
use App\Services\ShopService;
use DomainException;
use Throwable;

/**
 * Öğrenci mağazası (/shop). İsteği okur, ShopService'i çağırır, yönlendirir.
 * İş kuralları (kırtasiye yetkisi, sepet, stok, fiyat, kargo ücreti) ShopService ve OrderService'tedir.
 */
final class ShopController
{
    private ShopService $shop;

    public function __construct()
    {
        $this->shop = new ShopService();
    }

    public function index(): void
    {
        [$userId, $universityId] = $this->student();
        $requestedStoreId = $this->queryInt('store_id');

        try {
            $data = $this->shop->storefront($userId, $universityId, $requestedStoreId);
        } catch (DomainException $e) {
            $this->redirectWithMessage($e->getMessage());
        }

        $shopFlash = $_SESSION['shop_flash'] ?? null;
        unset($_SESSION['shop_flash']);

        view('shop.index', [
            'pageTitle'     => 'Kampüs Mağazası | CampusStock',
            'currentUser'   => Auth::user() ?? [],
            'stores'        => $data['stores'],
            'selectedStore' => $data['selectedStore'],
            'products'      => $data['products'],
            'cart'          => $data['cart'],
            'deliveryOptions' => $data['deliveryOptions'],
            'canCheckout'   => $data['canCheckout'],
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
        try {
            $snapshot = $this->shop->stockSnapshot((int)($user['university_id'] ?? 0), $this->queryInt('store_id'));
        } catch (DomainException) {
            $this->sendJson(['message' => 'Bu kırtasiyenin stok bilgilerine erişim yetkiniz bulunmuyor.'], 403);
        } catch (Throwable $e) {
            error_log('Mağaza stok anlık görüntüsü alınamadı: ' . $e->getMessage());
            $this->sendJson(['message' => 'Stok bilgileri şu anda yenilenemiyor.'], 500);
        }

        $this->sendJson(['products' => $snapshot, 'updated_at' => date(DATE_ATOM)]);
    }

    public function addToCart(): void
    {
        [$userId, $universityId] = $this->student();
        $storeId = $this->postedInt('store_id');

        $this->attempt(
            fn () => $this->shop->addToCart($userId, $universityId, $storeId, $this->postedInt('product_id'), $this->postedInt('quantity')),
            $storeId,
            'Öğrenci sepetine ürün eklenemedi',
            'Ürün sepete eklenemedi. Stok ve ürün bilgilerini kontrol edip tekrar deneyin.'
        );
        redirect('/shop?store_id=' . $storeId . '#products');
    }

    public function updateCart(): void
    {
        [$userId, $universityId] = $this->student();
        $storeId = $this->postedInt('store_id');
        $quantity = $this->postedInt('quantity');

        $this->attempt(
            fn () => $this->shop->updateCart($userId, $universityId, $storeId, $this->postedInt('product_id'), $quantity),
            $storeId,
            'Öğrenci sepeti güncellenemedi',
            'Sepet güncellenemedi. Stok ve ürün bilgilerini kontrol edip tekrar deneyin.'
        );
        $this->redirectWithMessage($quantity === 0 ? 'Ürün sepetten çıkarıldı.' : 'Sepetiniz güncellendi.', $storeId, 'success');
    }

    public function removeFromCart(): void
    {
        [$userId, $universityId] = $this->student();
        $storeId = $this->postedInt('store_id');

        $this->attempt(
            fn () => $this->shop->removeFromCart($userId, $universityId, $storeId, $this->postedInt('product_id')),
            $storeId,
            'Öğrenci sepetinden ürün çıkarılamadı',
            'Ürün sepetten çıkarılamadı. Lütfen tekrar deneyin.'
        );
        $this->redirectWithMessage('Ürün sepetten çıkarıldı.', $storeId, 'success');
    }

    public function checkout(): void
    {
        [$userId, $universityId] = $this->student();
        $storeId = $this->postedInt('store_id');

        $delivery = DeliveryType::tryFrom($this->postedString('delivery_type'));
        if ($delivery === null) {
            $this->redirectWithMessage('Lütfen geçerli bir teslimat türü seçin.', $storeId);
        }
        $payment = PaymentMethod::tryFrom($this->postedString('payment_method'));
        if ($payment === null) {
            $this->redirectWithMessage('Lütfen geçerli bir ödeme yöntemi seçin.', $storeId);
        }
        if ($payment === PaymentMethod::CardDemo && $this->postedString('demo_payment_confirmed') !== '1') {
            $this->redirectWithMessage('Demo kart alanlarını doldurup tekrar deneyin.', $storeId);
        }

        $order = $this->attempt(
            // Demo kartta yalnızca kart sahibi ve son 4 hane gelir; tam numara ve CVV formdan gönderilmez.
            fn () => $this->shop->checkout(
                $userId,
                $universityId,
                $storeId,
                $delivery,
                $payment,
                $this->postedString('card_holder'),
                $this->postedString('card_last4')
            ),
            $storeId,
            'Öğrenci siparişi oluşturulamadı',
            'Sipariş oluşturulamadı. Lütfen tekrar deneyin.'
        );
        $this->finishOrder($order, $delivery, $payment);
    }

    /** Eski sipariş formu: items[ürün_id] = adet. Gel-Al ve teslimde ödemeyle sipariş verir. */
    public function placeOrder(): void
    {
        [$userId, $universityId] = $this->student();
        $storeId = $this->postedInt('store_id');

        $submittedItems = $_POST['items'] ?? null;
        if (!is_array($submittedItems)) {
            $this->redirectWithMessage('Sepetiniz boş. Sipariş için ürün miktarı seçin.', $storeId);
        }
        $quantities = [];
        foreach ($submittedItems as $rawProductId => $rawQuantity) {
            $productId = filter_var($rawProductId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $quantity = is_scalar($rawQuantity) ? filter_var($rawQuantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : false;
            if ($productId === false || $quantity === false) {
                $this->redirectWithMessage('Sepette geçersiz ürün veya miktar bilgisi var.', $storeId);
            }
            $quantities[$productId] = $quantity;
        }

        $order = $this->attempt(
            fn () => $this->shop->replaceCartAndCheckout($userId, $universityId, $storeId, $quantities),
            $storeId,
            'Eski sipariş formundan sipariş oluşturulamadı',
            'Sipariş oluşturulamadı. Stok bilgilerini kontrol edip tekrar deneyin.'
        );
        $this->finishOrder($order, DeliveryType::Pickup, PaymentMethod::PayOnDelivery);
    }

    private function finishOrder(array $order, DeliveryType $delivery, PaymentMethod $payment): never
    {
        $message = match (true) {
            $payment === PaymentMethod::CardDemo => 'Demo kart adımı tamamlandı; gerçek tahsilat yapılmadı.',
            $delivery === DeliveryType::Shipping => 'Ödeme, kargo teslim edilirken kapıda yapılacak.',
            default                              => 'Ödeme, siparişinizi kırtasiyeden teslim alırken yapılacak.',
        };
        if (!empty($order['order_no'])) {
            $message .= ' Sipariş numaranız: ' . $order['order_no'] . '.';
        }
        $_SESSION['orders_flash'] = ['type' => 'success', 'message' => 'Siparişiniz alındı. ' . $message];
        redirect('/account/orders');
    }

    /**
     * Servis çağrısını çalıştırır. DomainException mesajı kullanıcıya gösterilir (403'te kırtasiye
     * seçimine dönülür); diğer hatalar loglanır ve genel mesaj gösterilir.
     */
    private function attempt(callable $action, int $storeId, string $logContext, string $failureMessage): mixed
    {
        try {
            return $action();
        } catch (DomainException $e) {
            $this->redirectWithMessage($e->getMessage(), $e->getCode() === 403 ? null : $storeId);
        } catch (Throwable $e) {
            error_log($logContext . ': ' . $e->getMessage());
            $this->redirectWithMessage($failureMessage, $storeId);
        }
    }

    /** @return array{0: string, 1: int} öğrenci kimliği ve üniversitesi; üniversite seçilmemişse seçime yönlendirir */
    private function student(): array
    {
        Auth::requireRole('uye');
        $user = Auth::user() ?? [];
        $universityId = (int)($user['university_id'] ?? 0);
        if ($universityId <= 0) {
            redirect('/account/university');
        }
        return [(string)$user['id'], $universityId];
    }

    private function redirectWithMessage(string $message, ?int $storeId = null, string $type = 'danger'): never
    {
        $_SESSION['shop_flash'] = ['message' => $message, 'type' => $type];
        redirect($storeId !== null && $storeId > 0 ? '/shop?store_id=' . $storeId : '/shop');
    }

    private function sendJson(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function queryInt(string $key): int
    {
        $value = $_GET[$key] ?? null;
        return is_scalar($value) && ctype_digit((string)$value) ? (int)$value : 0;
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

    private function postedString(string $key): string
    {
        $value = $_POST[$key] ?? '';
        return is_scalar($value) ? (string)$value : '';
    }
}

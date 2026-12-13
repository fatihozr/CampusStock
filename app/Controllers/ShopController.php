<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Helpers\Auth;
use App\Services\ReviewService;
use App\Services\ShopService;
use DomainException;
use Throwable;

/**
 * Öğrenci mağazası (/shop). İsteği okur, ShopService'i çağırır, yönlendirir.
 * İş kuralları (kırtasiye yetkisi, en düşük fiyat, sepet, stok, fiyat, kargo ücreti) ShopService ve OrderService'tedir.
 *
 * GET  /shop                    kampüsteki ürünler en düşük fiyatla (?store_id= ile tek kırtasiye)
 * GET  /shop/products/{id}      ürünü stokta tutan kırtasiyeler, fiyata göre artan
 * GET  /shop/stock-snapshot     kartlar için güncel en düşük fiyat ve stok (JSON; ?store_id= süzgeci)
 * POST /shop/cart/add|update|remove, /shop/checkout   JS yokken formların gittiği adresler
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

        try {
            $data = $this->shop->catalog($userId, $universityId, $this->queryInt('store_id'));
        } catch (DomainException $e) {
            $this->redirectWithMessage($e->getMessage());
        }

        view('shop.index', $data + $this->takeFlash() + [
            'pageTitle'   => 'Kampüs Mağazası | CampusStock',
            'currentUser' => Auth::user() ?? [],
        ]);
    }

    public function product(string $id = ''): void
    {
        [$userId, $universityId] = $this->student();
        $productId = ctype_digit($id) ? (int)$id : 0;

        try {
            $data = $this->shop->productDetail($userId, $universityId, $productId);
        } catch (DomainException $e) {
            $this->redirectWithMessage($e->getMessage());
        }

        // Değerlendirmeler okunamazsa ürün ve satıcılar yine gösterilir.
        try {
            $reviews = (new ReviewService())->forProduct($productId);
        } catch (Throwable $e) {
            error_log('Ürün değerlendirmeleri okunamadı: ' . $e->getMessage());
            $reviews = null;
        }

        view('shop.product', $data + $this->takeFlash() + [
            'pageTitle'   => $data['product']['name'] . ' | CampusStock',
            'currentUser' => Auth::user() ?? [],
            'reviews'     => $reviews,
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

        $this->attempt(
            fn () => $this->shop->addToCart($userId, $universityId, $this->postedInt('store_id'), $this->postedInt('product_id'), $this->postedInt('quantity')),
            'Öğrenci sepetine ürün eklenemedi',
            'Ürün sepete eklenemedi. Stok ve ürün bilgilerini kontrol edip tekrar deneyin.'
        );
        $this->redirectWithMessage('Ürün sepete eklendi.', 'success');
    }

    public function updateCart(): void
    {
        [$userId, $universityId] = $this->student();
        $quantity = $this->postedInt('quantity');

        $this->attempt(
            fn () => $this->shop->updateCart($userId, $universityId, $this->postedInt('store_id'), $this->postedInt('product_id'), $quantity),
            'Öğrenci sepeti güncellenemedi',
            'Sepet güncellenemedi. Stok ve ürün bilgilerini kontrol edip tekrar deneyin.'
        );
        $this->redirectWithMessage($quantity === 0 ? 'Ürün sepetten çıkarıldı.' : 'Sepetiniz güncellendi.', 'success');
    }

    public function removeFromCart(): void
    {
        [$userId, $universityId] = $this->student();

        $this->attempt(
            fn () => $this->shop->removeFromCart($userId, $universityId, $this->postedInt('store_id'), $this->postedInt('product_id')),
            'Öğrenci sepetinden ürün çıkarılamadı',
            'Ürün sepetten çıkarılamadı. Lütfen tekrar deneyin.'
        );
        $this->redirectWithMessage('Ürün sepetten çıkarıldı.', 'success');
    }

    public function checkout(): void
    {
        [$userId, $universityId] = $this->student();

        $delivery = DeliveryType::tryFrom($this->postedString('delivery_type'));
        if ($delivery === null) {
            $this->redirectWithMessage('Lütfen geçerli bir teslimat türü seçin.');
        }
        $payment = PaymentMethod::tryFrom($this->postedString('payment_method'));
        if ($payment === null) {
            $this->redirectWithMessage('Lütfen geçerli bir ödeme yöntemi seçin.');
        }
        if ($payment === PaymentMethod::CardDemo && $this->postedString('demo_payment_confirmed') !== '1') {
            $this->redirectWithMessage('Demo kart alanlarını doldurup tekrar deneyin.');
        }

        $orders = $this->attempt(
            // Demo kartta yalnızca kart sahibi ve son 4 hane gelir; tam numara ve CVV formdan gönderilmez.
            fn () => $this->shop->checkout(
                $userId,
                $universityId,
                $delivery,
                $payment,
                $this->postedString('card_holder'),
                $this->postedString('card_last4')
            ),
            'Öğrenci siparişi oluşturulamadı',
            'Sipariş oluşturulamadı. Lütfen tekrar deneyin.'
        );
        $this->finishOrders($orders, $delivery, $payment);
    }

    /** @param list<array<string, mixed>> $orders */
    private function finishOrders(array $orders, DeliveryType $delivery, PaymentMethod $payment): never
    {
        $message = match (true) {
            $payment === PaymentMethod::CardDemo => 'Demo kart adımı tamamlandı; gerçek tahsilat yapılmadı.',
            $delivery === DeliveryType::Shipping => 'Ödeme, kargo teslim edilirken kapıda yapılacak.',
            default                              => 'Ödeme, siparişinizi kırtasiyeden teslim alırken yapılacak.',
        };
        $orderNumbers = array_filter(array_map(fn (array $order): string => (string)($order['order_no'] ?? ''), $orders));
        if (count($orderNumbers) > 1) {
            $message .= ' Her kırtasiye için ayrı sipariş oluşturuldu: ' . implode(', ', $orderNumbers) . '.';
        } elseif ($orderNumbers !== []) {
            $message .= ' Sipariş numaranız: ' . implode('', $orderNumbers) . '.';
        }
        $_SESSION['orders_flash'] = ['type' => 'success', 'message' => 'Siparişiniz alındı. ' . $message];
        redirect('/account/orders');
    }

    /**
     * Servis çağrısını çalıştırır. DomainException mesajı kullanıcıya gösterilir; diğer hatalar
     * loglanır ve genel mesaj gösterilir.
     */
    private function attempt(callable $action, string $logContext, string $failureMessage): mixed
    {
        try {
            return $action();
        } catch (DomainException $e) {
            $this->redirectWithMessage($e->getMessage());
        } catch (Throwable $e) {
            error_log($logContext . ': ' . $e->getMessage());
            $this->redirectWithMessage($failureMessage);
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

    /**
     * Mesajı gösterip formun geldiği sayfaya döner: ürün detayından gelen form (return_product_id)
     * o ürüne, diğerleri mağazaya.
     */
    private function redirectWithMessage(string $message, string $type = 'danger'): never
    {
        $_SESSION['shop_flash'] = ['message' => $message, 'type' => $type];
        $returnProductId = $this->postedInt('return_product_id');
        redirect($returnProductId > 0 ? '/shop/products/' . $returnProductId : '/shop');
    }

    /** @return array{flashSuccess: ?string, flashError: ?string} ortak flash bileşeninin değişkenleri */
    private function takeFlash(): array
    {
        $flash = $_SESSION['shop_flash'] ?? null;
        unset($_SESSION['shop_flash']);
        $isSuccess = is_array($flash) && ($flash['type'] ?? '') === 'success';
        $message = is_array($flash) ? (string)($flash['message'] ?? '') : '';
        return [
            'flashSuccess' => $isSuccess && $message !== '' ? $message : null,
            'flashError'   => !$isSuccess && $message !== '' ? $message : null,
        ];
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

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\OrderStatus;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Helpers\Validator;
use App\Models\Order;
use App\Models\University;
use App\Services\AccountService;
use App\Services\InvalidInput;
use App\Services\ReturnService;
use App\Services\ReviewService;
use DomainException;
use Throwable;

class AccountController
{
    public function university(): void
    {
        Auth::requireRole('uye');

        $flashError = $_SESSION['flash_error'] ?? null;
        $flashSuccess = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_error'], $_SESSION['flash_success']);

        view('account.university', [
            'pageTitle'    => 'Üniversite Seçimi | CampusStock',
            'currentUser'  => Auth::user(),
            'universities' => (new University())->getAll(),
            'flashError'   => $flashError,
            'flashSuccess' => $flashSuccess,
        ]);
    }

    public function updateUniversity(): void
    {
        Auth::requireRole('uye');

        $user = Auth::user() ?? [];
        try {
            $universityId = (new AccountService())->changeUniversity((string)($user['id'] ?? ''), $_POST['university_id'] ?? null, $user);
        } catch (DomainException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
            redirect('/account/university');
        } catch (Throwable $e) {
            error_log('Öğrenci üniversite bilgisi güncellenemedi: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'Üniversite seçimi kaydedilemedi. Lütfen daha sonra tekrar deneyin.';
            redirect('/account/university');
        }

        $_SESSION['user']['university_id'] = $universityId;
        $_SESSION['flash_success'] = 'Üniversite seçiminiz kaydedildi. Mağaza ve stok listeleri buna göre güncellendi.';
        redirect('/shop');
    }

    public function orders(): void
    {
        Auth::requireRole('uye');

        $user = Auth::user() ?? [];
        $ordersFlash = $_SESSION['orders_flash'] ?? null;
        unset($_SESSION['orders_flash']);

        $orderModel = new Order();
        $orders = $orderModel->getAll([
            'student_id' => $user['id'] ?? '',
            'per_page'   => 100,
        ]);
        // İade yalnızca teslim edilmiş siparişlerin ürün satırlarından başlatılır
        foreach ($orders as &$order) {
            $order['items'] = ($order['order_status'] ?? null) === OrderStatus::Delivered->value
                ? $orderModel->getOrderItems((int)$order['id'])
                : [];
        }
        unset($order);

        view('account.orders', [
            'pageTitle'      => 'Siparişlerim | CampusStock',
            'currentUser'    => $user,
            'orders'         => $orders,
            'returnStatuses' => (new ReturnService())->statusesForOrders($orders),
            'ordersFlash'    => $ordersFlash,
        ]);
    }

    /** POST /account/orders/{id}/returns: öğrencinin kendi siparişindeki bir satır için iade talebi. */
    public function requestReturn(string $id = ''): void
    {
        Auth::requireRole('uye');

        $input = ['order_id' => $id, 'product_id' => $_POST['product_id'] ?? null, 'reason' => $_POST['reason'] ?? null];
        $v = Validator::make($input, [
            'order_id'   => 'required|int',
            'product_id' => 'required|int',
            'reason'     => 'required|max:' . ReturnService::REASON_MAX_LENGTH,
        ], ['order_id' => 'Sipariş', 'product_id' => 'Ürün', 'reason' => 'İade nedeni']);
        if ($v->fails()) {
            $_SESSION['orders_flash'] = ['type' => 'danger', 'message' => implode(' ', $v->errors())];
            redirect('/account/orders');
        }

        $actor = Actor::fromAuth();
        try {
            if ($actor === null) {
                throw new DomainException('Oturum bulunamadı.', 403);
            }
            (new ReturnService())->createRequest($actor, (int)$input['order_id'], (int)$input['product_id'], (string)$input['reason']);
            $_SESSION['orders_flash'] = ['type' => 'success', 'message' => 'İade talebin alındı. Kırtasiye onayladığında durum burada güncellenir.'];
        } catch (DomainException $e) {
            $_SESSION['orders_flash'] = ['type' => 'danger', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            error_log('İade talebi oluşturulamadı: ' . $e->getMessage());
            $_SESSION['orders_flash'] = ['type' => 'danger', 'message' => 'İade talebi kaydedilemedi. Lütfen daha sonra tekrar deneyin.'];
        }
        redirect('/account/orders');
    }

    /** POST /account/orders/{id}/reviews: teslim edilmiş siparişteki ürüne puan ve yorum (varsa değiştirir). */
    public function saveReview(string $id = ''): void
    {
        $this->reviewAction($id, static function (ReviewService $reviews, Actor $actor, int $orderId, int $productId): string {
            $input = ['rating' => $_POST['rating'] ?? null, 'comment' => $_POST['comment'] ?? null];
            $check = Validator::make($input, ReviewService::REVIEW_RULES, ReviewService::REVIEW_LABELS);
            if ($check->fails()) {
                throw new InvalidInput($check->errors());
            }
            $reviews->save($actor, $orderId, $productId, $input);
            return 'Değerlendirmen kaydedildi. Teşekkürler!';
        });
    }

    /** POST /account/orders/{id}/reviews/delete: öğrencinin kendi puanını ve yorumunu siler. */
    public function deleteReview(string $id = ''): void
    {
        $this->reviewAction($id, static function (ReviewService $reviews, Actor $actor, int $orderId, int $productId): string {
            $reviews->delete($actor, $orderId, $productId);
            return 'Değerlendirmen silindi.';
        });
    }

    /** @param callable(ReviewService, Actor, int, int): string $action başarı mesajını döner */
    private function reviewAction(string $id, callable $action): void
    {
        Auth::requireRole('uye');
        $v = Validator::make(['order_id' => $id, 'product_id' => $_POST['product_id'] ?? null], [
            'order_id'   => 'required|int',
            'product_id' => 'required|int',
        ], ['order_id' => 'Sipariş', 'product_id' => 'Ürün']);
        $actor = Actor::fromAuth();
        if ($v->fails() || $actor === null) {
            $_SESSION['orders_flash'] = ['type' => 'danger', 'message' => 'Geçersiz değerlendirme isteği.'];
            redirect('/account/orders');
        }

        $orderId = (int)$id;
        try {
            $message = $action(new ReviewService(), $actor, $orderId, (int)$_POST['product_id']);
            $_SESSION['orders_flash'] = ['type' => 'success', 'message' => $message];
        } catch (InvalidInput $e) {
            $_SESSION['orders_flash'] = ['type' => 'danger', 'message' => implode(' ', $e->fieldErrors)];
        } catch (DomainException $e) {
            $_SESSION['orders_flash'] = ['type' => 'danger', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            error_log('Değerlendirme kaydedilemedi: ' . $e->getMessage());
            $_SESSION['orders_flash'] = ['type' => 'danger', 'message' => 'Değerlendirme kaydedilemedi. Lütfen daha sonra tekrar deneyin.'];
        }
        redirect('/account/orders#order-' . $orderId);
    }

    public function email(): void
    {
        Auth::requireAuth();

        $flashError = $_SESSION['flash_error'] ?? null;
        $flashSuccess = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_error'], $_SESSION['flash_success']);

        view('account.email', [
            'pageTitle'    => 'E-posta Ayarları | CampusStock',
            'currentUser'  => Auth::user(),
            'flashError'   => $flashError,
            'flashSuccess' => $flashSuccess,
        ]);
    }

    public function requestEmailChange(): void
    {
        Auth::requireAuth();

        $input = static fn (string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
        try {
            (new AccountService())->requestEmailChange(
                (string)(Auth::user()['id'] ?? ''),
                $input('current_email'),
                $input('current_password'),
                $input('new_email')
            );
        } catch (DomainException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
            redirect('/account/email');
        } catch (Throwable $e) {
            error_log('E-posta değişikliği başlatılamadı: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'E-posta değişikliği başlatılamadı. Lütfen daha sonra tekrar deneyin.';
            redirect('/account/email');
        }

        $_SESSION['flash_success'] = 'Yeni adresinize doğrulama bağlantısı gönderildi. Doğrulama tamamlanana kadar mevcut e-postanızla giriş yapın.';
        redirect('/account/email');
    }
}

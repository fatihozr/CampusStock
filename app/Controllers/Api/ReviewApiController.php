<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Validator;
use App\Services\InvalidInput;
use App\Services\ReviewService;
use DomainException;
use Throwable;

/**
 * Ürün puanı ve yorumu (ReviewService). Öğrenci kendi teslim edilmiş siparişindeki ürün satırına puan verir,
 * değiştirir ve siler; ürünün değerlendirmelerini oturum açmış her kullanıcı okur.
 */
class ReviewApiController extends BaseApiController
{
    /**
     * PUT /api/v1/orders/{id}/items/{productId}/review
     * Gövde: {"rating": 1-5, "comment": "..."}; comment isteğe bağlı (en fazla 500 karakter).
     * Oturumla (Bearer token olmadan) gelen isteklerde X-CSRF-Token zorunludur.
     */
    public function save(mixed $orderId = null, mixed $productId = null): void
    {
        $user = $this->requireRoleUser('uye');
        $order = $this->requirePathId($orderId, 'Geçersiz sipariş kimliği.');
        $product = $this->requirePathId($productId, 'Geçersiz ürün kimliği.');
        $body = $this->getJsonBody();
        $input = ['rating' => $body['rating'] ?? null, 'comment' => $body['comment'] ?? null];
        $check = Validator::make($input, ReviewService::REVIEW_RULES, ReviewService::REVIEW_LABELS);
        if ($check->fails()) {
            $this->error('Formdaki işaretli alanları düzeltin.', 422, $check->errors());
        }

        try {
            $review = (new ReviewService())->save($this->actor($user), $order, $product, $input);
        } catch (InvalidInput $e) {
            $this->error($e->getMessage(), 422, $e->fieldErrors);
        } catch (DomainException $e) {
            $this->error($e->getMessage(), self::status($e));
        } catch (Throwable $e) {
            error_log('API değerlendirmesi kaydedilemedi: ' . $e->getMessage());
            $this->error('Değerlendirme kaydedilemedi. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success(['order_id' => $order, 'product_id' => $product] + $review, 'Değerlendirmen kaydedildi.');
    }

    /** DELETE /api/v1/orders/{id}/items/{productId}/review */
    public function destroy(mixed $orderId = null, mixed $productId = null): void
    {
        $user = $this->requireRoleUser('uye');
        $order = $this->requirePathId($orderId, 'Geçersiz sipariş kimliği.');
        $product = $this->requirePathId($productId, 'Geçersiz ürün kimliği.');

        try {
            (new ReviewService())->delete($this->actor($user), $order, $product);
        } catch (DomainException $e) {
            $this->error($e->getMessage(), self::status($e));
        } catch (Throwable $e) {
            error_log('API değerlendirmesi silinemedi: ' . $e->getMessage());
            $this->error('Değerlendirme silinemedi. Lütfen daha sonra tekrar deneyin.', 500);
        }

        $this->success(['order_id' => $order, 'product_id' => $product], 'Değerlendirmen silindi.');
    }

    /** GET /api/v1/products/{id}/reviews: ortalama, puan sayısı ve en yeni 10 değerlendirme. */
    public function productReviews(mixed $id = null): void
    {
        $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $product = $this->requirePathId($id, 'Geçersiz ürün kimliği.');

        try {
            $reviews = (new ReviewService())->forProduct($product);
        } catch (Throwable $e) {
            error_log('API ürün değerlendirmeleri okunamadı: ' . $e->getMessage());
            $this->error('Değerlendirmeler şu anda getirilemiyor.', 500);
        }

        $this->success($reviews, 'Ürün değerlendirmeleri.');
    }

    private static function status(DomainException $e): int
    {
        return in_array($e->getCode(), [403, 404, 422], true) ? $e->getCode() : 422;
    }
}

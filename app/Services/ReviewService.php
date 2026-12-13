<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Helpers\Actor;
use App\Models\Order;
use DomainException;

/**
 * Ürün puanı ve yorumu. Öğrenci yalnızca kendi teslim edilmiş siparişindeki bir ürün satırına 1-5 puan
 * ve isteğe bağlı yorum verir; sonra değiştirebilir veya silebilir. Puan siparis_detay satırında tutulur
 * (puan, yorum, yorum_tarihi); ayrı tablo yoktur. Ürün sayfası ortalamayı ve son yorumları gösterir.
 *
 * DomainException mesajları kullanıcıya gösterilebilir; alan hataları InvalidInput'tadır.
 */
final class ReviewService
{
    public const COMMENT_MAX_LENGTH = 500;
    public const PRODUCT_REVIEW_LIMIT = 10;

    private ?Order $orders;

    public function __construct(?Order $orders = null)
    {
        $this->orders = $orders;
    }

    /**
     * @param array<string, mixed> $input rating (1-5), comment (isteğe bağlı, en fazla COMMENT_MAX_LENGTH)
     * @return array{rating: int, comment: ?string}
     */
    public function save(Actor $actor, int $orderId, int $productId, array $input): array
    {
        $review = self::validate($input);
        $this->reviewableLine($actor, $orderId, $productId);
        $this->orders()->saveReview($orderId, $productId, $review['rating'], $review['comment']);
        return $review;
    }

    public function delete(Actor $actor, int $orderId, int $productId): void
    {
        $line = $this->reviewableLine($actor, $orderId, $productId);
        if (($line['rating'] ?? null) === null) {
            throw new DomainException('Bu ürün için silinecek bir değerlendirme yok.', 404);
        }
        $this->orders()->deleteReview($orderId, $productId);
    }

    /**
     * Ürün sayfası için: ortalama (bir ondalık), toplam puan sayısı ve en yeni PRODUCT_REVIEW_LIMIT değerlendirme.
     * Yorumu yazanın yalnızca adı ve soyadının baş harfi gösterilir ("Ali K."); ad bilinmiyorsa null.
     *
     * @return array{average: ?float, count: int, reviews: list<array{rating: int, comment: ?string, reviewed_at: ?string, author: ?string, store_name: ?string}>}
     */
    public function forProduct(int $productId): array
    {
        $all = $productId > 0 ? $this->orders()->productReviews($productId) : [];
        $count = count($all);
        return [
            'average' => $count > 0 ? round(array_sum(array_column($all, 'rating')) / $count, 1) : null,
            'count'   => $count,
            'reviews' => array_map(static fn (array $r): array => [
                'rating'      => $r['rating'],
                'comment'     => $r['comment'],
                'reviewed_at' => $r['reviewed_at'],
                'author'      => self::shortName($r['student_name']),
                'store_name'  => $r['store_name'],
            ], array_slice($all, 0, self::PRODUCT_REVIEW_LIMIT)),
        ];
    }

    /**
     * Öğrencinin kendi, teslim edilmiş siparişindeki ürün satırı. Başkasının siparişi de "bulunamadı" (404) olur.
     *
     * @return array<string, mixed>
     */
    private function reviewableLine(Actor $actor, int $orderId, int $productId): array
    {
        if (!$actor->isStudent()) {
            throw new DomainException('Yalnızca öğrenciler ürün değerlendirebilir.', 403);
        }
        $order = $orderId > 0 ? $this->orders()->findById($orderId) : null;
        if ($order === null || (string)($order['student_id'] ?? '') !== $actor->id) {
            throw new DomainException('Sipariş bulunamadı.', 404);
        }
        if (($order['order_status'] ?? null) !== OrderStatus::Delivered->value) {
            throw new DomainException('Yalnızca teslim edilmiş siparişteki ürünler değerlendirilebilir.', 422);
        }
        foreach ($order['items'] ?? [] as $line) {
            if ((int)($line['product_id'] ?? 0) === $productId) {
                return $line;
            }
        }
        throw new DomainException('Bu ürün siparişte yok.', 404);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{rating: int, comment: ?string}
     */
    private static function validate(array $input): array
    {
        $errors = [];
        $rating = filter_var($input['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        if ($rating === false) {
            $errors['rating'] = 'Puan 1 ile 5 arasında bir tam sayı olmalıdır.';
        }
        $rawComment = $input['comment'] ?? null;
        $comment = is_string($rawComment) ? trim($rawComment) : null;
        if ($rawComment !== null && !is_string($rawComment)) {
            $errors['comment'] = 'Yorum metin olmalıdır.';
        } elseif ($comment !== null && mb_strlen($comment) > self::COMMENT_MAX_LENGTH) {
            $errors['comment'] = 'Yorum en fazla ' . self::COMMENT_MAX_LENGTH . ' karakter olabilir.';
        }
        if ($errors !== []) {
            throw new InvalidInput($errors);
        }
        return ['rating' => $rating, 'comment' => $comment !== '' ? $comment : null];
    }

    private static function shortName(?string $fullName): ?string
    {
        $parts = preg_split('/\s+/u', trim((string)$fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return null;
        }
        $last = count($parts) > 1 ? ' ' . mb_strtoupper(mb_substr((string)end($parts), 0, 1)) . '.' : '';
        return $parts[0] . $last;
    }

    private function orders(): Order
    {
        return $this->orders ??= new Order();
    }
}

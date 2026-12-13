<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\AccountController;
use App\Controllers\Api\ReviewApiController;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Order;
use App\Services\InvalidInput;
use App\Services\ReviewService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Ürün puanı ve yorumu (ReviewService, siparis_detay.puan/yorum/yorum_tarihi). Tohum veride 1 numaralı
 * sipariş Ali Kaya'nın (3) teslim edilmiş siparişidir (ürün 1 ve 3, İTÜ Ayazağa Merkez Kırtasiye);
 * 2 numaralı sipariş Zeynep Yılmaz'ın (4) hazırlanan siparişidir (ürün 9).
 */
final class ReviewTest extends TestCase
{
    private const STUDENT = ['id' => '3', 'email' => 'ali.kaya@itu.edu.tr', 'role_slug' => 'uye'];
    private const KADMIN = ['id' => '2', 'email' => 'kadmin@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [1]];

    private ReviewService $reviews;
    private Actor $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reviews = new ReviewService();
        $this->student = new Actor('3', 'uye');
    }

    /** @return array<string, mixed> */
    private static function line(int $orderId, int $productId): array
    {
        foreach ((new Order())->getOrderItems($orderId) as $item) {
            if ($item['product_id'] === $productId) {
                return $item;
            }
        }
        return [];
    }

    /**
     * @param array<string, mixed> $input
     * @return list<string>
     */
    private function invalidFields(array $input): array
    {
        try {
            $this->reviews->save($this->student, 1, 1, $input);
            return [];
        } catch (InvalidInput $e) {
            return array_keys($e->fieldErrors);
        }
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: int, 1: mixed}
     */
    private static function api(string $method, array $args, array $body = []): array
    {
        $api = new class () extends ReviewApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
        $_POST = $body;
        try {
            $api->$method(...$args);
            return [0, null];
        } catch (CapturedApiResponse $r) {
            return [$r->status, $r->data];
        } finally {
            $_POST = [];
        }
    }

    #[TestDox('Öğrenci teslim edilen siparişteki ürüne puan ve yorum verir, değiştirir, siler; yorum kırpılır, boş yorum null')]
    public function testCreateUpdateDelete(): void
    {
        $saved = $this->reviews->save($this->student, 1, 1, ['rating' => '5', 'comment' => '  Çok iyi yazıyor  ']);
        $afterSave = self::line(1, 1);
        $this->reviews->save($this->student, 1, 1, ['rating' => 3, 'comment' => '   ']);
        $afterUpdate = self::line(1, 1);
        $this->reviews->delete($this->student, 1, 1);
        $afterDelete = self::line(1, 1);

        $this->assertTrue(
            $saved === ['rating' => 5, 'comment' => 'Çok iyi yazıyor'] &&
            $afterSave['rating'] === 5 && $afterSave['comment'] === 'Çok iyi yazıyor' && $afterSave['reviewed_at'] !== null &&
            $afterUpdate['rating'] === 3 && $afterUpdate['comment'] === null &&
            $afterDelete['rating'] === null && $afterDelete['reviewed_at'] === null &&
            self::line(1, 3)['rating'] === null &&
            self::expectDomainError(fn () => $this->reviews->delete($this->student, 1, 1), 404, 'Bu ürün için silinecek bir değerlendirme yok.')
        );
    }

    #[TestDox('Hatalı puan (0, 6, 2.5, metin, boş, JSON true, 3.0, "3.0") ve 500 karakteri aşan veya metin olmayan yorum alan alan reddedilir; kayıt değişmez')]
    public function testInvalidInput(): void
    {
        $this->assertSame(
            [['rating'], ['rating'], ['rating'], ['rating'], ['rating'], ['rating'], ['rating'], ['rating'], ['comment'], ['comment'], ['rating', 'comment'], null],
            [
                $this->invalidFields(['rating' => 0]),
                $this->invalidFields(['rating' => 6]),
                $this->invalidFields(['rating' => '2.5']),
                $this->invalidFields(['rating' => 'beş']),
                $this->invalidFields([]),
                $this->invalidFields(['rating' => true]),
                $this->invalidFields(['rating' => 3.0]),
                $this->invalidFields(['rating' => '3.0']),
                $this->invalidFields(['rating' => 4, 'comment' => str_repeat('a', ReviewService::COMMENT_MAX_LENGTH + 1)]),
                $this->invalidFields(['rating' => 4, 'comment' => ['dizi']]),
                $this->invalidFields(['rating' => -1, 'comment' => 12]),
                self::line(1, 1)['rating'],
            ]
        );
    }

    #[TestDox('Kural: teslim edilmemiş sipariş 422; iadesi onaylanan ürün 422 (eski puanı yalnızca silinir); başkasının siparişi ve siparişte olmayan ürün 404; KAdmin 403')]
    public function testRules(): void
    {
        $input = ['rating' => 4];
        $this->assertTrue(
            self::expectDomainError(fn () => $this->reviews->save(new Actor('4', 'uye'), 2, 9, $input), 422, 'Yalnızca teslim edilmiş siparişteki ürünler değerlendirilebilir.') &&
            self::expectDomainError(fn () => $this->reviews->save(new Actor('4', 'uye'), 1, 1, $input), 404, 'Sipariş bulunamadı.') &&
            self::expectDomainError(fn () => $this->reviews->save($this->student, 1, 9, $input), 404, 'Bu ürün siparişte yok.') &&
            self::expectDomainError(fn () => $this->reviews->save(new Actor('2', 'kadmin', [1]), 1, 1, $input), 403) &&
            self::expectDomainError(fn () => $this->reviews->delete(new Actor('4', 'uye'), 1, 1), 404) &&
            self::line(1, 1)['rating'] === null
        );

        // Tohum veride 1 numaralı siparişin 3 numaralı ürününün iadesi onaylandı.
        $this->data->orders[1]['items'][1]['rating'] = 2;
        $rejected = self::expectDomainError(fn () => $this->reviews->save($this->student, 1, 3, $input), 422, 'İade edilen ürün değerlendirilemez.');
        $ratingAfterReject = self::line(1, 3)['rating'] ?? null;
        $this->reviews->delete($this->student, 1, 3);
        $this->assertSame([true, 2, null], [$rejected, $ratingAfterReject, self::line(1, 3)['rating'] ?? null]);
    }

    #[TestDox('Ürün sayfası verisi: ortalama bir ondalık, puan sayısı, en yeni önce, en fazla 10; yazar "Ali K.", kırtasiye adıyla; puansız ürün boş')]
    public function testForProduct(): void
    {
        $this->reviews->save($this->student, 1, 1, ['rating' => 4, 'comment' => 'İyi']);
        for ($i = 0; $i < 11; $i++) {
            $id = 100 + $i;
            $this->data->orders[$id] = ['id' => $id, 'student_id' => '5', 'created_at' => '2026-12-01 10:00:00'] + $this->data->orders[1];
            $this->data->orders[$id]['items'] = [['product_id' => 1, 'quantity' => 1, 'unit_price' => 185.0, 'rating' => 5, 'comment' => null, 'reviewed_at' => '2026-12-01 10:' . str_pad((string)$i, 2, '0', STR_PAD_LEFT) . ':00']];
        }
        $summary = $this->reviews->forProduct(1);

        $this->assertSame(
            [12, 4.9, 10, 'Ali K.', 'İyi', 'İTÜ Ayazağa Merkez Kırtasiye', 'Ahmet Ç.', ['average' => null, 'count' => 0, 'reviews' => []]],
            [
                $summary['count'], $summary['average'], count($summary['reviews']),
                $summary['reviews'][0]['author'], $summary['reviews'][0]['comment'], $summary['reviews'][0]['store_name'],
                $summary['reviews'][1]['author'],
                $this->reviews->forProduct(3),
            ]
        );
    }

    #[TestDox('Siparişlerim: teslim edilen üründe etiketli puan formu (5 seçenek, CSRF), iadesi onaylanan üründe form yok; puan verilince yıldızlar, kaçışlı yorum ve silme formu')]
    public function testOrdersPage(): void
    {
        $render = function (): string {
            Auth::login(self::STUDENT);
            ob_start();
            try {
                (new AccountController())->orders();
            } finally {
                Auth::logout();
            }
            return (string)ob_get_clean();
        };
        $before = $render();
        $this->reviews->save($this->student, 1, 1, ['rating' => 4, 'comment' => '<script>x</script>']);
        $after = $render();

        $this->assertSame(
            ['form' => true, 'etiket' => true, 'sonra' => true, 'kaçış' => true, 'sil' => true],
            [
                'form'   => str_contains($before, 'action="' . base_url('account/orders/1/reviews') . '"') && substr_count($before, 'name="rating"') === 5 && !str_contains($before, 'id="rating-1-3-1"') && str_contains($before, 'name="_csrf_token"'),
                'etiket' => str_contains($before, '<legend class="form-label small mb-1">Puan</legend>') && str_contains($before, '<label for="review-comment-1-1"') && str_contains($before, 'for="rating-1-1-5"'),
                'sonra'  => str_contains($after, '★★★★☆') && str_contains($after, 'Puanın: 5 üzerinden 4.') && preg_match('/id="rating-1-1-4" value="4"\s+checked/', $after) === 1,
                'kaçış'  => !str_contains($after, '<script>x</script>') && str_contains($after, '&lt;script&gt;x&lt;/script&gt;'),
                'sil'    => str_contains($after, 'account/orders/1/reviews/delete') && str_contains($after, 'data-confirm="Puanın ve yorumun silinsin mi?"') && !str_contains($before, 'reviews/delete'),
            ]
        );
    }

    #[TestDox('Ürün sayfası bölümü: ortalama ve yorumlar kaçışlı; puan yoksa boş durum; okunamadıysa uyarı')]
    public function testProductReviewsSection(): void
    {
        $render = static function (?array $reviews): string {
            ob_start();
            include self::root() . '/app/Views/shop/partials/product-reviews.php';
            return (string)ob_get_clean();
        };
        $filled = $render(['average' => 4.5, 'count' => 2, 'reviews' => [
            ['rating' => 5, 'comment' => '<b>Harika</b>', 'reviewed_at' => '2026-12-10 12:00:00', 'author' => 'Ali K.', 'store_name' => 'Merkez'],
            ['rating' => 4, 'comment' => null, 'reviewed_at' => null, 'author' => null, 'store_name' => null],
        ]]);
        $empty = $render(['average' => null, 'count' => 0, 'reviews' => []]);
        $failed = $render(null);

        $this->assertSame(
            ['ortalama' => true, 'kaçış' => true, 'bilinmeyen' => true, 'boş' => true, 'hata' => true],
            [
                'ortalama'   => str_contains($filled, '<strong>4,5</strong> / 5 · 2 değerlendirme') && str_contains($filled, '10.12.2026'),
                'kaçış'      => str_contains($filled, '&lt;b&gt;Harika&lt;/b&gt;') && !str_contains($filled, '<b>Harika</b>'),
                'bilinmeyen' => str_contains($filled, '<strong class="ms-1">—</strong>'),
                'boş'        => str_contains($empty, 'Henüz değerlendirme yok'),
                'hata'       => str_contains($failed, 'Değerlendirmeler şu anda gösterilemiyor.'),
            ]
        );
    }

    #[TestDox('API: PUT ve DELETE .../items/{productId}/review öğrenciye 200, hatalı puan, true puan ve uzun yorum 422, KAdmin 403, oturumsuz 401, hatalı yol 400; GET /products/{id}/reviews 200')]
    public function testApi(): void
    {
        [$anon] = self::api('save', ['1', '1'], ['rating' => 5]);
        Auth::login(self::KADMIN);
        [$manager] = self::api('save', ['1', '1'], ['rating' => 5]);
        [$listStatus, $listBody] = self::api('productReviews', ['1']);
        Auth::logout();
        Auth::login(self::STUDENT);
        [$badPath] = self::api('save', ['abc', '1'], ['rating' => 5]);
        [$invalid, $invalidBody] = self::api('save', ['1', '1'], ['rating' => 9]);
        [$tooLong, $tooLongBody] = self::api('save', ['1', '1'], ['rating' => 5, 'comment' => str_repeat('a', ReviewService::COMMENT_MAX_LENGTH + 1)]);
        [$boolRating] = self::api('save', ['1', '1'], ['rating' => true]);
        [$saved, $savedBody] = self::api('save', ['1', '1'], ['rating' => 5, 'comment' => 'Güzel']);
        [$deleted] = self::api('destroy', ['1', '1']);
        [$deletedAgain] = self::api('destroy', ['1', '1']);
        Auth::logout();

        $this->assertSame(
            [401, 403, 200, 0, 400, 422, ['rating'], 422, ['comment'], 422, 200, ['order_id' => 1, 'product_id' => 1, 'rating' => 5, 'comment' => 'Güzel'], 200, 404],
            [
                $anon, $manager, $listStatus, $listBody['data']['count'] ?? null, $badPath,
                $invalid, array_keys($invalidBody['errors'] ?? []),
                $tooLong, array_keys($tooLongBody['errors'] ?? []), $boolRating,
                $saved, $savedBody['data'] ?? null, $deleted, $deletedAgain,
            ]
        );
    }

    #[TestDox('Rotalar: öğrenci formları ve üç API ucu kayıtlı')]
    public function testRoutes(): void
    {
        $routes = self::routeKeys();
        $expected = [
            'POST /account/orders/{id}/reviews', 'POST /account/orders/{id}/reviews/delete',
            'PUT /api/v1/orders/{id}/items/{productId}/review', 'DELETE /api/v1/orders/{id}/items/{productId}/review',
            'GET /api/v1/products/{id}/reviews',
        ];
        $this->assertSame([], array_values(array_diff($expected, $routes)));
    }
}

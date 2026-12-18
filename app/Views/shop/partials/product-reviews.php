<?php

declare(strict_types=1);

/**
 * Ürün sayfasındaki değerlendirmeler (ReviewService::forProduct): ortalama puan, puan sayısı ve en yeni
 * yorumlar. Yazarın yalnızca adı ve soyadının baş harfi görünür. Okunamadıysa ($reviews null) kısa uyarı.
 *
 * @var array{average: ?float, count: int, reviews: list<array{rating: int, comment: ?string, reviewed_at: ?string, author: ?string, store_name: ?string}>}|null $reviews
 */
?>
<section class="mt-4" aria-labelledby="reviews-heading">
    <div class="shop-section-heading">
        <div>
            <h2 id="reviews-heading">Öğrenci değerlendirmeleri</h2>
            <?php if ($reviews !== null && $reviews['count'] > 0): ?>
                <p>
                    <span class="review-stars" aria-hidden="true"><?= str_repeat('★', (int)round((float)$reviews['average'])) . str_repeat('☆', 5 - (int)round((float)$reviews['average'])) ?></span>
                    <strong><?= e(number_format((float)$reviews['average'], 1, ',', '.')) ?></strong> / 5 · <?= e((string)$reviews['count']) ?> değerlendirme
                </p>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($reviews === null): ?>
        <p class="text-muted" role="status">Değerlendirmeler şu anda gösterilemiyor.</p>
    <?php elseif ($reviews['count'] === 0): ?>
        <?php
        $emptyTitle = 'Henüz değerlendirme yok';
        $emptyText = 'Bu ürünü teslim alan öğrenciler "Siparişlerim" sayfasından puan verebilir.';
        $emptyIcon = 'icon-star';
        include dirname(__DIR__, 2) . '/partials/empty-state.php';
        ?>
    <?php else: ?>
        <ul class="list-unstyled product-reviews">
            <?php foreach ($reviews['reviews'] as $review): ?>
                <li class="product-review">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <span>
                            <span class="review-stars" aria-hidden="true"><?= str_repeat('★', (int)$review['rating']) . str_repeat('☆', 5 - (int)$review['rating']) ?></span>
                            <span class="visually-hidden">5 üzerinden <?= e((string)$review['rating']) ?> puan.</span>
                            <strong class="ms-1"><?= e($review['author'] ?? '—') ?></strong>
                        </span>
                        <small class="text-muted">
                            <?= e($review['store_name'] ?? '—') ?> ·
                            <?= !empty($review['reviewed_at']) ? e(date('d.m.Y', strtotime((string)$review['reviewed_at']))) : '—' ?>
                        </small>
                    </div>
                    <?php if ($review['comment'] !== null): ?>
                        <p class="mb-0 mt-1"><?= e($review['comment']) ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

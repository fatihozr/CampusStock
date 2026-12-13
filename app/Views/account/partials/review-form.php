<?php

declare(strict_types=1);

/**
 * Teslim edilmiş siparişteki ürün satırının puanı ve yorumu (return-item.php içinde).
 * Kaydet: POST /account/orders/{id}/reviews; sil: POST /account/orders/{id}/reviews/delete (ReviewService).
 * Puan 1-5 arası radyo düğmeleriyle seçilir; her düğmenin etiketi "N yıldız"dır.
 *
 * @var array<string, mixed> $order
 * @var array<string, mixed> $item
 * @var string|null          $returnStatus İade onaylandıysa puan verilemez, var olan puan yalnızca silinir
 */

use App\Helpers\Csrf;
use App\Services\ReviewService;

$reviewOrderId = (int)($order['id'] ?? 0);
$reviewProductId = (int)($item['product_id'] ?? 0);
$reviewKey = $reviewOrderId . '-' . $reviewProductId;
$currentRating = isset($item['rating']) ? (int)$item['rating'] : null;
$reviewLocked = ReviewService::isReturned($returnStatus ?? null);
?>
<?php if ($reviewLocked && $currentRating === null) {
    return; // iade edilmiş ürün: puan formu yok
} ?>
<div class="review-box">
    <?php if ($currentRating !== null): ?>
        <p class="review-current mb-1">
            <span class="review-stars" aria-hidden="true"><?= str_repeat('★', $currentRating) . str_repeat('☆', 5 - $currentRating) ?></span>
            <span class="visually-hidden">Puanın: 5 üzerinden <?= e((string)$currentRating) ?>.</span>
            <?php if (!empty($item['comment'])): ?><span class="review-comment">“<?= e((string)$item['comment']) ?>”</span><?php endif; ?>
        </p>
    <?php endif; ?>
    <?php if ($reviewLocked): ?>
        <p class="small text-muted mb-1">Ürün iade edildiği için değerlendirme değiştirilemez.</p>
    <?php endif; ?>
    <details class="review-request">
        <summary class="btn btn-sm btn-outline-primary"><?= $reviewLocked ? 'Değerlendirmeyi yönet' : ($currentRating !== null ? 'Değerlendirmeyi düzenle' : 'Puan ver') ?></summary>
        <?php if (!$reviewLocked): ?>
        <form method="POST" action="<?= e(base_url('account/orders/' . $reviewOrderId . '/reviews')) ?>" class="mt-2">
            <?= Csrf::field() ?>
            <input type="hidden" name="product_id" value="<?= e((string)$reviewProductId) ?>">
            <fieldset class="review-rating">
                <legend class="form-label small mb-1">Puan</legend>
                <?php for ($star = 1; $star <= 5; $star++): ?>
                    <input type="radio" class="btn-check" name="rating" id="rating-<?= e($reviewKey) ?>-<?= $star ?>" value="<?= $star ?>"
                           <?= $currentRating === $star ? 'checked' : '' ?> required>
                    <label class="btn btn-sm btn-outline-warning" for="rating-<?= e($reviewKey) ?>-<?= $star ?>"><?= $star ?> <span class="visually-hidden">yıldız</span><span aria-hidden="true">★</span></label>
                <?php endfor; ?>
            </fieldset>
            <label for="review-comment-<?= e($reviewKey) ?>" class="form-label small mt-2 mb-1">Yorum <span class="text-muted">(isteğe bağlı)</span></label>
            <textarea id="review-comment-<?= e($reviewKey) ?>" name="comment" class="form-control form-control-sm" rows="2"
                      maxlength="<?= e((string)ReviewService::COMMENT_MAX_LENGTH) ?>"><?= e((string)($item['comment'] ?? '')) ?></textarea>
            <button type="submit" class="btn btn-sm btn-primary mt-2">Kaydet</button>
        </form>
        <?php endif; ?>
        <?php if ($currentRating !== null): ?>
            <form method="POST" action="<?= e(base_url('account/orders/' . $reviewOrderId . '/reviews/delete')) ?>" class="mt-2" data-confirm="Puanın ve yorumun silinsin mi?">
                <?= Csrf::field() ?>
                <input type="hidden" name="product_id" value="<?= e((string)$reviewProductId) ?>">
                <button type="submit" class="btn btn-sm btn-link text-danger p-0">Değerlendirmeyi sil</button>
            </form>
        <?php endif; ?>
    </details>
</div>
<?php unset($reviewOrderId, $reviewProductId, $reviewKey, $currentRating, $reviewLocked, $star);

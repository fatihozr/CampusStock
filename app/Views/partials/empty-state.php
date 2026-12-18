<?php

declare(strict_types=1);

/**
 * Ortak bileşen: boş durum. Liste boşsa ne olduğunu ve kullanıcının ne yapabileceğini söyler.
 *
 * Kullanım:
 *   $emptyTitle = 'Henüz başvuru yok'; $emptyText = '...'; $emptyIcon = 'bi-inbox';
 *   $emptyActionUrl = 'store-application'; $emptyActionLabel = 'Başvur';
 *   include dirname(__DIR__) . '/partials/empty-state.php';
 *
 * @var string      $emptyTitle
 * @var string|null $emptyText
 * @var string|null $emptyIcon        Simge sınıfı: satış sayfalarında icon-*, panelde bi-* (varsayılan inbox)
 * @var string|null $emptyActionUrl   base_url'e verilecek yol
 * @var string|null $emptyActionLabel
 */
?>
<div class="empty-state" role="status">
    <?php // Satış sayfaları elle çizilmiş simgeleri (icons.css), panel Bootstrap Icons'u kullanır.
    $emptyIconName = preg_replace('/^(bi|icon)-/', '', $emptyIcon ?? 'inbox'); ?>
    <i class="<?= !empty($defterTheme) ? 'icon icon-' : 'bi bi-' ?><?= e($emptyIconName) ?> empty-state-icon" aria-hidden="true"></i>
    <p class="empty-state-title"><?= e($emptyTitle) ?></p>
    <?php if (!empty($emptyText)): ?>
        <p class="empty-state-text"><?= e($emptyText) ?></p>
    <?php endif; ?>
    <?php if (!empty($emptyActionUrl) && !empty($emptyActionLabel)): ?>
        <a href="<?= e(base_url($emptyActionUrl)) ?>" class="btn btn-primary btn-sm"><?= e($emptyActionLabel) ?></a>
    <?php endif; ?>
</div>
<?php unset($emptyTitle, $emptyText, $emptyIcon, $emptyIconName, $emptyActionUrl, $emptyActionLabel);

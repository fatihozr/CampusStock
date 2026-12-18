<?php

declare(strict_types=1);

/**
 * Ortak bileşen: başarı ve hata mesajı (flash). Kendiliğinden kaybolmaz; kullanıcı kapatabilir.
 * Başarı role="status" (ekran okuyucu sırası gelince okur), hata role="alert" (hemen okur).
 *
 * Kullanım: <?php include dirname(__DIR__) . '/partials/flash.php'; ?>
 *
 * @var string|null $flashSuccess
 * @var string|null $flashError
 */
$flashMessages = [
    ['text' => $flashSuccess ?? null, 'class' => 'alert-success', 'role' => 'status', 'icon' => 'check-circle-fill'],
    ['text' => $flashError ?? null, 'class' => 'alert-danger', 'role' => 'alert', 'icon' => 'exclamation-triangle-fill'],
];
foreach ($flashMessages as $flashMessage):
    if (empty($flashMessage['text'])) {
        continue;
    } ?>
    <div class="alert <?= e($flashMessage['class']) ?> alert-dismissible fade show ds-flash" role="<?= e($flashMessage['role']) ?>">
        <i class="<?= !empty($defterTheme) ? 'icon icon-' : 'bi bi-' ?><?= e($flashMessage['icon']) ?> ds-flash-icon" aria-hidden="true"></i>
        <div><?= e((string)$flashMessage['text']) ?></div>
        <?php // Satış sayfalarında kapatma ui.js'te (data-ui-dismiss), panelde Bootstrap betiğinde. ?>
        <button type="button" class="btn-close" <?= !empty($defterTheme) ? 'data-ui-dismiss' : 'data-bs-dismiss' ?>="alert" aria-label="Mesajı kapat"></button>
    </div>
<?php endforeach;
unset($flashMessages, $flashMessage);

<?php

declare(strict_types=1);

/**
 * Çıkış düğmesi: POST /logout'a CSRF belirteciyle gönderilir (GET durum değiştirmez).
 *
 * @var string      $logoutButtonClass düğmenin CSS sınıfları
 * @var string|null $logoutLabel       görünen metin; null ise yalnızca ikon (aria-label ile)
 * @var string|null $logoutFormClass   formun CSS sınıfları; verilmezse d-inline. Çağıranlar her seferinde verir ki aynı sayfada önceki değer sızmasın.
 */
$logoutLabel ??= null;
$logoutFormClass ??= 'd-inline';
// Satış sayfaları elle çizilmiş simgeleri (icons.css), panel Bootstrap Icons'u kullanır.
$logoutIcon = !empty($defterTheme) ? 'icon icon-box-arrow-right' : 'bi bi-box-arrow-right';
?>
<form method="POST" action="<?= e(base_url('logout')) ?>" class="<?= e($logoutFormClass) ?>">
    <?= \App\Helpers\Csrf::field() ?>
    <?php if ($logoutLabel === null): ?>
        <button type="submit" class="<?= e($logoutButtonClass) ?>" aria-label="Çıkış yap"><i class="<?= e($logoutIcon) ?>" aria-hidden="true"></i></button>
    <?php else: ?>
        <button type="submit" class="<?= e($logoutButtonClass) ?>"><i class="<?= e($logoutIcon) ?> me-1" aria-hidden="true"></i> <?= e($logoutLabel) ?></button>
    <?php endif; ?>
</form>

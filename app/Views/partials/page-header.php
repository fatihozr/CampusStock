<?php

declare(strict_types=1);

/**
 * Ortak bileşen: sayfa başlığı. Her sayfada tek <h1> olur; altında kısa açıklama ve isteğe bağlı
 * geri bağlantısı bulunur.
 *
 * Kullanım:
 *   $heading = 'Kırtasiye başvurusu'; $lead = '...'; $backUrl = 'products'; $backLabel = 'Ürünlere dön';
 *   include dirname(__DIR__) . '/partials/page-header.php';
 *
 * @var string      $heading   sayfa başlığı (zorunlu)
 * @var string|null $lead      başlık altındaki açıklama
 * @var string|null $backUrl   base_url'e verilecek yol (ör. 'products?store_id=1')
 * @var string|null $backLabel geri bağlantısının metni
 */
?>
<header class="ds-page-header">
    <?php if (!empty($backUrl)): ?>
        <a href="<?= e(base_url($backUrl)) ?>" class="ds-page-back"><i class="<?= !empty($defterTheme) ? 'icon icon-arrow-left' : 'bi bi-arrow-left' ?>" aria-hidden="true"></i><?= e($backLabel ?? 'Geri dön') ?></a>
    <?php endif; ?>
    <h1 class="ds-page-title"><?= e($heading) ?></h1>
    <?php if (!empty($lead)): ?>
        <p class="ds-page-lead"><?= e($lead) ?></p>
    <?php endif; ?>
</header>
<?php unset($heading, $lead, $backUrl, $backLabel);

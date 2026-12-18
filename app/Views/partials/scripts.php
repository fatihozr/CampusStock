<?php

declare(strict_types=1);

/**
 * Bütün sayfaların ortak iskeleti, 2. parça: betikler ve </body></html>. Açılış partials/header.php'dedir.
 *
 * Sayfanın verebileceği değişkenler:
 * - $pageModules: sayfaya özel ES modülleri, ör. ['js/shop.js'] (public/assets altına göre)
 * - $pageNeedsCharts: true ise Chart.js yüklenir (yalnızca pano)
 * - $loadAppScript: false ise panelin ortak davranışları (app.js) yüklenmez (giriş ve kayıt sayfaları)
 *
 * Satış sayfaları (Defter teması) Bootstrap betiği yerine elle yazılmış js/ui.js'i yükler (açılır menü,
 * pencere, sepet paneli, mesaj kapatma). Yönetim panelinin CDN betikleri sabit sürüm ve SRI bütünlük
 * kontrolüyle yüklenir (bkz. header.php).
 */
$versionedAsset = static fn (string $path): string => asset($path) . '?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/' . $path);

// Modüllerin içe aktardığı dosyalar da sürümlü yüklenir; yoksa tarayıcı eski api.js'i önbellekten kullanabilir.
$moduleImports = [];
foreach (glob(dirname(__DIR__, 3) . '/public/assets/js/*.js') ?: [] as $moduleFile) {
    $moduleImports[asset('js/' . basename($moduleFile))] = asset('js/' . basename($moduleFile)) . '?v=' . filemtime($moduleFile);
}
?>
    <?php if (empty($defterTheme)): ?>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous" defer></script>
    <?php endif; ?>
    <?php if (!empty($pageNeedsCharts)): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.3/dist/chart.umd.min.js" integrity="sha384-15+MaZPOQzB6LgzespevqKOM2SRE6r5627BhWsFOtm0OQQS0adbw35Gsmt3mxPVE" crossorigin="anonymous" defer></script>
    <?php endif; ?>

    <script type="importmap" nonce="<?= e(\App\Helpers\SecurityHeaders::nonce()) ?>"><?= json_encode(['imports' => $moduleImports], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <?php if (!empty($defterTheme)): ?>
        <script type="module" src="<?= e($versionedAsset('js/ui.js')) ?>"></script>
    <?php endif; ?>
    <?php if (($loadAppScript ?? true) !== false): ?>
        <script type="module" src="<?= e($versionedAsset('js/app.js')) ?>"></script>
    <?php endif; ?>
    <?php foreach ($pageModules ?? [] as $pageModule): ?>
        <script type="module" src="<?= e($versionedAsset($pageModule)) ?>"></script>
    <?php endforeach; ?>
</body>
</html>

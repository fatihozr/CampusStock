<?php

declare(strict_types=1);

/**
 * robots.txt (HomeController::robots). Düz metindir; HTML iskeleti kullanılmaz.
 *
 * @var string|null $sitemapUrl APP_URL tanımlı değilse null; Sitemap satırı yazılmaz
 */
?>
User-agent: *
Disallow: /api/
<?php if ($sitemapUrl !== null): ?>

Sitemap: <?= e($sitemapUrl) ?>

<?php endif; ?>

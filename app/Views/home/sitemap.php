<?php

declare(strict_types=1);

/**
 * sitemap.xml (HomeController::sitemap): giriş gerektirmeyen sayfaların tam adresleri.
 * XML bildirimi PHP ile yazılır; short_open_tag açık sunucuda "<?xml" PHP etiketi sanılmasın.
 *
 * @var list<string> $urls
 */
?>
<?= '<?xml version="1.0" encoding="UTF-8"?>' . "\n" ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($urls as $url): ?>
  <url>
    <loc><?= e($url) ?></loc>
  </url>
<?php endforeach; ?>
</urlset>

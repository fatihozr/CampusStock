<?php

declare(strict_types=1);

/**
 * PHP yerel geliştirme sunucusu yönlendiricisi: php -S 127.0.0.1:8000 router.php
 *
 * Proje kökü web kökü olduğu için yalnızca izin listesindeki statik dosyalar doğrudan sunulur:
 * public/ altındaki görsel, stil ve betik dosyaları ile robots.txt ve sitemap.xml.
 * .env, .git, app/, database/ ve tests/ gibi her şey uygulamaya gider ve orada
 * rota olmadığı için 404 döner. Böylece gizli anahtar indirilemez, app/ veya
 * tests/ altındaki PHP dosyaları rota ve yetki kontrolü atlanarak çalıştırılamaz.
 * Canlıdaki karşılığı .htaccess içindeki kurallardır.
 */

const STATIK_UZANTILAR = ['css', 'js', 'map', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'ico', 'woff', 'woff2'];

if (PHP_SAPI === 'cli-server') {
    $yol = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    $dosya = __DIR__ . $yol;

    $gizliParcaVar = preg_match('#(^|/)\.#', $yol) === 1;   // .env, .git/config, .htaccess ...
    $kokDosyasi = in_array($yol, ['/robots.txt', '/sitemap.xml'], true);
    $publicStatik = str_starts_with($yol, '/public/')
        && in_array(strtolower(pathinfo($yol, PATHINFO_EXTENSION)), STATIK_UZANTILAR, true);

    if (!$gizliParcaVar && ($kokDosyasi || $publicStatik) && is_file($dosya)) {
        return false; // Yerleşik sunucu dosyayı kendisi gönderir
    }
}

// Diğer tüm istekler uygulamaya gider
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_GET['r'] = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
require_once __DIR__ . '/index.php';

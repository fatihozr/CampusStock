<?php

declare(strict_types=1);

/**
 * Projedeki tüm PHP dosyalarında söz dizimi kontrolü (php -l). Hata varsa çıkış kodu 1.
 * Kullanım: composer lint  (ya da php bin/lint.php)
 *
 * Web üzerinden çalıştırılamaz: proje kökü web kökü olduğu için bu yol da index.php'ye gider ve 404 döner.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$files = [$root . '/index.php', $root . '/router.php', $root . '/.php-cs-fixer.dist.php'];
foreach (['app', 'bin', 'routes', 'tests'] as $dir) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}
sort($files);

$failed = [];
foreach ($files as $file) {
    $output = [];
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $exitCode);
    if ($exitCode !== 0) {
        $failed[] = implode("\n", $output);
    }
}

if ($failed !== []) {
    fwrite(STDERR, implode("\n", $failed) . "\n");
    fwrite(STDERR, count($failed) . ' dosyada söz dizimi hatası.' . "\n");
    exit(1);
}
echo count($files) . ' PHP dosyası temiz.' . "\n";

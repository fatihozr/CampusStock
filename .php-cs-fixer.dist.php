<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__ . '/app', __DIR__ . '/bin', __DIR__ . '/routes', __DIR__ . '/tests', __DIR__ . '/database'])
    ->append([__DIR__ . '/index.php', __DIR__ . '/router.php', __DIR__ . '/.php-cs-fixer.dist.php'])
    ->exclude(['Views']);

return (new PhpCsFixer\Config())
    // Yerel geliştirme PHP 8.6'da; PHP-CS-Fixer henüz 8.5'e kadarını resmi destekliyor.
    // CI biçim kontrolünü desteklenen sürümde (8.2) çalıştırır.
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRules(['@PSR12' => true])
    ->setCacheFile(__DIR__ . '/storage/cache/.php-cs-fixer.cache')
    ->setFinder($finder);

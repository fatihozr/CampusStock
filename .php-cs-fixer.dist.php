<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__ . '/app', __DIR__ . '/routes', __DIR__ . '/tests', __DIR__ . '/database'])
    ->append([__DIR__ . '/index.php', __DIR__ . '/router.php', __DIR__ . '/.php-cs-fixer.dist.php'])
    ->exclude(['Views'])
    // Eski betik PHPUnit'e taşınırken geçici olarak dışarıda; taşıma bitince silinir.
    ->notPath('test_api_endpoints.php');

return (new PhpCsFixer\Config())
    ->setRules(['@PSR12' => true])
    ->setCacheFile(__DIR__ . '/storage/cache/.php-cs-fixer.cache')
    ->setFinder($finder);

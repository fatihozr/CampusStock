<?php

declare(strict_types=1);

/**
 * PHPUnit başlangıcı: autoload, saat dilimi ve oturum.
 * Testler yalnızca bellek içi repository'lerle çalışır; Supabase'e bağlanılmaz.
 */

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php bulunamadı. Önce `composer install` çalıştırın.\n");
    exit(1);
}
require $autoload;

// Bir test exit ile süreci keserse (ör. redirect()) PHPUnit özet yazmadan 0 ile çıkardı;
// testin adı yazılır ve çıkış kodu 1 olur.
register_shutdown_function(static function (): void {
    if (\Tests\TestCase::$runningTest !== null) {
        fwrite(STDERR, "\nTest süreci erken sonlandı (exit): " . \Tests\TestCase::$runningTest . "\n");
        exit(1);
    }
});

// Uygulama gibi Europe/Istanbul saatinde çalışılır (App::init da aynısını yapar).
date_default_timezone_set(\App\Config\App::TIMEZONE);

// Auth ve Csrf $_SESSION kullanır; oturum PHPUnit çıktı yazmadan önce, çerezsiz açılır.
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
ini_set('session.cache_limiter', '');
ini_set('session.save_path', sys_get_temp_dir());
session_start();

// Ortamda SUPABASE_URL tanımlı olsa bile hiçbir istek gerçek Supabase'e gitmez.
(new ReflectionProperty(\App\Services\SupabaseClient::class, 'baseUrl'))
    ->setValue(\App\Services\SupabaseClient::getInstance(), 'http://127.0.0.1:1');

// Gel-Al teslim kodu (PickupCode) imza anahtarı; gerçek .env değeri testlerde kullanılmaz.
putenv('APP_KEY=test-app-key-0123456789abcdef0123456789');

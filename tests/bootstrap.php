<?php

declare(strict_types=1);

/**
 * PHPUnit başlangıcı: autoload, saat dilimi ve oturum.
 * Testler yalnızca bellek içi repository'lerle çalışır; Supabase'e bağlanılmaz.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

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

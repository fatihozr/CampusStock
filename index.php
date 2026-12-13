<?php

declare(strict_types=1);

/**
 * CampusStock — Üniversite Kırtasiye Stok & Satış Platformu
 * Front Controller (Giriş Noktası)
 */

// Autoloader setup
$autoloadPath = __DIR__ . '/vendor/autoload.php';

if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
} else {
    // PSR-4 Autoload Fallback when vendor directory is not generated yet via composer
    spl_autoload_register(function (string $class): void {
        $prefix = 'App\\';
        $baseDir = __DIR__ . '/app/';

        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }

        $relativeClass = substr($class, $len);
        $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

        if (file_exists($file)) {
            require_once $file;
        }
    });

    // Helper functions fallback load
    $helpersFile = __DIR__ . '/app/Helpers/functions.php';
    if (file_exists($helpersFile)) {
        require_once $helpersFile;
    }
}

// Initialize Application Configuration & Environment
\App\Config\App::init();

$secure = filter_var(\App\Config\App::get('SESSION_SECURE', false), FILTER_VALIDATE_BOOLEAN)
          || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on');

// OWASP güvenlik başlıkları: CSP, HSTS (yalnızca HTTPS), nosniff, çerçeve ve yönlendiren bilgisi.
// Sayfa adresleri APP_URL'den üretildiği için CSP'de APP_URL kökeni de sitenin kendisi sayılır.
\App\Helpers\SecurityHeaders::send(
    $secure,
    \App\Helpers\SecurityHeaders::originOf((string)\App\Config\App::get('APP_URL', '')),
    \App\Helpers\SecurityHeaders::originOf((string)\App\Config\App::get('SUPABASE_URL', ''))
);

// Uygulama yalnızca Supabase ile çalışır; ayar eksikse açılmaz (yerel mod yok).
// APP_KEY Gel-Al teslim kodlarını imzalar (PickupCode); o da zorunludur.
$missingSettings = array_merge(
    \App\Services\SupabaseClient::missingSettings(),
    \App\Services\PickupCode::missingSettings()
);
if ($missingSettings !== []) {
    error_log('CampusStock açılamadı, eksik ayar: ' . implode(', ', $missingSettings));
    http_response_code(503);
    $requestPath = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (preg_match('#(^|/)api/#', $requestPath) === 1) {
        // API istemcileri her hatada olduğu gibi JSON alır (BaseApiController::error biçimi).
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success'   => false,
            'message'   => 'Sunucu yapılandırılmamış: zorunlu ayarlar eksik.',
            'errors'    => ['missing_settings' => $missingSettings],
            'timestamp' => date('c'),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    $missingList = htmlspecialchars(implode(', ', $missingSettings), ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>CampusStock yapılandırılmamış</title></head><body>'
        . '<h1>CampusStock yapılandırılmamış</h1>'
        . '<p>Uygulama yalnızca Supabase ile çalışır. Proje kökündeki <code>.env</code> dosyasında şu ayarlar eksik: '
        . '<strong>' . $missingList . '</strong>.</p>'
        . '<p>Örnek için <code>.env.example</code> dosyasına ve README\'deki "Supabase bağlantısı" bölümüne bakın. '
        . '<code>APP_KEY</code> en az 32 karakterlik rastgele bir değerdir: <code>php -r "echo bin2hex(random_bytes(32));"</code></p>'
        . '</body></html>';
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => (int)\App\Config\App::get('SESSION_LIFETIME', 7200),
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Load Web Routes
require_once __DIR__ . '/routes/web.php';

// Dispatch Requested Route
\App\Config\Router::dispatch();

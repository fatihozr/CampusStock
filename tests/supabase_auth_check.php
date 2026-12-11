<?php

declare(strict_types=1);

/**
 * Gerçek Supabase Auth'a karşı API token yaşam döngüsü kontrolü (elle çalıştırılır, test süitinde yok).
 *
 * Giriş yapar, token'ı doğrular, yeniler, çıkış yapar ve ardından eski token'ları yeniden dener.
 * Token, şifre veya anahtar yazdırılmaz; yalnızca sonuçlar ve Supabase'in hata kodu/mesajı yazılır.
 *
 * Kullanım (.env içinde SUPABASE_URL ve SUPABASE_SERVICE_KEY dolu iken, test hesabıyla):
 *   PowerShell: $env:CAMPUSSTOCK_TEST_EMAIL='...'; $env:CAMPUSSTOCK_TEST_PASSWORD='...'; php tests/supabase_auth_check.php
 *   Bash:       CAMPUSSTOCK_TEST_EMAIL=... CAMPUSSTOCK_TEST_PASSWORD=... php tests/supabase_auth_check.php
 *
 * Çıkış kodu: 0 = beklenen davranış, 1 = beklenmeyen sonuç, 2 = çalıştırılamadı.
 */

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

use App\Config\App;
use App\Services\ApiAuthService;
use App\Services\SupabaseAuthServer;
use App\Services\SupabaseClient;

App::init(); // .env yüklenir

$email = (string)getenv('CAMPUSSTOCK_TEST_EMAIL');
$password = (string)getenv('CAMPUSSTOCK_TEST_PASSWORD');
if ($email === '' || $password === '') {
    fwrite(STDERR, "CAMPUSSTOCK_TEST_EMAIL ve CAMPUSSTOCK_TEST_PASSWORD ortam değişkenleri gerekli.\n");
    exit(2);
}
if (($missingSettings = SupabaseClient::missingSettings()) !== []) {
    fwrite(STDERR, "Supabase ayarı eksik (.env): " . implode(', ', $missingSettings) . "\n");
    exit(2);
}

$client = SupabaseClient::getInstance();
$server = new SupabaseAuthServer($client);
$auth = new ApiAuthService($server);
$unexpected = 0;

/** Token'ı doğrudan Supabase Auth'a sorar (önbellek yok); sonucu ve reddedilme nedenini döndürür. */
$probe = static function (string $accessToken) use ($client): string {
    try {
        $user = $client->authGetUser($accessToken);
        return isset($user['id']) ? 'GEÇERLİ' : 'GEÇERSİZ (kullanıcı yok)';
    } catch (RuntimeException $e) {
        return 'GEÇERSİZ (' . $e->getMessage() . ')';
    }
};
$report = static function (string $step, string $result, bool $asExpected) use (&$unexpected): void {
    if (!$asExpected) {
        $unexpected++;
    }
    printf(" [%s] %s: %s\n", $asExpected ? 'beklenen' : 'BEKLENMEYEN', $step, $result);
};

echo "Supabase Auth API token kontrolü\n";

$login = $auth->login($email, $password);
if ($login === null) {
    fwrite(STDERR, "Giriş başarısız (e-posta/şifre veya hesap durumu).\n");
    exit(2);
}
$report('1. Giriş', 'token alındı, süre ' . $login['expires_in'] . ' sn, kullanıcı rolü ' . $login['user']['role_slug'], true);

$first = $probe($login['token']);
$report('2. Giriş token\'ı', $first, $first === 'GEÇERLİ');

$wrong = $auth->login($email, $password . '-yanlis');
$report('3. Yanlış şifre', $wrong === null ? 'reddedildi' : 'KABUL EDİLDİ', $wrong === null);

$refreshed = $auth->refresh($login['refresh_token']);
$report('4. Yenileme', $refreshed !== null ? 'yeni token çifti alındı' : 'yenilenemedi', $refreshed !== null);
if ($refreshed === null) {
    exit(1);
}
$reuse = $auth->refresh($login['refresh_token']);
// Supabase kullanılmış yenileme token'ını kısa bir süre (reuse interval, varsayılan 10 sn) tekrar kabul edebilir.
$report('5. Aynı yenileme token\'ı tekrar', $reuse === null ? 'reddedildi' : 'kabul edildi (Supabase tekrar kullanım aralığı)', true);
$oldAfterRefresh = $probe($login['token']);
$report('6. Yenilemeden sonra eski token', $oldAfterRefresh, true);

$auth->logout($refreshed['token']);
$report('7. Çıkış', 'Supabase oturumu kapatıldı (scope=local)', true);

$afterLogout = $probe($refreshed['token']);
$report('8. Çıkıştan sonra çıkış yapılan token', $afterLogout, str_starts_with($afterLogout, 'GEÇERSİZ'));
$oldAfterLogout = $probe($login['token']);
$report('9. Çıkıştan sonra aynı oturumun eski token\'ı', $oldAfterLogout, str_starts_with($oldAfterLogout, 'GEÇERSİZ'));
$refreshAfterLogout = $auth->refresh($refreshed['refresh_token']);
$report('10. Çıkıştan sonra yenileme token\'ı', $refreshAfterLogout === null ? 'reddedildi' : 'KABUL EDİLDİ', $refreshAfterLogout === null);
if ($reuse !== null) {
    $auth->logout($reuse['token']);
}
if ($refreshAfterLogout !== null) {
    $auth->logout($refreshAfterLogout['token']);
}

echo $unexpected === 0 ? "SONUÇ: beklenen davranış\n" : "SONUÇ: {$unexpected} beklenmeyen sonuç\n";
exit($unexpected === 0 ? 0 : 1);

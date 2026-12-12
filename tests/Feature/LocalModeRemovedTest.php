<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\SupabaseClient;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/** Yerel veritabanı ve yerel mod yok; Supabase ayarı eksikse uygulama açılmaz. */
final class LocalModeRemovedTest extends TestCase
{
    #[TestDox('Yerel veritabanı dosyaları silindi, app/ içinde PDO kullanan kod yok, ER diyagramı tek kopya (docs/er-diyagrami.drawio)')]
    public function testLocalDatabaseLayerIsGone(): void
    {
        $root = self::root();
        $removedPaths = ['app/Config/Database.php', 'app/Models/ApiToken.php', 'database/schema.sql', 'database/seeders',
            'database/install.php', 'database.sqlite', 'database/schema.drawio', 'CampusStokDb.drawio'];
        $pdoUsers = [];
        foreach (self::filesIn('app') as $file) {
            if (preg_match('/\bnew PDO\b|\bPDO::|App\\\\Config\\\\Database|Database::getConnection/', (string)file_get_contents($file->getPathname()))) {
                $pdoUsers[] = $file->getFilename();
            }
        }
        $this->assertTrue(
            array_filter($removedPaths, fn (string $p): bool => file_exists($root . '/' . $p)) === [] && $pdoUsers === [] &&
            file_exists($root . '/docs/er-diyagrami.drawio') &&
            !preg_match('/^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=/m', self::source('.env.example'))
        );
    }

    #[TestDox('Yerel mod yok: Supabase ayarı eksikse uygulama 503 ve açıklayıcı mesajla açılmaz; MockDataService ve isEnabled() dalları kalmadı')]
    public function testAppRefusesToStartWithoutSupabaseSettings(): void
    {
        $savedSupabaseUrl = getenv('SUPABASE_URL');
        $savedSupabaseKey = getenv('SUPABASE_SERVICE_KEY');
        try {
            putenv('SUPABASE_URL=');
            putenv('SUPABASE_SERVICE_KEY=');
            $missingBoth = SupabaseClient::missingSettings();
            putenv('SUPABASE_URL=https://xxxxxxxxxxxx.supabase.co');
            putenv('SUPABASE_SERVICE_KEY=sb_secret_test');
            $placeholderUrl = SupabaseClient::missingSettings();
            putenv('SUPABASE_URL=https://ornek.supabase.co');
            $configComplete = SupabaseClient::missingSettings();
        } finally {
            putenv($savedSupabaseUrl === false ? 'SUPABASE_URL' : 'SUPABASE_URL=' . $savedSupabaseUrl);
            putenv($savedSupabaseKey === false ? 'SUPABASE_SERVICE_KEY' : 'SUPABASE_SERVICE_KEY=' . $savedSupabaseKey);
        }
        $indexSrc = self::source('index.php');
        $bootCheckAt = strpos($indexSrc, 'SupabaseClient::missingSettings()');
        $localModeRefs = [];
        foreach (['app', 'routes'] as $dir) {
            foreach (self::filesIn($dir) as $file) {
                if (preg_match('/MockDataService|isEnabled\(\)|DB_CONNECTION/', (string)file_get_contents($file->getPathname())) === 1) {
                    $localModeRefs[] = substr($file->getPathname(), strlen(self::root()) + 1);
                }
            }
        }
        $this->assertTrue(
            $missingBoth === ['SUPABASE_URL', 'SUPABASE_SERVICE_KEY'] && $placeholderUrl === ['SUPABASE_URL'] && $configComplete === [] &&
            $bootCheckAt !== false && $bootCheckAt < strpos($indexSrc, 'session_start()') && $bootCheckAt < strpos($indexSrc, 'routes/web.php') &&
            str_contains($indexSrc, 'http_response_code(503)') && str_contains($indexSrc, "header('Content-Type: application/json; charset=utf-8')") && !str_contains($indexSrc, 'SUPABASE_SERVICE_KEY\')') &&
            !class_exists('App\\Services\\MockDataService') && !method_exists(SupabaseClient::class, 'isEnabled') && $localModeRefs === [] &&
            !str_contains(self::source('.env.example'), 'DB_CONNECTION'),
            implode(', ', $localModeRefs)
        );
    }
}

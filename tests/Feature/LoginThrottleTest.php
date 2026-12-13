<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\LoginThrottle;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Giriş denemesi sınırı: 15 dakikada aynı e-posta ve IP'den 5 hatalı giriş.
 */
final class LoginThrottleTest extends TestCase
{
    private string $directory;
    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/campusstock-throttle-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    private function throttle(): LoginThrottle
    {
        return new LoginThrottle($this->directory, fn (): int => $this->now);
    }

    #[TestDox('5. hatalı denemeden sonra aynı e-posta ve IP 15 dakika bekletilir; dört hata bekletmez')]
    public function testFifthFailureLocksForTheWindow(): void
    {
        $throttle = $this->throttle();
        for ($i = 0; $i < LoginThrottle::MAX_FAILURES - 1; $i++) {
            $throttle->recordFailure('ogrenci@kampus.test', '10.0.0.1');
            $this->now += 10;
        }
        $this->assertSame(0, $throttle->secondsUntilAllowed('ogrenci@kampus.test', '10.0.0.1'));

        $throttle->recordFailure('ogrenci@kampus.test', '10.0.0.1');
        $wait = $throttle->secondsUntilAllowed('ogrenci@kampus.test', '10.0.0.1');
        $this->assertSame(LoginThrottle::WINDOW_SECONDS - 40, $wait, 'En eski deneme pencereden çıkınca açılır');

        // E-posta büyük/küçük harf ve boşlukla değiştirilerek sınır atlatılamaz.
        $this->assertGreaterThan(0, $throttle->secondsUntilAllowed('  Ogrenci@Kampus.TEST ', '10.0.0.1'));

        $this->now += $wait;
        $this->assertSame(0, $throttle->secondsUntilAllowed('ogrenci@kampus.test', '10.0.0.1'));
    }

    #[TestDox('Kilit yalnızca o e-posta ve IP ikilisi içindir: başka IP veya başka e-posta etkilenmez')]
    public function testLockIsPerEmailAndIp(): void
    {
        $throttle = $this->throttle();
        for ($i = 0; $i < LoginThrottle::MAX_FAILURES; $i++) {
            $throttle->recordFailure('ogrenci@kampus.test', '10.0.0.1');
        }
        $this->assertGreaterThan(0, $throttle->secondsUntilAllowed('ogrenci@kampus.test', '10.0.0.1'));
        $this->assertSame(0, $throttle->secondsUntilAllowed('ogrenci@kampus.test', '10.0.0.2'));
        $this->assertSame(0, $throttle->secondsUntilAllowed('baska@kampus.test', '10.0.0.1'));
    }

    #[TestDox('Başarılı giriş sayacı sıfırlar; dosyada e-posta ve IP açık yazılmaz')]
    public function testSuccessClearsAndFilesAreHashed(): void
    {
        $throttle = $this->throttle();
        $throttle->recordFailure('ogrenci@kampus.test', '10.0.0.1');
        $files = glob($this->directory . '/*.json') ?: [];
        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('#/[a-f0-9]{64}\.json$#', str_replace('\\', '/', $files[0]));
        $this->assertStringNotContainsString('ogrenci', (string)file_get_contents($files[0]));

        $throttle->clear('ogrenci@kampus.test', '10.0.0.1');
        $this->assertSame([], glob($this->directory . '/*.json') ?: []);
    }

    #[TestDox('IP: varsayılan REMOTE_ADDR; X-Forwarded-For yalnızca TRUST_PROXY açıkken ve son değeri okunur')]
    public function testClientIp(): void
    {
        $server = ['REMOTE_ADDR' => '10.1.1.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.9'];
        $this->assertSame('10.1.1.1', LoginThrottle::clientIp($server, false));
        $this->assertSame('203.0.113.9', LoginThrottle::clientIp($server, true));
        $this->assertSame('10.1.1.1', LoginThrottle::clientIp(['REMOTE_ADDR' => '10.1.1.1', 'HTTP_X_FORWARDED_FOR' => 'sahte'], true));
        $this->assertSame('bilinmiyor', LoginThrottle::clientIp([], false));
    }

    #[TestDox('Web girişi ve API girişi sınırı kontrol eder; API kilitte 429 ve Retry-After döner')]
    public function testBothLoginPathsAreThrottled(): void
    {
        foreach (['app/Controllers/AuthController.php', 'app/Controllers/Api/AuthApiController.php'] as $controller) {
            $src = self::source($controller);
            $this->assertStringContainsString('->secondsUntilAllowed(', $src, $controller);
            $this->assertStringContainsString('->recordFailure(', $src, $controller);
            $this->assertStringContainsString('->clear(', $src, $controller);
            // Sınır, şifre Supabase'e gönderilmeden önce kontrol edilir.
            $this->assertLessThan(strpos($src, '->recordFailure('), strpos($src, '->secondsUntilAllowed('), $controller);
        }
        $api = self::source('app/Controllers/Api/AuthApiController.php');
        $this->assertStringContainsString("header('Retry-After: '", $api);
        $this->assertStringContainsString(', 429,', $api);
    }
}

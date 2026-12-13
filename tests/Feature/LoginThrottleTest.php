<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\SupabaseUserRepository;
use App\Repositories\UserRepository;
use App\Services\LoginThrottle;
use PHPUnit\Framework\Attributes\TestDox;
use RuntimeException;
use Tests\TestCase;

/**
 * Giriş denemesi sınırı: 15 dakikada aynı e-posta ve IP'den 5 deneme.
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

    #[TestDox('İlk 5 deneme geçer, 6. deneme 15 dakika bekletilir ve sayılmaz; süre dolunca açılır')]
    public function testSixthAttemptWaitsForTheWindow(): void
    {
        $throttle = $this->throttle();
        for ($i = 0; $i < LoginThrottle::MAX_ATTEMPTS; $i++) {
            $this->assertSame(0, $throttle->attempt('ogrenci@kampus.test', '10.0.0.1'), 'deneme ' . ($i + 1));
            $this->now += 10;
        }

        $expectedWait = LoginThrottle::WINDOW_SECONDS - 50;
        $this->assertSame($expectedWait, $throttle->attempt('ogrenci@kampus.test', '10.0.0.1'), 'En eski deneme pencereden çıkınca açılır');
        // Reddedilen deneme sayılmadığı için bekleme süresi uzamaz.
        $this->assertSame($expectedWait, $throttle->attempt('ogrenci@kampus.test', '10.0.0.1'));

        // E-posta büyük/küçük harf ve boşlukla değiştirilerek sınır atlatılamaz.
        $this->assertGreaterThan(0, $throttle->attempt('  Ogrenci@Kampus.TEST ', '10.0.0.1'));

        $this->now += $expectedWait;
        $this->assertSame(0, $throttle->attempt('ogrenci@kampus.test', '10.0.0.1'));
    }

    #[TestDox('Kilit yalnızca o e-posta ve IP ikilisi içindir: başka IP veya başka e-posta etkilenmez')]
    public function testLockIsPerEmailAndIp(): void
    {
        $throttle = $this->throttle();
        for ($i = 0; $i < LoginThrottle::MAX_ATTEMPTS; $i++) {
            $throttle->attempt('ogrenci@kampus.test', '10.0.0.1');
        }
        $this->assertGreaterThan(0, $throttle->attempt('ogrenci@kampus.test', '10.0.0.1'));
        $this->assertSame(0, $throttle->attempt('ogrenci@kampus.test', '10.0.0.2'));
        $this->assertSame(0, $throttle->attempt('baska@kampus.test', '10.0.0.1'));
    }

    #[TestDox('Hizmet hatasında deneme geri alınır (release); başarılı giriş sayacı siler; dosyada e-posta açık yazılmaz')]
    public function testReleaseAndClear(): void
    {
        $throttle = $this->throttle();
        for ($i = 0; $i < LoginThrottle::MAX_ATTEMPTS; $i++) {
            $throttle->attempt('ogrenci@kampus.test', '10.0.0.1');
            $throttle->release('ogrenci@kampus.test', '10.0.0.1'); // Supabase'e ulaşılamadı
        }
        $this->assertSame(0, $throttle->attempt('ogrenci@kampus.test', '10.0.0.1'), 'Hizmet hataları kilitlememeli');

        $files = glob($this->directory . '/*.json') ?: [];
        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('#/[a-f0-9]{64}\.json$#', str_replace('\\', '/', $files[0]));
        $this->assertStringNotContainsString('ogrenci', (string)file_get_contents($files[0]));

        $throttle->clear('ogrenci@kampus.test', '10.0.0.1');
        $this->assertSame([], glob($this->directory . '/*.json') ?: []);
    }

    #[TestDox('Süresi geçmiş sayaç dosyaları silinir; disk rastgele e-postalarla dolmaz')]
    public function testExpiredFilesArePurged(): void
    {
        $this->now = time();
        $throttle = $this->throttle();
        $throttle->attempt('eski@kampus.test', '10.0.0.1');
        $throttle->attempt('yeni@kampus.test', '10.0.0.1');
        $files = glob($this->directory . '/*.json') ?: [];
        $this->assertCount(2, $files);
        touch($files[0], $this->now - LoginThrottle::WINDOW_SECONDS - 60);
        clearstatcache();

        $throttle->purgeExpired();
        $this->assertSame([$files[1]], glob($this->directory . '/*.json') ?: []);
    }

    #[TestDox('Sayaç klasörü yazılamazsa giriş engellenmez (500 yerine normal akış)')]
    public function testStorageFailureFailsOpen(): void
    {
        $previousLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        $blocker = $this->directory . '-dosya';
        file_put_contents($blocker, 'klasör değil');
        try {
            $throttle = new LoginThrottle($blocker . '/alt', fn (): int => $this->now);
            $this->assertSame(0, @$throttle->attempt('ogrenci@kampus.test', '10.0.0.1'));
            @$throttle->release('ogrenci@kampus.test', '10.0.0.1');
        } finally {
            unlink($blocker);
            ini_set('error_log', (string)$previousLog);
        }
    }

    #[TestDox('IP: varsayılan REMOTE_ADDR; TRUST_PROXY açıkken True-Client-IP, sonra CF-Connecting-IP; X-Forwarded-For hiç okunmaz')]
    public function testClientIp(): void
    {
        $server = ['REMOTE_ADDR' => '10.1.1.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 10.9.9.9', 'HTTP_TRUE_CLIENT_IP' => '203.0.113.9'];
        $this->assertSame('10.1.1.1', LoginThrottle::clientIp($server, false), 'Vekil yokken başlıklara güvenilmez');
        $this->assertSame('203.0.113.9', LoginThrottle::clientIp($server, true));
        $this->assertSame('198.51.100.7', LoginThrottle::clientIp(['REMOTE_ADDR' => '10.1.1.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.7'], true));
        $this->assertSame('10.1.1.1', LoginThrottle::clientIp(['REMOTE_ADDR' => '10.1.1.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4'], true));
        $this->assertSame('10.1.1.1', LoginThrottle::clientIp(['REMOTE_ADDR' => '10.1.1.1', 'HTTP_TRUE_CLIENT_IP' => 'sahte'], true));
        $this->assertSame('bilinmiyor', LoginThrottle::clientIp([], false));
    }

    #[TestDox('Web girişinde Supabase hatası yanlış şifre sayılmaz: authenticate istisna fırlatır, yanlış şifrede null döner')]
    public function testServiceErrorIsNotAWrongPassword(): void
    {
        $previousLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        $failing = $this->createStub(UserRepository::class);
        $failing->method('signIn')->willThrowException(new RuntimeException('Supabase Hatası (503): bakımda', 503));
        try {
            (new User($failing))->authenticate('ogrenci@kampus.test', 'Dogru.123');
            $this->fail('Hizmet hatası istisna olarak yukarı gitmeli');
        } catch (RuntimeException $e) {
            $this->assertSame('Giriş hizmetine şu anda ulaşılamıyor.', $e->getMessage());
        } finally {
            ini_set('error_log', (string)$previousLog);
        }
        $this->assertNull((new User())->authenticate('ogrenci@kampus.test', 'yanlis-sifre'));

        // Supabase deposu yalnızca "kabul edilmedi" kodlarını yanlış şifre sayar.
        $src = self::source('app/Repositories/SupabaseUserRepository.php');
        $this->assertStringContainsString('SupabaseAuthServer::REJECTION_CODES', $src);
        $this->assertTrue(class_exists(SupabaseUserRepository::class));
    }

    #[TestDox('Web ve API girişi denemeyi şifreden önce sayar, hizmet hatasında geri alır, başarıda siler; API kilitte 429 ve Retry-After')]
    public function testBothLoginPathsAreThrottled(): void
    {
        $paths = [
            'app/Controllers/AuthController.php' => '->authenticate(',
            'app/Controllers/Api/AuthApiController.php' => '->login($email, $password)',
        ];
        foreach ($paths as $controller => $passwordCheck) {
            $src = self::source($controller);
            $this->assertLessThan(strpos($src, $passwordCheck), strpos($src, '->attempt('), $controller);
            $this->assertStringContainsString('->release(', $src, $controller);
            $this->assertStringContainsString('->clear(', $src, $controller);
        }
        $api = self::source('app/Controllers/Api/AuthApiController.php');
        $this->assertStringContainsString("header('Retry-After: '", $api);
        $this->assertStringContainsString(', 429,', $api);
        $this->assertLessThan(strpos($api, '->attempt('), strpos($api, 'FILTER_VALIDATE_EMAIL'), 'Bozuk e-posta sayaç açmaz');
    }
}

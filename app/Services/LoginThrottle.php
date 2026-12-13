<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;

/**
 * Giriş denemesi sınırı (OWASP: kaba kuvvetle şifre denemeye karşı).
 *
 * Aynı e-posta ve aynı IP'den son 15 dakikada 5 deneme yapıldıysa 6. deneme, en eski deneme
 * pencereden çıkana kadar reddedilir. Başarılı giriş sayacı sıfırlar. Anahtar e-posta + IP olduğu
 * için başka bir yerden yapılan denemeler öğrencinin kendi bilgisayarından girişini kilitlemez.
 *
 * Akış (controller'da):
 *   1. attempt(): deneme, şifre Supabase'e gönderilmeden ÖNCE kaydedilir. Kayıt dosya kilidi
 *      altında yapılır; aynı anda gelen 50 istekten yalnızca 5'i geçer.
 *   2. Şifre doğruysa clear(); Supabase'e ulaşılamadıysa release() (hizmet hatası hatalı giriş sayılmaz).
 *
 * Veritabanına yazılmaz: her anahtar storage/login-attempts/ altında, adı SHA-256 özeti olan bir
 * dosyadır (e-posta ve IP açık yazılmaz). Süresi geçmiş dosyalar her denemede silinir.
 * Sunucu yeniden başlarsa sayaç sıfırlanabilir; Supabase Auth'un kendi sınırı ayrıca geçerlidir.
 */
final class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_SECONDS = 900;

    /** @var Closure(): int */
    private Closure $clock;

    /**
     * @param (Closure(): int)|null $clock testlerde zamanı vermek için; varsayılan time()
     */
    public function __construct(private readonly string $directory, ?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public static function fromEnvironment(): self
    {
        return new self(dirname(__DIR__, 2) . '/storage/login-attempts');
    }

    /**
     * İsteği yapan istemcinin IP'si.
     *
     * Doğrudan açılan sunucuda REMOTE_ADDR'dir. Render'da istekler Cloudflare ve Render'ın vekil
     * sunucusundan geçer; REMOTE_ADDR ve X-Forwarded-For'un son değeri herkes için vekilin adresidir,
     * X-Forwarded-For'un ilk değerini ise istemci kendisi yazabilir. Bu yüzden TRUST_PROXY=true iken
     * Cloudflare'in istemciden gelen değeri ezerek yazdığı True-Client-IP (yoksa CF-Connecting-IP) okunur.
     * X-Forwarded-For hiç kullanılmaz.
     *
     * @param array<string, mixed> $server $_SERVER
     */
    public static function clientIp(array $server, bool $trustProxy): string
    {
        if ($trustProxy) {
            foreach (['HTTP_TRUE_CLIENT_IP', 'HTTP_CF_CONNECTING_IP'] as $header) {
                $value = is_string($server[$header] ?? null) ? trim($server[$header]) : '';
                if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
                    return $value;
                }
            }
        }
        $remote = $server['REMOTE_ADDR'] ?? '';
        return is_string($remote) && $remote !== '' ? $remote : 'bilinmiyor';
    }

    /**
     * Denemeyi kaydeder. 0 dönerse deneme izinlidir (ve sayıldı); pozitif değer, kaç saniye sonra
     * yeniden denenebileceğidir (bu deneme sayılmaz).
     */
    public function attempt(string $email, string $ip): int
    {
        try {
            $this->purgeExpired();
            return $this->withLockedAttempts($email, $ip, function (array $attempts): array {
                if (count($attempts) >= self::MAX_ATTEMPTS) {
                    // Pencerede tam MAX_ATTEMPTS deneme kalınca en eskisi çıktığında yeniden denenebilir.
                    $oldestCounted = $attempts[count($attempts) - self::MAX_ATTEMPTS];
                    return [$attempts, max(1, $oldestCounted + self::WINDOW_SECONDS - ($this->clock)())];
                }
                $attempts[] = ($this->clock)();
                return [$attempts, 0];
            });
        } catch (RuntimeException $e) {
            // Sayaç yazılamıyorsa giriş engellenmez (500 yerine normal akış); durum loglanır.
            error_log('Giriş denemesi sınırı çalışmıyor: ' . $e->getMessage());
            return 0;
        }
    }

    /** Son kaydedilen denemeyi geri alır: Supabase'e ulaşılamadı, şifre denenemedi. */
    public function release(string $email, string $ip): void
    {
        try {
            $this->withLockedAttempts($email, $ip, static function (array $attempts): array {
                array_pop($attempts);
                return [$attempts, 0];
            });
        } catch (RuntimeException $e) {
            error_log('Giriş denemesi geri alınamadı: ' . $e->getMessage());
        }
    }

    /** Başarılı giriş: bu e-posta ve IP'nin sayacı silinir. */
    public function clear(string $email, string $ip): void
    {
        $file = $this->fileFor($email, $ip);
        if (is_file($file) && !unlink($file)) {
            error_log('Giriş denemesi sayacı silinemedi.');
        }
    }

    /** Son denemesi pencerenin dışında kalan sayaç dosyalarını siler (diskin dolmaması için). */
    public function purgeExpired(): void
    {
        // Dosya değiştirilme zamanı gerçek saatle tutulur; karşılaştırma da gerçek saatle yapılır.
        $expiredBefore = time() - self::WINDOW_SECONDS;
        foreach (glob($this->directory . '/*.json') ?: [] as $file) {
            $modified = filemtime($file);
            if ($modified !== false && $modified < $expiredBefore) {
                @unlink($file); // Aynı anda başka istek silmiş olabilir; kalan dosya sonraki denemede silinir.
            }
        }
    }

    /**
     * Anahtarın deneme listesini dosya kilidi altında okur, $change ile değiştirir ve yazar.
     *
     * @param callable(list<int>): array{0: list<int>, 1: int} $change
     */
    private function withLockedAttempts(string $email, string $ip, callable $change): int
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Giriş denemesi klasörü oluşturulamadı.');
        }
        $handle = fopen($this->fileFor($email, $ip), 'c+');
        if ($handle === false) {
            throw new RuntimeException('Giriş denemesi dosyası açılamadı.');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Giriş denemesi dosyası kilitlenemedi.');
            }
            $decoded = json_decode((string)stream_get_contents($handle), true);
            $since = ($this->clock)() - self::WINDOW_SECONDS;
            $attempts = is_array($decoded)
                ? array_values(array_filter($decoded, static fn (mixed $at): bool => is_int($at) && $at > $since))
                : [];

            $changed = $change($attempts);
            $attempts = $changed[0];
            $result = $changed[1];

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string)json_encode($attempts));
            fflush($handle);
            flock($handle, LOCK_UN);
            return $result;
        } finally {
            fclose($handle);
        }
    }

    private function fileFor(string $email, string $ip): string
    {
        $key = hash('sha256', mb_strtolower(trim($email)) . '|' . $ip);
        return $this->directory . '/' . $key . '.json';
    }
}

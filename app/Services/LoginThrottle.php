<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;

/**
 * Giriş denemesi sınırı (OWASP: kaba kuvvetle şifre denemeye karşı).
 *
 * Aynı e-posta ve aynı IP'den son 15 dakikada 5 hatalı giriş olursa o ikili,
 * en eski deneme pencereden çıkana kadar giriş yapamaz. Başarılı giriş sayacı sıfırlar.
 * Anahtar e-posta + IP olduğu için başka bir yerden yapılan denemeler öğrencinin
 * kendi bilgisayarından girişini kilitlemez.
 *
 * Veritabanına yazılmaz: her anahtar storage/login-attempts/ altında, adı SHA-256 özeti olan
 * bir dosyadır (e-posta ve IP dosyada açık yazılmaz). Sunucu yeniden başlarsa sayaç sıfırlanabilir;
 * Supabase Auth'un kendi sınırı ayrıca geçerlidir.
 */
final class LoginThrottle
{
    public const MAX_FAILURES = 5;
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
     * İsteği yapan istemcinin IP'si. Uygulama bir vekil sunucunun (Render) arkasındaysa REMOTE_ADDR
     * herkes için vekilin adresidir; o zaman TRUST_PROXY=true ile X-Forwarded-For'un son değeri,
     * yani vekilin kendisinin eklediği adres kullanılır (istemcinin yazdığı önceki değerlere güvenilmez).
     *
     * @param array<string, mixed> $server $_SERVER
     */
    public static function clientIp(array $server, bool $trustProxy): string
    {
        if ($trustProxy && is_string($server['HTTP_X_FORWARDED_FOR'] ?? null)) {
            $forwarded = array_map('trim', explode(',', $server['HTTP_X_FORWARDED_FOR']));
            $last = (string)end($forwarded);
            if (filter_var($last, FILTER_VALIDATE_IP) !== false) {
                return $last;
            }
        }
        $remote = $server['REMOTE_ADDR'] ?? '';
        return is_string($remote) && $remote !== '' ? $remote : 'bilinmiyor';
    }

    /** Kaç saniye sonra yeniden denenebilir; 0 ise şimdi denenebilir. */
    public function secondsUntilAllowed(string $email, string $ip): int
    {
        $failures = $this->recentFailures($this->read($email, $ip));
        if (count($failures) < self::MAX_FAILURES) {
            return 0;
        }
        // Pencerede tam MAX_FAILURES deneme kalınca en eskisi çıktığında yeniden denenebilir.
        $oldestCounted = $failures[count($failures) - self::MAX_FAILURES];
        return max(1, $oldestCounted + self::WINDOW_SECONDS - ($this->clock)());
    }

    public function recordFailure(string $email, string $ip): void
    {
        $failures = $this->recentFailures($this->read($email, $ip));
        $failures[] = ($this->clock)();
        $this->write($email, $ip, $failures);
    }

    public function clear(string $email, string $ip): void
    {
        $file = $this->fileFor($email, $ip);
        if (is_file($file) && !unlink($file)) {
            error_log('Giriş denemesi sayacı silinemedi.');
        }
    }

    /**
     * @param list<int> $failures
     * @return list<int>
     */
    private function recentFailures(array $failures): array
    {
        $since = ($this->clock)() - self::WINDOW_SECONDS;
        return array_values(array_filter($failures, static fn (int $at): bool => $at > $since));
    }

    /** @return list<int> */
    private function read(string $email, string $ip): array
    {
        $file = $this->fileFor($email, $ip);
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string)file_get_contents($file), true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_map('intval', array_filter($decoded, 'is_int')));
    }

    /** @param list<int> $failures */
    private function write(string $email, string $ip, array $failures): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Giriş denemesi klasörü oluşturulamadı.');
        }
        if (file_put_contents($this->fileFor($email, $ip), json_encode($failures), LOCK_EX) === false) {
            throw new RuntimeException('Giriş denemesi kaydedilemedi.');
        }
    }

    private function fileFor(string $email, string $ip): string
    {
        $key = hash('sha256', mb_strtolower(trim($email)) . '|' . $ip);
        return $this->directory . '/' . $key . '.json';
    }
}

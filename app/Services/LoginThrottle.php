<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;
use Throwable;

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
 *   2. Şifre doğruysa clear(). Supabase şifreyi hiç denetlemediyse (bağlantı hatası, zaman aşımı,
 *      Supabase'in kendi 429 sınırı veya 5xx; bkz. isServiceOutage) release(): deneme sayılmaz.
 *
 * Veritabanına yazılmaz: her anahtar storage/login-attempts/ altında, adı SHA-256 özeti olan bir
 * dosyadır (e-posta ve IP açık yazılmaz). Süresi geçmiş dosyalar en fazla dakikada bir silinir.
 * Sunucu yeniden başlarsa sayaç sıfırlanabilir; Supabase Auth'un kendi sınırı ayrıca geçerlidir.
 */
final class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_SECONDS = 900;
    private const PURGE_INTERVAL_SECONDS = 60;

    /** @var Closure(): int */
    private Closure $clock;

    /** @var array<string, int> bu isteğin kaydettiği denemenin zamanı (anahtar => zaman); release için */
    private array $recorded = [];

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
     * Doğrudan açılan sunucuda REMOTE_ADDR'dir. Uygulama Cloudflare'in arkasındaysa (Render)
     * REMOTE_ADDR herkes için vekilin adresidir; o zaman TRUST_PROXY=true ile CF-Connecting-IP okunur.
     * Cloudflare bu başlığı her istekte kendisi yazar, istemcinin gönderdiği değeri ezer.
     * X-Forwarded-For ve True-Client-IP okunmaz: istemci bunları kendisi yazabilir (True-Client-IP
     * yalnızca Cloudflare'in ücretli bir ayarıyla güvenilirdir). TRUST_PROXY yalnızca Cloudflare
     * arkasında açılır; başka bir sunucuda açılırsa istemci her istekte farklı IP yazıp sınırı atlatır.
     *
     * @param array<string, mixed> $server $_SERVER
     */
    public static function clientIp(array $server, bool $trustProxy): string
    {
        if ($trustProxy) {
            $value = is_string($server['HTTP_CF_CONNECTING_IP'] ?? null) ? trim($server['HTTP_CF_CONNECTING_IP']) : '';
            if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
                return $value;
            }
        }
        $remote = $server['REMOTE_ADDR'] ?? '';
        return is_string($remote) && $remote !== '' ? $remote : 'bilinmiyor';
    }

    /**
     * Giriş hatası şifrenin hiç denetlenmediğini mi gösteriyor? Evet: bağlantı hatası (kod 0), zaman aşımı
     * (408), Supabase'in kendi istek sınırı (429) ve 5xx. Supabase sınırı sunucunun tek IP'sine uyguladığı
     * için 429'u saymak, o anda giriş yapan bütün öğrencileri haksız yere kilitlerdi; 429 anında Supabase
     * hiçbir şifreyi denetlemediği için saldırgan da bundan kazanç sağlamaz. Diğer 4xx (yanlış bilgi) hayır.
     * İstisna sarılmışsa (User::authenticate) zincirdeki ilk sıfır olmayan kod belirleyicidir.
     */
    public static function isServiceOutage(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            $code = (int)$current->getCode();
            if ($code !== 0) {
                return $code >= 500 || $code === 408 || $code === 429;
            }
        }
        return true;
    }

    /**
     * Denemeyi kaydeder. 0 dönerse deneme izinlidir (ve sayıldı); pozitif değer, kaç saniye sonra
     * yeniden denenebileceğidir (bu deneme sayılmaz).
     */
    public function attempt(string $email, string $ip): int
    {
        try {
            $this->purgeIfDue();
            $now = ($this->clock)();
            $wait = $this->withLockedAttempts($email, $ip, static function (array $attempts) use ($now): array {
                if (count($attempts) >= self::MAX_ATTEMPTS) {
                    // Pencerede tam MAX_ATTEMPTS deneme kalınca en eskisi çıktığında yeniden denenebilir.
                    $oldestCounted = $attempts[count($attempts) - self::MAX_ATTEMPTS];
                    return [$attempts, max(1, $oldestCounted + self::WINDOW_SECONDS - $now)];
                }
                $attempts[] = $now;
                return [$attempts, 0];
            });
            if ($wait === 0) {
                $this->recorded[$this->key($email, $ip)] = $now;
            }
            return $wait;
        } catch (RuntimeException $e) {
            // Sayaç yazılamıyorsa giriş engellenmez (500 yerine normal akış); durum loglanır.
            error_log('Giriş denemesi sınırı çalışmıyor: ' . $e->getMessage());
            return 0;
        }
    }

    /** Bu isteğin attempt() ile kaydettiği denemeyi geri alır (başka isteklerin denemelerine dokunmaz). */
    public function release(string $email, string $ip): void
    {
        $key = $this->key($email, $ip);
        if (!isset($this->recorded[$key])) {
            return;
        }
        $mine = $this->recorded[$key];
        unset($this->recorded[$key]);
        try {
            $this->withLockedAttempts($email, $ip, static function (array $attempts) use ($mine): array {
                $index = array_search($mine, $attempts, true);
                if ($index !== false) {
                    array_splice($attempts, (int)$index, 1);
                }
                return [$attempts, 0];
            });
        } catch (RuntimeException $e) {
            error_log('Giriş denemesi geri alınamadı: ' . $e->getMessage());
        }
    }

    /** Başarılı giriş: bu e-posta ve IP'nin sayacı kilit altında boşaltılır (boş dosyayı temizlik siler). */
    public function clear(string $email, string $ip): void
    {
        unset($this->recorded[$this->key($email, $ip)]);
        try {
            $this->withLockedAttempts($email, $ip, static fn (array $attempts): array => [[], 0]);
        } catch (RuntimeException $e) {
            error_log('Giriş denemesi sayacı sıfırlanamadı: ' . $e->getMessage());
        }
    }

    /**
     * Son değişikliği pencerenin dışında kalan sayaç dosyalarını siler (diskin dolmaması için).
     * Yalnızca o anda kilitlenebilen dosya silinir; kullanımdaki dosyaya dokunulmaz.
     */
    public function purgeExpired(): void
    {
        // Dosya değiştirilme zamanı gerçek saatle tutulur; karşılaştırma da gerçek saatle yapılır.
        $expiredBefore = time() - self::WINDOW_SECONDS;
        foreach (glob($this->directory . '/*.json') ?: [] as $file) {
            $modified = @filemtime($file);
            if ($modified === false || $modified >= $expiredBefore) {
                continue;
            }
            $handle = @fopen($file, 'r');
            if ($handle === false) {
                continue; // başka bir istek az önce silmiş
            }
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                clearstatcache(true, $file);
                $stillExpired = @filemtime($file) < $expiredBefore;
                // Linux'ta kilit tutulurken silinebilir; Windows açık dosyayı silmez, kapatınca denenir.
                $deleted = $stillExpired && @unlink($file);
                flock($handle, LOCK_UN);
                fclose($handle);
                if ($stillExpired && !$deleted) {
                    @unlink($file);
                }
                continue;
            }
            fclose($handle);
        }
    }

    /** Temizliği her denemede değil, en fazla dakikada bir çalıştırır (çok dosyada giriş yavaşlamasın). */
    private function purgeIfDue(): void
    {
        $marker = $this->directory . '/.son-temizlik';
        $last = is_file($marker) ? @filemtime($marker) : false;
        if ($last !== false && $last > time() - self::PURGE_INTERVAL_SECONDS) {
            return;
        }
        if (is_dir($this->directory)) {
            @touch($marker);
            $this->purgeExpired();
        }
    }

    /**
     * Anahtarın deneme listesini dosya kilidi altında okur, $change ile değiştirir ve yazar.
     * Kilit beklenirken temizlik dosyayı silmiş olabilir; o zaman açılan dosya yoldaki dosya
     * değildir ve işlem yeni dosyayla yeniden yapılır (yazılan deneme kaybolmaz).
     *
     * @param callable(list<int>): array{0: list<int>, 1: int} $change
     */
    private function withLockedAttempts(string $email, string $ip, callable $change): int
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Giriş denemesi klasörü oluşturulamadı.');
        }
        $path = $this->fileFor($email, $ip);

        for ($try = 0; $try < 3; $try++) {
            $handle = @fopen($path, 'c+');
            if ($handle === false) {
                // Windows'ta temizliğin sildiği dosya bir an "silinmeyi bekliyor" kalır ve açılamaz; yeniden denenir.
                usleep(20_000);
                continue;
            }
            try {
                if (!flock($handle, LOCK_EX)) {
                    throw new RuntimeException('Giriş denemesi dosyası kilitlenemedi.');
                }
                clearstatcache(true, $path);
                $onDisk = @stat($path);
                $opened = fstat($handle);
                if ($onDisk === false || $opened === false || $onDisk['ino'] !== $opened['ino']) {
                    continue; // temizlik bu dosyayı sildi; yeniden aç
                }

                $decoded = json_decode((string)stream_get_contents($handle), true);
                $since = ($this->clock)() - self::WINDOW_SECONDS;
                $attempts = is_array($decoded)
                    ? array_values(array_filter($decoded, static fn (mixed $at): bool => is_int($at) && $at > $since))
                    : [];

                [$attempts, $result] = $change($attempts);

                $json = (string)json_encode($attempts);
                if (!ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $json) !== strlen($json)) {
                    throw new RuntimeException('Giriş denemesi kaydedilemedi (disk dolu olabilir).');
                }
                fflush($handle);
                return $result;
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
        throw new RuntimeException('Giriş denemesi dosyası açılamadı veya sürekli değişiyor.');
    }

    private function key(string $email, string $ip): string
    {
        return mb_strtolower(trim($email)) . '|' . $ip;
    }

    private function fileFor(string $email, string $ip): string
    {
        return $this->directory . '/' . hash('sha256', $this->key($email, $ip)) . '.json';
    }
}

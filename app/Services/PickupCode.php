<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\App;
use RuntimeException;

/**
 * Gel-Al teslim kodu: CS-0012-7K3P. Baştaki sayı sipariş kimliğidir; sondaki 4 karakter
 * sipariş kimliğinin .env'deki APP_KEY ile alınmış HMAC imzasıdır. Kod veritabanında tutulmaz,
 * her seferinde yeniden hesaplanır. İmzayı yalnızca sunucu bilir; bu yüzden sipariş numarasını
 * bilen biri kodu tahmin edemez. APP_KEY değişirse eski kodlar geçersiz olur.
 */
final class PickupCode
{
    public const KEY_SETTING = 'APP_KEY';
    public const MIN_KEY_LENGTH = 32;

    /** Karışabilen karakterler (0/O, 1/I) yok: kod kasada sesli okunabilir. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const SIGNATURE_LENGTH = 4;

    /** @return list<string> eksikse ['APP_KEY'], ayar yeterliyse boş liste */
    public static function missingSettings(): array
    {
        return strlen(self::key()) >= self::MIN_KEY_LENGTH ? [] : [self::KEY_SETTING];
    }

    public static function for(int $orderId): string
    {
        return 'CS-' . str_pad((string)$orderId, 4, '0', STR_PAD_LEFT) . '-' . self::signature($orderId);
    }

    /**
     * Kodun ait olduğu sipariş kimliği; biçim veya imza yanlışsa null.
     * Küçük harf ve baştaki/sondaki boşluk kabul edilir (cs-0012-7k3p).
     */
    public static function orderIdFrom(string $code): ?int
    {
        $normalized = strtoupper(trim($code));
        if (preg_match('/^CS-(\d{1,10})-([A-Z0-9]{' . self::SIGNATURE_LENGTH . '})$/', $normalized, $m) !== 1) {
            return null;
        }
        $orderId = (int)$m[1];
        if ($orderId <= 0) {
            return null;
        }
        return hash_equals(self::signature($orderId), $m[2]) ? $orderId : null;
    }

    private static function signature(int $orderId): string
    {
        $key = self::key();
        if (strlen($key) < self::MIN_KEY_LENGTH) {
            throw new RuntimeException('APP_KEY ayarı eksik veya kısa; teslim kodu üretilemez.');
        }
        $hash = hash_hmac('sha256', 'pickup:' . $orderId, $key, true);
        $signature = '';
        for ($i = 0; $i < self::SIGNATURE_LENGTH; $i++) {
            // 256, alfabedeki 32 karaktere tam bölünür; her karakter eşit olasılıklıdır.
            $signature .= self::ALPHABET[ord($hash[$i]) % strlen(self::ALPHABET)];
        }
        return $signature;
    }

    private static function key(): string
    {
        return trim((string)App::get(self::KEY_SETTING, ''));
    }
}

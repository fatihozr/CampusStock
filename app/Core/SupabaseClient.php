<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Supabase'in REST arayüzüne (PostgREST) cURL ile istek atar.
 *
 * Kullanım:
 *   $db = SupabaseClient::ornek();
 *   $db->select('kirtasiye', ['universite_id' => 'eq.' . $uniId, 'select' => 'kirtasiye_id,ad']);
 *
 * Filtre değerleri ("eq.5", "ilike.*kalem*") sorgu parametresi olarak kodlanıp gönderilir;
 * kullanıcı girdisi hiçbir zaman SQL cümlesine birleştirilmez (NFR-09).
 * Anahtar yalnızca sunucuda, .env içinde durur ve tarayıcıya gitmez.
 */
final class SupabaseClient
{
    private static ?self $ornek = null;

    private string $restUrl;
    private string $anahtar;

    public function __construct()
    {
        $url = Env::al('SUPABASE_URL');
        $anahtar = Env::al('SUPABASE_SERVICE_KEY');
        if ($url === null || $anahtar === null) {
            throw new RuntimeException('SUPABASE_URL veya SUPABASE_SERVICE_KEY tanımlı değil.');
        }

        $this->restUrl = rtrim($url, '/') . '/rest/v1/';
        $this->anahtar = $anahtar;
    }

    /** İstek boyunca tek bağlantı ayarı kullanılır. */
    public static function ornek(): self
    {
        return self::$ornek ??= new self();
    }

    /** @return list<array<string, mixed>> */
    public function select(string $tablo, array $sorgu = []): array
    {
        return $this->istek('GET', $tablo, $sorgu)['veri'];
    }

    /** İlk satırı döner; satır yoksa null. */
    public function ilk(string $tablo, array $sorgu = []): ?array
    {
        $satirlar = $this->select($tablo, $sorgu + ['limit' => 1]);

        return $satirlar[0] ?? null;
    }

    /**
     * Sayfalı okuma: istenen aralıktaki satırlar ve filtreye uyan toplam satır sayısı.
     *
     * @return array{veri: list<array<string, mixed>>, toplam: int}
     */
    public function selectSayfali(string $tablo, array $sorgu, int $baslangic, int $adet): array
    {
        $sonuc = $this->istek('GET', $tablo, $sorgu, null, [
            'Prefer: count=exact',
            'Range-Unit: items',
            'Range: ' . $baslangic . '-' . ($baslangic + $adet - 1),
        ]);

        return ['veri' => $sonuc['veri'], 'toplam' => $sonuc['toplam'] ?? count($sonuc['veri'])];
    }

    /** Eklenen satır(lar)ı döner. */
    public function insert(string $tablo, array $veri): array
    {
        return $this->istek('POST', $tablo, [], $veri, ['Prefer: return=representation'])['veri'];
    }

    /** Filtreye uyan satırları günceller ve güncellenmiş hallerini döner. */
    public function update(string $tablo, array $filtre, array $veri): array
    {
        $this->filtreZorunlu($filtre);

        return $this->istek('PATCH', $tablo, $filtre, $veri, ['Prefer: return=representation'])['veri'];
    }

    /** Filtreye uyan satırları siler ve silinen satırları döner. */
    public function delete(string $tablo, array $filtre): array
    {
        $this->filtreZorunlu($filtre);

        return $this->istek('DELETE', $tablo, $filtre, null, ['Prefer: return=representation'])['veri'];
    }

    /** Veritabanı fonksiyonunu (stored procedure) çağırır; örn. siparis_olustur. */
    public function rpc(string $fonksiyon, array $parametreler = []): mixed
    {
        return $this->istek('POST', 'rpc/' . $fonksiyon, [], $parametreler)['veri'];
    }

    /**
     * @param array<string, scalar|list<scalar>> $sorgu Liste verilen anahtar tekrarlanır: ['fiyat' => ['gte.10', 'lte.50']]
     * @return array{veri: mixed, toplam: ?int}
     */
    private function istek(string $metot, string $yol, array $sorgu = [], ?array $govde = null, array $ekBasliklar = []): array
    {
        $adres = $this->restUrl . $yol;
        if ($sorgu !== []) {
            $adres .= '?' . self::sorguOlustur($sorgu);
        }

        $toplam = null;
        $ch = curl_init($adres);
        $secenekler = [
            CURLOPT_CUSTOMREQUEST  => $metot,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => array_merge([
                'apikey: ' . $this->anahtar,
                'Authorization: Bearer ' . $this->anahtar,
                'Content-Type: application/json',
                'Accept: application/json',
            ], $ekBasliklar),
            // Sayfalı okumada toplam satır sayısı "Content-Range: 0-11/37" başlığında gelir
            CURLOPT_HEADERFUNCTION => static function ($ch, string $satir) use (&$toplam): int {
                if (preg_match('#^content-range:\s*[\d*-]+/(\d+)#i', $satir, $m) === 1) {
                    $toplam = (int) $m[1];
                }
                return strlen($satir);
            },
        ];
        if ($govde !== null) {
            $secenekler[CURLOPT_POSTFIELDS] = json_encode($govde, JSON_UNESCAPED_UNICODE);
        }
        if (defined('CURLSSLOPT_NATIVE_CA')) {
            // Windows'ta php.ini'de sertifika dosyası tanımlı olmasa da işletim sisteminin sertifikaları kullanılır
            $secenekler[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($ch, $secenekler);

        $yanit = curl_exec($ch);
        $kod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $baglantiHatasi = curl_error($ch);
        curl_close($ch);

        if ($yanit === false) {
            throw new SupabaseException('Veritabanına bağlanılamadı: ' . $baglantiHatasi);
        }

        $veri = $yanit === '' ? [] : json_decode($yanit, true);

        if ($kod >= 400) {
            throw new SupabaseException(
                is_array($veri) ? (string) ($veri['message'] ?? 'Veritabanı hatası') : 'Veritabanı hatası',
                $kod,
                is_array($veri) && isset($veri['code']) ? (string) $veri['code'] : null,
                is_array($veri) ? trim(($veri['details'] ?? '') . ' ' . ($veri['hint'] ?? '')) ?: null : null,
            );
        }

        return ['veri' => $veri ?? [], 'toplam' => $toplam];
    }

    private static function sorguOlustur(array $sorgu): string
    {
        $parcalar = [];
        foreach ($sorgu as $ad => $deger) {
            foreach ((array) $deger as $tekDeger) {
                $parcalar[] = rawurlencode((string) $ad) . '=' . rawurlencode((string) $tekDeger);
            }
        }

        return implode('&', $parcalar);
    }

    /** Filtresiz update/delete tüm tabloyu etkilerdi; buna izin verilmez. */
    private function filtreZorunlu(array $filtre): void
    {
        if ($filtre === []) {
            throw new RuntimeException('Filtresiz güncelleme veya silme isteği engellendi.');
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;
use RuntimeException;

/**
 * Kırtasiye verisi Supabase'de: kirtasiye (ad, adres, telefon, vergi_no, calisma_saatleri
 * "08:30 - 19:00" biçiminde, universite_id); üniversite adı universite'den. Boş alanlar null döner.
 */
final class SupabaseStoreRepository implements StoreRepository
{
    private const STORE_CACHE_TTL = 60;
    private const UNIVERSITY_CACHE_TTL = 300;
    private const COLUMNS = 'kirtasiye_id,universite_id,ad,adres,telefon,vergi_no,calisma_saatleri';

    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function findAll(?int $universityId = null): array
    {
        $sb = $this->client();
        $query = [
            'select' => self::COLUMNS,
            'order'  => 'kirtasiye_id.asc',
        ];
        if ($universityId !== null) {
            $query['universite_id'] = 'eq.' . $universityId;
        }

        $rows = $sb->select('kirtasiye', $query, true, self::STORE_CACHE_TTL);
        $universities = $sb->select('universite', ['select' => 'universite_id,ad'], true, self::UNIVERSITY_CACHE_TTL);
        $universityNames = [];
        foreach ($universities as $u) {
            $universityNames[(int)$u['universite_id']] = (string)($u['ad'] ?? '');
        }

        return array_map(fn (array $r): array => $this->formatRow($r, $universityNames), $rows);
    }

    public function find(int $id): ?array
    {
        $sb = $this->client();
        $row = $sb->findOne('kirtasiye', ['kirtasiye_id' => 'eq.' . $id], self::COLUMNS, self::STORE_CACHE_TTL);
        if (!$row) {
            return null;
        }

        $universityNames = [];
        if (!empty($row['universite_id'])) {
            $u = $sb->findOne(
                'universite',
                ['universite_id' => 'eq.' . (int)$row['universite_id']],
                'universite_id,ad',
                self::UNIVERSITY_CACHE_TTL
            );
            if ($u) {
                $universityNames[(int)$u['universite_id']] = (string)($u['ad'] ?? '');
            }
        }
        return $this->formatRow($row, $universityNames);
    }

    public function create(array $store): array
    {
        $inserted = $this->client()->insert('kirtasiye', self::toColumns($store));

        return $this->formatRow($inserted[0] ?? $inserted, []);
    }

    public function update(int $id, array $store): ?array
    {
        $updated = $this->client()->update('kirtasiye', ['kirtasiye_id' => 'eq.' . $id], self::toColumns($store));
        // Üniversite adıyla birlikte dönmesi için satır yeniden okunur (update önbelleği temizler).
        return is_array($updated[0] ?? null) ? $this->find($id) : null;
    }

    public function delete(int $id): void
    {
        try {
            $this->client()->delete('kirtasiye', ['kirtasiye_id' => 'eq.' . $id]);
        } catch (RuntimeException $e) {
            // PostgREST yabancı anahtar ihlalini (23503) 409 ile bildirir: stok, sipariş veya yönetici kaydı var.
            if ($e->getCode() === 409) {
                throw new RecordInUse('Kırtasiyenin stok, sipariş veya yönetici kaydı var.', 409, $e);
            }
            throw $e;
        }
    }

    /**
     * Çalışma saatleri tek kolonda "08:30 - 19:00" biçiminde tutulur.
     *
     * @param array{university_id: int|null, name: string, address: string|null, phone: string|null, tax_number: string|null, opens_at: string|null, closes_at: string|null} $store
     * @return array<string, mixed>
     */
    private static function toColumns(array $store): array
    {
        return [
            'ad'               => $store['name'],
            'adres'            => $store['address'],
            'telefon'          => $store['phone'],
            'vergi_no'         => $store['tax_number'],
            'calisma_saatleri' => $store['opens_at'] !== null || $store['closes_at'] !== null
                ? ($store['opens_at'] ?? '') . ' - ' . ($store['closes_at'] ?? '')
                : null,
            'universite_id'    => $store['university_id'],
        ];
    }

    /**
     * @param array<int, string> $universityNames
     * @return array<string, mixed>
     */
    private function formatRow(array $r, array $universityNames): array
    {
        $universityId = !empty($r['universite_id']) ? (int)$r['universite_id'] : null;
        [$opens, $closes] = self::splitHours($r['calisma_saatleri'] ?? null);

        return [
            'id'              => (int)($r['kirtasiye_id'] ?? 0),
            'university_id'   => $universityId,
            'university_name' => $universityId !== null ? self::nullIfEmpty($universityNames[$universityId] ?? null) : null,
            'name'            => (string)($r['ad'] ?? ''),
            'address'         => self::nullIfEmpty($r['adres'] ?? null),
            'phone'           => self::nullIfEmpty($r['telefon'] ?? null),
            'tax_number'      => self::nullIfEmpty($r['vergi_no'] ?? null),
            'opens_at'        => $opens,
            'closes_at'       => $closes,
        ];
    }

    /**
     * "08:30 - 19:00" metnini açılış ve kapanış saatine ayırır; bilinmeyen kısım null döner.
     * Elle girilmiş kısa biçimler ("9-18", "9.30 - 18") SS:DD'ye çevrilir: panelin saat alanı
     * ve CatalogService yalnızca SS:DD kabul eder, aksi halde düzenlemede saat kaybolurdu.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function splitHours(mixed $hours): array
    {
        $parts = explode('-', (string)$hours, 2);
        return [self::normalizeTime($parts[0]), self::normalizeTime($parts[1] ?? null)];
    }

    /** "9", "9:30", "09.30" → "09:00", "09:30"; tanınmayan metin olduğu gibi (kırpılmış) döner. */
    private static function normalizeTime(mixed $value): ?string
    {
        $text = self::nullIfEmpty($value);
        if ($text !== null && preg_match('/^(\d{1,2})(?:[:.](\d{2}))?$/', $text, $m) === 1
            && (int)$m[1] <= 23 && (int)($m[2] ?? 0) <= 59) {
            return sprintf('%02d:%02d', (int)$m[1], (int)($m[2] ?? 0));
        }
        return $text;
    }

    private static function nullIfEmpty(mixed $value): ?string
    {
        $text = trim((string)$value);
        return $text !== '' ? $text : null;
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

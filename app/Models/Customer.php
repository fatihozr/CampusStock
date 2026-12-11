<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;

/**
 * Üyeler (öğrenciler). Supabase'deki `kullanici` tablosunu okur.
 * Cari hesap, bakiye, iskonto ve kredi limiti alan modelinde olmadığı için tutulmaz.
 */
final class Customer
{
    private const TABLE = 'customers';

    /**
     * @param array{search?: ?string} $filters
     * @return list<array<string, mixed>>
     */
    public function getAll(array $filters = []): array
    {
        $members = SupabaseClient::isEnabled()
            ? $this->fetchFromSupabase()
            : $this->fetchFromMock();

        $search = trim((string)($filters['search'] ?? ''));
        if ($search === '') {
            return $members;
        }

        $q = self::lowerTr($search);
        return array_values(array_filter($members, static function (array $m) use ($q): bool {
            $haystack = self::lowerTr(implode(' ', [
                $m['first_name'] ?? '',
                $m['last_name'] ?? '',
                $m['email'] ?? '',
                $m['phone'] ?? '',
                $m['university_name'] ?? '',
            ]));
            return str_contains($haystack, $q);
        }));
    }

    /** Türkçe küçük harfe çevirir: mb_strtolower('İ') birleşik nokta bıraktığı için İ/I önce elle eşlenir. */
    private static function lowerTr(string $text): string
    {
        return mb_strtolower(strtr($text, ['İ' => 'i', 'I' => 'ı']), 'UTF-8');
    }

    /** @return array<string, mixed>|null */
    public function find(int|string $id): ?array
    {
        // UUID'ler Supabase'den küçük harfle gelir; büyük harfle istenen kimlik de eşleşmeli
        $idStr = strtolower((string)$id);
        foreach ($this->getAll() as $member) {
            if (strtolower((string)$member['id']) === $idStr) {
                return $member;
            }
        }
        return null;
    }

    /** @return list<array<string, mixed>> */
    private function fetchFromSupabase(): array
    {
        $sb = SupabaseClient::getInstance();
        $rows = $sb->select('kullanici', [
            'select' => 'kullanici_id,ad,soyad,email,telefon,il,ilce,mahalle,sokak,zipcode,universite_id',
        ]);
        $universities = $sb->select('universite', ['select' => 'universite_id,ad']);

        $universityNames = [];
        foreach ($universities as $u) {
            $universityNames[(int)$u['universite_id']] = (string)($u['ad'] ?? '');
        }

        $members = [];
        foreach ($rows as $r) {
            $members[] = $this->formatMember([
                'id'            => $r['kullanici_id'],
                'first_name'    => $r['ad'] ?? null,
                'last_name'     => $r['soyad'] ?? null,
                'university_id' => $r['universite_id'] ?? null,
                'email'         => $r['email'] ?? null,
                'phone'         => $r['telefon'] ?? null,
                'city'          => $r['il'] ?? null,
                'district'      => $r['ilce'] ?? null,
                'neighborhood'  => $r['mahalle'] ?? null,
                'street'        => $r['sokak'] ?? null,
                'zip_code'      => $r['zipcode'] ?? null,
            ], $universityNames);
        }
        return $members;
    }

    /** @return list<array<string, mixed>> */
    private function fetchFromMock(): array
    {
        $universityNames = [];
        foreach (MockDataService::all('universities') as $u) {
            $universityNames[(int)$u['id']] = (string)($u['name'] ?? '');
        }

        $members = [];
        foreach (MockDataService::all(self::TABLE) as $row) {
            $members[] = $this->formatMember($row, $universityNames);
        }
        return $members;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, string> $universityNames
     * @return array<string, mixed>
     */
    private function formatMember(array $row, array $universityNames): array
    {
        $universityId = isset($row['university_id']) && $row['university_id'] !== ''
            ? (int)$row['university_id']
            : null;

        return [
            'id'              => $row['id'],
            'first_name'      => self::nullIfEmpty($row['first_name'] ?? null),
            'last_name'       => self::nullIfEmpty($row['last_name'] ?? null),
            'university_id'   => $universityId,
            'university_name' => $universityId !== null ? self::nullIfEmpty($universityNames[$universityId] ?? null) : null,
            'email'           => self::nullIfEmpty($row['email'] ?? null),
            'phone'           => self::nullIfEmpty($row['phone'] ?? null),
            'city'            => self::nullIfEmpty($row['city'] ?? null),
            'district'        => self::nullIfEmpty($row['district'] ?? null),
            'neighborhood'    => self::nullIfEmpty($row['neighborhood'] ?? null),
            'street'          => self::nullIfEmpty($row['street'] ?? null),
            'zip_code'        => self::nullIfEmpty($row['zip_code'] ?? null),
        ];
    }

    private static function nullIfEmpty(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }
}

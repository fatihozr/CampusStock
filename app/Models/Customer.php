<?php

declare(strict_types=1);

namespace App\Models;

use App\Repositories\Repositories;
use App\Repositories\UserRepository;

/**
 * Üyeler (öğrenciler). Veri UserRepository'den (Supabase: `kullanici`) gelir.
 * Cari hesap, bakiye, iskonto ve kredi limiti alan modelinde olmadığı için tutulmaz.
 */
final class Customer
{
    private UserRepository $repository;

    public function __construct(?UserRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::users();
    }

    /**
     * @param array{search?: ?string} $filters
     * @return list<array<string, mixed>>
     */
    public function getAll(array $filters = []): array
    {
        $universityNames = [];
        foreach ((new University())->getAll(false) as $u) {
            $universityNames[(int)$u['id']] = (string)($u['name'] ?? '');
        }
        $members = array_map(
            fn(array $row): array => $this->formatMember($row, $universityNames),
            $this->repository->findMembers()
        );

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

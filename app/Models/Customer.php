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
        foreach ((new University())->getAll() as $u) {
            $universityNames[(int)$u['id']] = (string)($u['name'] ?? '');
        }
        $members = array_map(
            fn (array $row): array => $this->formatMember($row, $universityNames),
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

    /** Panelde rol süzgecinin değerleri ve görünen adları. */
    public const ACCOUNT_ROLES = [
        'uye'    => 'Öğrenci',
        'kadmin' => 'Kırtasiye Yöneticisi',
        'admin'  => 'Genel Admin',
    ];

    /**
     * Panelin Üyeler sayfası: sistemdeki bütün hesaplar (öğrenciler, kırtasiye yöneticileri, Genel Admin)
     * rolleriyle birlikte. Öğrencide üniversite, KAdmin'de atandığı kırtasiyeler ve onların üniversitesi
     * gelir. Başvurusu onaylanıp KAdmin olan öğrenci yalnızca yönetici olarak görünür (findMembers).
     *
     * @param array{search?: ?string, role?: ?string} $filters role: ACCOUNT_ROLES anahtarlarından biri
     * @return list<array{id: string, role: string, role_label: string, first_name: ?string, last_name: ?string,
     *     email: ?string, phone: ?string, university_name: ?string, store_names: ?string, city: ?string, district: ?string}>
     */
    public function getAllAccounts(array $filters = []): array
    {
        $universityNames = [];
        foreach ((new University())->getAll() as $u) {
            $universityNames[(int)$u['id']] = (string)($u['name'] ?? '');
        }
        $stores = [];
        foreach ((new Store())->getAll() as $s) {
            $stores[(int)$s['id']] = $s;
        }

        $accounts = [];
        foreach ($this->repository->findManagers() as $m) {
            $role = User::managerRole($m['is_general_admin'], $m['store_ids'])[1];
            $assigned = array_values(array_filter(array_map(static fn (int $id): ?array => $stores[$id] ?? null, $m['store_ids'])));
            $universities = array_unique(array_filter(array_map(
                static fn (array $s): ?string => $universityNames[(int)($s['university_id'] ?? 0)] ?? null,
                $assigned
            )));
            $accounts[] = [
                'id'              => (string)$m['id'],
                'role'            => $role,
                'role_label'      => self::ACCOUNT_ROLES[$role],
                'first_name'      => self::nullIfEmpty($m['first_name'] ?? null),
                'last_name'       => self::nullIfEmpty($m['last_name'] ?? null),
                'email'           => self::nullIfEmpty($m['email'] ?? null),
                'phone'           => null,
                'university_name' => self::nullIfEmpty(implode(', ', $universities)),
                'store_names'     => self::nullIfEmpty(implode(', ', array_map(static fn (array $s): string => (string)($s['name'] ?? ''), $assigned))),
                'city'            => null,
                'district'        => null,
            ];
        }
        foreach ($this->getAll() as $member) {
            $accounts[] = [
                'id'              => (string)$member['id'],
                'role'            => 'uye',
                'role_label'      => self::ACCOUNT_ROLES['uye'],
                'first_name'      => $member['first_name'],
                'last_name'       => $member['last_name'],
                'email'           => $member['email'],
                'phone'           => $member['phone'],
                'university_name' => $member['university_name'],
                'store_names'     => null,
                'city'            => $member['city'],
                'district'        => $member['district'],
            ];
        }

        // Önce öğrenciler, sonra kırtasiye yöneticileri, en son Genel Admin; her grup ada göre.
        $order = array_flip(array_keys(self::ACCOUNT_ROLES));
        usort($accounts, static fn (array $a, array $b): int => [$order[$a['role']], self::lowerTr(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? ''))]
            <=> [$order[$b['role']], self::lowerTr(($b['first_name'] ?? '') . ' ' . ($b['last_name'] ?? ''))]);

        $role = $filters['role'] ?? null;
        if ($role !== null && isset(self::ACCOUNT_ROLES[$role])) {
            $accounts = array_values(array_filter($accounts, static fn (array $a): bool => $a['role'] === $role));
        }
        $search = trim((string)($filters['search'] ?? ''));
        if ($search === '') {
            return $accounts;
        }
        $q = self::lowerTr($search);
        return array_values(array_filter($accounts, static fn (array $a): bool => str_contains(self::lowerTr(implode(' ', [
            $a['first_name'] ?? '', $a['last_name'] ?? '', $a['email'] ?? '', $a['phone'] ?? '',
            $a['university_name'] ?? '', $a['store_names'] ?? '', $a['role_label'],
        ])), $q)));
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

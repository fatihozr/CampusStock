<?php

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;

class Customer
{
    private const TABLE = 'customers';

    public function getAll(array $filters = []): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $filtered = [];

            foreach ($rows as $row) {
                if (!empty($filters['customer_type']) && ($row['customer_type'] ?? '') !== $filters['customer_type']) {
                    continue;
                }
                if (!empty($filters['has_balance']) && (float)($row['balance'] ?? 0) <= 0) {
                    continue;
                }
                if (!empty($filters['search'])) {
                    $q = mb_strtolower(trim($filters['search']), 'UTF-8');
                    $haystack = mb_strtolower(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '') . ' ' . ($row['email'] ?? '') . ' ' . ($row['phone'] ?? ''), 'UTF-8');
                    if (!str_contains($haystack, $q)) {
                        continue;
                    }
                }
                $filtered[] = $row;
            }
            return $filtered;
        }

        $sb = SupabaseClient::getInstance();
        $rows = $sb->select('kullanici', ['select' => '*']);
        $univs = $sb->select('universite', ['select' => 'universite_id,ad']);
        $univMap = [];
        foreach ($univs as $u) {
            $univMap[(int)$u['universite_id']] = $u['ad'] ?? '';
        }

        $filtered = [];
        foreach ($rows as $r) {
            $univId = !empty($r['universite_id']) ? (int)$r['universite_id'] : null;
            $row = [
                'id'            => $r['kullanici_id'],
                'kullanici_id'  => $r['kullanici_id'],
                'customer_type' => 'student',
                'first_name'    => (string)($r['ad'] ?? ''),
                'last_name'     => (string)($r['soyad'] ?? ''),
                'company_name'  => $univId !== null ? ($univMap[$univId] ?? '') : '',
                'email'         => (string)($r['email'] ?? ''),
                'phone'         => (string)($r['telefon'] ?? ''),
                'city'          => (string)($r['il'] ?? ''),
                'district'      => (string)($r['ilce'] ?? ''),
                'neighborhood'  => (string)($r['mahalle'] ?? ''),
                'street'        => (string)($r['sokak'] ?? ''),
                'zip_code'      => (string)($r['zipcode'] ?? ''),
                'universite_id' => $univId,
                'discount_rate' => 0.0,
                'credit_limit'  => 0.0,
                'balance'       => 0.0,
                'status'        => 'active',
            ];

            if (!empty($filters['search'])) {
                $q = mb_strtolower(trim($filters['search']), 'UTF-8');
                $haystack = mb_strtolower($row['first_name'] . ' ' . $row['last_name'] . ' ' . $row['email'] . ' ' . $row['phone'], 'UTF-8');
                if (!str_contains($haystack, $q)) {
                    continue;
                }
            }
            $filtered[] = $row;
        }

        return $filtered;
    }

    public function find(int|string $id): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            return MockDataService::find(self::TABLE, (int)$id);
        }

        $idStr = (string)$id;
        foreach ($this->getAll() as $row) {
            if ((string)$row['id'] === $idStr) {
                return $row;
            }
        }
        return null;
    }

    public function create(array $data): int|string
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);
            $rows[] = [
                'id'            => $newId,
                'customer_type' => $data['customer_type'] ?? 'student',
                'first_name'    => trim($data['first_name'] ?? ''),
                'last_name'     => trim($data['last_name'] ?? ''),
                'company_name'  => trim($data['company_name'] ?? ''),
                'email'         => trim($data['email'] ?? ''),
                'phone'         => trim($data['phone'] ?? ''),
                'city'          => trim($data['city'] ?? 'İstanbul'),
                'district'      => trim($data['district'] ?? ''),
                'neighborhood'  => trim($data['neighborhood'] ?? ''),
                'street'        => trim($data['street'] ?? ''),
                'zip_code'      => trim($data['zip_code'] ?? ''),
                'discount_rate' => (float)($data['discount_rate'] ?? 0),
                'credit_limit'  => (float)($data['credit_limit'] ?? 0),
                'balance'       => 0.0,
                'status'        => 'active'
            ];
            MockDataService::saveAll(self::TABLE, $rows);
            return $newId;
        }

        $created = (new User())->storeUser([
            'role_id'       => 3,
            'first_name'    => $data['first_name'] ?? '',
            'last_name'     => $data['last_name'] ?? '',
            'email'         => $data['email'] ?? ('uye_' . time() . '@campusstock.local'),
            'phone'         => $data['phone'] ?? '',
            'il'            => $data['city'] ?? '',
            'ilce'          => $data['district'] ?? '',
            'mahalle'       => $data['neighborhood'] ?? '',
            'sokak'         => $data['street'] ?? '',
            'zipcode'       => $data['zip_code'] ?? '',
            'universite_id' => $data['universite_id'] ?? null,
        ]);

        return $created['id'];
    }

    public function adjustBalance(int|string $id, float $amount): bool
    {
        if (SupabaseClient::isEnabled()) {
            return true;
        }

        $rows = MockDataService::all(self::TABLE);
        foreach ($rows as &$row) {
            if ((int)$row['id'] === (int)$id) {
                $row['balance'] = max(0, (float)$row['balance'] + $amount);
                MockDataService::saveAll(self::TABLE, $rows);
                return true;
            }
        }
        return false;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\UserRepository;
use DomainException;
use RuntimeException;

/** Testler için bellek içi kullanıcılar; Supabase Auth'u e-posta + şifre eşleşmesiyle taklit eder. */
final class InMemoryUserRepository implements UserRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function findManagers(): array
    {
        $rows = [];
        foreach ($this->db->users as $user) {
            if ($user['is_manager']) {
                $storeIds = array_values(array_unique($user['store_ids']));
                sort($storeIds, SORT_NUMERIC);
                $rows[] = [
                    'id'               => (string)$user['id'],
                    'first_name'       => $user['first_name'],
                    'last_name'        => $user['last_name'],
                    'email'            => $user['email'],
                    'is_general_admin' => $user['is_general_admin'],
                    'store_ids'        => $storeIds,
                ];
            }
        }
        return $rows;
    }

    public function findMembers(): array
    {
        $rows = [];
        foreach ($this->db->users as $user) {
            if (!$user['is_manager']) {
                $rows[] = [
                    'id'            => (string)$user['id'],
                    'first_name'    => $user['first_name'],
                    'last_name'     => $user['last_name'],
                    'email'         => $user['email'],
                    'phone'         => $user['phone'],
                    'city'          => $user['city'],
                    'district'      => $user['district'],
                    'neighborhood'  => $user['neighborhood'],
                    'street'        => $user['street'],
                    'zip_code'      => $user['zip_code'],
                    'university_id' => $user['university_id'],
                ];
            }
        }
        return $rows;
    }

    public function signIn(string $email, string $password): ?array
    {
        $user = $this->byEmail($email);
        if ($user === null || !hash_equals($user['password'], $password)) {
            return null;
        }
        return ['id' => (string)$user['id'], 'email' => $user['email']];
    }

    public function create(array $user): string
    {
        if ($this->emailExists($user['email'])) {
            throw new RuntimeException('Bu e-posta adresiyle kayıtlı bir hesap var.');
        }

        $this->ensurePostalCode($user);

        $isManager = $user['role_id'] === 1 || $user['role_id'] === 2;
        $id = (string)(max(array_map('intval', array_keys($this->db->users)) ?: [0]) + 1);
        $this->db->users[$id] = [
            'id'               => $id,
            'is_manager'       => $isManager,
            'is_general_admin' => $user['role_id'] === 1,
            'store_ids'        => $user['role_id'] === 2 ? $user['store_ids'] : [],
            'first_name'       => $user['first_name'],
            'last_name'        => $user['last_name'],
            'email'            => $user['email'],
            'password'         => $user['password'],
            'phone'            => $isManager ? null : $user['phone'],
            'city'             => $isManager ? null : $user['city'],
            'district'         => $isManager ? null : $user['district'],
            'neighborhood'     => $isManager ? null : $user['neighborhood'],
            'street'           => $isManager ? null : $user['street'],
            'zip_code'         => $isManager ? null : $user['zip_code'],
            'university_id'    => $isManager ? null : $user['university_id'],
        ];
        return $id;
    }

    /**
     * Supabase'deki campusstock_ensure_posta_kodu'nun taklidi: üyenin posta kodunu ekler, kayıtlı il/ilçeyle
     * çelişiyorsa reddeder. Yöneticilerin adresi yoktur.
     *
     * @param array<string, mixed> $user create() ile aynı biçim
     */
    private function ensurePostalCode(array $user): void
    {
        if ($user['role_id'] === 1 || $user['role_id'] === 2) {
            return;
        }
        $zipCode = (string)$user['zip_code'];
        $existing = $this->db->postalCodes[$zipCode] ?? null;
        if ($existing === null) {
            $this->db->postalCodes[$zipCode] = ['il' => (string)$user['city'], 'ilce' => (string)$user['district']];
            return;
        }
        if (self::fold($existing['il']) !== self::fold((string)$user['city']) || self::fold($existing['ilce']) !== self::fold((string)$user['district'])) {
            throw new DomainException(self::POSTAL_CODE_MISMATCH, 422);
        }
    }

    /** campusstock_fold_tr ile aynı: büyük-küçük harf ve Türkçe karakter farkını siler. */
    private static function fold(string $text): string
    {
        return strtolower(strtr(trim($text), ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g',
            'Ö' => 'o', 'ö' => 'o', 'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u']));
    }

    public function emailExists(string $email): bool
    {
        return $this->byEmail($email) !== null;
    }

    public function updateManager(string $id, string $firstName, string $lastName, ?array $storeIds): bool
    {
        if (!isset($this->db->users[$id]) || !$this->db->users[$id]['is_manager']) {
            return false;
        }
        $this->db->users[$id]['first_name'] = $firstName;
        $this->db->users[$id]['last_name'] = $lastName;
        if ($storeIds !== null) {
            $this->db->users[$id]['store_ids'] = $storeIds;
        }
        return true;
    }

    public function updateMember(string $id, string $firstName, string $lastName, string $phone): bool
    {
        if (!isset($this->db->users[$id]) || $this->db->users[$id]['is_manager']) {
            return false;
        }
        $this->db->users[$id]['first_name'] = $firstName;
        $this->db->users[$id]['last_name'] = $lastName;
        $this->db->users[$id]['phone'] = $phone;
        return true;
    }

    public function setMemberUniversity(string $id, int $universityId): bool
    {
        if (!isset($this->db->users[$id]) || $this->db->users[$id]['is_manager']) {
            return false;
        }
        $this->db->users[$id]['university_id'] = $universityId;
        return true;
    }

    public function createMemberProfile(string $id, string $firstName, string $lastName, string $email, int $universityId): bool
    {
        $existing = $this->db->users[$id] ?? null;
        $this->db->users[$id] = [
            'id' => $id, 'is_manager' => false, 'is_general_admin' => false, 'store_ids' => [],
            'first_name' => $firstName, 'last_name' => $lastName, 'email' => $email,
            'password' => $existing['password'] ?? '', 'phone' => null, 'city' => null, 'district' => null,
            'neighborhood' => null, 'street' => null, 'zip_code' => null, 'university_id' => $universityId,
        ];
        return true;
    }

    public function setPassword(string $id, string $password): void
    {
        if (isset($this->db->users[$id])) {
            $this->db->users[$id]['password'] = $password;
        }
    }

    public function managerStoreIds(string $id): array
    {
        $user = $this->db->users[$id] ?? null;
        if ($user === null || !$user['is_manager']) {
            return [];
        }
        $storeIds = array_values(array_unique(array_filter($user['store_ids'], static fn (int $s): bool => $s > 0)));
        sort($storeIds, SORT_NUMERIC);
        return $storeIds;
    }

    public function delete(string $id, bool $isManager): void
    {
        unset($this->db->users[$id]);
    }

    /** Supabase'deki campusstock_approve_store_application (016) ile aynı kurallar. */
    public function promoteToStoreManager(string $memberId, array $store): int
    {
        $member = $this->db->users[$memberId] ?? null;
        if ($member === null) {
            throw new \DomainException('Başvuran öğrencinin hesabı bulunamadı.', 404);
        }
        if ($member['is_manager']) {
            throw new \DomainException('Bu hesap zaten bir yönetici hesabı.', 409);
        }
        foreach ($this->db->stores as $existing) {
            if (($existing['tax_number'] ?? null) === $store['tax_number']) {
                throw new \DomainException('Bu vergi numarası başka bir kırtasiyede kayıtlı.', 409);
            }
        }

        $storeId = InMemoryData::nextId($this->db->stores);
        $this->db->stores[$storeId] = ['id' => $storeId, 'university_id' => $member['university_id']] + $store;
        $this->db->users[$memberId]['is_manager'] = true;
        $this->db->users[$memberId]['store_ids'] = [$storeId];
        return $storeId;
    }

    /** @return array<string, mixed>|null */
    private function byEmail(string $email): ?array
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        foreach ($this->db->users as $user) {
            if (mb_strtolower($user['email'], 'UTF-8') === $email) {
                return $user;
            }
        }
        return null;
    }
}

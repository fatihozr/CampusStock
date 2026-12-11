<?php

namespace App\Models;

use App\Services\MockDataService;
use App\Services\SupabaseClient;
use RuntimeException;
use Throwable;

class User
{
    private const TABLE = 'users';

    public function authenticate(string $identifier, string $password): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            $user = $this->findByUsernameOrEmail($identifier);
            if ($user && $this->verifyPassword($password, $user['password_hash'] ?? '')) {
                return $user;
            }
            return null;
        }

        $email = trim($identifier);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        try {
            $sb = SupabaseClient::getInstance();
            $auth = $sb->authSignInWithPassword($email, $password);
            if (!is_array($auth['user'] ?? null) || empty($auth['user']['id'])) {
                return null;
            }
            return $this->profileForAuthUser($auth['user']);
        } catch (Throwable $e) {
            error_log('Supabase Auth giriş hatası: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Supabase Auth kullanıcısının (id = UUID) uygulamadaki profili. Web girişi ve API token
     * doğrulaması aynı profili kullanır.
     *
     * @param array<string, mixed> $authUser Auth'un döndürdüğü kullanıcı (en az id)
     */
    public function profileForAuthUser(array $authUser): array
    {
        $uuid = (string)$authUser['id'];
        $authEmail = trim((string)($authUser['email'] ?? ''));

        $profile = $this->find($uuid);
        if ($profile) {
            if ($authEmail !== '') {
                $profile['email'] = $authEmail;
            }
            return $profile;
        }

        // Auth'da var ama yonetici/kullanici tablosunda henüz kaydı yoksa temel profil döndür
        $localPart = explode('@', $authEmail)[0];
        return [
            'id'         => $uuid,
            'username'   => $localPart,
            'email'      => $authEmail,
            'first_name' => $authUser['user_metadata']['first_name'] ?? $localPart,
            'last_name'  => $authUser['user_metadata']['last_name'] ?? '',
            'role_id'    => 3,
            'role_slug'  => 'uye',
            'role_name'  => 'Üye (Öğrenci / Müşteri)',
            'title'      => 'Üye',
            'status'     => 'active',
        ];
    }

    public function findByUsernameOrEmail(string $identifier): ?array
    {
        $identifier = mb_strtolower(trim($identifier), 'UTF-8');
        if ($identifier === '') {
            return null;
        }

        if (SupabaseClient::isEnabled()) {
            foreach ($this->getAllUsers() as $user) {
                if (
                    mb_strtolower($user['email'] ?? '', 'UTF-8') === $identifier ||
                    mb_strtolower($user['username'] ?? '', 'UTF-8') === $identifier
                ) {
                    return $user;
                }
            }
            return null;
        }

        foreach (MockDataService::all(self::TABLE) as $user) {
            if (
                mb_strtolower($user['username'] ?? '', 'UTF-8') === $identifier ||
                mb_strtolower($user['email'] ?? '', 'UTF-8') === $identifier
            ) {
                return $user;
            }
        }
        return null;
    }

    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function getAllUsers(): array
    {
        if (!SupabaseClient::isEnabled()) {
            return MockDataService::all(self::TABLE);
        }

        $sb = SupabaseClient::getInstance();
        $yoneticiler = $sb->select('yonetici', ['select' => '*']);
        $genelAdminler = $sb->select('genel_admin', ['select' => 'yonetici_id']);
        $kadminler = $sb->select('kadmin', ['select' => 'yonetici_id,kirtasiye_id']);
        $kullanicilar = $sb->select('kullanici', ['select' => '*']);

        $genelSet = [];
        foreach ($genelAdminler as $ga) {
            $genelSet[$ga['yonetici_id']] = true;
        }

        $kadminMap = [];
        foreach ($kadminler as $ka) {
            $uid = (string)$ka['yonetici_id'];
            $storeId = (int)($ka['kirtasiye_id'] ?? 0);
            if ($storeId > 0) {
                $kadminMap[$uid][] = $storeId;
            }
        }

        $result = [];

        foreach ($yoneticiler as $y) {
            $uid = $y['yonetici_id'];
            $isGenel = isset($genelSet[$uid]);
            $kirtasiyeIds = array_values(array_unique($kadminMap[$uid] ?? []));
            sort($kirtasiyeIds, SORT_NUMERIC);
            $kirtasiyeId = $kirtasiyeIds[0] ?? null;

            [$roleId, $roleSlug, $roleName] = self::managerRole($isGenel, $kirtasiyeIds);

            $email = (string)($y['email'] ?? '');
            $result[] = [
                'id'           => $uid,
                'user_type'    => 'yonetici',
                'role_id'      => $roleId,
                'role_slug'    => $roleSlug,
                'role_name'    => $roleName,
                'kirtasiye_id' => $kirtasiyeId,
                'kirtasiye_ids'=> $kirtasiyeIds,
                'username'     => $email !== '' ? explode('@', $email)[0] : $uid,
                'email'        => $email,
                'first_name'   => $y['ad'] ?? '',
                'last_name'    => $y['soyad'] ?? '',
                'phone'        => '',
                'title'        => $roleName,
                'status'       => 'active',
            ];
        }

        foreach ($kullanicilar as $k) {
            $email = (string)($k['email'] ?? '');
            $result[] = [
                'id'            => $k['kullanici_id'],
                'user_type'     => 'kullanici',
                'role_id'       => 3,
                'role_slug'     => 'uye',
                'role_name'     => 'Üye (Öğrenci / Müşteri)',
                'kirtasiye_id'  => null,
                'universite_id' => $k['universite_id'] ?? null,
                'username'      => $email !== '' ? explode('@', $email)[0] : $k['kullanici_id'],
                'email'         => $email,
                'first_name'    => $k['ad'] ?? '',
                'last_name'     => $k['soyad'] ?? '',
                'phone'         => $k['telefon'] ?? '',
                'il'            => $k['il'] ?? '',
                'ilce'          => $k['ilce'] ?? '',
                'mahalle'       => $k['mahalle'] ?? '',
                'sokak'         => $k['sokak'] ?? '',
                'zipcode'       => $k['zipcode'] ?? '',
                'title'         => 'Üye (Öğrenci)',
                'status'        => 'active',
            ];
        }

        return $result;
    }

    /**
     * Yöneticinin rolü: genel_admin kaydı varsa Genel Admin, kırtasiye ataması varsa KAdmin.
     * İkisi de yoksa atanmamış KAdmin sayılır (kırtasiyesi olmadığı için hiçbir veriyi göremez ve
     * yönetemez); önceden Genel Admin'e düşüyordu.
     *
     * @param list<int> $storeIds
     * @return array{0: int, 1: string, 2: string} rol kimliği, slug, görünen ad
     */
    public static function managerRole(bool $isGeneralAdmin, array $storeIds): array
    {
        if ($isGeneralAdmin) {
            return [1, 'admin', 'Genel Admin'];
        }
        if ($storeIds !== []) {
            return [2, 'kadmin', 'Kırtasiye Yöneticisi (KAdmin)'];
        }
        return [2, 'kadmin', 'Kırtasiye Yöneticisi (atanmamış)'];
    }

    public function find(int|string $id): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            return MockDataService::find(self::TABLE, (int)$id);
        }

        $idStr = (string)$id;
        foreach ($this->getAllUsers() as $user) {
            if ((string)$user['id'] === $idStr) {
                return $user;
            }
        }
        return null;
    }

    public function storeUser(array $data): array
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);
            $plain = !empty($data['password']) ? trim($data['password']) : 'admin123';

            $roleId = (int)($data['role_id'] ?? 3);
            $roleName = match ($roleId) {
                1 => 'Genel Admin',
                2 => 'Kırtasiye Yöneticisi (KAdmin)',
                default => 'Üye (Öğrenci)'
            };
            $roleSlug = match ($roleId) {
                1 => 'admin',
                2 => 'kadmin',
                default => 'uye'
            };
            $storeIds = $roleId === 2 ? $this->normalizeMockStoreIds($data) : [];

            $newUser = [
                'id'            => $newId,
                'role_id'       => $roleId,
                'role_slug'     => $roleSlug,
                'role_name'     => $roleName,
                'username'      => trim($data['username'] ?? ''),
                'email'         => trim($data['email'] ?? ''),
                'password_hash' => password_hash($plain, PASSWORD_DEFAULT),
                'first_name'    => trim($data['first_name'] ?? ''),
                'last_name'     => trim($data['last_name'] ?? ''),
                'phone'         => trim($data['phone'] ?? ''),
                'title'         => trim($data['title'] ?? $roleName),
                'status'        => $data['status'] ?? 'active'
            ];
            if ($roleId === 2) {
                $newUser['kirtasiye_ids'] = $storeIds;
                $newUser['kirtasiye_id'] = $storeIds[0];
            }

            $rows[] = $newUser;
            MockDataService::saveAll(self::TABLE, $rows);
            return $newUser;
        }

        $sb = SupabaseClient::getInstance();
        $email = trim((string)($data['email'] ?? ''));
        $password = !empty($data['password']) ? trim((string)$data['password']) : 'Campus123!';
        $firstName = trim((string)($data['first_name'] ?? $data['ad'] ?? ''));
        $lastName = trim((string)($data['last_name'] ?? $data['soyad'] ?? ''));
        $roleId = (int)($data['role_id'] ?? 3);

        // 1. Supabase Auth kullanıcısı oluştur (UUID üretir)
        $authUser = $sb->authAdminCreateUser($email, $password, [
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'role_id'    => $roleId,
        ]);
        $uuid = $authUser['id'] ?? null;
        if (!$uuid) {
            throw new \RuntimeException('Supabase Auth kullanıcısı oluşturulamadı.');
        }

        // 2. Yönetici hiyerarşisi (yonetici -> genel_admin / kadmin) veya kullanici tablosuna ekle.
        // Auth hesabı ile profil satırı tek transaction'da değildir; profil eklenemezse Auth hesabı
        // geri silinir. Aksi halde profili olmayan, aynı e-postayla tekrar kayıt olunamayan bir hesap kalırdı.
        try {
            $this->insertProfileRows($sb, $uuid, $roleId, $email, $firstName, $lastName, $data);
        } catch (Throwable $e) {
            $this->rollbackAuthUser($sb, $uuid, $roleId);
            throw $e;
        }

        return $this->find($uuid) ?? [
            'id'         => $uuid,
            'email'      => $email,
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'role_id'    => $roleId,
        ];
    }

    /** storeUser() adım 2: rolüne göre profil tablolarına ekler. */
    private function insertProfileRows(
        SupabaseClient $sb,
        string $uuid,
        int $roleId,
        string $email,
        string $firstName,
        string $lastName,
        array $data
    ): void {
        if ($roleId === 1 || $roleId === 2) {
            $sb->insert('yonetici', [
                'yonetici_id' => $uuid,
                'ad'          => $firstName,
                'soyad'       => $lastName,
                'email'       => $email,
            ]);

            if ($roleId === 1) {
                $sb->insert('genel_admin', ['yonetici_id' => $uuid]);
            } else {
                foreach ($this->normalizeStoreIds($sb, $data) as $kirtasiyeId) {
                    $sb->insert('kadmin', [
                        'yonetici_id'  => $uuid,
                        'kirtasiye_id' => $kirtasiyeId,
                    ]);
                }
            }
        } else {
            $sb->insert('kullanici', [
                'kullanici_id'  => $uuid,
                'ad'            => $firstName,
                'soyad'         => $lastName,
                'email'         => $email,
                'telefon'       => trim((string)($data['phone'] ?? $data['telefon'] ?? '')),
                'il'            => trim((string)($data['il'] ?? '')),
                'ilce'          => trim((string)($data['ilce'] ?? '')),
                'mahalle'       => trim((string)($data['mahalle'] ?? '')),
                'sokak'         => trim((string)($data['sokak'] ?? '')),
                'zipcode'       => trim((string)($data['zipcode'] ?? '')),
                'universite_id' => !empty($data['universite_id']) ? (int)$data['universite_id'] : null,
            ]);
        }
    }

    /** Profil eklenemediğinde yarım kalan kayıtları ve Auth hesabını temizler; temizlik hatası asıl hatayı gizlemez. */
    private function rollbackAuthUser(SupabaseClient $sb, string $uuid, int $roleId): void
    {
        try {
            if ($roleId === 1 || $roleId === 2) {
                $sb->delete('genel_admin', ['yonetici_id' => 'eq.' . $uuid]);
                $sb->delete('kadmin', ['yonetici_id' => 'eq.' . $uuid]);
                $sb->delete('yonetici', ['yonetici_id' => 'eq.' . $uuid]);
            }
            $sb->authAdminDeleteUser($uuid);
        } catch (Throwable $cleanupError) {
            error_log('Yarım kalan kayıt temizlenemedi (' . $uuid . '): ' . $cleanupError->getMessage());
        }
    }

    /**
     * E-posta herhangi bir müşteri veya yönetici profilinde kayıtlı mı.
     * Supabase Auth da aynı e-postayı reddeder; bu kontrol kullanıcıya erken ve net 409 vermek içindir.
     */
    public function emailExists(string $email): bool
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        if (!SupabaseClient::isEnabled()) {
            return $this->findByUsernameOrEmail($email) !== null;
        }

        $sb = SupabaseClient::getInstance();
        foreach (['kullanici', 'yonetici'] as $table) {
            if ($sb->select($table, ['select' => 'email', 'email' => 'ilike.' . self::escapeLike($email), 'limit' => 1], false) !== []) {
                return true;
            }
        }
        return false;
    }

    /** ilike'ta joker olan karakterleri (* ve %) kaçışlar; büyük/küçük harf duyarsız tam eşleşme kalır. */
    private static function escapeLike(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '*' => '\\*', '%' => '\\%', '_' => '\\_']);
    }

    public function updateUser(int|string $id, array $data): bool
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            foreach ($rows as &$row) {
                if ((int)$row['id'] === (int)$id) {
                    $row['first_name'] = trim($data['first_name'] ?? $row['first_name']);
                    $row['last_name']  = trim($data['last_name'] ?? $row['last_name']);
                    $row['email']      = trim($data['email'] ?? $row['email']);
                    $row['username']   = trim($data['username'] ?? $row['username']);
                    $row['title']      = trim($data['title'] ?? $row['title']);
                    $row['status']     = $data['status'] ?? $row['status'];
                    if (!empty($data['password'])) {
                        $row['password_hash'] = password_hash(trim($data['password']), PASSWORD_DEFAULT);
                    }
                    if (($row['role_slug'] ?? '') === 'kadmin') {
                        $storeIds = $this->normalizeMockStoreIds($data);
                        $row['kirtasiye_ids'] = $storeIds;
                        $row['kirtasiye_id'] = $storeIds[0];
                    }
                    MockDataService::saveAll(self::TABLE, $rows);
                    return true;
                }
            }
            return false;
        }

        $existing = $this->find($id);
        if (!$existing) {
            return false;
        }

        $sb = SupabaseClient::getInstance();
        $uuid = (string)$id;
        $ad = trim((string)($data['first_name'] ?? $existing['first_name']));
        $soyad = trim((string)($data['last_name'] ?? $existing['last_name']));
        $existingEmail = trim((string)($existing['email'] ?? ''));
        $submittedEmail = trim((string)($data['email'] ?? $existingEmail));
        if ($submittedEmail !== '' && strcasecmp($submittedEmail, $existingEmail) !== 0) {
            throw new RuntimeException('E-posta adresi hesap sahibinin e-posta ayarlarından doğrulanarak değiştirilmelidir.');
        }

        if (($existing['user_type'] ?? '') === 'yonetici') {
            $newStoreIds = ($existing['role_slug'] ?? '') === 'kadmin'
                ? $this->normalizeStoreIds($sb, $data)
                : null;
            $updated = $sb->update('yonetici', ['yonetici_id' => 'eq.' . $uuid], [
                'ad'    => $ad,
                'soyad' => $soyad,
            ]);
            if ($updated === []) {
                return false;
            }
            if ($newStoreIds !== null) {
                $existingRows = $sb->select('kadmin', [
                    'select'      => 'kirtasiye_id',
                    'yonetici_id' => 'eq.' . $uuid,
                ], false);
                $existingStoreIds = array_values(array_unique(array_map(
                    fn(array $row): int => (int)$row['kirtasiye_id'],
                    $existingRows
                )));

                foreach (array_diff($newStoreIds, $existingStoreIds) as $storeId) {
                    $sb->insert('kadmin', [
                        'yonetici_id'  => $uuid,
                        'kirtasiye_id' => $storeId,
                    ]);
                }
                foreach (array_diff($existingStoreIds, $newStoreIds) as $storeId) {
                    $sb->delete('kadmin', [
                        'yonetici_id'  => 'eq.' . $uuid,
                        'kirtasiye_id' => 'eq.' . $storeId,
                    ]);
                }
            }
        } else {
            $updated = $sb->update('kullanici', ['kullanici_id' => 'eq.' . $uuid], [
                'ad'      => $ad,
                'soyad'   => $soyad,
                'telefon' => trim((string)($data['phone'] ?? $existing['phone'] ?? '')),
            ]);
            if ($updated === []) {
                return false;
            }
        }

        if (!empty($data['password'])) {
            $sb->authAdminUpdateUser($uuid, ['password' => trim((string)$data['password'])]);
        }

        return true;
    }

    private function normalizeStoreIds(SupabaseClient $sb, array $data): array
    {
        $rawIds = $data['kirtasiye_ids'] ?? $data['kirtasiye_id'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = [$rawIds];
        }

        $storeIds = array_values(array_unique(array_filter(
            array_map('intval', $rawIds),
            fn(int $id): bool => $id > 0
        )));
        if ($storeIds === []) {
            throw new RuntimeException('Kırtasiye yöneticisi için en az bir kırtasiye seçilmelidir.');
        }
        sort($storeIds, SORT_NUMERIC);

        $rows = $sb->select('kirtasiye', [
            'select'       => 'kirtasiye_id',
            'kirtasiye_id' => 'in.(' . implode(',', $storeIds) . ')',
        ], false);
        $validIds = array_values(array_unique(array_map(
            fn(array $row): int => (int)$row['kirtasiye_id'],
            $rows
        )));
        if (count($validIds) !== count($storeIds)) {
            throw new RuntimeException('Seçilen kırtasiyelerden biri bulunamadı.');
        }

        return $storeIds;
    }

    private function normalizeMockStoreIds(array $data): array
    {
        $rawIds = $data['kirtasiye_ids'] ?? $data['kirtasiye_id'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = [$rawIds];
        }

        $storeIds = array_values(array_unique(array_filter(
            array_map('intval', $rawIds),
            fn(int $id): bool => $id > 0
        )));
        $validIds = array_column((new Store())->getAll(null, false), 'id');
        if ($storeIds === [] || array_diff($storeIds, array_map('intval', $validIds)) !== []) {
            throw new RuntimeException('Kırtasiye yöneticisi için geçerli en az bir kırtasiye seçilmelidir.');
        }
        sort($storeIds, SORT_NUMERIC);

        return $storeIds;
    }

    public function updateUniversity(int|string $id, int $universityId, array $profile = []): bool
    {
        if ($universityId <= 0) {
            return false;
        }

        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            foreach ($rows as &$row) {
                if ((string)($row['id'] ?? '') === (string)$id && ($row['role_slug'] ?? '') === 'uye') {
                    $row['universite_id'] = $universityId;
                    MockDataService::saveAll(self::TABLE, $rows);
                    return true;
                }
            }
            unset($row);
            return false;
        }

        $existing = $this->find($id);
        if ($existing && ($existing['user_type'] ?? '') !== 'kullanici') {
            return false;
        }

        $supabase = SupabaseClient::getInstance();
        $uuid = (string)$id;
        if ($existing) {
            return $supabase->update('kullanici', ['kullanici_id' => 'eq.' . $uuid], [
                'universite_id' => $universityId,
            ]) !== [];
        }

        $email = trim((string)($profile['email'] ?? ''));
        if ($email === '') {
            throw new RuntimeException('Üniversite bilgisi kaydedilemedi: kullanıcı e-postası bulunamadı.');
        }

        return $supabase->upsert('kullanici', [
            'kullanici_id'  => $uuid,
            'ad'            => trim((string)($profile['first_name'] ?? '')),
            'soyad'         => trim((string)($profile['last_name'] ?? '')),
            'email'         => $email,
            'universite_id' => $universityId,
        ], 'kullanici_id') !== [];
    }

    public function deleteUser(int|string $id): bool
    {
        if (!SupabaseClient::isEnabled()) {
            $rows = array_filter(MockDataService::all(self::TABLE), fn($u) => (int)$u['id'] !== (int)$id);
            MockDataService::saveAll(self::TABLE, $rows);
            return true;
        }

        $existing = $this->find($id);
        if (!$existing) {
            return false;
        }

        $sb = SupabaseClient::getInstance();
        $uuid = (string)$id;

        if (($existing['user_type'] ?? '') === 'yonetici') {
            $sb->delete('genel_admin', ['yonetici_id' => 'eq.' . $uuid]);
            $sb->delete('kadmin', ['yonetici_id' => 'eq.' . $uuid]);
            $sb->delete('yonetici', ['yonetici_id' => 'eq.' . $uuid]);
        } else {
            $sb->delete('kullanici', ['kullanici_id' => 'eq.' . $uuid]);
        }

        try {
            $sb->authAdminDeleteUser($uuid);
        } catch (Throwable) {}

        return true;
    }

    public function updateLastLogin(int|string $userId): void
    {
        // Supabase Auth last_sign_in_at bilgisini otomatik günceller
    }
}

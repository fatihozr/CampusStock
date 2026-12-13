<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Validator;
use App\Repositories\Repositories;
use App\Repositories\UserRepository;
use RuntimeException;
use Throwable;

/**
 * Kullanıcı profilleri (Genel Admin, KAdmin, Üye). Veri UserRepository'den gelir; kimlik
 * doğrulama Supabase Auth'tadır. Profil anahtarları İngilizcedir (store_ids, university_id,
 * city...); Supabase kolon adlarıyla eşleme yalnızca repository'dedir.
 */
class User
{
    /** Şifre kuralı (Validator): kayıt formu ve panelden açılan hesaplar aynı kuralı kullanır. */
    public const PASSWORD_RULE = 'password|min:8|max:72';

    private UserRepository $repository;

    public function __construct(?UserRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::users();
    }

    /**
     * E-posta ve şifreyle giriş: profil döner; e-posta biçimi bozuk ya da bilgiler yanlışsa null.
     *
     * @return array<string, mixed>|null
     * @throws RuntimeException Supabase Auth'a ulaşılamadı veya yanıt vermedi (yanlış şifre değildir;
     *                          önceki istisna asıl kodu taşır, bkz. LoginThrottle::isServiceOutage)
     */
    public function authenticate(string $email, string $password): ?array
    {
        $email = trim($email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        // Yanlış e-posta/şifre null döner. Hizmet hatası (Supabase'e ulaşılamadı) RuntimeException olarak
        // yukarı gider: giriş sayfası "şu anda yapılamıyor" der ve bu deneme hatalı giriş sayılmaz.
        try {
            $authUser = $this->repository->signIn($email, $password);
        } catch (Throwable $e) {
            error_log('Supabase Auth giriş hatası: ' . $e->getMessage());
            throw new RuntimeException('Giriş hizmetine şu anda ulaşılamıyor.', 0, $e);
        }
        return $authUser !== null ? $this->profileForAuthUser($authUser) : null;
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
        ];
    }

    public function getAllUsers(): array
    {
        $result = [];

        foreach ($this->repository->findManagers() as $m) {
            $storeIds = $m['store_ids'];
            [$roleId, $roleSlug, $roleName] = self::managerRole($m['is_general_admin'], $storeIds);
            $email = (string)($m['email'] ?? '');
            $result[] = [
                'id'            => $m['id'],
                'user_type'     => 'yonetici',
                'role_id'       => $roleId,
                'role_slug'     => $roleSlug,
                'role_name'     => $roleName,
                'store_ids'     => $storeIds,
                'username'      => $email !== '' ? explode('@', $email)[0] : $m['id'],
                'email'         => $email,
                'first_name'    => $m['first_name'] ?? '',
                'last_name'     => $m['last_name'] ?? '',
                'phone'         => null,
                'title'         => $roleName,
            ];
        }

        foreach ($this->repository->findMembers() as $k) {
            $email = (string)($k['email'] ?? '');
            $result[] = [
                'id'            => $k['id'],
                'user_type'     => 'kullanici',
                'role_id'       => 3,
                'role_slug'     => 'uye',
                'role_name'     => 'Üye (Öğrenci / Müşteri)',
                'store_ids'     => [],
                'university_id' => $k['university_id'],
                'username'      => $email !== '' ? explode('@', $email)[0] : $k['id'],
                'email'         => $email,
                'first_name'    => $k['first_name'] ?? '',
                'last_name'     => $k['last_name'] ?? '',
                'phone'         => self::nullIfEmpty($k['phone'] ?? null),
                'city'          => self::nullIfEmpty($k['city'] ?? null),
                'district'      => self::nullIfEmpty($k['district'] ?? null),
                'neighborhood'  => self::nullIfEmpty($k['neighborhood'] ?? null),
                'street'        => self::nullIfEmpty($k['street'] ?? null),
                'zip_code'      => self::nullIfEmpty($k['zip_code'] ?? null),
                'title'         => 'Üye (Öğrenci)',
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
        $idStr = (string)$id;
        foreach ($this->getAllUsers() as $user) {
            if ((string)$user['id'] === $idStr) {
                return $user;
            }
        }
        return null;
    }

    /** Yöneticinin atandığı kırtasiyeler, her çağrıda depodan güncel okunur. @return list<int> */
    public function managerStoreIds(int|string $id): array
    {
        return $this->repository->managerStoreIds((string)$id);
    }

    public function storeUser(array $data): array
    {
        $email = trim((string)($data['email'] ?? ''));
        $password = trim((string)($data['password'] ?? ''));
        self::assertValidPassword($password);
        $firstName = trim((string)($data['first_name'] ?? ''));
        $lastName = trim((string)($data['last_name'] ?? ''));
        $roleId = (int)($data['role_id'] ?? 3);

        $uuid = $this->repository->create([
            'email'         => $email,
            'password'      => $password,
            'first_name'    => $firstName,
            'last_name'     => $lastName,
            'role_id'       => $roleId,
            'store_ids'     => $roleId === 2 ? $this->normalizeStoreIds($data, null) : [],
            'phone'         => trim((string)($data['phone'] ?? '')),
            'city'          => trim((string)($data['city'] ?? '')),
            'district'      => trim((string)($data['district'] ?? '')),
            'neighborhood'  => trim((string)($data['neighborhood'] ?? '')),
            'street'        => trim((string)($data['street'] ?? '')),
            'zip_code'      => trim((string)($data['zip_code'] ?? '')),
            'university_id' => !empty($data['university_id']) ? (int)$data['university_id'] : null,
        ]);

        return $this->find($uuid) ?? [
            'id'         => $uuid,
            'email'      => $email,
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'role_id'    => $roleId,
        ];
    }

    /**
     * E-posta herhangi bir müşteri veya yönetici profilinde kayıtlı mı.
     * Supabase Auth da aynı e-postayı reddeder; bu kontrol kullanıcıya erken ve net 409 vermek içindir.
     */
    public function emailExists(string $email): bool
    {
        return $this->repository->emailExists($email);
    }

    public function updateUser(int|string $id, array $data): bool
    {
        $existing = $this->find($id);
        if (!$existing) {
            return false;
        }

        $uuid = (string)$id;
        $firstName = trim((string)($data['first_name'] ?? $existing['first_name']));
        $lastName = trim((string)($data['last_name'] ?? $existing['last_name']));
        $existingEmail = trim((string)($existing['email'] ?? ''));
        $submittedEmail = trim((string)($data['email'] ?? $existingEmail));
        if ($submittedEmail !== '' && strcasecmp($submittedEmail, $existingEmail) !== 0) {
            throw new RuntimeException('E-posta adresi hesap sahibinin e-posta ayarlarından doğrulanarak değiştirilmelidir.');
        }
        // Boş şifre mevcut şifreyi korur; dolu ise yeni hesaptaki kuralın aynısı uygulanır.
        $newPassword = trim((string)($data['password'] ?? ''));
        if ($newPassword !== '') {
            self::assertValidPassword($newPassword);
        }

        if (($existing['user_type'] ?? '') === 'yonetici') {
            $storeIds = ($existing['role_slug'] ?? '') === 'kadmin' ? $this->normalizeStoreIds($data, $uuid) : null;
            $updated = $this->repository->updateManager($uuid, $firstName, $lastName, $storeIds);
        } else {
            $phone = trim((string)($data['phone'] ?? $existing['phone'] ?? ''));
            $updated = $this->repository->updateMember($uuid, $firstName, $lastName, $phone);
        }
        if (!$updated) {
            return false;
        }

        if ($newPassword !== '') {
            $this->repository->setPassword($uuid, $newPassword);
        }
        return true;
    }

    private static function nullIfEmpty(mixed $value): ?string
    {
        $text = trim((string)$value);
        return $text !== '' ? $text : null;
    }

    /** Şifre boşsa veya kurala uymuyorsa (en az 8, en fazla 72 karakter; harf ve rakam) hata verir. */
    private static function assertValidPassword(string $password): void
    {
        $validator = Validator::make(['password' => $password], ['password' => 'required|' . self::PASSWORD_RULE], ['password' => 'Şifre']);
        if ($validator->fails()) {
            throw new RuntimeException($validator->errors()['password']);
        }
    }

    /**
     * Formdan gelen kırtasiye: tam olarak bir tane, var olan ve başka yöneticisi olmayan.
     * Veritabanında bir KAdmin tek kırtasiyeyi, bir kırtasiye de tek KAdmin'i olabilir
     * (kadmin tablosunda yonetici_id birincil anahtar, kirtasiye_id tekil).
     *
     * @param string|null $managerId düzenlenen yönetici; kendi kırtasiyesi "dolu" sayılmaz
     * @return list<int> tek elemanlı liste (store_ids biçimi korunur)
     */
    private function normalizeStoreIds(array $data, ?string $managerId): array
    {
        $rawIds = $data['store_ids'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = [$rawIds];
        }

        $storeIds = array_values(array_unique(array_filter(
            array_map('intval', $rawIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($storeIds === []) {
            throw new RuntimeException('Kırtasiye yöneticisi için bir kırtasiye seçilmelidir.');
        }
        if (count($storeIds) > 1) {
            throw new RuntimeException('Bir kırtasiye yöneticisi yalnızca bir kırtasiyeyi yönetebilir.');
        }

        $storeId = $storeIds[0];
        if (Repositories::stores()->find($storeId) === null) {
            throw new RuntimeException('Seçilen kırtasiye bulunamadı.');
        }
        foreach ($this->repository->findManagers() as $manager) {
            if ($manager['id'] !== $managerId && in_array($storeId, $manager['store_ids'], true)) {
                throw new RuntimeException('Bu kırtasiyenin zaten bir yöneticisi var.');
            }
        }
        return [$storeId];
    }

    public function updateUniversity(int|string $id, int $universityId, array $profile = []): bool
    {
        if ($universityId <= 0) {
            return false;
        }

        $existing = $this->find($id);
        if ($existing && ($existing['user_type'] ?? '') !== 'kullanici') {
            return false;
        }

        $uuid = (string)$id;
        if ($existing) {
            return $this->repository->setMemberUniversity($uuid, $universityId);
        }

        $email = trim((string)($profile['email'] ?? ''));
        if ($email === '') {
            throw new RuntimeException('Üniversite bilgisi kaydedilemedi: kullanıcı e-postası bulunamadı.');
        }

        return $this->repository->createMemberProfile(
            $uuid,
            trim((string)($profile['first_name'] ?? '')),
            trim((string)($profile['last_name'] ?? '')),
            $email,
            $universityId
        );
    }

    public function deleteUser(int|string $id): bool
    {
        $existing = $this->find($id);
        if (!$existing) {
            return false;
        }

        $this->repository->delete((string)$id, ($existing['user_type'] ?? '') === 'yonetici');
        return true;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\Validator;
use App\Models\User;
use App\Services\RegistrationService;
use PHPUnit\Framework\Attributes\TestDox;
use RuntimeException;
use Tests\TestCase;

/** Kimlik doğrulama, hesap açma, şifre kuralları, KAdmin atamaları ve kullanıcı silme. */
final class UserAccountTest extends TestCase
{
    /** @return array<string, mixed> */
    private function createKadmin(User $userModel): array
    {
        return $userModel->storeUser([
            'username'   => 'test-kadmin',
            'email'      => 'test-kadmin@example.test',
            'password'   => 'Yonetici.2026',
            'role_id'    => 2,
            'first_name' => 'Test',
            'last_name'  => 'Manager',
            'store_ids'  => [2],
        ]);
    }

    #[TestDox('Admin Doğru Şifre ile Giriş')]
    public function testAdminLogsInWithCorrectPassword(): void
    {
        $admin = (new User())->authenticate(' Admin@Kampus.test ', 'Test.1234');
        $this->assertTrue(($admin['role_slug'] ?? null) === 'admin' && (string)$admin['id'] === '1');
    }

    #[TestDox('Yanlış şifre, kullanıcı adı ve boş e-posta ile giriş reddedilir')]
    public function testWrongCredentialsAreRejected(): void
    {
        $userModel = new User();
        $this->assertTrue(
            $userModel->authenticate('admin@kampus.test', '123456') === null &&
            $userModel->authenticate('admin', 'Test.1234') === null &&
            $userModel->authenticate('', '') === null
        );
    }

    #[TestDox('Kırtasiye yöneticisi tek kırtasiyeye atanır; birden fazla kırtasiye ve yöneticisi olan kırtasiye reddedilir')]
    public function testManagerIsAssignedToExactlyOneFreeStore(): void
    {
        $userModel = new User();
        $createdKadmin = $this->createKadmin($userModel);
        $rejections = [];
        // 1 numaralı kırtasiyenin tohum veride yöneticisi var (kullanıcı 2); 3 boş.
        foreach (['[1,3]' => [1, 3], '[1]' => [1]] as $label => $storeIds) {
            try {
                $userModel->storeUser(['email' => "coklu$label@kampus.test", 'password' => 'Yonetici.2026', 'role_id' => 2, 'first_name' => 'A', 'last_name' => 'B', 'store_ids' => $storeIds]);
            } catch (RuntimeException $e) {
                $rejections[$label] = $e->getMessage();
            }
        }
        $ownStoreKept = $userModel->updateUser($createdKadmin['id'], ['first_name' => 'Aynı', 'store_ids' => [2]]);
        $this->assertTrue(
            ($createdKadmin['store_ids'] ?? []) === [2]
                && !array_key_exists('store_id', $createdKadmin)
                && ($rejections['[1,3]'] ?? '') === 'Bir kırtasiye yöneticisi yalnızca bir kırtasiyeyi yönetebilir.'
                && ($rejections['[1]'] ?? '') === 'Bu kırtasiyenin zaten bir yöneticisi var.'
                && $ownStoreKept
                && !str_contains(self::source('app/Views/user/partials/user-form-modal.php'), 'multiple'),
            (string)json_encode($rejections)
        );
    }

    #[TestDox('KAdmin olmayan kırtasiyeye veya kırtasiyesiz atanamaz; hesap açılmaz')]
    public function testManagerNeedsExistingStore(): void
    {
        $userModel = new User();
        $invalidStoreRejected = false;
        try {
            $userModel->storeUser(['email' => 'gecersiz-sube@kampus.test', 'password' => 'Yonetici.2026', 'role_id' => 2, 'first_name' => 'A', 'last_name' => 'B', 'store_ids' => [999]]);
        } catch (RuntimeException $e) {
            $invalidStoreRejected = str_contains($e->getMessage(), 'bulunamadı');
        }
        $noStoreRejected = false;
        try {
            $userModel->storeUser(['email' => 'subesiz@kampus.test', 'password' => 'Yonetici.2026', 'role_id' => 2, 'first_name' => 'A', 'last_name' => 'B']);
        } catch (RuntimeException $e) {
            $noStoreRejected = str_contains($e->getMessage(), 'bir kırtasiye seçilmelidir');
        }
        $this->assertTrue(
            $invalidStoreRejected && $noStoreRejected && !$userModel->emailExists('gecersiz-sube@kampus.test') && !$userModel->emailExists('subesiz@kampus.test')
        );
    }

    #[TestDox('Kayıt şifreyi kırpıp doğrular: başında/sonunda boşluk olan şifrede API ve model aynı kararı verir (500 değil 422), kırpılmış hali saklanır')]
    public function testPasswordIsTrimmedConsistently(): void
    {
        $userModel = new User();
        $paddedRegistration = (new RegistrationService())->register([
            'first_name' => 'Ada', 'last_name' => 'Kırp', 'email' => 'Kirpma@Kampus.test',
            'password' => " abc12345\t", 'password_confirmation' => 'abc12345 ', 'phone' => '05321234567',
            'university_id' => (string)array_key_first($this->data->universities), 'city' => 'Ankara', 'district' => 'Çankaya',
            'neighborhood' => 'Merkez', 'street' => 'Bir sokak', 'zipcode' => '06100', 'privacy_consent' => '1',
        ]);
        $registrationTrimmed = ($this->data->users[$paddedRegistration['id']]['password'] ?? null) === 'abc12345'
            && $paddedRegistration['email'] === 'kirpma@kampus.test';
        $trimMismatch = [];
        foreach ([' abc1234', 'abc12345 ', "\tabc12345\n", ' 1234567a'] as $i => $padded) {
            $apiAccepts = !Validator::make(['password' => trim($padded)], ['password' => 'required|' . User::PASSWORD_RULE])->fails();
            try {
                $created = $userModel->storeUser(['email' => "bosluk$i@kampus.test", 'password' => $padded, 'role_id' => 3, 'first_name' => 'A', 'last_name' => 'B']);
                $modelAccepts = $this->data->users[$created['id']]['password'] === trim($padded);
            } catch (RuntimeException) {
                $modelAccepts = false;
            }
            if ($apiAccepts !== $modelAccepts) {
                $trimMismatch[] = json_encode($padded);
            }
        }
        $this->assertTrue($trimMismatch === [] && $registrationTrimmed, implode(', ', $trimMismatch));
    }

    #[TestDox('Panelden hesap şifresiz veya zayıf şifreyle açılamaz (sabit ilk şifre yok); düzenlemede kısa şifre reddedilir')]
    public function testWeakPasswordsAreRejected(): void
    {
        $userModel = new User();
        $createdKadmin = $this->createKadmin($userModel);
        $passwordErrors = [];
        foreach (['', '   ', 'kisa1', 'sadeceharf', '12345678', str_repeat('a1', 37)] as $badPassword) {
            try {
                $userModel->storeUser(['email' => 'zayif-sifre@kampus.test', 'password' => $badPassword, 'role_id' => 3, 'first_name' => 'A', 'last_name' => 'B']);
                $passwordErrors[] = 'kabul edildi: ' . strlen($badPassword);
            } catch (RuntimeException) {
            }
        }
        $shortUpdateRejected = false;
        try {
            $userModel->updateUser($createdKadmin['id'], ['password' => 'kisa1', 'store_ids' => [2]]);
        } catch (RuntimeException $e) {
            $shortUpdateRejected = str_contains($e->getMessage(), 'Şifre');
        }
        $this->assertTrue(
            $passwordErrors === [] && !$userModel->emailExists('zayif-sifre@kampus.test') && $shortUpdateRejected &&
            $this->data->users[$createdKadmin['id']]['password'] === 'Yonetici.2026' &&
            !defined(User::class . '::DEFAULT_PASSWORD') &&
            str_contains(self::source('app/Services/RegistrationService.php'), "'required|' . User::PASSWORD_RULE"),
            implode(', ', $passwordErrors)
        );
    }

    #[TestDox('KAdmin güncellemesi şube atamalarını değiştirir; e-posta panelden değişmez')]
    public function testManagerUpdateChangesStoresButNotEmail(): void
    {
        $userModel = new User();
        $createdKadmin = $this->createKadmin($userModel);
        $kadminUpdated = $userModel->updateUser($createdKadmin['id'], ['first_name' => 'Yeni', 'email' => 'TEST-KADMIN@example.test', 'store_ids' => [3]]);
        $emailChangeRejected = false;
        try {
            $userModel->updateUser($createdKadmin['id'], ['email' => 'baska@example.test']);
        } catch (RuntimeException) {
            $emailChangeRejected = true;
        }
        $updatedKadmin = $userModel->find($createdKadmin['id']);
        $this->assertTrue(
            $kadminUpdated && $emailChangeRejected && ($updatedKadmin['first_name'] ?? null) === 'Yeni' &&
            ($updatedKadmin['store_ids'] ?? null) === [3] && $userModel->managerStoreIds($createdKadmin['id']) === [3]
        );
    }

    #[TestDox('Kullanıcı silinince profili kalmaz, bilinmeyen kullanıcı silinmez')]
    public function testDeleteUser(): void
    {
        $userModel = new User();
        $createdKadmin = $this->createKadmin($userModel);
        $userModel->updateUser($createdKadmin['id'], ['first_name' => 'Yeni', 'email' => 'TEST-KADMIN@example.test', 'store_ids' => [2]]);
        $this->assertTrue(
            $userModel->deleteUser($createdKadmin['id']) && $userModel->find($createdKadmin['id']) === null &&
            !$userModel->deleteUser('yok-boyle-kullanici')
        );
    }
}

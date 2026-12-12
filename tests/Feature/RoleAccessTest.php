<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Role;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/** Rol eşleme, kapalı varsayılan (fail-closed) yetki ve kırtasiye atamaları. */
final class RoleAccessTest extends TestCase
{
    #[TestDox('Bilinmeyen Rol Yetkisiz Kalır')]
    public function testUnknownRoleHasNoRole(): void
    {
        $this->assertTrue((new Role())->findBySlug('unknown-role') === null);
    }

    #[TestDox('Öğrenci üniversite seçimi profilinde saklanır')]
    public function testStudentUniversityIsStored(): void
    {
        $userModel = new User();
        $universityUpdated = $userModel->updateUniversity(3, 2);
        $this->assertTrue(
            $universityUpdated && (int)($userModel->find(3)['university_id'] ?? 0) === 2 &&
            !$userModel->updateUniversity(1, 2)
        );
    }

    #[TestDox('Kırtasiye yöneticisi yalnızca atanmış şubeleri seçebilir')]
    public function testManagerSelectsOnlyAssignedStores(): void
    {
        $storeManager = (new User())->storeUser([
            'email'      => 'tek-subeli@kampus.test',
            'password'   => 'Yonetici.2026',
            'role_id'    => 2,
            'first_name' => 'Tek',
            'last_name'  => 'Şubeli',
            'store_ids'  => [2],
        ]);
        Auth::login($storeManager);
        $this->assertTrue(
            Auth::storeIds() === [2]
                && Auth::resolveStoreId(2) === 2
                && Auth::resolveStoreId(1) === null && Auth::resolveStoreId(3) === null
                && Auth::canAdjustStoreStock() && Auth::canAdjustStoreStock(2) && !Auth::canAdjustStoreStock(1)
        );
    }

    #[TestDox('Stok giriş/çıkışı yetkisi tek yerde (StockService → Actor::canAdjustStock): yalnızca atanmış KAdmin; Genel Admin ve üye yapamaz')]
    public function testStockPermissionLivesInOnePlace(): void
    {
        $stockKadmin = new Actor('k1', 'kadmin', [1]);
        $stockAdmin = new Actor('a1', 'admin');
        $stockMember = new Actor('3', 'uye', [1]);
        $stockControllerSrc = self::source('app/Controllers/StockController.php');
        $this->assertTrue(
            $stockKadmin->canAdjustStock(1) && !$stockKadmin->canAdjustStock(2) && !$stockKadmin->canAdjustStock(null) &&
            !$stockAdmin->canAdjustStock(1) && !$stockAdmin->canAdjustStock(null) && !$stockMember->canAdjustStock(1) &&
            substr_count($stockControllerSrc, 'canAdjustStock(') === 0 &&
            substr_count(self::source('app/Services/StockService.php'), 'canAdjustStock(') === 1 &&
            !str_contains($stockControllerSrc, "requireRole('kadmin')") && !str_contains($stockControllerSrc, "requirePermission('stocks')")
        );
    }

    #[TestDox('Bilinmeyen Rol Admin Yetkisi Alamaz')]
    public function testUnknownRoleFallsBackToMember(): void
    {
        Auth::login([
            'id'        => 999,
            'email'     => 'unknown@example.test',
            'role_slug' => 'unknown-role',
            'role_id'   => 1,
        ]);
        $this->assertTrue(Auth::hasRole('uye') && !Auth::isAdmin() && !Auth::hasPermission('admin'));
    }
}

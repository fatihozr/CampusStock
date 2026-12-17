<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\Auth;
use App\Models\Customer;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Genel Admin'in Üyeler sayfası (/customers): sistemdeki bütün hesaplar rolleriyle.
 * Tohum veride Genel Admin, 1 numaralı kırtasiyenin KAdmin'i ve üç öğrenci var.
 */
final class MemberAccountsTest extends TestCase
{
    #[TestDox('Üyeler listesi bütün hesapları getirir: önce öğrenciler (ada göre), sonra KAdmin, en son Genel Admin; KAdmin\'de kırtasiye ve üniversitesi')]
    public function testListsEveryAccountWithRole(): void
    {
        $accounts = (new Customer())->getAllAccounts();
        $manager = $accounts[3];

        $this->assertSame(
            [
                ['Ahmet', 'Ali', 'Zeynep', 'Ayşe', 'Genel'],
                ['uye', 'uye', 'uye', 'kadmin', 'admin'],
                ['Öğrenci', 'Kırtasiye Yöneticisi', 'Genel Admin'],
                true,
                true,
                null,
            ],
            [
                array_column($accounts, 'first_name'),
                array_column($accounts, 'role'),
                array_values(array_unique(array_column($accounts, 'role_label'))),
                $manager['store_names'] !== null,
                $manager['university_name'] !== null,
                $accounts[4]['store_names'],
            ]
        );
    }

    #[TestDox('Rol filtresi ve arama birlikte çalışır; bilinmeyen rol filtrelemez; arama rol adında da yapılır')]
    public function testRoleFilterAndSearch(): void
    {
        $model = new Customer();
        $this->assertSame(
            [3, 1, 1, 5, 1, 1, 0],
            [
                count($model->getAllAccounts(['role' => 'uye'])),
                count($model->getAllAccounts(['role' => 'kadmin'])),
                count($model->getAllAccounts(['role' => 'admin'])),
                count($model->getAllAccounts(['role' => 'hacker'])),
                count($model->getAllAccounts(['search' => 'kadmin@kampus'])),
                count($model->getAllAccounts(['search' => 'genel admin'])),
                count($model->getAllAccounts(['role' => 'uye', 'search' => 'kadmin@kampus'])),
            ]
        );
    }

    #[TestDox('Sayfa: rol filtresi etiketli ve seçili kalır, satırlarda rol rozeti, düğmede "Filtrele"; öğrenci listesi API\'si değişmez')]
    public function testPageRendersRolesAndFilter(): void
    {
        Auth::login(['id' => '1', 'email' => 'admin@kampus.test', 'role_slug' => 'admin']);
        $_GET = ['role' => 'kadmin'];
        ob_start();
        try {
            (new \App\Controllers\CustomerController())->index();
        } finally {
            $html = (string)ob_get_clean();
            $_GET = [];
            Auth::logout();
        }

        $this->assertSame(
            [true, true, true, true, false, 3],
            [
                str_contains($html, '<label for="member-role"'),
                str_contains($html, '<option value="kadmin" selected>Kırtasiye Yöneticisi</option>'),
                str_contains($html, '>Filtrele</button>'),
                str_contains($html, 'kadmin@kampus.test'),
                str_contains($html, 'ali.kaya@itu.edu.tr'),
                count((new Customer())->getAll()),
            ]
        );
    }
}

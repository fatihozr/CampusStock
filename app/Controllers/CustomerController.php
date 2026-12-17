<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Customer;

/**
 * Üyeler: sistemdeki bütün hesaplar (öğrenci, kırtasiye yöneticisi, Genel Admin) rolleriyle.
 * Salt okunur; öğrenciler kendileri kayıt olur, yöneticiler "Yöneticiler & Roller"den eklenir.
 */
final class CustomerController
{
    private Customer $memberModel;

    public function __construct()
    {
        Auth::requireRole('admin');
        $this->memberModel = new Customer();
    }

    public function index(): void
    {
        $search = $_GET['search'] ?? null;
        $role = $_GET['role'] ?? null;
        $filters = [
            'search' => is_string($search) ? $search : null,
            'role'   => is_string($role) && isset(Customer::ACCOUNT_ROLES[$role]) ? $role : null,
        ];

        view('customer.index', [
            'pageTitle' => 'Üyeler',
            'members'   => $this->memberModel->getAllAccounts($filters),
            'roles'     => Customer::ACCOUNT_ROLES,
            'filters'   => $filters,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Customer;

/** Üyeler (öğrenciler) listesi. Salt okunur; üyeler kendileri kayıt olur. */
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
        $filters = ['search' => is_string($search) ? $search : null];

        view('customer.index', [
            'pageTitle' => 'Üyeler',
            'members'   => $this->memberModel->getAll($filters),
            'filters'   => $filters,
        ]);
    }
}

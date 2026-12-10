<?php

namespace App\Controllers;

use App\Models\Customer;
use App\Helpers\Auth;
use Exception;

class CustomerController
{
    private Customer $customerModel;

    public function __construct()
    {
        Auth::requireRole('admin');
        $this->customerModel = new Customer();
    }

    public function index(): void
    {
        $filters = [
            'search'        => $_GET['search'] ?? null,
            'customer_type' => $_GET['type'] ?? null,
            'has_balance'   => isset($_GET['has_balance']) ? (bool)$_GET['has_balance'] : false
        ];

        $customers = $this->customerModel->getAll($filters);

        view('customer.index', [
            'pageTitle' => 'Müşteriler & Cari Hesaplar',
            'customers' => $customers,
            'filters'   => $filters
        ]);
    }

    public function store(): void
    {
        Auth::denyManagementWrite();
        try {
            $this->customerModel->create($_POST);
            $_SESSION['flash_message'] = 'Müşteri başarıyla kaydedildi.';
            $_SESSION['flash_type'] = 'success';
        } catch (Exception $e) {
            $_SESSION['flash_message'] = 'Hata: ' . $e->getMessage();
            $_SESSION['flash_type'] = 'danger';
        }
        redirect('/customers');
    }

    public function handlePayment(): void
    {
        Auth::denyManagementWrite();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);

        if ($customerId && $amount > 0) {
            try {
                $this->customerModel->adjustBalance($customerId, -$amount);
                $_SESSION['flash_message'] = number_format($amount, 2, ',', '.') . ' TL tahsilat kaydedildi.';
                $_SESSION['flash_type'] = 'success';
            } catch (Exception $e) {
                $_SESSION['flash_message'] = 'Hata: ' . $e->getMessage();
                $_SESSION['flash_type'] = 'danger';
            }
        }
        redirect('/customers');
    }
}


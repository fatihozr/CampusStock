<?php

namespace App\Controllers\Api;

use App\Models\Customer;
use App\Models\CashMovement;
use Exception;

class CustomerApiController extends BaseApiController
{
    private Customer $customerModel;

    public function __construct()
    {
        $this->customerModel = new Customer();
    }

    /**
     * GET /api/v1/customers
     */
    public function index(): void
    {
        $this->requireRoleUser('admin');
        $filters = [
            'search'        => $_GET['q'] ?? ($_GET['search'] ?? null),
            'customer_type' => $_GET['type'] ?? ($_GET['customer_type'] ?? null),
            'has_balance'   => isset($_GET['has_balance']) ? filter_var($_GET['has_balance'], FILTER_VALIDATE_BOOLEAN) : false
        ];

        $customers = $this->customerModel->getAll($filters);
        $this->success($customers, 'Müşteriler / Cariler listelendi');
    }

    /**
     * GET /api/v1/customers/{id}
     */
    public function show(?string $id = null): void
    {
        $this->requireRoleUser('admin');
        $customerId = $this->getParamInt($id, 'id');
        if (!$customerId) {
            $this->error('Geçersiz müşteri ID', 400);
        }

        $customer = $this->customerModel->find($customerId);
        if (!$customer) {
            $this->error('Müşteri bulunamadı', 404);
        }

        $this->success($customer, 'Müşteri detayları getirildi');
    }

    /**
     * POST /api/v1/customers
     */
    public function store(): void
    {
        $this->denyManagementWrite();
    }

    /**
     * POST /api/v1/customers/{id}/payment
     * Debt / Veresiye collection payment
     */
    public function payment(?string $id = null): void
    {
        $this->denyManagementWrite();
    }
}


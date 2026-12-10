<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\Customer;

/** Üyeler (öğrenciler) API'si. Salt okunur. */
final class CustomerApiController extends BaseApiController
{
    private Customer $memberModel;

    public function __construct()
    {
        $this->memberModel = new Customer();
    }

    /**
     * GET /api/v1/customers
     */
    public function index(): void
    {
        $this->requireRoleUser('admin');
        $search = $_GET['q'] ?? ($_GET['search'] ?? null);
        $members = $this->memberModel->getAll(['search' => is_string($search) ? $search : null]);
        $this->success($members, 'Üyeler listelendi');
    }

    /**
     * GET /api/v1/customers/{id}
     */
    public function show(?string $id = null): void
    {
        $this->requireRoleUser('admin');
        $memberId = trim((string)($id ?? ($_GET['id'] ?? '')));
        if ($memberId === '') {
            $this->error('Geçersiz üye ID', 400);
        }

        $member = $this->memberModel->find($memberId);
        if (!$member) {
            $this->error('Üye bulunamadı', 404);
        }

        $this->success($member, 'Üye detayları getirildi');
    }
}

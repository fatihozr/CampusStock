<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Validator;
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
        $input = ['q' => $_GET['q'] ?? ($_GET['search'] ?? null)];
        $v = Validator::make($input, ['q' => 'max:100'], ['q' => 'Arama']);
        if ($v->fails()) {
            $this->error('Geçersiz arama', 400, $v->errors());
        }
        $search = trim((string)($input['q'] ?? ''));
        $members = $this->memberModel->getAll(['search' => $search !== '' ? $search : null]);
        $this->success($members, 'Üyeler listelendi');
    }

    /**
     * GET /api/v1/customers/{id}
     */
    public function show(?string $id = null): void
    {
        $this->requireRoleUser('admin');
        $input = ['id' => $id ?? ($_GET['id'] ?? null)];
        $v = Validator::make($input, ['id' => 'required|id'], ['id' => 'Üye ID']);
        if ($v->fails()) {
            $this->error('Geçersiz üye ID', 400, $v->errors());
        }
        $memberId = trim((string)$input['id']);

        $member = $this->memberModel->find($memberId);
        if (!$member) {
            $this->error('Üye bulunamadı', 404);
        }

        $this->success($member, 'Üye detayları getirildi');
    }
}

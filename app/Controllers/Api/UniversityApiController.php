<?php

namespace App\Controllers\Api;

use App\Models\University;
use App\Models\Store;

class UniversityApiController extends BaseApiController
{
    private University $universityModel;
    private Store $storeModel;

    public function __construct()
    {
        $this->universityModel = new University();
        $this->storeModel = new Store();
    }

    /**
     * GET /api/v1/universities
     */
    public function index(): void
    {
        // Oturumu olmayan ziyaretçi: kayıt formunun üniversite listesi (FR-01)
        if ($this->getAuthUser() === null) {
            $this->publicList();
        }

        $user = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $role = strtolower((string)($user['role_slug'] ?? ''));
        if (in_array($role, ['student', 'customer'], true)) $role = 'uye';

        if ($role === 'admin') {
            $onlyActive = isset($_GET['all']) ? false : true;
            $universities = $this->universityModel->getAll($onlyActive);
        } else {
            $universityId = $this->getAllowedUniversityId($user);
            $university = $universityId !== null ? $this->universityModel->find($universityId) : null;
            $universities = $university ? [$university] : [];
        }

        $this->success($universities, 'Üniversite listesi başarıyla getirildi.');
    }

    /**
     * GET /api/v1/universities/{id}
     */
    public function show(mixed $id = null): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $univId = $this->getParamInt($id, 'id');
        if ($univId <= 0) {
            $this->error('Geçersiz üniversite kimliği.', 400);
        }

        $university = $this->universityModel->find($univId);
        if (!$university) {
            $this->error('Üniversite bulunamadı.', 404);
        }
        $this->ensureUniversityAccess($user, $univId);

        $this->success($university, 'Üniversite detayları.');
    }

    /**
     * GET /api/v1/universities/{id}/stores
     */
    public function stores(mixed $id = null): void
    {
        $user = $this->requireRoleUser(['admin', 'kadmin', 'uye']);
        $univId = $this->getParamInt($id, 'id');
        if ($univId <= 0) {
            $this->error('Geçersiz üniversite kimliği.', 400);
        }
        $this->ensureUniversityAccess($user, $univId);

        $stores = $this->storeModel->getAll($univId);
        $this->success($stores, 'Kampüs kırtasiye mağazaları listesi.');
    }

    /**
     * POST /api/v1/universities
     */
    public function store(): void
    {
        $this->denyManagementWrite();
    }

    /**
     * Kayıt formu için herkese açık liste. Yalnızca seçim için gereken id, ad ve il döner;
     * adres ve telefon gibi alanlar oturum açmamış ziyaretçiye verilmez. Ada göre sıralıdır.
     */
    private function publicList(): void
    {
        $list = array_map(static fn(array $u): array => [
            'id'   => (int)$u['id'],
            'name' => (string)$u['name'],
            'city' => (string)$u['city'],
        ], $this->universityModel->getAll(true));

        $collator = class_exists(\Collator::class) ? new \Collator('tr_TR') : null;
        usort($list, static fn(array $a, array $b): int => $collator
            ? $collator->compare($a['name'], $b['name'])
            : strcmp(mb_strtolower($a['name'], 'UTF-8'), mb_strtolower($b['name'], 'UTF-8')));

        $this->success($list, 'Üniversite listesi başarıyla getirildi.');
    }

    private function getAllowedUniversityId(array $user): ?int
    {
        $role = strtolower((string)($user['role_slug'] ?? ''));
        if (in_array($role, ['student', 'customer'], true) || $role === 'uye') {
            return !empty($user['universite_id']) ? (int)$user['universite_id'] : null;
        }

        if ($role === 'kadmin' && !empty($user['kirtasiye_id'])) {
            $store = $this->storeModel->find((int)$user['kirtasiye_id']);
            return !empty($store['university_id']) ? (int)$store['university_id'] : null;
        }

        return null;
    }

    private function ensureUniversityAccess(array $user, int $universityId): void
    {
        if (strtolower((string)($user['role_slug'] ?? '')) === 'admin') {
            return;
        }

        if ($this->getAllowedUniversityId($user) === $universityId) {
            return;
        }

        $this->error('Bu üniversiteyi görüntüleme yetkiniz bulunmamaktadır.', 404);
    }
}

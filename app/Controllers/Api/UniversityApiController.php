<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Actor;
use App\Models\University;
use App\Models\Store;
use App\Services\CatalogService;
use App\Services\StoreAccessService;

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
        $visibleIds = (new StoreAccessService($this->storeModel))->visibleUniversityIds($this->actor($user));
        $universities = $visibleIds === null
            ? $this->universityModel->getAll()
            : array_values(array_filter(
                $this->universityModel->getAll(),
                fn (array $university): bool => in_array((int)$university['id'], $visibleIds, true)
            ));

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

        // Görünür üniversitede de KAdmin yalnızca atandığı kırtasiyeleri görür (/stores ile aynı süzgeç).
        $stores = (new StoreAccessService($this->storeModel))->visibleStores($this->actor($user), $univId);
        $this->success($stores, 'Kampüs kırtasiye mağazaları listesi.');
    }

    /**
     * POST /api/v1/universities (yalnızca Genel Admin)
     */
    public function store(): void
    {
        $body = $this->getJsonBody();
        $this->catalogWrite(
            fn (CatalogService $catalog, Actor $actor): array => $catalog->createUniversity($actor, $body),
            'Üniversite eklendi.',
            201
        );
    }

    /**
     * PUT /api/v1/universities/{id} (yalnızca Genel Admin)
     */
    public function update(mixed $id = null): void
    {
        $this->requireAuthUser(); // oturumsuz istek, kimlik geçersiz olsa da 401 alır
        $universityId = $this->requirePathId($id, 'Geçersiz üniversite kimliği.');
        $body = $this->getJsonBody();
        $this->catalogWrite(
            fn (CatalogService $catalog, Actor $actor): array => $catalog->updateUniversity($actor, $universityId, $body),
            'Üniversite güncellendi.'
        );
    }

    /**
     * DELETE /api/v1/universities/{id} (yalnızca Genel Admin; kırtasiyesi veya öğrencisi varsa 409)
     */
    public function destroy(mixed $id = null): void
    {
        $this->requireAuthUser();
        $universityId = $this->requirePathId($id, 'Geçersiz üniversite kimliği.');
        $this->catalogWrite(
            function (CatalogService $catalog, Actor $actor) use ($universityId): array {
                $catalog->deleteUniversity($actor, $universityId);
                return ['id' => $universityId];
            },
            'Üniversite silindi.'
        );
    }

    /**
     * Kayıt formu için herkese açık liste. Yalnızca seçim için gereken id, ad ve il döner;
     * adres ve telefon gibi alanlar oturum açmamış ziyaretçiye verilmez. Ada göre sıralıdır.
     */
    private function publicList(): void
    {
        $list = array_map(static fn (array $u): array => [
            'id'   => (int)$u['id'],
            'name' => (string)$u['name'],
            'city' => (string)$u['city'],
        ], $this->universityModel->getAll());

        $collator = class_exists(\Collator::class) ? new \Collator('tr_TR') : null;
        usort($list, static fn (array $a, array $b): int => $collator
            ? $collator->compare($a['name'], $b['name'])
            : strcmp(mb_strtolower($a['name'], 'UTF-8'), mb_strtolower($b['name'], 'UTF-8')));

        $this->success($list, 'Üniversite listesi başarıyla getirildi.');
    }

    private function ensureUniversityAccess(array $user, int $universityId): void
    {
        if (!(new StoreAccessService($this->storeModel))->canViewUniversity($this->actor($user), $universityId)) {
            $this->error('Bu üniversiteyi görüntüleme yetkiniz bulunmamaktadır.', 404);
        }
    }
}

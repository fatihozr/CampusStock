<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\University;
use App\Models\Store;
use App\Services\CatalogService;

class StoreController
{
    use HandlesCatalogWrites;

    private University $universityModel;
    private Store $storeModel;

    public function __construct()
    {
        Auth::requireRole('admin');
        $this->universityModel = new University();
        $this->storeModel = new Store();
    }

    public function index(): void
    {
        view('stores.index', [
            'pageTitle'    => 'Üniversiteler & Kırtasiye Şubeleri',
            'universities' => $this->universityModel->getAll(),
            'stores'       => $this->storeModel->getAll(),
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'flashError'   => $_SESSION['flash_error'] ?? null,
        ]);

        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
    }

    /** POST /universities/store */
    public function storeUniversity(): void
    {
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor): array => $catalog->createUniversity($actor, $_POST),
            'Yeni üniversite eklendi.',
            '/stores'
        );
    }

    /** POST /universities/update */
    public function updateUniversity(): void
    {
        $id = self::postedId();
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor): array => $catalog->updateUniversity($actor, $id, $_POST),
            'Üniversite bilgileri güncellendi.',
            '/stores'
        );
    }

    /** POST /stores/store */
    public function storeBranch(): void
    {
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor): array => $catalog->createStore($actor, $_POST),
            'Yeni kırtasiye şubesi eklendi.',
            '/stores'
        );
    }

    /** POST /stores/update */
    public function updateBranch(): void
    {
        $id = self::postedId();
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor): array => $catalog->updateStore($actor, $id, $_POST),
            'Kırtasiye bilgileri güncellendi.',
            '/stores'
        );
    }

    /** POST /universities/delete: kırtasiyesi veya öğrencisi olan üniversite silinmez. */
    public function deleteUniversity(): void
    {
        $id = self::postedId();
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor) => $catalog->deleteUniversity($actor, $id),
            'Üniversite silindi.',
            '/stores'
        );
    }

    /** POST /stores/delete: stoğu, siparişi veya yöneticisi olan kırtasiye silinmez. */
    public function deleteBranch(): void
    {
        $id = self::postedId();
        $this->runCatalogWrite(
            fn (CatalogService $catalog, ?Actor $actor) => $catalog->deleteStore($actor, $id),
            'Kırtasiye silindi.',
            '/stores'
        );
    }
}

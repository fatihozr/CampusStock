<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Auth;
use App\Repositories\Repositories;
use App\Repositories\StockMovementFilter;
use App\Repositories\StockMovementRepository;
use RuntimeException;

/**
 * Stok hareketleri. Stok miktarı yalnızca buradan kaydedilen hareketle değişir.
 * Veri erişimi StockMovementRepository'dedir.
 */
class StockMovement
{
    /** stok_hareket.hareket_tipi değerleri; record() hareketi bunlardan birine çevirir. */
    public const TYPES = ['Giriş', 'Satış', 'İade', 'İptal', 'Düzeltme'];

    private StockMovementRepository $repository;

    public function __construct(?StockMovementRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::stockMovements();
    }

    public function getRecent(int $limit = 10, ?int $storeId = null): array
    {
        return $this->repository->findAll(null, $storeId, $limit);
    }

    /**
     * @param array{product_id?: int, store_id?: int, limit?: int} $filters
     */
    public function getAll(array $filters = []): array
    {
        return $this->repository->findAll(
            !empty($filters['product_id']) ? (int)$filters['product_id'] : null,
            array_key_exists('store_id', $filters) ? (int)$filters['store_id'] : null,
            !empty($filters['limit']) ? (int)$filters['limit'] : null
        );
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function findPage(StockMovementFilter $filter, int $limit, int $offset): array
    {
        return $this->repository->findPage($filter, $limit, $offset);
    }

    /**
     * Hareket türünü ve miktarın işaretini belirleyip kaydeder.
     *
     * @param array{product_id?: int, store_id?: int, movement_type?: string, quantity?: int|float, notes?: string, reference_type?: string, reference_id?: string|null, user_id?: string|null} $data
     */
    public function record(array $data): int
    {
        $movementType = strtolower(trim((string)($data['movement_type'] ?? 'giris')));
        $referenceType = strtolower(trim((string)($data['reference_type'] ?? '')));
        $quantity = (int)round((float)($data['quantity'] ?? 0));
        if ($quantity === 0) {
            throw new RuntimeException('Stok hareketi miktarı sıfır olamaz.');
        }

        if (in_array($movementType, ['sale', 'out', 'cikis', 'satış', 'satis'], true)) {
            $movementType = 'Satış';
            $quantity = -abs($quantity);
        } elseif (in_array($movementType, ['sale_return', 'return', 'iade'], true)) {
            $movementType = 'İade';
            $quantity = abs($quantity);
        } elseif (
            in_array($movementType, ['cancel', 'cancellation', 'iptal'], true) ||
            in_array($referenceType, ['cancel', 'order_rollback'], true)
        ) {
            $movementType = 'İptal';
            $quantity = abs($quantity);
        } elseif (in_array($movementType, ['adjustment', 'adjust', 'düzeltme', 'duzeltme'], true)) {
            $movementType = 'Düzeltme';
        } else {
            $movementType = 'Giriş';
            $quantity = abs($quantity);
        }

        $notes = trim((string)($data['notes'] ?? ''));
        if ($movementType === 'Düzeltme' && $notes === '') {
            $notes = 'Stok düzeltmesi';
        }

        $storeId = (int)($data['store_id'] ?? 0);
        if ($storeId <= 0) {
            throw new RuntimeException('Stok hareketi için geçerli bir kırtasiye şubesi bulunamadı.');
        }

        $userId = $data['user_id'] ?? Auth::user()['id'] ?? null;
        $referenceId = $data['reference_id'] ?? null;

        return $this->repository->record(
            (int)($data['product_id'] ?? 0),
            $storeId,
            $quantity,
            $movementType,
            $notes,
            $referenceType,
            $referenceId !== null ? (string)$referenceId : null,
            is_string($userId) ? $userId : null
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Stok hareketi (stok_hareket; alt tipleri siparis_hareket ve admin_hareket) veri erişimi.
 *
 * Hareket satırı: id, product_id, product_name, store_id, store_name, movement_type,
 * quantity (işaretli), notes, created_at. Ürün veya kırtasiye adı bulunamazsa product_name/store_name null olur.
 */
interface StockMovementRepository
{
    /** @return list<array<string, mixed>> en yeni önce */
    public function findAll(?int $productId = null, ?int $storeId = null, ?int $limit = null): array;

    /**
     * Süzülmüş hareketlerden bir sayfa, en yeni önce; total süzgece uyan bütün hareketlerin sayısıdır.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function findPage(StockMovementFilter $filter, int $limit, int $offset): array;

    /**
     * Hareketi kaydeder; stok miktarı aynı işlemde değişir. Stok satırı olmayan üründe
     * veya miktar sıfırın altına düşecekse hata verir.
     *
     * @param string $movementType Giriş, Satış, İade, İptal veya Düzeltme
     * @param string $referenceType order, cancel ve order_rollback sipariş hareketidir; diğerleri yönetici hareketi
     * @return int hareket kimliği
     */
    public function record(
        int $productId,
        int $storeId,
        int $quantity,
        string $movementType,
        string $notes,
        string $referenceType,
        ?string $referenceId,
        ?string $userId
    ): int;
}

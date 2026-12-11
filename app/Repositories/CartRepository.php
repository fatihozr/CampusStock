<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Öğrenci sepeti (sepet, sepet_urun) veri erişimi. Bir öğrencinin her kırtasiye için ayrı
 * sepeti vardır; satırlar kırtasiye × ürün adedidir.
 */
interface CartRepository
{
    /**
     * @return array{cart_id: int|null, quantities: array<int, int>} ürün kimliği => adet (yalnızca adedi pozitif satırlar)
     */
    public function find(string $userId, int $storeId): array;

    /** Sepet yoksa açar; satırın adedini yazar (adet > 0). */
    public function setQuantity(string $userId, int $storeId, int $productId, int $quantity): void;

    public function removeItem(string $userId, int $storeId, int $productId): void;

    public function clear(string $userId, int $storeId): void;
}

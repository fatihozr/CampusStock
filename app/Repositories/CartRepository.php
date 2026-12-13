<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Öğrenci sepeti (sepet, sepet_urun) veri erişimi. Öğrencinin tek sepeti vardır
 * (sepet.kullanici_id tekildir); satırlar kırtasiye × ürün adedidir, böylece aynı sepette
 * birden fazla kırtasiyenin ürünü bulunabilir.
 */
interface CartRepository
{
    /**
     * Sepetin bütün satırları, kırtasiyeye göre gruplu.
     *
     * @return array{cart_id: int|null, quantities: array<int, array<int, int>>} kırtasiye kimliği => (ürün kimliği => adet); yalnızca adedi pozitif satırlar
     */
    public function findAll(string $userId): array;

    /** Sepet yoksa açar; satırın adedini yazar (adet > 0). */
    public function setQuantity(string $userId, int $storeId, int $productId, int $quantity): void;

    public function removeItem(string $userId, int $storeId, int $productId): void;
}

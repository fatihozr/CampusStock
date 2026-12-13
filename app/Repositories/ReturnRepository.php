<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * İade talebi (iade) veri erişimi. Bir iade, bir siparişteki ürün satırının tamamını kapsar.
 *
 * İade satırı (findAll): id, order_id, product_id, store_id, product_name, customer_name,
 * reason, return_amount, status, created_at.
 */
interface ReturnRepository
{
    /** @return list<array<string, mixed>> en yeni önce; $storeId verilirse yalnızca o kırtasiyenin siparişlerine ait */
    public function findAll(?int $storeId = null): array;

    /** @return array{id: int, order_id: int, product_id: int, store_id: int|null, status: string|null}|null */
    public function find(int $id): ?array;

    /**
     * Yanıt bekleyen ("Talep edildi") iade sayısı, kırtasiyeye göre. Yalnızca bekleyen iadeler ve
     * onların siparişleri okunur.
     *
     * @return array<int, int> kırtasiye kimliği => sayı; bekleyen iadesi olmayan kırtasiye yer almaz
     */
    public function pendingCountsByStore(): array;

    /**
     * @param list<int> $orderIds
     * @return array<int, array<int, string>> [sipariş id][ürün id] => durum
     */
    public function statusesForOrders(array $orderIds): array;

    /**
     * Talebi oluşturur ("Talep edildi"); tutar sipariş satırından hesaplanır. Veritabanı
     * sahiplik, teslim durumu ve tekrar kurallarını kilit altında yeniden uygular.
     *
     * @return int iade kimliği
     */
    public function create(string $studentId, int $orderId, int $productId, string $reason): int;

    /**
     * Onaylar: durum "Onaylandı" olur ve satırın tamamı stoğa geri eklenir (tek işlemde).
     *
     * @param string|null $managerId KAdmin kimliği; Genel Admin için null
     */
    public function approve(int $id, ?string $managerId): void;

    /** Reddeder; yalnızca durum hâlâ "Talep edildi" ise değişir. */
    public function reject(int $id): bool;
}

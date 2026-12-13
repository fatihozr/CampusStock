<?php

declare(strict_types=1);

namespace App\Models;

use App\Repositories\Repositories;
use App\Repositories\ReturnRepository;

/**
 * İade talepleri. Bir iade, bir siparişteki ürün satırının tamamını kapsar. Kurallar
 * ReturnService'tedir; veri erişimi ReturnRepository'dedir (oluşturma ve onay atomiktir).
 */
class ReturnRequest
{
    private ReturnRepository $repository;

    public function __construct(?ReturnRepository $repository = null)
    {
        $this->repository = $repository ?? Repositories::returns();
    }

    /** @return list<array<string, mixed>> */
    public function getAll(?int $storeId = null): array
    {
        return array_map(
            static fn (array $r): array => ['order_no' => Order::orderNo((int)$r['order_id'])] + $r,
            $this->repository->findAll($storeId)
        );
    }

    /** @return array<int, int> kırtasiye kimliği => yanıt bekleyen iade sayısı */
    public function pendingCountsByStore(): array
    {
        return $this->repository->pendingCountsByStore();
    }

    /** @return array{id:int, order_id:int, product_id:int, store_id:int|null, status:string|null}|null */
    public function findById(int $id): ?array
    {
        return $this->repository->find($id);
    }

    /**
     * Siparişlerdeki iade durumları: [sipariş id][ürün id] => durum.
     *
     * @param list<int> $orderIds
     * @return array<int, array<int, string>>
     */
    public function statusesForOrders(array $orderIds): array
    {
        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds), fn (int $id): bool => $id > 0)));
        return $orderIds === [] ? [] : $this->repository->statusesForOrders($orderIds);
    }

    public function existsForItem(int $orderId, int $productId): bool
    {
        return isset($this->statusesForOrders([$orderId])[$orderId][$productId]);
    }

    /**
     * Talep oluşturur. Kurallar ReturnService'te önceden kontrol edilir; veritabanı aynı
     * kuralları kilit altında yeniden uygular ve tutarı sipariş satırından hesaplar.
     *
     * @param array{student_id: string, order_id: int, product_id: int, reason: string} $data
     */
    public function create(array $data): int
    {
        return $this->repository->create(
            (string)$data['student_id'],
            (int)$data['order_id'],
            (int)$data['product_id'],
            (string)$data['reason']
        );
    }

    /**
     * Onaylar: durum "Onaylandı" olur ve satırın tamamı stoğa geri eklenir (tek işlemde).
     *
     * @param string|null $managerId KAdmin kimliği; Genel Admin için null
     */
    public function approve(int $id, ?string $managerId): void
    {
        $this->repository->approve($id, $managerId);
    }

    /** Reddeder; yalnızca durum hâlâ "Talep edildi" ise değişir. Stoğa dokunmaz. */
    public function reject(int $id): bool
    {
        return $this->repository->reject($id);
    }
}

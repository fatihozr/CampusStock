<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Helpers\Actor;
use App\Models\Order;
use App\Models\ReturnRequest;
use DomainException;

/**
 * Sipariş bazlı iade kuralları.
 * - Öğrenci yalnızca kendi, teslim edilmiş siparişindeki bir ürün satırı için talep açar.
 * - İade satırın tamamını kapsar; aynı satır için ikinci talep açılamaz.
 * - KAdmin yalnızca atandığı kırtasiyenin talebini onaylar/reddeder; Genel Admin hepsini.
 * - Onayda stok geri eklenir (Supabase'de 007 RPC'siyle tek işlemde).
 *
 * DomainException mesajları kullanıcıya gösterilebilir.
 */
final class ReturnService
{
    public const REASON_MAX_LENGTH = 500;

    private ?Order $orders;

    public function __construct(
        private readonly ReturnRequest $returns = new ReturnRequest(),
        ?Order $orders = null
    ) {
        $this->orders = $orders;
    }

    public function createRequest(Actor $actor, int $orderId, int $productId, string $reason): int
    {
        if (!$actor->isStudent()) {
            throw new DomainException('İade talebini yalnızca öğrenciler açabilir.', 403);
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > self::REASON_MAX_LENGTH) {
            throw new DomainException('İade nedeni 1-' . self::REASON_MAX_LENGTH . ' karakter olmalıdır.', 422);
        }

        $order = $orderId > 0 ? $this->orders()->findById($orderId) : null;
        // Başkasının siparişi "bulunamadı" olarak döner; siparişin varlığı sızdırılmaz.
        if (!$order || (string)($order['student_id'] ?? '') !== $actor->id) {
            throw new DomainException('Sipariş bulunamadı.', 404);
        }
        if (OrderStatus::tryFrom((string)($order['order_status'] ?? '')) !== OrderStatus::Delivered) {
            throw new DomainException('Yalnızca teslim edilmiş siparişler için iade talebi açılabilir.', 422);
        }

        $item = null;
        foreach ($order['items'] ?? [] as $candidate) {
            if ((int)($candidate['product_id'] ?? 0) === $productId) {
                $item = $candidate;
                break;
            }
        }
        if ($item === null) {
            throw new DomainException('Ürün bu siparişte bulunamadı.', 404);
        }
        if ($this->returns->existsForItem($orderId, $productId)) {
            throw new DomainException('Bu ürün için zaten bir iade talebi var.', 422);
        }

        return $this->returns->create([
            'student_id'    => $actor->id,
            'order_id'      => $orderId,
            'product_id'    => $productId,
            'store_id'      => (int)($order['store_id'] ?? 0),
            'quantity'      => (int)($item['quantity'] ?? 0),
            'unit_price'    => (float)($item['unit_price'] ?? 0),
            'product_name'  => $item['product_name'] ?? null,
            'customer_name' => $order['student_full_name'] ?? null,
            'reason'        => $reason,
        ]);
    }

    /** Panelden gelen karar: yalnızca Onaylandı veya Reddedildi kabul edilir. */
    public function decide(Actor $actor, int $returnId, string $decision): ReturnStatus
    {
        $target = ReturnStatus::tryFrom($decision);
        match ($target) {
            ReturnStatus::Approved => $this->approve($actor, $returnId),
            ReturnStatus::Rejected => $this->reject($actor, $returnId),
            default => throw new DomainException('Geçersiz iade kararı.', 422),
        };
        return $target;
    }

    public function approve(Actor $actor, int $returnId): void
    {
        $this->authorizedPendingReturn($actor, $returnId);
        $this->returns->approve($returnId, $actor->managerIdForRpc());
    }

    public function reject(Actor $actor, int $returnId): void
    {
        $this->authorizedPendingReturn($actor, $returnId);
        if (!$this->returns->reject($returnId)) {
            throw new DomainException('Bu iade talebi artık reddedilemez.', 422);
        }
    }

    /**
     * Öğrencinin siparişlerindeki iade durumları: [sipariş id][ürün id] => durum.
     *
     * @param list<array<string, mixed>> $orders öğrencinin kendi siparişleri
     * @return array<int, array<int, string>>
     */
    public function statusesForOrders(array $orders): array
    {
        return $this->returns->statusesForOrders(array_map(fn(array $o): int => (int)($o['id'] ?? 0), $orders));
    }

    private function authorizedPendingReturn(Actor $actor, int $returnId): array
    {
        $return = $returnId > 0 ? $this->returns->findById($returnId) : null;
        if (!$actor->hasPermission('order_management')) {
            throw new DomainException('İade kararı verme yetkiniz yok.', 403);
        }
        if (!$return || !$actor->canManageOrders($return['store_id'])) {
            throw new DomainException('İade talebi bulunamadı.', 404);
        }
        if ($return['status'] !== ReturnStatus::Requested->value) {
            throw new DomainException('Bu iade talebi zaten "' . $return['status'] . '" durumunda.', 422);
        }
        return $return;
    }

    private function orders(): Order
    {
        return $this->orders ??= new Order();
    }
}

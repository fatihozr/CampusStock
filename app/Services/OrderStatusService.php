<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Helpers\Actor;
use App\Models\Order;
use DomainException;

/**
 * Sipariş durum geçişleri. Yetki Actor::canManageOrders'tadır: KAdmin yalnızca atandığı kırtasiyenin
 * siparişini, Genel Admin hepsini değiştirir; öğrenci hiçbirini. Geçişler OrderStatus::allowedNext() ile sınırlıdır (ör. Teslim edildi son durumdur).
 * Supabase'de 007 RPC'si aynı kuralları kilit altında yeniden uygular; iptalde stok geri eklenir.
 *
 * DomainException mesajları kullanıcıya gösterilebilir.
 */
final class OrderStatusService
{
    private ?Order $orders;

    public function __construct(?Order $orders = null)
    {
        $this->orders = $orders;
    }

    public function changeStatus(Actor $actor, int $orderId, string $newStatus): OrderStatus
    {
        if (!$actor->hasPermission('order_management')) {
            throw new DomainException('Sipariş durumunu değiştirme yetkiniz yok.', 403);
        }
        $next = OrderStatus::tryFrom($newStatus);
        if ($next === null) {
            throw new DomainException('Geçersiz sipariş durumu.', 422);
        }

        $order = $orderId > 0 ? $this->orders()->findById($orderId) : null;
        if (!$order || !$actor->canManageOrders(isset($order['store_id']) ? (int)$order['store_id'] : null)) {
            throw new DomainException('Sipariş bulunamadı.', 404);
        }

        $current = OrderStatus::tryFrom((string)($order['order_status'] ?? ''));
        if ($current === null) {
            throw new DomainException('Siparişin mevcut durumu tanınmıyor.', 422);
        }
        if (!$current->canTransitionTo($next)) {
            throw new DomainException(sprintf('Sipariş durumu "%s" iken "%s" yapılamaz.', $current->value, $next->value), 422);
        }

        // Gel-Al siparişinin kargo kaydı yoktur; kargoya verilemez (K2).
        if ($next === OrderStatus::Shipped && ($order['delivery_type'] ?? null) !== DeliveryType::Shipping->value) {
            throw new DomainException('Gel-Al siparişi kargoya verilemez.', 422);
        }

        $this->orders()->changeStatus($orderId, $next, $actor->managerIdForRpc());
        return $next;
    }

    private function orders(): Order
    {
        return $this->orders ??= new Order();
    }
}

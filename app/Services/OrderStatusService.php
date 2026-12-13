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
 * Gel-Al siparişi yalnızca öğrencinin teslim koduyla (PickupCode) teslim edilir: kasada kodu
 * soran kırtasiye, siparişi doğru kişiye verdiğinden emin olur.
 *
 * DomainException mesajları kullanıcıya gösterilebilir.
 */
final class OrderStatusService
{
    public const PICKUP_CODE_MAX_LENGTH = 30;

    private ?Order $orders;

    public function __construct(?Order $orders = null)
    {
        $this->orders = $orders;
    }

    public function changeStatus(Actor $actor, int $orderId, string $newStatus): OrderStatus
    {
        $this->requirePermission($actor);
        $next = OrderStatus::tryFrom($newStatus);
        if ($next === null) {
            throw new DomainException('Geçersiz sipariş durumu.', 422);
        }

        $order = $orderId > 0 ? $this->orders()->findById($orderId) : null;
        if (!$order || !$actor->canManageOrders(isset($order['store_id']) ? (int)$order['store_id'] : null)) {
            throw new DomainException('Sipariş bulunamadı.', 404);
        }
        if ($next === OrderStatus::Delivered && self::isPickup($order)) {
            throw new DomainException('Gel-Al siparişi öğrencinin teslim koduyla teslim edilir (Siparişler > Teslim kodu).', 422);
        }

        return $this->transition($actor, $order, $next);
    }

    /**
     * Teslim koduna ait Gel-Al siparişi (durumu ne olursa olsun; ekranda teslim edilip edilmediği görünür).
     * Kod yanlışsa ya da sipariş KAdmin'in kırtasiyesine ait değilse 404: başka kırtasiyenin siparişi
     * olup olmadığı da söylenmez.
     *
     * @return array<string, mixed>
     */
    public function findPickup(Actor $actor, string $code): array
    {
        $this->requirePermission($actor);
        $code = trim($code);
        if ($code === '') {
            throw new DomainException('Teslim kodunu girin.', 422);
        }
        if (mb_strlen($code) > self::PICKUP_CODE_MAX_LENGTH) {
            throw new DomainException('Teslim kodu en fazla ' . self::PICKUP_CODE_MAX_LENGTH . ' karakter olabilir.', 422);
        }

        $order = $this->orders()->findByPickupCode($code);
        if ($order === null || !$actor->canManageOrders(isset($order['store_id']) ? (int)$order['store_id'] : null)) {
            throw new DomainException('Bu teslim koduna ait bir Gel-Al siparişi bulunamadı.', 404);
        }
        return $order;
    }

    /**
     * Teslim koduyla Gel-Al siparişini "Teslim edildi" yapar; teslimde ödenecekse ödeme "Ödendi" olur (013).
     *
     * @return array<string, mixed> siparişin teslimden önceki hâli
     */
    public function deliverPickup(Actor $actor, string $code): array
    {
        $order = $this->findPickup($actor, $code);
        $this->transition($actor, $order, OrderStatus::Delivered);
        return $order;
    }

    /** @param array<string, mixed> $order */
    private function transition(Actor $actor, array $order, OrderStatus $next): OrderStatus
    {
        $current = OrderStatus::tryFrom((string)($order['order_status'] ?? ''));
        if ($current === null) {
            throw new DomainException('Siparişin mevcut durumu tanınmıyor.', 422);
        }
        if (!$current->canTransitionTo($next)) {
            throw new DomainException(sprintf('Sipariş durumu "%s" iken "%s" yapılamaz.', $current->value, $next->value), 422);
        }

        // Gel-Al siparişinin kargo kaydı yoktur; kargoya verilemez (K2).
        if ($next === OrderStatus::Shipped && self::isPickup($order)) {
            throw new DomainException('Gel-Al siparişi kargoya verilemez.', 422);
        }

        $this->orders()->changeStatus((int)$order['id'], $next, $actor->managerIdForRpc());
        return $next;
    }

    private function requirePermission(Actor $actor): void
    {
        if (!$actor->hasPermission('order_management')) {
            throw new DomainException('Sipariş durumunu değiştirme yetkiniz yok.', 403);
        }
    }

    /** @param array<string, mixed> $order */
    private static function isPickup(array $order): bool
    {
        return ($order['delivery_type'] ?? null) !== DeliveryType::Shipping->value;
    }

    private function orders(): Order
    {
        return $this->orders ??= new Order();
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\ShippingCarrier;
use App\Config\App;
use DateTimeImmutable;
use DateTimeZone;
use App\Helpers\Actor;
use App\Models\Order;
use DomainException;

/**
 * Sipariş durum geçişleri. Yetki Actor::canManageOrders'tadır: KAdmin yalnızca atandığı kırtasiyenin
 * siparişini, Genel Admin hepsini değiştirir; öğrenci hiçbirini. Geçişler OrderStatus::allowedNext() ile sınırlıdır (ör. Teslim edildi son durumdur).
 * Supabase'de 007 RPC'si aynı kuralları kilit altında yeniden uygular; iptalde stok geri eklenir.
 *
 * Gel-Al siparişi yalnızca öğrencinin teslim koduyla (PickupCode) teslim edilir: kasada kodu
 * soran kırtasiye, siparişi doğru kişiye verdiğinden emin olur. Kargolu sipariş yalnızca kargo
 * firması ve takip numarasıyla kargoya verilir (ship; Supabase 018 aynı kuralı uygular).
 *
 * DomainException mesajları kullanıcıya gösterilebilir.
 */
final class OrderStatusService
{
    public const PICKUP_CODE_MAX_LENGTH = 30;
    /** Tahmini teslim en fazla bu kadar gün sonrası olabilir (018 ile aynı). */
    public const MAX_DELIVERY_DAYS = 60;

    /** Kargo formunun ilk denetimi (Validator, controller'da): tür ve uzunluk. Biçim ve liste kuralı validateShipment'tadır. */
    public const SHIPMENT_RULES = ['carrier' => 'required|max:30', 'tracking_no' => 'required|max:30', 'estimated_delivery' => 'max:10'];
    public const SHIPMENT_LABELS = ['carrier' => 'Kargo firması', 'tracking_no' => 'Takip numarası', 'estimated_delivery' => 'Tahmini teslim'];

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
        $reason = self::statusFormRejection($order, $next);
        if ($reason !== null) {
            throw new DomainException($reason, 422);
        }

        return $this->transition($actor, $order, $next);
    }

    /**
     * Sipariş detayındaki seçenekler: durum formunda sunulacak geçişler, Gel-Al siparişi teslim kodunu mu
     * bekliyor, kargolu sipariş kargoya verilebilir mi. Kurallar changeStatus ve ship ile aynıdır.
     *
     * @param array<string, mixed> $order
     * @return array{nextStatuses: list<OrderStatus>, awaitsPickup: bool, canShip: bool}
     */
    public function panelOptions(array $order): array
    {
        $current = OrderStatus::tryFrom((string)($order['order_status'] ?? ''));
        $allowed = $current?->allowedNext() ?? [];
        return [
            'nextStatuses' => array_values(array_filter($allowed, static fn (OrderStatus $next): bool => self::statusFormRejection($order, $next) === null)),
            'awaitsPickup' => self::isPickup($order) && in_array(OrderStatus::Delivered, $allowed, true),
            'canShip'      => !self::isPickup($order) && in_array(OrderStatus::Shipped, $allowed, true),
        ];
    }

    /**
     * Durum formundan (ve PUT .../status'tan) yapılamayan geçişin nedeni; yapılabiliyorsa null.
     * Gel-Al teslimi koda, kargoya verme kargo bilgisine bağlıdır; kargolu sipariş kargoya verilmeden
     * teslim edilemez (018 aynı kuralı veritabanında uygular).
     *
     * @param array<string, mixed> $order
     */
    private static function statusFormRejection(array $order, OrderStatus $next): ?string
    {
        $pickup = self::isPickup($order);
        return match (true) {
            $next === OrderStatus::Delivered && $pickup
                => 'Gel-Al siparişi öğrencinin teslim koduyla teslim edilir (Siparişler > Teslim kodu).',
            $next === OrderStatus::Shipped && !$pickup
                => 'Sipariş kargo firması ve takip numarasıyla kargoya verilir.',
            $next === OrderStatus::Delivered && ($order['order_status'] ?? null) !== OrderStatus::Shipped->value
                => 'Kargolu sipariş önce kargoya verilir, sonra teslim edilir.',
            default => null,
        };
    }

    /**
     * Kargolu siparişi kargo bilgisiyle "Kargoya verildi" yapar. Girdi: carrier (ShippingCarrier değeri),
     * tracking_no (5-30 harf, rakam, tire; büyük harfe çevrilir), estimated_delivery (boş ya da Y-m-d,
     * bugünden MAX_DELIVERY_DAYS gün sonrasına kadar). Alan hatalarında InvalidInput (422).
     *
     * @param array<string, mixed> $input
     * @return array{carrier: string, tracking_no: string, estimated_delivery: ?string}
     */
    public function ship(Actor $actor, int $orderId, array $input): array
    {
        $this->requirePermission($actor);
        $order = $orderId > 0 ? $this->orders()->findById($orderId) : null;
        if (!$order || !$actor->canManageOrders(isset($order['store_id']) ? (int)$order['store_id'] : null)) {
            throw new DomainException('Sipariş bulunamadı.', 404);
        }
        // Önce siparişin kargoya verilebilir olduğu, sonra alanlar: Gel-Al siparişine alan hatası dönmez.
        $this->assertTransition($order, OrderStatus::Shipped);
        $shipment = self::validateShipment($input);

        $this->orders()->ship($orderId, $shipment['carrier'], $shipment['tracking_no'], $shipment['estimated_delivery'], $actor->managerIdForRpc());
        return $shipment;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{carrier: string, tracking_no: string, estimated_delivery: ?string}
     */
    private static function validateShipment(array $input): array
    {
        $errors = [];
        $carrier = is_string($input['carrier'] ?? null) ? ShippingCarrier::tryFrom($input['carrier']) : null;
        if ($carrier === null) {
            $errors['carrier'] = 'Listeden bir kargo firması seçin.';
        }
        $tracking = is_string($input['tracking_no'] ?? null) ? strtoupper(trim($input['tracking_no'])) : '';
        if (preg_match('/^[A-Z0-9-]{5,30}$/', $tracking) !== 1) {
            $errors['tracking_no'] = 'Takip numarası 5-30 karakter olmalı; yalnızca harf, rakam ve tire içerebilir.';
        }
        $rawDate = $input['estimated_delivery'] ?? null;
        $date = null;
        if ($rawDate !== null && $rawDate !== '') {
            $timezone = new DateTimeZone(App::TIMEZONE);
            $parsed = is_string($rawDate) ? DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate, $timezone) : false;
            $today = new DateTimeImmutable('today', $timezone);
            if ($parsed === false || $parsed->format('Y-m-d') !== $rawDate) {
                $errors['estimated_delivery'] = 'Tahmini teslim tarihi YYYY-AA-GG biçiminde geçerli bir tarih olmalıdır.';
            } elseif ($parsed < $today || $parsed > $today->modify('+' . self::MAX_DELIVERY_DAYS . ' days')) {
                $errors['estimated_delivery'] = 'Tahmini teslim tarihi bugünden önce veya ' . self::MAX_DELIVERY_DAYS . ' günden sonra olamaz.';
            } else {
                $date = $rawDate;
            }
        }
        if ($errors !== []) {
            throw new InvalidInput($errors);
        }
        return ['carrier' => $carrier->value, 'tracking_no' => $tracking, 'estimated_delivery' => $date];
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
        $this->requirePickupAccess($actor);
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
        $this->assertTransition($order, $next);
        $this->orders()->changeStatus((int)$order['id'], $next, $actor->managerIdForRpc());
        return $next;
    }

    /** @param array<string, mixed> $order */
    private function assertTransition(array $order, OrderStatus $next): void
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
    }

    /**
     * Teslim kodu kasada, kırtasiyenin kendisi tarafından girilir: yalnızca KAdmin kullanır.
     * Genel Admin siparişleri görür ama teslim kodu ekranı ona kapalıdır (403).
     */
    public function requirePickupAccess(Actor $actor): void
    {
        $this->requirePermission($actor);
        if (!$actor->isStoreManager()) {
            throw new DomainException('Teslim kodu yalnızca kırtasiye yöneticisi tarafından kullanılır.', 403);
        }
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

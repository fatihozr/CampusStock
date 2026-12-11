<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Sipariş durumları. Değerler Supabase'deki siparis_durum_check kuralıyla birebir aynıdır.
 * Geçiş kuralları 007 numaralı betikteki campusstock_update_order_status ile aynıdır;
 * biri değişirse diğeri de değişmelidir.
 *
 * Not: Yeni siparişler "Hazırlanıyor" ile başlar; Beklemede ve Onaylandı şimdilik kullanılmıyor.
 */
enum OrderStatus: string
{
    case Pending   = 'Beklemede';
    case Approved  = 'Onaylandı';
    case Preparing = 'Hazırlanıyor';
    case Shipped   = 'Kargoya verildi';
    case Delivered = 'Teslim edildi';
    case Cancelled = 'İptal edildi';

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Pending   => [self::Approved, self::Cancelled],
            self::Approved  => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Shipped, self::Delivered, self::Cancelled],
            self::Shipped   => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedNext() === [];
    }
}

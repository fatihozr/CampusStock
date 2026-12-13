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

    /**
     * Öğrenciye gösterilen sipariş adımları ve her adımın durumu (done: geçildi, current: şu an, todo: sırada).
     * Gel-Al: Sipariş alındı → Hazırlanıyor → Teslim edildi. Kargo: araya "Kargoda" girer.
     * İptal edilen siparişin adımı yoktur (boş liste); ekranda iptal ayrıca söylenir.
     *
     * @return list<array{label: string, state: 'done'|'current'|'todo'}>
     */
    public function studentSteps(bool $shipping): array
    {
        $labels = $shipping
            ? ['Sipariş alındı', 'Hazırlanıyor', 'Kargoda', 'Teslim edildi']
            : ['Sipariş alındı', 'Hazırlanıyor', 'Teslim edildi'];
        $reached = match ($this) {
            self::Pending, self::Approved => 0,
            self::Preparing               => 1,
            self::Shipped                 => 2,
            self::Delivered               => count($labels) - 1,
            self::Cancelled               => null,
        };
        if ($reached === null) {
            return [];
        }

        $steps = [];
        foreach ($labels as $index => $label) {
            $state = match (true) {
                $index < $reached || $this === self::Delivered => 'done',
                $index === $reached                           => 'current',
                default                                       => 'todo',
            };
            $steps[] = ['label' => $label, 'state' => $state];
        }
        return $steps;
    }
}

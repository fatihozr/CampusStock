<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Ödeme yöntemi. Kodlar Supabase'deki campusstock_create_student_order (008) ile aynıdır;
 * odeme tablosuna yazılan görünen ad ve başlangıç durumu da 008'deki eşlemeyle aynıdır.
 * Biri değişirse diğeri de değişmelidir.
 */
enum PaymentMethod: string
{
    /** Teslimde ödeme: Gel-Al'da kırtasiyede, kargoda kapıda. */
    case PayOnDelivery = 'pay_on_delivery';
    /** Demo kart adımı; gerçek tahsilat yapılmaz. */
    case CardDemo      = 'online_card_demo';

    /** odeme.odeme_yontemi değeri. */
    public function recordedName(DeliveryType $delivery): string
    {
        return match (true) {
            $this === self::CardDemo        => 'Kart (Demo)',
            $delivery === DeliveryType::Shipping => 'Kapıda Ödeme',
            default                         => 'Gel-Al (Teslimde)',
        };
    }

    /** odeme.odeme_durumu başlangıç değeri. */
    public function initialStatus(): string
    {
        // odeme_durumu_check: Bekliyor, Ödendi, Başarısız, İade edildi. Demo kart anında tamamlanmış sayılır (010).
        return $this === self::CardDemo ? 'Ödendi' : 'Bekliyor';
    }

    /**
     * Sipariş durumu değişince ödeme durumu (013'teki campusstock_update_order_status ile aynı):
     * teslim edilen ve 'Bekliyor' olan ödeme tahsil edilmiştir, iptal edilen ve 'Ödendi' olan ödeme iade edilir.
     */
    public static function statusAfterOrderChange(OrderStatus $next, ?string $current): ?string
    {
        return match (true) {
            $next === OrderStatus::Delivered && $current === 'Bekliyor' => 'Ödendi',
            $next === OrderStatus::Cancelled && $current === 'Ödendi'  => 'İade edildi',
            default => $current,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Teslimat türü (K2): kırtasiyeden Gel-Al veya kargo. Kodlar Supabase'deki
 * campusstock_create_student_order (008) ile aynıdır. Teslimat türü ayrı bir kolonda tutulmaz:
 * kargo kaydı olan sipariş kargolu, olmayan Gel-Al'dır.
 *
 * Kargo ücreti yalnızca sunucuda, buradaki kuralla belirlenir.
 */
enum DeliveryType: string
{
    case Pickup   = 'pickup';
    case Shipping = 'shipping';

    /** Kargo ücreti (TL). */
    public const SHIPPING_FEE = 49.90;

    /** Ara toplam bu tutar ve üstündeyse kargo ücretsizdir (TL). */
    public const FREE_SHIPPING_THRESHOLD = 500.00;

    public function label(): string
    {
        return match ($this) {
            self::Pickup   => 'Kırtasiyeden Gel-Al',
            self::Shipping => 'Kargo',
        };
    }

    /** Ara toplama göre teslimat ücreti. Gel-Al her zaman ücretsizdir. */
    public function feeFor(float $subtotal): float
    {
        if ($this === self::Pickup || round($subtotal, 2) >= self::FREE_SHIPPING_THRESHOLD) {
            return 0.0;
        }
        return self::SHIPPING_FEE;
    }
}

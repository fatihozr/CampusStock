<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * İade durumları. Değerler Supabase'deki iade_durumu_check kuralıyla birebir aynıdır.
 * Talep edildi → Onaylandı (stok geri eklenir) veya Reddedildi. "Tamamlandı" şimdilik kullanılmıyor.
 */
enum ReturnStatus: string
{
    case Requested = 'Talep edildi';
    case Approved  = 'Onaylandı';
    case Rejected  = 'Reddedildi';
    case Completed = 'Tamamlandı';
}

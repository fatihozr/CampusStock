<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Kırtasiye başvurusu durumları. Beklemede → Onaylandı (öğrenci KAdmin olur) veya Reddedildi.
 * Başvuru tablosu açıldığında aynı değerler CHECK kuralına yazılır.
 */
enum StoreApplicationStatus: string
{
    case Pending  = 'Beklemede';
    case Approved = 'Onaylandı';
    case Rejected = 'Reddedildi';
}

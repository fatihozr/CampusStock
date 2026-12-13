<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Kargo firmaları. Değer kargo.kargo_firmasi kolonuna olduğu gibi yazılır. Liste yalnızca uygulamadadır;
 * veritabanı (018) firmanın boş olmamasını ve 50 karakteri geçmemesini denetler.
 */
enum ShippingCarrier: string
{
    case Yurtici = 'Yurtiçi Kargo';
    case Aras    = 'Aras Kargo';
    case Mng     = 'MNG Kargo';
    case Ptt     = 'PTT Kargo';
    case Surat   = 'Sürat Kargo';
    case Other   = 'Diğer';
}

<?php

declare(strict_types=1);

namespace App\Repositories;

use RuntimeException;

/**
 * Kayıt başka kayıtlarda kullanıldığı için silinemedi (ör. satışı veya stok hareketi olan ürün).
 * Geçmişi bozmamak için veritabanı silmeyi reddeder; servis bunu 409 olarak kullanıcıya bildirir.
 */
final class RecordInUse extends RuntimeException
{
}

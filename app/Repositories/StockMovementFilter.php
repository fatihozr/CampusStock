<?php

declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;

/**
 * Stok hareketi listesinin süzgeci. Değerler doğrulanmış gelir (StockMovementService);
 * null olan süzgeç uygulanmaz. Tarih sınırları saat dilimli anlardır, bitiş hariçtir.
 */
final class StockMovementFilter
{
    public const DIRECTION_IN = 'in';
    public const DIRECTION_OUT = 'out';

    public function __construct(
        public readonly ?int $storeId = null,
        public readonly ?int $productId = null,
        /** 'in' (miktar > 0) veya 'out' (miktar < 0) */
        public readonly ?string $direction = null,
        /** Giriş, Satış, İade, İptal veya Düzeltme */
        public readonly ?string $movementType = null,
        public readonly ?DateTimeImmutable $from = null,
        public readonly ?DateTimeImmutable $toExclusive = null,
    ) {
    }
}

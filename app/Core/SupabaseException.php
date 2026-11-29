<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Supabase (PostgREST) isteği başarısız olduğunda fırlatılır.
 *
 * $httpKod: PostgREST'in döndürdüğü HTTP durumu (bağlantı kurulamadıysa 0).
 * $pgKod:   PostgreSQL / PostgREST hata kodu; örn. 23505 = UNIQUE ihlali,
 *           23514 = CHECK ihlali, PGRST116 = tekil sonuç beklenirken satır yok.
 * Mesaj ve ayrıntı yalnızca günlüğe yazılır, kullanıcıya gösterilmez.
 */
final class SupabaseException extends RuntimeException
{
    public function __construct(
        string $mesaj,
        public readonly int $httpKod = 0,
        public readonly ?string $pgKod = null,
        public readonly ?string $ayrinti = null,
    ) {
        parent::__construct($mesaj, $httpKod);
    }

    public function tekillikIhlali(): bool
    {
        return $this->pgKod === '23505';
    }
}

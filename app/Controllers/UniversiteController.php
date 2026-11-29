<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Universite;

/**
 * GET /api/universities — kayıt formunun üniversite listesi (FR-01).
 *
 * Herkese açıktır: kayıt olmadan önce oturum yoktur. Yalnızca id, ad ve il döner.
 * Veritabanına ulaşılamazsa SupabaseException merkezi hata yakalayıcıya düşer
 * ve kullanıcı ayrıntı içermeyen 500 mesajını görür.
 */
final class UniversiteController
{
    public function liste(Request $istek): void
    {
        Response::json((new Universite())->tumu());
    }
}

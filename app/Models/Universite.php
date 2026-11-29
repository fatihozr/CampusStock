<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\SupabaseClient;

/**
 * universite tablosu: universite_id, ad, il, adres, telefon.
 *
 * Veritabanı sütun adları (snake_case) yalnızca modellerde geçer; dışarıya
 * API'nin kullandığı camelCase adlarla verilir.
 */
final class Universite
{
    public function __construct(private readonly SupabaseClient $db = new SupabaseClient())
    {
    }

    /**
     * Kayıt formundaki açılır liste için tüm üniversiteler, ada göre sıralı.
     * Adres ve telefon gibi bu ekranda gerekmeyen sütunlar istenmez.
     *
     * @return list<array{universiteId: int, ad: string, il: ?string}>
     */
    public function tumu(): array
    {
        $satirlar = $this->db->select('universite', [
            'select' => 'universite_id,ad,il',
            'order'  => 'ad.asc',
        ]);

        return array_map(static fn (array $s): array => [
            'universiteId' => (int) $s['universite_id'],
            'ad'           => (string) $s['ad'],
            'il'           => $s['il'] !== null ? (string) $s['il'] : null,
        ], $satirlar);
    }
}

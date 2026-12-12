<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Ürün görsellerinin saklandığı yer (Supabase Storage, urun-gorselleri deposu).
 * Tür ve boyut denetimi ProductCatalogService'tedir; burası yalnızca dosyayı yazar ve siler.
 */
interface ProductImageRepository
{
    /**
     * Dosyayı benzersiz bir adla saklar.
     *
     * @param string $bytes dosyanın içeriği
     * @param string $extension jpg, png veya webp
     * @return string görselin herkese açık adresi (urun.gorsel_url'e yazılır)
     */
    public function store(string $bytes, string $extension, string $mimeType): string;

    /** Bu depoda saklanmış görseli siler; adres başka bir yere aitse hiçbir şey yapmaz. */
    public function delete(string $url): void;
}

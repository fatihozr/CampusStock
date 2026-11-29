<?php

declare(strict_types=1);

/**
 * Şablonlarda kısa yazılan yardımcı fonksiyonlar.
 */

/** HTML'e yazılacak her değeri kaçışlar; <script> gibi girdiler metin olarak görünür (XSS önlemi). */
function e(mixed $deger): string
{
    return htmlspecialchars((string) $deger, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Statik dosya adresine sürüm ekler: varlik('css/app.css') -> /css/app.css?v=1 */
function varlik(string $yol): string
{
    return '/' . ltrim($yol, '/') . '?v=' . App\Core\View::SURUM;
}

/** Şu anki yol verilen yolla aynıysa menü bağlantısı için aria-current="page" üretir. */
function aktif_mi(string $yol): string
{
    $simdiki = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');

    return ($simdiki === $yol || str_starts_with($simdiki, rtrim($yol, '/') . '/')) ? ' aria-current="page"' : '';
}

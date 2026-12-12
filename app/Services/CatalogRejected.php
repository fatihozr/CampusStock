<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/**
 * Kategori, üniversite, kırtasiye veya kırtasiye başvurusu yazılamadı. Kod HTTP durumudur (403 yetki yok, 404 kayıt
 * yok, 409 tekillik çakışması, 422 alan hataları); mesaj ve alan hataları kullanıcıya gösterilebilir.
 */
final class CatalogRejected extends DomainException
{
    /** @param array<string, string> $fieldErrors alan adı => mesaj */
    public function __construct(string $message, int $status, public readonly array $fieldErrors = [])
    {
        parent::__construct($message, $status);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/**
 * Liste süzgecindeki bir değer geçersiz (ör. takvimde olmayan tarih, bilinmeyen hareket türü).
 * Kod her zaman 422'dir; alan hataları kullanıcıya gösterilebilir.
 */
final class InvalidFilter extends DomainException
{
    /** @param array<string, string> $fieldErrors alan adı => mesaj */
    public function __construct(public readonly array $fieldErrors)
    {
        parent::__construct('Filtredeki işaretli alanları düzeltin.', 422);
    }
}

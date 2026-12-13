<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/**
 * Formdaki bir veya daha fazla alan geçersiz. Kod her zaman 422'dir; alan hataları kullanıcıya gösterilebilir.
 */
final class InvalidInput extends DomainException
{
    /** @param array<string, string> $fieldErrors alan adı => mesaj */
    public function __construct(public readonly array $fieldErrors)
    {
        parent::__construct('Formdaki işaretli alanları düzeltin.', 422);
    }
}

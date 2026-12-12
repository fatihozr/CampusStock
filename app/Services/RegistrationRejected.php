<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/**
 * Kayıt kabul edilmedi. Kod HTTP durumudur (422 alan hataları, 409 kayıtlı hesap);
 * mesaj ve alan hataları kullanıcıya gösterilebilir.
 */
final class RegistrationRejected extends DomainException
{
    /** @param array<string, string> $fieldErrors alan adı => mesaj */
    public function __construct(string $message, int $status, public readonly array $fieldErrors = [])
    {
        parent::__construct($message, $status);
    }
}

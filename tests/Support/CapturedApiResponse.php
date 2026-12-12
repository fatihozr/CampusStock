<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/** API controller'ı exit etmeden çağırmak için yanıt bu istisnayla yakalanır. */
final class CapturedApiResponse extends RuntimeException
{
    public function __construct(public mixed $data, public int $status)
    {
        parent::__construct('API yanıtı');
    }
}

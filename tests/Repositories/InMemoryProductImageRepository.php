<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\ProductImageRepository;

/** Testler için bellek içi görsel deposu: saklanan dosyalar adresleriyle bir dizide tutulur. */
final class InMemoryProductImageRepository implements ProductImageRepository
{
    public const BASE_URL = 'https://gorsel.test/urun-gorselleri/';

    /** @var array<string, string> adres => içerik türü */
    public array $stored = [];

    public function store(string $bytes, string $extension, string $mimeType): string
    {
        $url = self::BASE_URL . (count($this->stored) + 1) . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        $this->stored[$url] = $mimeType;
        return $url;
    }

    public function delete(string $url): void
    {
        unset($this->stored[$url]);
    }
}

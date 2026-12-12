<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;

/** Ürün görselleri Supabase Storage'da, herkese açık urun-gorselleri deposunda (015). */
final class SupabaseProductImageRepository implements ProductImageRepository
{
    public const BUCKET = 'urun-gorselleri';

    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function store(string $bytes, string $extension, string $mimeType): string
    {
        // Ad kullanıcıdan alınmaz: tahmin edilemeyen rastgele ad ve sunucunun belirlediği uzantı.
        $path = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
        $this->client()->uploadObject(self::BUCKET, $path, $bytes, $mimeType);

        return $this->client()->publicObjectUrl(self::BUCKET, $path);
    }

    public function delete(string $url): void
    {
        $path = $this->client()->objectPathFromPublicUrl(self::BUCKET, $url);
        if ($path !== null) {
            $this->client()->deleteObject(self::BUCKET, $path);
        }
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

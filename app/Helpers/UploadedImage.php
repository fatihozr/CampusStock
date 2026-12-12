<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Formla yüklenen görsel (panel ve API aynı yerden okur). Tür ve boyut denetimi
 * ProductCatalogService'tedir; burası yalnızca dosyanın gerçekten yüklendiğini doğrular.
 */
final class UploadedImage
{
    /**
     * Dosya seçilmediyse null; PHP'nin yükleme hatası servise iletilir ki kullanıcı anlamlı mesaj görsün.
     *
     * @return array{tmp_path: string, size: int, error: int}|null
     */
    public static function fromRequest(string $field = 'image'): ?array
    {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || !is_int($file['error'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $tmpPath = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $error = $file['error'];
        if ($error === UPLOAD_ERR_OK && !is_uploaded_file($tmpPath)) {
            $error = UPLOAD_ERR_PARTIAL;
        }
        return ['tmp_path' => $tmpPath, 'size' => (int)($file['size'] ?? 0), 'error' => $error];
    }
}

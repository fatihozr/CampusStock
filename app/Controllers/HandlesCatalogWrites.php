<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Actor;
use App\Services\CatalogRejected;
use App\Services\CatalogService;
use Throwable;

/**
 * Paneldeki kategori, üniversite ve kırtasiye formları için ortak yanıt: işlem CatalogService'te
 * yapılır (yetki de orada), sonuç flash mesajıyla forma geri döner. Yetki reddi 403'tür.
 */
trait HandlesCatalogWrites
{
    /** @param callable(CatalogService, ?Actor): mixed $write */
    private function runCatalogWrite(callable $write, string $successMessage, string $returnPath): never
    {
        try {
            $write(new CatalogService(), Actor::fromAuth());
            $_SESSION['flash_success'] = $successMessage;
        } catch (CatalogRejected $e) {
            if ($e->getCode() === 403) {
                http_response_code(403);
                echo '403 - ' . e($e->getMessage());
                exit;
            }
            $_SESSION['flash_error'] = $e->fieldErrors !== [] ? implode(' ', array_unique($e->fieldErrors)) : $e->getMessage();
        } catch (Throwable $e) {
            error_log('Katalog kaydı yazılamadı: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'Kayıt kaydedilemedi. Lütfen daha sonra tekrar deneyin.';
        }

        redirect($returnPath);
    }

    /** Formdaki kayıt kimliği; yoksa veya geçersizse 0 (servis 404 döner). */
    private static function postedId(): int
    {
        $raw = $_POST['id'] ?? null;
        return is_string($raw) && preg_match('/^[1-9]\d{0,9}$/', $raw) === 1 ? (int)$raw : 0;
    }
}

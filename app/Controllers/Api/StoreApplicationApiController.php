<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Helpers\Actor;
use App\Services\CatalogRejected;
use App\Services\StoreApplicationService;
use Throwable;

/**
 * Kırtasiye başvuruları API'si (/api/v1/store-applications).
 * GET liste ve tek başvuru: Genel Admin hepsini, öğrenci kendininkileri görür.
 * POST: öğrenci başvurur (201). PUT {id}: Genel Admin onaylar veya reddeder.
 * DELETE {id}: öğrenci bekleyen başvurusunu geri çeker.
 */
class StoreApplicationApiController extends BaseApiController
{
    /** GET /api/v1/store-applications */
    public function index(): void
    {
        $this->handle(fn (StoreApplicationService $s, Actor $a): mixed => $s->listFor($a), 'Başvurular listelendi.');
    }

    /** GET /api/v1/store-applications/{id} */
    public function show(mixed $id = null): void
    {
        $this->requireAuthUser();
        $applicationId = $this->requirePathId($id, 'Geçersiz başvuru kimliği.');
        $this->handle(fn (StoreApplicationService $s, Actor $a): mixed => $s->show($a, $applicationId), 'Başvuru bulundu.');
    }

    /** POST /api/v1/store-applications (yalnızca öğrenci) */
    public function store(): void
    {
        $body = $this->getJsonBody();
        $this->handle(fn (StoreApplicationService $s, Actor $a): mixed => $s->apply($a, $body), 'Başvuru alındı.', 201);
    }

    /** PUT /api/v1/store-applications/{id} gövde: {"status": "Onaylandı"} veya {"status": "Reddedildi", "reason": "..."} */
    public function update(mixed $id = null): void
    {
        $this->requireAuthUser();
        $applicationId = $this->requirePathId($id, 'Geçersiz başvuru kimliği.');
        $body = $this->getJsonBody();
        $this->handle(fn (StoreApplicationService $s, Actor $a): mixed => $s->decide($a, $applicationId, $body), 'Başvuru sonuçlandı.');
    }

    /** DELETE /api/v1/store-applications/{id} (öğrenci, yalnızca bekleyen başvuru) */
    public function destroy(mixed $id = null): void
    {
        $this->requireAuthUser();
        $applicationId = $this->requirePathId($id, 'Geçersiz başvuru kimliği.');
        $this->handle(function (StoreApplicationService $s, Actor $a) use ($applicationId): mixed {
            $s->withdraw($a, $applicationId);
            return null;
        }, 'Başvuru geri çekildi.');
    }

    /**
     * Oturumu doğrular (yoksa 401), işlemi yapar. Servisin reddi kendi koduyla (403, 404, 409, 422),
     * beklenmeyen hata 500 ile döner; ayrıntı yalnızca loga yazılır.
     *
     * @param callable(StoreApplicationService, Actor): mixed $action
     */
    private function handle(callable $action, string $message, int $status = 200): never
    {
        $actor = $this->actor($this->requireAuthUser());
        try {
            $result = $action(new StoreApplicationService(), $actor);
        } catch (CatalogRejected $e) {
            $this->error($e->getMessage(), $e->getCode(), $e->fieldErrors !== [] ? $e->fieldErrors : null);
        } catch (Throwable $e) {
            error_log('Kırtasiye başvurusu API hatası: ' . $e->getMessage());
            $this->error('İşlem şu anda yapılamadı. Lütfen daha sonra tekrar deneyin.', 500);
        }
        $this->success($result, $message, $status);
    }
}

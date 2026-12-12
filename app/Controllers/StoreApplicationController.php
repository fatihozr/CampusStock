<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\StoreApplicationStatus;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Services\CatalogRejected;
use App\Services\StoreApplicationService;
use Throwable;

/**
 * Kırtasiye başvurusu ekranları. Öğrenci: GET/POST /store-application, POST /store-application/withdraw.
 * Genel Admin: GET /store-applications, POST /store-applications/approve ve /reject.
 * Rol her metodun başında denetlenir; iş kuralları ve asıl yetki StoreApplicationService'tedir.
 */
final class StoreApplicationController
{
    /** GET /store-application: başvuru formu ve öğrencinin başvuruları. */
    public function form(): void
    {
        Auth::requireRole('uye');
        $service = new StoreApplicationService();
        $applications = $service->listFor(Actor::fromAuth());

        view('store-applications.apply', [
            'pageTitle'    => 'Kırtasiye Başvurusu | CampusStock',
            'currentUser'  => Auth::user(),
            'applications' => $applications,
            'hasPending'   => array_filter($applications, static fn (array $a): bool => $a['status'] === StoreApplicationStatus::Pending->value) !== [],
            'old'          => $_SESSION['application_old'] ?? [],
            'fieldErrors'  => $_SESSION['application_errors'] ?? [],
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'flashError'   => $_SESSION['flash_error'] ?? null,
        ]);
        unset($_SESSION['application_old'], $_SESSION['application_errors'], $_SESSION['flash_success'], $_SESSION['flash_error']);
    }

    /** POST /store-application */
    public function store(): void
    {
        Auth::requireRole('uye');
        $input = $_POST;
        $this->run(
            fn (StoreApplicationService $s): mixed => $s->apply(Actor::fromAuth(), $input),
            'Başvurunuz alındı. Genel Admin değerlendirdiğinde sonucu bu sayfada göreceksiniz.',
            '/store-application',
            $input
        );
    }

    /** POST /store-application/withdraw */
    public function withdraw(): void
    {
        Auth::requireRole('uye');
        $id = self::postedId();
        $this->run(
            function (StoreApplicationService $s) use ($id): mixed {
                $s->withdraw(Actor::fromAuth(), $id);
                return null;
            },
            'Başvurunuz geri çekildi.',
            '/store-application'
        );
    }

    /** GET /store-applications: bütün başvurular, bekleyenler önce. */
    public function index(): void
    {
        Auth::requireRole('admin');

        view('store-applications.index', [
            'pageTitle'    => 'Kırtasiye Başvuruları',
            'currentUser'  => Auth::user(),
            'applications' => (new StoreApplicationService())->listFor(Actor::fromAuth()),
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'flashError'   => $_SESSION['flash_error'] ?? null,
        ]);
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
    }

    /** POST /store-applications/approve */
    public function approve(): void
    {
        Auth::requireRole('admin');
        $id = self::postedId();
        $this->run(
            fn (StoreApplicationService $s): mixed => $s->approve(Actor::fromAuth(), $id),
            'Başvuru onaylandı: kırtasiye açıldı ve öğrenci kırtasiye yöneticisi oldu.',
            '/store-applications'
        );
    }

    /** POST /store-applications/reject */
    public function reject(): void
    {
        Auth::requireRole('admin');
        $id = self::postedId();
        $input = $_POST;
        $this->run(
            fn (StoreApplicationService $s): mixed => $s->reject(Actor::fromAuth(), $id, $input),
            'Başvuru reddedildi.',
            '/store-applications'
        );
    }

    /**
     * İşlemi çalıştırır, sonucu flash mesajıyla geri döner. Alan hatalarında girilen değerler
     * forma geri yazılsın diye oturumda tutulur. Yetki reddi 403 sayfasıdır.
     *
     * @param callable(StoreApplicationService): mixed $action
     * @param array<string, mixed> $input
     */
    private function run(callable $action, string $successMessage, string $returnPath, array $input = []): never
    {
        try {
            $action(new StoreApplicationService());
            $_SESSION['flash_success'] = $successMessage;
        } catch (CatalogRejected $e) {
            if ($e->getCode() === 403) {
                http_response_code(403);
                echo '403 - ' . e($e->getMessage());
                exit;
            }
            $_SESSION['flash_error'] = $e->fieldErrors !== [] ? implode(' ', array_unique($e->fieldErrors)) : $e->getMessage();
            $_SESSION['application_errors'] = $e->fieldErrors;
            $_SESSION['application_old'] = array_intersect_key(
                $input,
                array_flip(['store_name', 'address', 'phone', 'tax_number', 'opens_at', 'closes_at'])
            );
        } catch (Throwable $e) {
            error_log('Kırtasiye başvurusu işlenemedi: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'İşlem şu anda yapılamadı. Lütfen daha sonra tekrar deneyin.';
        }
        redirect($returnPath);
    }

    /** Formdaki başvuru kimliği; yoksa veya geçersizse 0 (servis 404 döner). */
    private static function postedId(): int
    {
        $raw = $_POST['id'] ?? null;
        return is_string($raw) && preg_match('/^[1-9]\d{0,9}$/', $raw) === 1 ? (int)$raw : 0;
    }
}

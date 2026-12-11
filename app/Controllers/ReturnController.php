<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\ReturnStatus;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Models\ReturnRequest;
use App\Services\ReturnService;
use DomainException;
use Throwable;

/** Panel: iade talepleri. KAdmin yalnızca atandığı kırtasiyenin taleplerini görür ve karar verir. */
final class ReturnController
{
    public function __construct()
    {
        Auth::requireRole(['admin', 'kadmin']);
    }

    public function index(): void
    {
        $requestedStoreId = array_key_exists('store_id', $_GET) ? (int)$_GET['store_id'] : null;
        $storeId = Auth::hasRole('kadmin')
            ? Auth::requireAssignedStoreId($requestedStoreId)
            : null;

        view('returns.index', [
            'pageTitle'       => 'İade Talepleri',
            'returns'         => (new ReturnRequest())->getAll($storeId),
            'pendingStatus'   => ReturnStatus::Requested->value,
            'approvedStatus'  => ReturnStatus::Approved->value,
            'rejectedStatus'  => ReturnStatus::Rejected->value,
        ]);
    }

    /** POST /returns/status: bekleyen talebi onaylar (stok geri eklenir) veya reddeder. */
    public function updateStatus(): void
    {
        if (!Csrf::verify(is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : null)) {
            $this->flash('danger', 'Güvenlik doğrulaması geçersiz. Sayfayı yenileyip tekrar deneyin.');
        }

        $input = ['id' => $_POST['id'] ?? null, 'status' => $_POST['status'] ?? null];
        $v = Validator::make($input, ['id' => 'required|int', 'status' => 'required|max:30'], ['id' => 'İade', 'status' => 'Karar']);
        $actor = Actor::fromAuth();
        if ($v->fails() || $actor === null || !Auth::canWriteManagementData()) {
            $this->flash('danger', 'Geçersiz iade işlemi.');
        }

        try {
            $decision = (new ReturnService())->decide($actor, (int)$input['id'], (string)$input['status']);
            $this->flash('success', $decision === ReturnStatus::Approved
                ? 'İade onaylandı; ürünler stoğa geri eklendi.'
                : 'İade talebi reddedildi.');
        } catch (DomainException $e) {
            $this->flash('danger', $e->getMessage());
        } catch (Throwable $e) {
            error_log('İade kararı kaydedilemedi: ' . $e->getMessage());
            $this->flash('danger', 'İade kararı kaydedilemedi. Lütfen daha sonra tekrar deneyin.');
        }
    }

    private function flash(string $type, string $message): never
    {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
        redirect('/returns');
        exit;
    }
}

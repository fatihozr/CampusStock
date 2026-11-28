<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\ReturnRequest;

class ReturnController
{
    private ReturnRequest $returnModel;

    public function __construct()
    {
        Auth::requireRole(['admin', 'kadmin']);
        $this->returnModel = new ReturnRequest();
    }

    public function index(): void
    {
        $storeId = Auth::hasRole('kadmin') ? (int)(Auth::user()['kirtasiye_id'] ?? 0) : null;
        $returns = $this->returnModel->getAll($storeId);

        view('returns.index', [
            'pageTitle' => 'İade Talepleri & İşlemleri',
            'returns'   => $returns
        ]);
    }

    public function updateStatus(): void
    {
        Auth::denyManagementWrite();
        $id = (int)($_POST['id'] ?? 0);
        $status = trim($_POST['status'] ?? 'Onaylandı');

        if ($id > 0) {
            $this->returnModel->updateStatus($id, $status);
        }

        $_SESSION['flash_message'] = 'İade durumu güncellendi.';
        $_SESSION['flash_type'] = 'success';
        redirect('/returns');
    }
}

<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\ReturnRequest;

class ReturnController
{
    private ReturnRequest $returnModel;

    public function __construct()
    {
        Auth::requireAuth();
        $this->returnModel = new ReturnRequest();
    }

    public function index(): void
    {
        $returns = $this->returnModel->getAll();

        view('returns.index', [
            'pageTitle' => 'İade Talepleri & İşlemleri',
            'returns'   => $returns
        ]);
    }

    public function updateStatus(): void
    {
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

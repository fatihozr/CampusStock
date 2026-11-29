<?php

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use RuntimeException;

class UserController
{
    private User $userModel;
    private Role $roleModel;

    public function __construct()
    {
        Auth::requireRole('admin');
        $this->userModel = new User();
        $this->roleModel = new Role();
    }

    public function index(): void
    {
        $activeTab  = $_GET['tab'] ?? 'users';
        $usersList  = $this->userModel->getAllUsers();
        $rolesList  = $this->roleModel->getAll();
        $allModules = Role::getAvailableModules();

        $flashSuccess = $_SESSION['flash_success'] ?? null;
        $flashError   = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);

        view('user.index', [
            'pageTitle'     => 'Yöneticiler & Kullanıcı Rolleri | CampusStock',
            'currentUser'   => Auth::user(),
            'activeTab'     => $activeTab,
            'usersList'     => $usersList,
            'stores'        => (new Store())->getAll(),
            'rolesList'     => $rolesList,
            'allModules'    => $allModules,
            'smtpSettings'  => [],
            'flashSuccess'  => $flashSuccess,
            'flashError'    => $flashError
        ]);
    }

    public function storeUser(): void
    {
        Auth::requireRole('admin');
        if (!empty($_POST['username']) && !empty($_POST['email'])) {
            try {
                $this->userModel->storeUser($_POST);
                $_SESSION['flash_success'] = 'Yeni kullanıcı başarıyla oluşturuldu.';
            } catch (RuntimeException $e) {
                error_log('Kullanıcı oluşturma hatası: ' . $e->getMessage());
                $_SESSION['flash_error'] = $e->getMessage();
            }
        }
        redirect('/users');
    }

    public function updateUser(): void
    {
        Auth::requireRole('admin');
        $id = trim((string)($_POST['id'] ?? ''));
        if ($id !== '' && $id !== '0') {
            try {
                if ($this->userModel->updateUser($id, $_POST)) {
                    $_SESSION['flash_success'] = 'Kullanıcı bilgileri güncellendi.';
                } else {
                    $_SESSION['flash_error'] = 'Kullanıcı bilgileri güncellenemedi; kayıt bulunamadı.';
                }
            } catch (RuntimeException $e) {
                error_log('Kullanıcı güncelleme hatası: ' . $e->getMessage());
                $_SESSION['flash_error'] = $e->getMessage();
            }
        }
        redirect('/users');
    }

    public function deleteUser(): void
    {
        Auth::requireRole('admin');
        $id = trim((string)($_POST['id'] ?? $_GET['id'] ?? ''));
        $currentId = (string)(Auth::user()['id'] ?? '');
        if ($id !== '' && $id !== '0' && $id !== $currentId) {
            $this->userModel->deleteUser($id);
            $_SESSION['flash_success'] = 'Kullanıcı silindi.';
        }
        redirect('/users');
    }
}

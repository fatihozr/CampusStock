<?php declare(strict_types=1); ?>
<div class="modal fade" id="deleteUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content border-0 shadow">
            <div class="modal-body text-center p-4">
                <div class="text-danger mb-3"><i class="bi bi-exclamation-octagon fs-1"></i></div>
                <h6 class="fw-bold mb-2">Kullanıcı Hesabını Sil?</h6>
                <p class="text-muted fs-7 mb-4"><strong id="deleteUsername"></strong> kullanıcı adlı hesap sistemden silinecektir!</p>
                <form action="<?= e(base_url('users/delete')) ?>" method="POST">
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="id" id="delete_user_id" value="">
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light btn-sm px-3" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" class="btn btn-danger btn-sm px-4 fw-semibold">Evet, Sil</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

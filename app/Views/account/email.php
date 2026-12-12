<?php

declare(strict_types=1);

include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content">
        <div class="container-fluid p-0">
            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= e($flashSuccess) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= e($flashError) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>

            <div class="row justify-content-center">
                <div class="col-12 col-xl-7">
                    <div class="ds-card">
                        <div class="ds-card-header">
                            <h5 class="ds-card-title mb-0">Giriş e-postasını değiştir</h5>
                        </div>
                        <div class="ds-card-body">
                            <p class="text-muted">
                                Yeni e-posta adresinizi doğrulamanız gerekir. Doğrulama tamamlanana kadar mevcut adresinizle giriş yapabilirsiniz.
                            </p>

                            <form action="<?= base_url('account/email') ?>" method="POST">
                                <?= \App\Helpers\Csrf::field() ?>

                                <div class="mb-3">
                                    <label for="current_email" class="form-label">Mevcut giriş e-postası</label>
                                    <input
                                        type="email"
                                        class="form-control"
                                        id="current_email"
                                        name="current_email"
                                        value="<?= e($currentUser['email'] ?? '') ?>"
                                        autocomplete="username"
                                        required
                                    >
                                </div>

                                <div class="mb-3">
                                    <label for="current_password" class="form-label">Mevcut şifre</label>
                                    <input
                                        type="password"
                                        class="form-control"
                                        id="current_password"
                                        name="current_password"
                                        autocomplete="current-password"
                                        required
                                    >
                                </div>

                                <div class="mb-4">
                                    <label for="new_email" class="form-label">Yeni e-posta</label>
                                    <input
                                        type="email"
                                        class="form-control"
                                        id="new_email"
                                        name="new_email"
                                        autocomplete="email"
                                        required
                                    >
                                </div>

                                <button type="submit" class="btn btn-primary">Doğrulama bağlantısı gönder</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>

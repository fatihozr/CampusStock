<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'Giriş Yap | CampusStock') ?></title>
    
    <!-- Google Fonts: Nunito Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400..900&display=swap" rel="stylesheet">
    
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- Custom Application CSS -->
    <link rel="stylesheet" href="<?= asset('css/style.css') ?>?v=<?= filemtime(dirname(__DIR__, 3) . '/public/assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/login.css') ?>?v=<?= filemtime(dirname(__DIR__, 3) . '/public/assets/css/login.css') ?>">
</head>
<body>

    <div class="login-wrapper">
        <div class="glass-card">
            <!-- Header -->
            <div class="login-header">
                <div class="brand-icon-wrapper" aria-hidden="true">
                    <i class="bi bi-book-half"></i>
                </div>
                <h1 class="h4 fw-bold text-dark mb-1" style="letter-spacing: -0.5px;">CampusStock</h1>
                <p class="mb-0 fs-7 text-muted">Kampüs kırtasiye yönetimine hoş geldiniz.</p>
            </div>

            <!-- Body -->
            <div class="card-body px-4 py-3">

                <!-- Flash Messages -->
                <?php if (!empty($flashError)): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 p-3 mb-4 fs-7 border-0 rounded-3 shadow-sm bg-danger text-white" role="alert" style="background: rgba(194, 87, 77, 0.94) !important;">
                        <i class="bi bi-exclamation-octagon-fill fs-5 flex-shrink-0"></i>
                        <div><?= e($flashError) ?></div>
                    </div>
                <?php elseif (!empty($flashSuccess)): ?>
                    <div class="alert alert-success d-flex align-items-center gap-2 p-3 mb-4 fs-7 border-0 rounded-3 shadow-sm bg-success text-white" role="alert" style="background: rgba(56, 131, 106, 0.94) !important;">
                        <i class="bi bi-check-circle-fill fs-5 flex-shrink-0"></i>
                        <div><?= e($flashSuccess) ?></div>
                    </div>
                <?php endif; ?>

                <form action="<?= base_url('login') ?>" method="POST" id="loginForm" class="needs-validation" novalidate>
                    <?= \App\Helpers\Csrf::field() ?>
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold fs-7 text-dark ms-1">
                            E-posta
                        </label>
                        <div class="input-group shadow-sm rounded-3">
                            <span class="input-group-text" aria-hidden="true"><i class="bi bi-person"></i></span>
                            <input
                                type="email"
                                class="form-control border-start-0 ps-0"
                                id="email"
                                name="email"
                                placeholder="ornek@universite.edu.tr"
                                required
                                autofocus
                                autocomplete="email"
                            >
                            <div class="invalid-feedback">
                                Lütfen geçerli bir e-posta adresi giriniz.
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label fw-semibold fs-7 text-dark ms-1">Parola</label>
                        <div class="input-group shadow-sm rounded-3">
                            <span class="input-group-text" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
                            <input type="password" class="form-control border-start-0 border-end-0 px-0" id="password" name="password" placeholder="••••••••" required autocomplete="current-password">
                            <button type="button" class="input-group-text toggle-password" id="btnTogglePassword" title="Şifreyi Göster/Gizle" aria-label="Şifreyi Göster veya Gizle">
                                <i class="bi bi-eye-slash" id="toggleIcon" aria-hidden="true"></i>
                            </button>
                            <div class="invalid-feedback">Lütfen parolanızı giriniz.</div>
                        </div>
                    </div>

                    <button type="submit" id="btnSubmit" class="btn btn-primary w-100 mb-3 d-flex align-items-center justify-content-center gap-2">
                        <span id="btnText">Giriş Yap</span>
                        <i class="bi bi-arrow-right fs-5" id="btnIcon" aria-hidden="true"></i>
                    </button>
                </form>

                <p class="text-center mb-2 fs-7 text-muted">
                    Hesabınız yok mu? <a href="<?= e(base_url('register')) ?>" class="fw-semibold">Kayıt olun</a>
                </p>
            </div>
            
            <div class="text-center pb-4 pt-1">
                <small class="text-muted fs-8 fw-medium">CampusStock Kırtasiye Platformu &copy; <?= date('Y') ?></small>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script type="module" src="<?= asset('js/login.js') ?>?v=<?= filemtime(dirname(__DIR__, 3) . '/public/assets/js/login.js') ?>"></script>
</body>
</html>

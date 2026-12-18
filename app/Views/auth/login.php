<?php

declare(strict_types=1);

/**
 * Giriş sayfası (AuthController::login). Ortak iskeleti (partials/header.php, partials/scripts.php) kullanır;
 * panelin ortak betiği (app.js) burada yüklenmez. Görünüm auth.css + login.css ve Defter teması
 * (defter.css), davranış login.js.
 */
$pageTitle = $pageTitle ?? 'Giriş Yap | CampusStock';
$pageStyles = ['css/auth.css', 'css/login.css'];
$defterTheme = true;
$pageModules = ['js/login.js'];
$loadAppScript = false;
$bodyClass = 'auth-govde auth-giris';
include dirname(__DIR__) . '/partials/header.php';
?>

    <main id="main-content" class="login-wrapper" tabindex="-1">
        <div class="glass-card">
            <span class="defter-bant" aria-hidden="true"></span>
            <!-- Header -->
            <div class="login-header">
                <div class="brand-icon-wrapper" aria-hidden="true">
                    <i class="icon icon-book-half"></i>
                </div>
                <h1 class="login-marka mb-1">CampusStock<span class="marka-nokta" aria-hidden="true">.</span></h1>
                <p class="mb-0 fs-7 text-muted">Kampüs kırtasiye yönetimine hoş geldiniz.</p>
            </div>

            <!-- Body -->
            <div class="card-body px-4 py-3">

                <?php include dirname(__DIR__) . '/partials/flash.php'; ?>

                <form action="<?= e(base_url('login')) ?>" method="POST" id="loginForm" class="needs-validation" novalidate>
                    <?= \App\Helpers\Csrf::field() ?>
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold fs-7 text-dark ms-1">
                            E-posta
                        </label>
                        <div class="input-group shadow-sm rounded-3">
                            <span class="input-group-text" aria-hidden="true"><i class="icon icon-person"></i></span>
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
                            <span class="input-group-text" aria-hidden="true"><i class="icon icon-shield-lock"></i></span>
                            <input type="password" class="form-control border-start-0 border-end-0 px-0" id="password" name="password" placeholder="••••••••" required autocomplete="current-password">
                            <button type="button" class="input-group-text toggle-password" id="btnTogglePassword" title="Şifreyi Göster/Gizle" aria-label="Şifreyi Göster veya Gizle">
                                <i class="icon icon-eye-slash" id="toggleIcon" aria-hidden="true"></i>
                            </button>
                            <div class="invalid-feedback">Lütfen parolanızı giriniz.</div>
                        </div>
                    </div>

                    <button type="submit" id="btnSubmit" class="btn btn-primary w-100 mb-3 d-flex align-items-center justify-content-center gap-2">
                        <span id="btnText">Giriş Yap</span>
                        <i class="icon icon-arrow-right fs-5" id="btnIcon" aria-hidden="true"></i>
                    </button>
                </form>

                <p class="text-center mb-2 fs-7 text-muted">
                    Hesabınız yok mu? <a href="<?= e(base_url('register')) ?>" class="fw-semibold">Kayıt olun</a>
                </p>
                <p class="text-center mb-2 fs-7"><a href="<?= e(base_url('/')) ?>"><i class="icon icon-arrow-left" aria-hidden="true"></i> Ana sayfaya dön</a></p>
            </div>
            
            <div class="text-center pb-4 pt-1">
                <small class="text-muted fs-8 fw-medium">CampusStock Kırtasiye Platformu &copy; <?= date('Y') ?></small>
            </div>
        </div>
    </main>

<?php include dirname(__DIR__) . '/partials/scripts.php'; ?>

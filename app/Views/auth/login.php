<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Giriş Yap | Stationery Flow E-Ticaret' ?></title>
    
    <!-- Google Fonts: Nunito Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400..900&display=swap" rel="stylesheet">
    
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- Custom Application CSS -->
    <link rel="stylesheet" href="<?= asset('css/style.css') ?>?v=<?= time() ?>">
    
    <style>
        body {
            font-family: 'Nunito Sans', 'Trebuchet MS', sans-serif;
            background: linear-gradient(135deg, #fff3d8 0%, #f7f8f6 52%, #e2f1e9 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 20px;
            overflow-y: auto;
            color: #20302b;
        }

        .login-wrapper {
            width: 100%;
            max-width: 440px;
            margin: auto;
            animation: fadeUp 0.45s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        @keyframes fadeUp {
            to { opacity: 1; transform: translateY(0); }
        }

        .glass-card {
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid #e5e9e5;
            border-radius: 24px;
            box-shadow: 0 18px 42px -18px rgba(32, 48, 43, 0.24);
            overflow: hidden;
        }

        .login-header {
            padding: 35px 30px 20px;
            text-align: center;
        }

        .brand-icon-wrapper {
            width: 70px;
            height: 70px;
            background: #367f75;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px auto;
            color: #FFFFFF;
            font-size: 2rem;
            box-shadow: 0 8px 18px -8px rgba(54, 127, 117, 0.55);
        }

        .form-control {
            background: rgba(255, 255, 255, 0.8);
            border: 1px solid rgba(226, 232, 240, 0.8);
            border-radius: 10px;
            padding: 0.75rem 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(54, 127, 117, 0.14);
            border-color: #367f75;
        }

        .input-group-text {
            background: rgba(248, 250, 252, 0.8);
            border: 1px solid rgba(226, 232, 240, 0.8);
            border-right: none;
            color: #64748b;
            border-top-left-radius: 10px;
            border-bottom-left-radius: 10px;
        }
        
        .form-control {
            border-left: none;
        }
        
        .form-control:focus + .input-group-text, 
        .input-group-text:has(+ .form-control:focus) {
            border-color: #367f75;
            color: #367f75;
        }

        .btn-primary {
            background: #367f75;
            border: none;
            border-radius: 999px;
            padding: 0.8rem;
            font-weight: 700;
            transition: background-color 0.15s ease, box-shadow 0.15s ease;
            box-shadow: 0 5px 12px rgba(54, 127, 117, 0.18);
        }

        .btn-primary:hover {
            background: #28675f;
            box-shadow: 0 8px 18px rgba(54, 127, 117, 0.24);
        }

        .toggle-password {
            cursor: pointer;
            border-left: none !important;
            border-right: 1px solid rgba(226, 232, 240, 0.8) !important;
            border-radius: 0 10px 10px 0 !important;
        }
        
        .form-control:focus ~ .toggle-password {
            border-color: #367f75 !important;
        }

    </style>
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
                    <?php $supabaseLogin = \App\Services\SupabaseClient::isEnabled(); ?>
                    <div class="mb-3">
                        <label for="<?= $supabaseLogin ? 'email' : 'username_or_email' ?>" class="form-label fw-semibold fs-7 text-dark ms-1">
                            <?= $supabaseLogin ? 'E-posta' : 'Kullanıcı Adı veya E-posta' ?>
                        </label>
                        <div class="input-group shadow-sm rounded-3">
                            <span class="input-group-text" aria-hidden="true"><i class="bi bi-person"></i></span>
                            <input
                                type="<?= $supabaseLogin ? 'email' : 'text' ?>"
                                class="form-control border-start-0 ps-0"
                                id="<?= $supabaseLogin ? 'email' : 'username_or_email' ?>"
                                name="<?= $supabaseLogin ? 'email' : 'username_or_email' ?>"
                                placeholder="<?= $supabaseLogin ? 'ornek@universite.edu.tr' : 'admin veya admin@campusstock.local' ?>"
                                required
                                autofocus
                                autocomplete="<?= $supabaseLogin ? 'email' : 'username' ?>"
                            >
                            <div class="invalid-feedback">
                                <?= $supabaseLogin ? 'Lütfen geçerli bir e-posta adresi giriniz.' : 'Lütfen kullanıcı adı veya e-posta giriniz.' ?>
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
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // 1. Password Toggle
            const toggleBtn = document.getElementById('btnTogglePassword');
            const pwdInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (toggleBtn && pwdInput && toggleIcon) {
                toggleBtn.addEventListener('click', function () {
                    const isPwd = pwdInput.type === 'password';
                    pwdInput.type = isPwd ? 'text' : 'password';
                    toggleIcon.className = isPwd ? 'bi bi-eye' : 'bi bi-eye-slash';
                });
            }

            // 2. Submit feedback
            const loginForm = document.getElementById('loginForm');
            const btnSubmit = document.getElementById('btnSubmit');
            const btnText = document.getElementById('btnText');
            const btnIcon = document.getElementById('btnIcon');

            if (loginForm && btnSubmit) {
                loginForm.addEventListener('submit', function (e) {
                    if (this.checkValidity()) {
                        btnSubmit.disabled = true;
                        btnText.textContent = 'Giriş Yapılıyor...';
                        btnIcon.className = 'spinner-border spinner-border-sm ms-2';
                        
                    }
                });
            }
        });
    </script>
</body>
</html>

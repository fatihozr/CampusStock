<?php declare(strict_types=1); ?>
    <footer class="footer bg-white border-top py-3 mt-auto">
        <div class="container-fluid px-4">
            <div class="d-flex flex-column flex-sm-row align-items-center justify-content-between gap-2 small text-muted">
                <div>
                    &copy; <?= date('Y') ?> <strong>CampusStock</strong> — Üniversite Kırtasiye Stok &amp; Satış Platformu. Tüm Hakları Saklıdır.
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Kırtasiye v1.0</span>
                    <button type="button" class="btn btn-link btn-sm text-decoration-none text-muted p-0" data-bs-toggle="modal" data-bs-target="#privacyInfoModal">Gizlilik &amp; Güvenlik</button>
                    <span>&middot;</span>
                    <button type="button" class="btn btn-link btn-sm text-decoration-none text-muted p-0" data-bs-toggle="modal" data-bs-target="#helpGuideModal">Kullanım Kılavuzu</button>
                </div>
            </div>
        </div>
    </footer>

    <!-- Gizlilik & Güvenlik Modal -->
    <div class="modal fade" id="privacyInfoModal" tabindex="-1" aria-labelledby="privacyInfoTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content ds-card border-0">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="privacyInfoTitle"><i class="bi bi-shield-check text-primary me-2"></i>Gizlilik ve Veri Güvenliği</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body small text-muted">
                    <p class="mb-2"><strong>CampusStock</strong> parolaları saklamaz ve loglamaz; parolalar Supabase Auth'ta hash'lenmiş olarak tutulur.</p>
                    <p class="mb-2">Oturum çerezleri <code>HttpOnly</code> ve <code>SameSite=Lax</code> bayraklarıyla korunur. API erişimleri süreli <code>Bearer Token</code> ile yetkilendirilir.</p>
                    <p class="mb-0">Form işlemleri CSRF doğrulaması, çıktı alanları ise XSS korumasıyla güvence altına alınmıştır.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Kullanım Kılavuzu Modal -->
    <div class="modal fade" id="helpGuideModal" tabindex="-1" aria-labelledby="helpGuideTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content ds-card border-0">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="helpGuideTitle"><i class="bi bi-question-circle text-primary me-2"></i>Hızlı Kullanım Kılavuzu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body small text-muted">
                    <ul class="mb-0 ps-3 d-flex flex-column gap-2">
                        <li><strong>Stok Giriş/Çıkış:</strong> Sol menüdeki hızlı işlem butonlarıyla anında stok güncelleyebilirsiniz.</li>
                        <li><strong>Siparişler &amp; İadeler:</strong> Siparişler ekranından sipariş durumunu güncelleyebilir, öğrencilerin açtığı iade taleplerini İade Talepleri ekranından onaylayabilir veya reddedebilirsiniz.</li>
                        <li><strong>Üniversite &amp; Kırtasiyeler:</strong> Kampüs şubelerini ve çalışma saatlerini yönetebilirsiniz.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/scripts.php'; ?>

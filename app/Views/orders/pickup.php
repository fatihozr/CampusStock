<?php

declare(strict_types=1);

/**
 * Gel-Al teslimi (OrderController::pickup). Öğrenci kasada teslim kodunu söyler; kırtasiye kodu girer,
 * siparişin ürünlerini ve öğrenciyi görür, "Teslim et" ile siparişi kapatır. Kod adrese yazılmaz: arama da teslim de POST'tur.
 *
 * @var string                    $code
 * @var array<string, mixed>|null $order
 * @var string|null               $lookupError
 * @var bool                      $canDeliver
 * @var string|null               $flashSuccess
 * @var string|null               $flashError
 */

use App\Helpers\Csrf;
use App\Services\OrderStatusService;

include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/page-start.php'; ?>
        <div class="container-fluid p-0">
            <?php
            $heading = 'Teslim kodu';
            $lead = 'Gel-Al siparişini öğrencinin teslim koduyla bulun ve teslim edin.';
            $backUrl = 'orders';
            $backLabel = 'Siparişlere dön';
            include dirname(__DIR__) . '/partials/page-header.php';
            include dirname(__DIR__) . '/partials/flash.php';
            ?>

            <form method="POST" action="<?= e(base_url('orders/pickup/find')) ?>" class="card border-0 shadow-sm p-3 mb-4" role="search">
                <?= Csrf::field() ?>
                <label for="pickup-code" class="form-label fw-semibold">Teslim kodu</label>
                <div class="d-flex flex-wrap gap-2">
                    <input type="text" id="pickup-code" name="code" class="form-control font-monospace text-uppercase pickup-code-input<?= $lookupError !== null ? ' is-invalid' : '' ?>"
                           value="<?= e($code) ?>" placeholder="CS-0012-7K3P-M4QX" required autocomplete="off" autocapitalize="characters" spellcheck="false"
                           maxlength="<?= OrderStatusService::PICKUP_CODE_MAX_LENGTH ?>" pattern="\s*[Cc][Ss]-\d{1,10}-[A-Za-z0-9]{4}-?[A-Za-z0-9]{4}\s*"
                           aria-describedby="pickup-code-help<?= $lookupError !== null ? ' pickup-code-error' : '' ?>">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1" aria-hidden="true"></i>Bul</button>
                </div>
                <small id="pickup-code-help" class="text-muted mt-1">Kod öğrencinin "Siparişlerim" sayfasında yazar. Büyük-küçük harf fark etmez.</small>
                <?php if ($lookupError !== null): ?>
                    <div id="pickup-code-error" class="invalid-feedback d-block" role="alert"><?= e($lookupError) ?></div>
                <?php endif; ?>
            </form>

            <?php if ($order !== null): ?>
                <section class="card border-0 shadow-sm" aria-labelledby="pickup-order-title">
                    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h2 id="pickup-order-title" class="h6 fw-bold mb-0">
                            Sipariş <span class="font-monospace"><?= e($order['order_no'] ?? '—') ?></span>
                        </h2>
                        <?php $status = $order['order_status'] ?? null; include dirname(__DIR__) . '/partials/status-badge.php'; ?>
                    </div>
                    <div class="card-body">
                        <dl class="row small mb-3">
                            <dt class="col-sm-3 text-muted fw-normal">Öğrenci</dt>
                            <dd class="col-sm-9"><?= e($order['student_full_name'] ?? '—') ?></dd>
                            <dt class="col-sm-3 text-muted fw-normal">Kırtasiye</dt>
                            <dd class="col-sm-9"><?= e($order['store_name'] ?? '—') ?></dd>
                            <dt class="col-sm-3 text-muted fw-normal">Ödeme</dt>
                            <dd class="col-sm-9"><?= e($order['payment_method'] ?? '—') ?> · <?= e($order['payment_status'] ?? '—') ?></dd>
                            <dt class="col-sm-3 text-muted fw-normal">Toplam</dt>
                            <dd class="col-sm-9 fw-bold"><?= e(number_format((float)($order['final_amount'] ?? 0), 2, ',', '.')) ?> ₺</dd>
                        </dl>
                        <ul class="list-group list-group-flush mb-3" aria-label="Teslim edilecek ürünler">
                            <?php foreach ($order['items'] ?? [] as $item): ?>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span><?= e($item['product_name'] ?? '—') ?></span>
                                    <span class="fw-semibold"><?= e((string)(int)($item['quantity'] ?? 0)) ?> adet</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <?php if ($canDeliver): ?>
                            <form method="POST" action="<?= e(base_url('orders/pickup')) ?>" data-confirm="Sipariş öğrenciye teslim edildi olarak kapatılsın mı?">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="code" value="<?= e($code) ?>">
                                <button type="submit" class="btn btn-success"><i class="bi bi-bag-check me-1" aria-hidden="true"></i>Teslim et</button>
                            </form>
                        <?php else: ?>
                            <p class="text-muted small mb-0" role="status">Bu sipariş "<?= e((string)($order['order_status'] ?? '—')) ?>" durumunda; teslim edilemez.</p>
                        <?php endif; ?>
                    </div>
                </section>
            <?php elseif ($code === '' && $lookupError === null): ?>
                <?php
                $emptyTitle = 'Kod bekleniyor';
                $emptyText = 'Öğrencinin söylediği teslim kodunu yukarıya yazın.';
                $emptyIcon = 'bi-upc-scan';
                include dirname(__DIR__) . '/partials/empty-state.php';
                ?>
            <?php endif; ?>
        </div>
<?php include dirname(__DIR__) . '/partials/page-end.php'; ?>

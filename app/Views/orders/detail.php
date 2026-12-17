<?php

declare(strict_types=1);

/**
 * @var array<string, mixed>         $order
 * @var list<\App\Enums\OrderStatus> $nextStatuses
 * @var bool                         $statusKnown
 * @var bool                         $canWrite
 * @var bool                         $awaitsPickup Gel-Al siparişi teslim kodunu bekliyor
 * @var bool                         $canShip      kargolu sipariş kargoya verilebilir
 * @var bool                         $canPickup    teslim kodu ekranı açık (yalnızca KAdmin)
 * @var list<\App\Enums\ShippingCarrier> $carriers
 * @var array<string, string>        $shipInput
 * @var array<string, string>        $shipErrors
 */

use App\Helpers\Csrf;

include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content" id="main-content">
        <div class="container-fluid p-0">
            <div class="mb-4">
                <a href="<?= e(base_url('orders' . (isset($order['store_id']) ? '?store_id=' . (int)$order['store_id'] : ''))) ?>" class="btn btn-sm btn-outline-secondary mb-2">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Siparişlere dön
                </a>
                <h1 class="h4 fw-bold mb-0">Sipariş <span class="text-primary font-monospace"><?= e($order['order_no'] ?? '—') ?></span></h1>
            </div>

            <?php if (!empty($_SESSION['flash_message'])): ?>
                <?php $flashType = in_array($_SESSION['flash_type'] ?? '', ['success', 'danger', 'warning', 'info'], true) ? $_SESSION['flash_type'] : 'info'; ?>
                <div class="alert alert-<?= e($flashType) ?> alert-dismissible fade show" role="status">
                    <?= e($_SESSION['flash_message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
                <?php unset($_SESSION['flash_message'], $_SESSION['flash_type']); ?>
            <?php endif; ?>

            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white py-3"><h2 class="h6 fw-bold mb-0">Ürünler</h2></div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light small text-muted">
                                    <tr>
                                        <th>Ürün</th>
                                        <th class="text-center">Adet</th>
                                        <th class="text-end">Birim fiyat</th>
                                        <th class="text-end">Satır toplamı</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($order['items'] ?? [] as $item): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e($item['product_name'] ?? '—') ?></td>
                                            <td class="text-center"><?= e((string)(int)($item['quantity'] ?? 0)) ?></td>
                                            <td class="text-end"><?= e(number_format((float)($item['unit_price'] ?? 0), 2, ',', '.')) ?> ₺</td>
                                            <td class="text-end fw-bold"><?= e(number_format((float)($item['line_total'] ?? 0), 2, ',', '.')) ?> ₺</td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm p-3 mb-3">
                        <h2 class="h6 fw-bold border-bottom pb-2 mb-3">Sipariş bilgileri</h2>
                        <dl class="row small mb-0">
                            <dt class="col-5 text-muted fw-normal">Tarih</dt>
                            <dd class="col-7"><?= e(!empty($order['created_at']) ? date('d.m.Y H:i', strtotime((string)$order['created_at'])) : '—') ?></dd>
                            <dt class="col-5 text-muted fw-normal">Öğrenci</dt>
                            <dd class="col-7"><?= e($order['student_full_name'] ?? '—') ?></dd>
                            <dt class="col-5 text-muted fw-normal">Kırtasiye</dt>
                            <dd class="col-7"><?= e($order['store_name'] ?? '—') ?></dd>
                            <dt class="col-5 text-muted fw-normal">Teslimat</dt>
                            <dd class="col-7">
                                <?php $delivery = \App\Enums\DeliveryType::tryFrom((string)($order['delivery_type'] ?? '')); ?>
                                <?= e($delivery?->label() ?? '—') ?>
                                <?php if ($delivery === \App\Enums\DeliveryType::Shipping): ?>
                                    · Kargo ücreti <?= $order['shipping_fee'] !== null ? e(number_format((float)$order['shipping_fee'], 2, ',', '.')) . ' ₺' : '—' ?>
                                <?php endif; ?>
                            </dd>
                            <?php if ($delivery === \App\Enums\DeliveryType::Shipping): ?>
                                <?php
                                // Kargolu siparişte kırtasiye paketi gönderebilmek için öğrencinin telefonunu ve adresini görür.
                                $address = is_array($order['shipping_address'] ?? null) ? $order['shipping_address'] : [];
                                $region = implode(' / ', array_filter([$address['district'] ?? null, $address['city'] ?? null]));
                                $addressLines = array_filter([
                                    $address['street'] ?? null,
                                    $address['neighborhood'] ?? null,
                                    trim($region . ' ' . ($address['zip_code'] ?? '')),
                                ]);
                                ?>
                                <dt class="col-5 text-muted fw-normal">Telefon</dt>
                                <dd class="col-7">
                                    <?php if (!empty($order['student_phone'])): ?>
                                        <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string)$order['student_phone'])) ?>"><?= e($order['student_phone']) ?></a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </dd>
                                <dt class="col-5 text-muted fw-normal">Teslimat adresi</dt>
                                <dd class="col-7">
                                    <?php if ($addressLines === []): ?>
                                        —
                                    <?php else: ?>
                                        <address class="mb-0">
                                            <?php foreach ($addressLines as $line): ?>
                                                <span class="d-block"><?= e($line) ?></span>
                                            <?php endforeach; ?>
                                        </address>
                                    <?php endif; ?>
                                </dd>
                                <dt class="col-5 text-muted fw-normal">Kargo</dt>
                                <dd class="col-7">
                                    <?= e($order['carrier'] ?? '—') ?>
                                    <?php if (!empty($order['tracking_no'])): ?>
                                        <span class="d-block font-monospace"><?= e($order['tracking_no']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($order['estimated_delivery'])): ?>
                                        <span class="d-block text-muted">Tahmini teslim <?= e(date('d.m.Y', strtotime((string)$order['estimated_delivery']))) ?></span>
                                    <?php endif; ?>
                                </dd>
                            <?php endif; ?>
                            <dt class="col-5 text-muted fw-normal">Ödeme</dt>
                            <dd class="col-7"><?= e($order['payment_method'] ?? '—') ?> · <?= e($order['payment_status'] ?? '—') ?></dd>
                            <dt class="col-5 text-muted fw-normal">Durum</dt>
                            <dd class="col-7"><?php $status = $order['order_status'] ?? null; include dirname(__DIR__) . '/partials/status-badge.php'; ?></dd>
                            <dt class="col-5 text-muted fw-normal">Toplam</dt>
                            <dd class="col-7 fw-bold text-primary"><?= e(number_format((float)($order['final_amount'] ?? 0), 2, ',', '.')) ?> ₺</dd>
                        </dl>
                    </div>

                    <?php if ($canWrite && $awaitsPickup): ?>
                        <p class="small mb-3" role="note">
                            <?php if ($canPickup): ?>
                                <i class="bi bi-upc-scan me-1" aria-hidden="true"></i>Gel-Al siparişi öğrencinin teslim koduyla teslim edilir:
                                <a href="<?= e(base_url('orders/pickup')) ?>">Teslim kodu</a>.
                            <?php else: ?>
                                <i class="bi bi-upc-scan me-1" aria-hidden="true"></i>Gel-Al siparişini kırtasiye, öğrencinin teslim koduyla teslim eder.
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                    <?php if ($canWrite && $canShip): ?>
                        <?php include __DIR__ . '/partials/ship-form.php'; ?>
                    <?php endif; ?>
                    <?php if ($canWrite && $nextStatuses !== []): ?>
                        <form method="POST" action="<?= e(base_url('orders/status')) ?>" class="card border-0 shadow-sm p-3">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= e((string)(int)$order['id']) ?>">
                            <label for="order-status" class="form-label fw-semibold">Durumu değiştir</label>
                            <select id="order-status" name="status" class="form-select mb-2" required>
                                <?php foreach ($nextStatuses as $next): ?>
                                    <option value="<?= e($next->value) ?>"><?= e($next->value) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted d-block mb-2">İptal edilen siparişin ürünleri stoğa geri eklenir. Teslim edildi ve İptal edildi son durumlardır.</small>
                            <button type="submit" class="btn btn-primary">Güncelle</button>
                        </form>
                    <?php elseif (!$statusKnown): ?>
                        <p class="text-muted small">Sipariş durumu tanınmıyor; durumu buradan değiştirilemez.</p>
                    <?php elseif ($nextStatuses === []): ?>
                        <p class="text-muted small">Bu sipariş son durumunda; durumu değiştirilemez.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>

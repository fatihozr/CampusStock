<?php

declare(strict_types=1);

/**
 * Kargolu siparişi kargoya verme formu (orders/detail.php). POST /orders/ship → OrderStatusService::ship.
 * Hatalı gönderimde girilen değerler ve alan hataları oturumdan gelir (OrderController::detail).
 *
 * @var array<string, mixed>              $order
 * @var list<\App\Enums\ShippingCarrier>  $carriers
 * @var array<string, string>             $shipInput
 * @var array<string, string>             $shipErrors
 */

use App\Helpers\Csrf;
use App\Services\OrderStatusService;

$shipInvalid = fn (string $field): string => isset($shipErrors[$field]) ? ' is-invalid' : '';
$shipDescribedBy = fn (string $field, string $help = ''): string => trim($help . (isset($shipErrors[$field]) ? ' ship-' . $field . '-error' : ''));
$today = new DateTimeImmutable('today', new DateTimeZone(\App\Config\App::TIMEZONE));
?>
<form method="POST" action="<?= e(base_url('orders/ship')) ?>" id="ship-form" class="card border-0 shadow-sm p-3 mb-3" aria-labelledby="ship-form-title">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= e((string)(int)$order['id']) ?>">
    <h2 id="ship-form-title" class="h6 fw-bold mb-3">Kargoya ver</h2>

    <div class="mb-2">
        <label for="ship-carrier" class="form-label">Kargo firması</label>
        <select id="ship-carrier" name="carrier" class="form-select<?= $shipInvalid('carrier') ?>" required<?= $shipDescribedBy('carrier') !== '' ? ' aria-describedby="' . e($shipDescribedBy('carrier')) . '"' : '' ?>>
            <option value="">Seçin</option>
            <?php foreach ($carriers as $carrier): ?>
                <option value="<?= e($carrier->value) ?>"<?= ($shipInput['carrier'] ?? '') === $carrier->value ? ' selected' : '' ?>><?= e($carrier->value) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($shipErrors['carrier'])): ?><div id="ship-carrier-error" class="invalid-feedback"><?= e($shipErrors['carrier']) ?></div><?php endif; ?>
    </div>

    <div class="mb-2">
        <label for="ship-tracking" class="form-label">Takip numarası</label>
        <input type="text" id="ship-tracking" name="tracking_no" class="form-control font-monospace text-uppercase<?= $shipInvalid('tracking_no') ?>"
               value="<?= e($shipInput['tracking_no'] ?? '') ?>" required minlength="5" maxlength="30" pattern="[A-Za-z0-9\-]{5,30}"
               autocomplete="off" spellcheck="false" aria-describedby="<?= e($shipDescribedBy('tracking_no', 'ship-tracking-help')) ?>">
        <small id="ship-tracking-help" class="text-muted">5-30 karakter; harf, rakam ve tire.</small>
        <?php if (isset($shipErrors['tracking_no'])): ?><div id="ship-tracking_no-error" class="invalid-feedback"><?= e($shipErrors['tracking_no']) ?></div><?php endif; ?>
    </div>

    <div class="mb-3">
        <label for="ship-estimated" class="form-label">Tahmini teslim <span class="text-muted">(isteğe bağlı)</span></label>
        <input type="date" id="ship-estimated" name="estimated_delivery" class="form-control<?= $shipInvalid('estimated_delivery') ?>"
               value="<?= e($shipInput['estimated_delivery'] ?? '') ?>" min="<?= e($today->format('Y-m-d')) ?>"
               max="<?= e($today->modify('+' . OrderStatusService::MAX_DELIVERY_DAYS . ' days')->format('Y-m-d')) ?>"<?= $shipDescribedBy('estimated_delivery') !== '' ? ' aria-describedby="' . e($shipDescribedBy('estimated_delivery')) . '"' : '' ?>>
        <?php if (isset($shipErrors['estimated_delivery'])): ?><div id="ship-estimated_delivery-error" class="invalid-feedback"><?= e($shipErrors['estimated_delivery']) ?></div><?php endif; ?>
    </div>

    <button type="submit" class="btn btn-primary"><i class="bi bi-truck me-1" aria-hidden="true"></i>Kargoya ver</button>
</form>
<?php unset($shipInvalid, $shipDescribedBy, $today);

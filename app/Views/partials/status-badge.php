<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;

/**
 * Ortak bileşen: durum rozeti. Sipariş, iade ve kırtasiye başvurusu durumları aynı renk dilini kullanır:
 * bekleyen sarı, süren mavi, olumlu sonuç yeşil, olumsuz sonuç kırmızı. Renk tek başına anlam taşımaz;
 * rozette durumun adı yazar.
 * Başvuru durumları (Beklemede, Onaylandı, Reddedildi) sipariş ve iade durumlarıyla aynı adları taşır.
 *
 * Kullanım: $status = $order['order_status']; include dirname(__DIR__) . '/partials/status-badge.php';
 *
 * @var string|null $status
 * @var string|null $statusPrefix rozetin başına eklenecek metin (ör. "İade: ")
 */
$statusText = trim((string)($status ?? ''));
$statusClass = match ($statusText) {
    OrderStatus::Pending->value, ReturnStatus::Requested->value          => 'ds-badge-warning',
    OrderStatus::Preparing->value, OrderStatus::Shipped->value           => 'ds-badge-primary',
    OrderStatus::Approved->value, OrderStatus::Delivered->value,
    ReturnStatus::Completed->value                                    => 'ds-badge-success',
    OrderStatus::Cancelled->value, ReturnStatus::Rejected->value         => 'ds-badge-danger',
    default                                                             => 'ds-badge-neutral',
};
?>
<span class="ds-badge <?= e($statusClass) ?>"><?= e(($statusPrefix ?? '') . ($statusText !== '' ? $statusText : '—')) ?></span>
<?php unset($status, $statusPrefix, $statusText, $statusClass);

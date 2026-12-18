<?php

declare(strict_types=1);

/**
 * Mağazanın başı (Defter teması): sayfanın tek <h1>'i ve yapışkan not üzerinde kırtasiye seçimi
 * (shop/partials/store-list.php). Bilerek kısa tutulur; telefonda da ürün kartları ilk ekrana yakın
 * başlasın. Notun altındaki ücretsiz kargo sınırı DeliveryType::FREE_SHIPPING_THRESHOLD'dan gelir;
 * ödeme penceresindeki metinle aynıdır.
 *
 * @var list<array> $stores
 * @var array|null $selectedStore
 */

use App\Enums\DeliveryType;

?>
<section class="defter-karsilama" aria-labelledby="shop-title">
    <h1 id="shop-title" class="defter-baslik">Bugün <mark>listende</mark> ne var?</h1>
    <div class="yapiskan-not">
        <?php include __DIR__ . '/store-list.php'; ?>
        <p class="yapiskan-not-alt">
            <i class="icon icon-truck" aria-hidden="true"></i>
            <?= e(number_format(DeliveryType::FREE_SHIPPING_THRESHOLD, 2, ',', '.')) ?> ₺ ve üstü siparişlerde kargo ücretsiz
        </p>
    </div>
</section>

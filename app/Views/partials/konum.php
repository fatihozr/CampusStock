<?php
/**
 * Konum yolu (breadcrumb): "Kırtasiyeler › Merkez Kampüs Kırtasiyesi › Defter › A4 Spiralli Defter"
 * Son öğe bulunulan sayfadır ve bağlantı değildir (aria-current="page").
 * Adı sunucuda bilinmeyen öğeler data-konum-* ile işaretlenir ve sayfa betiği doldurur.
 *
 * @var list<array{0: string, 1: ?string, 2?: string}> $konum [ad, adres|null, data anahtarı]
 */
$son = count($konum) - 1;
?>
        <nav class="konum" aria-label="Konum">
            <ol class="breadcrumb">
<?php foreach ($konum as $i => $oge): ?>
<?php [$ad, $adres] = $oge; $veriAnahtari = isset($oge[2]) ? ' data-konum-' . e($oge[2]) : ''; ?>
<?php if ($i === $son || $adres === null): ?>
                <li class="breadcrumb-item active"<?= $i === $son ? ' aria-current="page"' : '' ?><?= $veriAnahtari ?>><?= e($ad) ?></li>
<?php else: ?>
                <li class="breadcrumb-item"><a href="<?= e($adres) ?>"<?= $veriAnahtari ?>><?= e($ad) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
            </ol>
        </nav>

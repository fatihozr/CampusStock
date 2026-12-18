<?php

declare(strict_types=1);

/**
 * Herkese açık ana sayfa (HomeController::index). Site tanıtımı, nasıl çalıştığı, roller ve
 * kırtasiyesi olan kampüslerin listesi. JavaScript gerekmez; bağlantılar ve bölüm çapaları yeterlidir.
 *
 * @var bool        $isLoggedIn
 * @var string      $homePath   oturum açıksa başlangıç sayfası (öğrenci /shop, yönetici /dashboard)
 * @var string      $homeLabel  o bağlantının metni
 * @var list<array{id: int, name: string, stores: list<array{id: int, name: string, address: string|null, opens_at: string|null, closes_at: string|null}>}> $campuses
 * @var int         $storeCount
 * @var string|null $loadError
 */

$pageStyles = ['css/home.css'];
$defterTheme = true;
$bodyClass = 'home-govde';
$loadAppScript = false;
include dirname(__DIR__) . '/partials/header.php';

$hours = static fn (array $store): string => $store['opens_at'] !== null && $store['closes_at'] !== null
    ? $store['opens_at'] . '–' . $store['closes_at']
    : '—';
?>
<header class="home-ust">
    <nav class="home-nav container" aria-label="Ana menü">
        <a href="<?= e(base_url('/')) ?>" class="home-marka">
            <span class="home-marka-ikon" aria-hidden="true"><i class="icon icon-bag-heart-fill"></i></span>
            CampusStock
        </a>
        <ul class="home-nav-baglantilar">
            <li class="d-none d-md-block"><a href="#nasil-calisir">Nasıl çalışır?</a></li>
            <li class="d-none d-md-block"><a href="#kampusler">Kırtasiyeler</a></li>
            <?php if ($isLoggedIn): ?>
                <li><a href="<?= e(base_url($homePath)) ?>" class="btn btn-primary btn-sm"><?= e($homeLabel) ?></a></li>
            <?php else: ?>
                <li><a href="<?= e(base_url('login')) ?>" class="btn btn-outline-primary btn-sm">Giriş yap</a></li>
                <li><a href="<?= e(base_url('register')) ?>" class="btn btn-primary btn-sm">Kayıt ol</a></li>
            <?php endif; ?>
        </ul>
    </nav>
</header>

<main id="main-content" tabindex="-1">
    <section class="home-giris" aria-labelledby="home-baslik">
        <div class="container">
            <p class="home-ust-baslik el-yazisi">Üniversite öğrencileri için</p>
            <h1 id="home-baslik" class="home-baslik">Kampüsündeki kırtasiyeden <mark>çevrim içi</mark> sipariş ver</h1>
            <p class="home-aciklama">
                Üniversitendeki kırtasiyelerin ürünlerini, fiyatlarını ve stoklarını gör; sepetine ekle, siparişini ver
                ve durumunu hesabından takip et.
            </p>
            <div class="home-eylemler">
                <?php if ($isLoggedIn): ?>
                    <a href="<?= e(base_url($homePath)) ?>" class="btn btn-primary btn-lg"><?= e($homeLabel) ?></a>
                <?php else: ?>
                    <a href="<?= e(base_url('register')) ?>" class="btn btn-primary btn-lg">Öğrenci olarak kayıt ol</a>
                    <a href="<?= e(base_url('login')) ?>" class="btn btn-outline-primary btn-lg">Giriş yap</a>
                <?php endif; ?>
            </div>
            <?php if ($loadError === null && $storeCount > 0): ?>
                <p class="home-sayac">
                    <strong><?= e((string)count($campuses)) ?></strong> üniversitede
                    <strong><?= e((string)$storeCount) ?></strong> kırtasiye
                </p>
            <?php endif; ?>
        </div>
    </section>

    <section id="nasil-calisir" class="home-bolum" aria-labelledby="nasil-baslik">
        <div class="container">
            <h2 id="nasil-baslik" class="home-bolum-baslik">Nasıl çalışır?</h2>
            <ol class="home-adimlar">
                <li class="home-adim">
                    <span class="home-adim-no" aria-hidden="true">1</span>
                    <h3>Kayıt ol</h3>
                    <p>E-posta adresinle hesap aç ve üniversiteni seç. Mağazada yalnızca kendi kampüsünün kırtasiyeleri görünür.</p>
                </li>
                <li class="home-adim">
                    <span class="home-adim-no" aria-hidden="true">2</span>
                    <h3>Ürünleri seç</h3>
                    <p>Kırtasiyeyi seç, ürünleri kategoriye göre filtrele ve sepetine ekle. Fiyat ve stok kırtasiyenin güncel bilgisidir.</p>
                </li>
                <li class="home-adim">
                    <span class="home-adim-no" aria-hidden="true">3</span>
                    <h3>Siparişini takip et</h3>
                    <p>Ödemeyi tamamla; siparişin hazırlanıyor, kargoda ya da teslim edildi olarak hesabında görünür. Gerekirse iade iste.</p>
                </li>
            </ol>
        </div>
    </section>

    <section class="home-bolum home-bolum-acik" aria-labelledby="roller-baslik">
        <div class="container">
            <h2 id="roller-baslik" class="home-bolum-baslik">Kimler kullanır?</h2>
            <div class="home-roller">
                <article class="home-rol">
                    <i class="icon icon-mortarboard" aria-hidden="true"></i>
                    <h3>Öğrenci</h3>
                    <p>Kampüsündeki kırtasiyelerden sipariş verir, siparişlerini ve iadelerini izler.</p>
                </article>
                <article class="home-rol">
                    <i class="icon icon-shop" aria-hidden="true"></i>
                    <h3>Kırtasiye yöneticisi</h3>
                    <p>Kendi kırtasiyesinin ürünlerini, fiyatlarını ve stoğunu yönetir; gelen siparişleri hazırlar.</p>
                </article>
                <article class="home-rol">
                    <i class="icon icon-shield-check" aria-hidden="true"></i>
                    <h3>Genel yönetici</h3>
                    <p>Üniversiteleri, kırtasiyeleri, kategorileri ve kullanıcıları yönetir; kırtasiye başvurularını değerlendirir.</p>
                </article>
            </div>
            <div class="home-basvuru">
                <div>
                    <h3>Kampüste kırtasiye mi işletiyorsun?</h3>
                    <p>Öğrenci hesabınla giriş yapıp başvur. Başvurun onaylanınca kırtasiyen sisteme eklenir ve kırtasiye paneline geçersin.</p>
                </div>
                <a href="<?= e(base_url('store-application')) ?>" class="btn btn-accent">Kırtasiye başvurusu</a>
            </div>
        </div>
    </section>

    <section id="kampusler" class="home-bolum" aria-labelledby="kampus-baslik">
        <div class="container">
            <h2 id="kampus-baslik" class="home-bolum-baslik">Kampüsler ve kırtasiyeler</h2>
            <?php if ($loadError !== null): ?>
                <div class="alert alert-warning" role="status"><?= e($loadError) ?></div>
            <?php elseif ($campuses === []): ?>
                <?php
                $emptyTitle = 'Henüz kırtasiye eklenmedi';
                $emptyText = 'İlk kırtasiye onaylandığında burada görünecek.';
                $emptyIcon = 'icon-shop';
                include dirname(__DIR__) . '/partials/empty-state.php';
                ?>
            <?php else: ?>
                <div class="home-kampusler">
                    <?php foreach ($campuses as $campus): ?>
                        <section class="home-kampus" aria-labelledby="kampus-<?= e((string)$campus['id']) ?>">
                            <h3 id="kampus-<?= e((string)$campus['id']) ?>"><i class="icon icon-building" aria-hidden="true"></i><?= e($campus['name']) ?></h3>
                            <ul class="home-kirtasiyeler">
                                <?php foreach ($campus['stores'] as $store): ?>
                                    <li>
                                        <span class="home-kirtasiye-ad"><?= e($store['name']) ?></span>
                                        <span class="home-kirtasiye-bilgi"><i class="icon icon-geo-alt" aria-hidden="true"></i><?= e($store['address'] ?? '—') ?></span>
                                        <span class="home-kirtasiye-bilgi"><i class="icon icon-clock" aria-hidden="true"></i><span class="visually-hidden">Çalışma saatleri: </span><?= e($hours($store)) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<footer class="home-alt">
    <div class="container">
        <span>CampusStock — kampüs kırtasiyeleri için sipariş ve stok platformu</span>
        <span class="d-inline-flex gap-3">
            <a href="<?= e(base_url('kvkk')) ?>">Aydınlatma metni</a>
            <a href="<?= e(base_url('login')) ?>">Giriş</a>
        </span>
    </div>
</footer>
<?php include dirname(__DIR__) . '/partials/scripts.php'; ?>

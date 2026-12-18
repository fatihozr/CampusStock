<?php

declare(strict_types=1);

/**
 * GET /kvkk: kişisel verilerin işlenmesine ilişkin aydınlatma metni (6698 sayılı KVKK, m.10).
 * Herkese açıktır; kayıt formundaki onay kutusu ve ana sayfanın alt bilgisi buraya bağlanır.
 * Metin yalnızca uygulamada gerçekten tutulan verileri sayar (docs/requirements.md, 4. bölüm).
 *
 * @var bool   $isLoggedIn
 * @var string $homePath
 * @var string $homeLabel
 */

$pageStyles = ['css/home.css'];
$defterTheme = true;
$bodyClass = 'home-govde';
$loadAppScript = false;
include dirname(__DIR__) . '/partials/header.php';
?>
<header class="home-ust">
    <nav class="home-nav container" aria-label="Ana menü">
        <a href="<?= e(base_url('/')) ?>" class="home-marka">
            <span class="home-marka-ikon" aria-hidden="true"><i class="icon icon-bag-heart-fill"></i></span>
            CampusStock
        </a>
        <ul class="home-nav-baglantilar">
            <?php if ($isLoggedIn): ?>
                <li><a href="<?= e(base_url($homePath)) ?>" class="btn btn-primary btn-sm"><?= e($homeLabel) ?></a></li>
            <?php else: ?>
                <li><a href="<?= e(base_url('login')) ?>" class="btn btn-outline-primary btn-sm">Giriş yap</a></li>
                <li><a href="<?= e(base_url('register')) ?>" class="btn btn-primary btn-sm">Kayıt ol</a></li>
            <?php endif; ?>
        </ul>
    </nav>
</header>

<main id="main-content" tabindex="-1" class="container yasal-metin">
    <h1>Kişisel verilerin işlenmesine ilişkin aydınlatma metni</h1>
    <p class="yasal-not">
        CampusStock bir ders projesidir. Bu metin, 6698 sayılı Kişisel Verilerin Korunması Kanunu'nun
        10. maddesi uyarınca uygulamanın hangi verileri neden tuttuğunu açıklar.
    </p>

    <h2>Hangi verileri işliyoruz?</h2>
    <ul>
        <li><strong>Kimlik ve iletişim:</strong> ad, soyad, e-posta adresi, telefon numarası.</li>
        <li><strong>Adres:</strong> il, ilçe, mahalle, açık adres ve posta kodu.</li>
        <li><strong>Üniversite:</strong> kayıtta seçtiğiniz üniversite; size o kampüsteki kırtasiyeler gösterilir.</li>
        <li><strong>Sipariş:</strong> sepetiniz, siparişleriniz, iade talepleriniz, verdiğiniz puan ve yorumlar.</li>
        <li><strong>Ödeme:</strong> ödeme yöntemi ve kartla ödemede yalnızca kart sahibinin adı ile kartın son 4 hanesi.
            Tam kart numarası ve CVV sunucuya gönderilmez ve saklanmaz.</li>
        <li><strong>Giriş güvenliği:</strong> hatalı giriş denemelerinde e-posta ve IP adresinin tek yönlü özeti,
            en fazla 15 dakika tutulur.</li>
    </ul>
    <p>Şifreniz uygulamada saklanmaz; Supabase Auth tarafından tek yönlü olarak şifrelenmiş (hash) biçimde tutulur.</p>

    <h2>Hangi amaçla ve hangi hukuki sebeple?</h2>
    <p>
        Verileriniz hesabınızı açmak, siparişinizi kırtasiyeye iletmek, Gel-Al ya da kargo ile teslim etmek,
        iade ve değerlendirme işlemlerini yürütmek ve hesabınızı korumak için işlenir. Hukuki sebep, sizinle
        kurulan üyelik ilişkisinin kurulması ve ifası için verinin işlenmesinin gerekli olmasıdır (KVKK m.5/2-c).
    </p>

    <h2>Kimlere aktarılıyor?</h2>
    <ul>
        <li><strong>Sipariş verdiğiniz kırtasiye:</strong> siparişi hazırlamak ve teslim etmek için adınız ve
            siparişinizin içeriği; kargolu siparişte paketi gönderebilmesi için ayrıca telefon numaranız ve
            profilinizdeki adresiniz.</li>
        <li><strong>Genel Admin (site yöneticisi):</strong> üye listesinde kimlik, iletişim ve adres bilgileriniz.</li>
        <li><strong>Supabase:</strong> verilerin saklandığı bulut veritabanı ve kimlik doğrulama hizmeti.</li>
    </ul>
    <p>Ürün yorumlarınızda başkalarına yalnızca adınız ve soyadınızın baş harfi görünür.</p>

    <h2>Haklarınız</h2>
    <p>
        KVKK'nın 11. maddesi uyarınca verilerinizin işlenip işlenmediğini öğrenme, bilgi isteme, düzeltilmesini
        veya silinmesini isteme ve itiraz etme haklarına sahipsiniz. E-posta adresinizi hesabınızdaki
        "E-posta ayarları" sayfasından değiştirebilirsiniz; diğer talepler için kırtasiyenizle ya da
        site yöneticisiyle iletişime geçebilirsiniz.
    </p>

    <p><a href="<?= e(base_url('register')) ?>">Kayıt sayfasına dön</a></p>
</main>

<footer class="home-alt">
    <div class="container">
        <span>CampusStock — kampüs kırtasiyeleri için sipariş ve stok platformu</span>
        <a href="<?= e(base_url('/')) ?>">Ana sayfa</a>
    </div>
</footer>
<?php include dirname(__DIR__) . '/partials/scripts.php'; ?>

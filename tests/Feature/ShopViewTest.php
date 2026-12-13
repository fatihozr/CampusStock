<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ShopService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/** /shop ve /shop/products/{id} görünümleri: partial'lar, dış JS/CSS, gruplu sepet şeridi, Sesli Oku ve erişilebilirlik. */
final class ShopViewTest extends TestCase
{
    private const PARTIALS = ['store-list', 'cart', 'cart-group', 'cart-item', 'cart-controls', 'checkout-form', 'product-list', 'product-card', 'cart-fab', 'product-reviews'];

    private static function shopViewDir(): string
    {
        return self::root() . '/app/Views/shop';
    }

    /**
     * Mağaza görünümünü üst ve alt bilgi olmadan çizer.
     *
     * @param array<string, mixed> $vars
     * @return array{0: string, 1: list<string>} HTML ve PHP uyarıları
     */
    private static function renderShop(array $vars, string $view = 'index'): array
    {
        $shopViewDir = self::shopViewDir();
        $warnings = [];
        set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$warnings): bool {
            $warnings[] = $msg . ' @ ' . basename($file) . ':' . $line;
            return true;
        });
        // Sayfa iskeleti çıkarılır; öğrenci düzeninin üst çubuğu (page-start'ın öğrenciye çizdiği) yerinde kalır.
        $code = preg_replace("#include dirname\(__DIR__\) \. '/partials/(header|footer|page-end)\.php';#", '', (string)file_get_contents($shopViewDir . '/' . $view . '.php'));
        $code = str_replace(
            "<?php include dirname(__DIR__) . '/partials/page-start.php'; ?>",
            "<?php include dirname(__DIR__) . '/partials/student-topbar.php'; ?>\n<main id=\"main-content\" class=\"student-main\">",
            (string)$code
        );
        $code = str_replace("__DIR__ . '/partials/", "'" . $shopViewDir . "/partials/", (string)$code);
        $code = str_replace('dirname(__DIR__)', var_export(dirname($shopViewDir), true), $code);
        $tmp = (string)tempnam(sys_get_temp_dir(), 'shopview');
        file_put_contents($tmp, $code);
        try {
            $html = (static function (string $__file, array $__vars): string {
                extract($__vars);
                ob_start();
                include $__file;
                return (string)ob_get_clean();
            })($tmp, $vars);
        } finally {
            unlink($tmp);
            restore_error_handler();
        }
        return [$html, $warnings];
    }

    /**
     * Gruplu sepet: her kalem [ürün, kırtasiye, ad, fiyat, stok, adet].
     *
     * @param list<array{0: int, 1: int, 2: string, 3: float, 4: int, 5: int}> $lines
     * @param array<int, string> $storeNames
     * @return array{cart: array, deliveryOptions: list<array>, canCheckout: bool}
     */
    private static function cartState(array $lines, array $storeNames): array
    {
        $groups = [];
        foreach ($lines as [$productId, $storeId, $name, $price, $stock, $quantity]) {
            $groups[$storeId] ??= ['store_id' => $storeId, 'store_name' => $storeNames[$storeId], 'items' => [], 'total' => 0.0, 'quantity' => 0];
            $groups[$storeId]['items'][$productId] = [
                'id' => $productId, 'store_id' => $storeId, 'name' => $name, 'image_url' => '', 'sale_price' => $price,
                'current_stock' => $stock, 'quantity' => $quantity, 'line_total' => round($price * $quantity, 2), 'available' => true,
            ];
            $groups[$storeId]['total'] += round($price * $quantity, 2);
            $groups[$storeId]['quantity'] += $quantity;
        }
        $cart = ['groups' => array_values($groups), 'total' => (float)array_sum(array_column($groups, 'total')), 'quantity' => (int)array_sum(array_column($groups, 'quantity'))];
        return ['cart' => $cart, 'deliveryOptions' => (new ShopService())->deliveryOptions($cart), 'canCheckout' => ShopService::canCheckout($cart)];
    }

    /** @return array<string, mixed> kartta gösterilen ürün (en düşük fiyatlı teklif) */
    private static function product(int $id, string $name, float $price, int $storeId, string $storeName, int $stock, int $sellers = 1, string $image = ''): array
    {
        return [
            'id' => $id, 'name' => $name, 'description' => null, 'category_name' => 'Yazı', 'image_url' => $image,
            'price' => $price, 'store_id' => $storeId, 'store_name' => $storeName, 'stock' => $stock, 'seller_count' => $sellers,
        ];
    }

    /** @return array{0: string, 1: list<string>} Görünüm örnek veriyle (iki kırtasiye, sepette iki kırtasiyeden kalem) */
    private static function renderSampleShop(): array
    {
        return self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => 'A'], ['id' => 2, 'name' => 'Kuzey', 'address' => 'B']],
            'selectedStore' => null,
            'products' => [self::product(1, 'Kalem', 25.5, 2, 'Kuzey', 7, 2)],
            'flashSuccess' => null, 'flashError' => null,
        ] + self::cartState([[1, 2, 'Kalem', 25.5, 7, 2], [3, 1, 'Defter', 40.0, 9, 1]], [1 => 'Merkez', 2 => 'Kuzey']));
    }

    #[TestDox("Mağaza görünümleri partial'lara bölündü; karşılama afişi yok; satır içi <style>, <script> ve style özniteliği yok; index 100 satırın altında")]
    public function testShopViewIsSplitWithoutInlineAssets(): void
    {
        $shopViewDir = self::shopViewDir();
        $shopViewSources = array_map(fn (string $p): string => (string)file_get_contents($p), array_merge(
            [$shopViewDir . '/index.php', $shopViewDir . '/product.php'],
            array_map(fn (string $n): string => $shopViewDir . '/partials/' . $n . '.php', self::PARTIALS)
        ));
        $shopCss = self::source('public/assets/css/shop.css');
        $this->assertTrue(
            array_filter(self::PARTIALS, fn (string $n): bool => !is_file($shopViewDir . '/partials/' . $n . '.php')) === [] &&
            array_filter($shopViewSources, fn (string $s): bool => (bool)preg_match('/<style|<script|\sstyle="/i', $s)) === [] &&
            count((array)file($shopViewDir . '/index.php')) < 100 &&
            is_file(self::root() . '/public/assets/css/shop.css') && !str_contains($shopCss, '.shop-hero') && !is_file($shopViewDir . '/partials/hero.php') &&
            str_contains($shopCss, '.shop-layout {') && str_contains($shopCss, '.shop-qty {') && str_contains($shopCss, '.shop-cart-group {') &&
            str_contains($shopCss, '.shop-offer {') &&
            preg_match_all('/^\.shop-cart-fab \{/m', $shopCss) === 1 && preg_match_all('/^\.shop-cart-count \{/m', $shopCss) === 1
        );
    }

    #[TestDox("shop.js ES modülü: sunucu isteği yalnızca api.js üzerinden (doğrudan fetch yok), Sesli Oku bağlı; kart numarası/CVV alanlarının name'i yok")]
    public function testShopJsUsesApiModule(): void
    {
        $shopJs = self::source('public/assets/js/shop.js');
        $this->assertTrue(
            str_contains($shopJs, 'import { api, ApiHatasi, MESAJLAR } from "./api.js";') && str_contains($shopJs, 'import { sesliOkuKur } from "./sesli-oku.js";') &&
            !str_contains($shopJs, 'fetch(') && str_contains($shopJs, 'api("shop/stock-snapshot" + suzgec') &&
            !str_contains($shopJs, 'innerHTML') && self::cardInputsHaveNoName()
        );
    }

    #[TestDox('Layout sayfaya özel stil/modül alır ve api.js için app-base meta etiketini basar')]
    public function testLayoutAcceptsPageAssets(): void
    {
        $headerSrc = self::source('app/Views/partials/header.php');
        $scriptsSrc = self::source('app/Views/partials/scripts.php');
        $this->assertTrue(
            str_contains(self::source('app/Views/partials/footer.php'), "include __DIR__ . '/scripts.php'") &&
            str_contains($headerSrc, '<meta name="app-base"') && str_contains($headerSrc, '$pageStyles ?? []') &&
            str_contains($scriptsSrc, '$pageModules ?? []') && str_contains($scriptsSrc, 'type="module"') &&
            str_contains($scriptsSrc, 'type="importmap"')
        );
    }

    #[TestDox("Kırtasiye süzgecinde ve ürün detayında olmayan ad/adres için uydurma metin yok ('—')")]
    public function testNoFabricatedStoreText(): void
    {
        $storeListSrc = self::source('app/Views/shop/partials/store-list.php');
        $productSrc = self::source('app/Views/shop/product.php');
        $this->assertTrue(
            !str_contains($storeListSrc, 'Kampüs Kırtasiyesi') && !str_contains($storeListSrc, 'Adres bilgisi bulunmuyor') &&
            str_contains($productSrc, "e(\$offer['store_address'] ?? '—')")
        );
    }

    // Görünüm örnek veriyle çizilir: uyarı yok, davranışın bağlı olduğu kimlikler ve Sesli Oku yerinde
    #[TestDox("/shop örnek veriyle uyarısız çizilir; JS'in kullandığı kimlikler, gruplu sepet, formlar ve Sesli Oku yerinde")]
    public function testShopRendersWithRequiredIds(): void
    {
        [$shopHtml, $shopWarnings] = self::renderSampleShop();
        $requiredIds = ['main-content', 'store-switch', 'cart', 'cart-heading', 'cart-groups', 'cart-empty', 'cart-group-template', 'cart-item-template',
            'cart-total', 'cart-count-badge', 'cart-store-count', 'cart-stock-warning', 'cart-checkout-open', 'cart-fab-count', 'checkout-modal',
            'checkout-form', 'demo-card-fields', 'demo-payment-confirmed', 'checkout-total', 'checkout-submit', 'products', 'shop-search',
            'shop-product-count', 'stock-sync-status', 'shop-filter-empty', 'shop-notice'];
        $missingIds = array_values(array_filter($requiredIds, fn (string $id): bool => !str_contains($shopHtml, 'id="' . $id . '"')));
        $csrfFields = substr_count($shopHtml, 'name="_csrf_token"');
        $this->assertSame([], $shopWarnings);
        $this->assertSame([], $missingIds);
        $this->assertStringContainsString('data-store-filter=""', $shopHtml);
        $this->assertStringContainsString('data-sesli-oku', $shopHtml);
        $this->assertStringContainsString('data-sesli-metin="25,50 Türk lirası"', $shopHtml);
        $this->assertGreaterThanOrEqual(6, $csrfFields);
        $this->assertMatchesRegularExpression('/name="delivery_type"\s+value="shipping"/', $shopHtml);
        $this->assertStringContainsString('/logout', $shopHtml);
        // İki kırtasiyenin grubu ayrı; kalem anahtarı ürün:kırtasiye
        $this->assertStringContainsString('data-cart-group="1"', $shopHtml);
        $this->assertStringContainsString('data-cart-group="2"', $shopHtml);
        $this->assertStringContainsString('data-cart-item="1:2"', $shopHtml);
        $this->assertStringContainsString('2 kırtasiye, her biri ayrı sipariş', $shopHtml);
        $this->assertStringNotContainsString('name="store_id" value="0"', preg_replace('#<template.*?</template>#s', '', $shopHtml));
    }

    #[TestDox('Kartın tamamı ürün detayına gider (stretched-link, klavyeyle açılır); satıcı sayısı bağlantısız "N kırtasiyede"; sepet düğmesi bağlantının dışında ve üstünde; arayüzde "en düşük" yok')]
    public function testCardLinksToDetailAndShowsSellerCount(): void
    {
        [$html] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => 'A'], ['id' => 2, 'name' => 'Kuzey', 'address' => 'B']],
            'selectedStore' => null,
            'products' => [self::product(1, 'Kalem', 25.5, 2, 'Kuzey', 7, 3), self::product(2, 'Defter', 40.0, 1, 'Merkez', 9)],
            'flashSuccess' => null, 'flashError' => null,
        ] + self::cartState([], []));

        // Kartta ürün detayına giden tek bağlantı ad bağlantısıdır; stretched-link onu kartın tamamına yayar.
        // Gerçek <a> olduğu için Tab ile odaklanır ve Enter ile açılır; ayrı tabindex veya JS tıklaması gerekmez.
        $this->assertMatchesRegularExpression('#<a class="shop-product-link stretched-link" href="' . preg_quote(base_url('shop/products/1'), '#') . '">Kalem</a>#', $html);
        $this->assertSame(2, substr_count($html, 'stretched-link'));
        $this->assertSame(2, substr_count($html, 'href="' . base_url('shop/products/')));
        // Satıcı sayısı düz metin, sayı ürüne göre değişir
        $this->assertMatchesRegularExpression('#<span class="shop-offer-count js-product-sellers">3 kırtasiyede</span>#', $html);
        $this->assertMatchesRegularExpression('#<span class="shop-offer-count js-product-sellers">1 kırtasiyede</span>#', $html);
        $this->assertStringNotContainsString('karşılaştır', $html);
        $this->assertStringNotContainsString('Yalnızca bu kırtasiyede', $html);
        // Arayüzde "en düşük" ifadesi yok; süzgecin varsayılanı yalnızca "Bütün kırtasiyeler"
        $this->assertStringNotContainsString('en düşük', mb_strtolower($html));
        $this->assertMatchesRegularExpression('#<option value=""[^>]*>Bütün kırtasiyeler</option>#', $html);
        // Sepet formu bağlantının içinde değil (iç içe etkileşimli öğe yok) ve CSS'te bağlantı katmanının üstünde
        $this->assertMatchesRegularExpression('#</a>\s*</h3>.*?data-card-cart="1:2"[^>]*>.*?name="store_id" value="2"#s', $html);
        $this->assertMatchesRegularExpression('#\.shop-product-card \.shop-card-cart \{\s*position: relative;\s*z-index: 2;#', self::source('public/assets/css/shop.css'));
        $this->assertStringContainsString('.shop-product-link:focus-visible::after', self::source('public/assets/css/shop.css'));
        // Dar kartta adet seçici ve "Sepete ekle" alt alta dizilir, düğme kartın dışına taşmaz.
        $this->assertMatchesRegularExpression('#\.shop-card-cart \{\s*container-type: inline-size;#', self::source('public/assets/css/shop.css'));
        $this->assertMatchesRegularExpression('#@container \(max-width: [0-9.]+px\) \{\s*\.shop-add-form \{\s*flex-direction: column;#', self::source('public/assets/css/shop.css'));
        $this->assertStringContainsString('Kampüsündeki ürünler', $html);

        // Ürün detayı ve shop.js'teki metinler de "en düşük" ve "karşılaştır" demez
        $shopJs = self::source('public/assets/js/shop.js');
        $this->assertStringContainsString('" kırtasiyede"', $shopJs);
        $this->assertStringNotContainsString('karşılaştır', $shopJs);
        $this->assertStringNotContainsString('en düşük', mb_strtolower((string)preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $shopJs)));
    }

    // Erişilebilirlik: çizilen sayfada etiketler, alt metinleri, gruplar ve bağlantı hedefleri
    #[TestDox('Erişilebilirlik: her görünür alanın etiketi var, görsellerin alt özniteliği var, sayfa içi bağlantılar var olan yere gider, gruplar fieldset/legend')]
    public function testAccessibility(): void
    {
        [$a11yHtml, $a11yWarnings] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => null], ['id' => 2, 'name' => 'Kuzey', 'address' => 'B']],
            'selectedStore' => ['id' => 1, 'name' => 'Merkez'],
            'products' => [self::product(1, 'Kalem', 25.5, 1, 'Merkez', 7, 1, 'k.jpg')],
            'flashSuccess' => null, 'flashError' => null,
        ] + self::cartState([[1, 1, 'Kalem', 25.5, 7, 1]], [1 => 'Merkez']));
        preg_match_all('/<(input|select)\b[^>]*>/i', $a11yHtml, $formFields);
        $unlabelled = [];
        foreach ($formFields[0] as $field) {
            if (preg_match('/type="(hidden|radio)"/', $field)) {
                continue; // radyolar <label> içinde; gizli alanlar görünmez
            }
            $id = preg_match('/\bid="([^"]+)"/', $field, $m) ? $m[1] : null;
            if ($id === null || (!str_contains($a11yHtml, 'for="' . $id . '"') && !str_contains($field, 'aria-label'))) {
                $unlabelled[] = $field;
            }
        }
        preg_match_all('/<img\b[^>]*>/i', $a11yHtml, $images);
        preg_match_all('/href="#([^"]+)"/', $a11yHtml, $anchors);
        $brokenAnchors = array_values(array_filter(array_unique($anchors[1]), fn (string $id): bool => !str_contains($a11yHtml, 'id="' . $id . '"')));
        $this->assertTrue(
            $a11yWarnings === [] && $unlabelled === [] && count($images[0]) >= 1 &&
            array_filter($images[0], fn (string $img): bool => !str_contains($img, 'alt=')) === [] &&
            $brokenAnchors === [] && substr_count($a11yHtml, '<legend') === 2 && str_contains($a11yHtml, 'for="store-switch"') &&
            preg_match('/<button[^>]*data-shop-filter="\*"[^>]*aria-pressed="true"/', $a11yHtml) === 1 &&
            str_contains($a11yHtml, 'ürününü sepetten çıkar') && str_contains($a11yHtml, 'Merkez ürünleri'),
            implode('; ', array_merge($a11yWarnings, array_map(fn (string $f): string => 'etiketsiz: ' . substr($f, 0, 60), $unlabelled), array_map(fn (string $a): string => 'kırık #' . $a, $brokenAnchors)))
        );
    }

    #[TestDox('Kırtasiyesi olmayan üniversitede boş durum gösterilir; görünür son kontrol saati canlı bölgenin dışında')]
    public function testNoStoreStudentAndLiveRegion(): void
    {
        // Üniversitesi olmayan öğrenci görünüme gelmez; ShopController onu /account/university'ye yönlendirir.
        [$noStoreHtml, $noStoreWarnings] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1], 'stores' => [], 'selectedStore' => null, 'products' => [],
            'flashSuccess' => null, 'flashError' => null,
        ] + self::cartState([], []));
        [$shopHtml] = self::renderSampleShop();
        $this->assertSame([], $noStoreWarnings);
        $this->assertStringContainsString('Üniversitende henüz kırtasiye yok', $noStoreHtml);
        $this->assertStringContainsString("redirect('/account/university')", self::source('app/Controllers/ShopController.php'));
        $this->assertMatchesRegularExpression('#aria-live="polite">[^<]*</div>\s*<small id="stock-sync-time"#', $shopHtml);
        $this->assertStringContainsString('lastCheck.textContent', self::source('public/assets/js/shop.js'));
    }

    // Kart: önce adet seçilir (− adet +), sonra "Sepete ekle"; en çok stok − sepetteki adet; JS yoksa form /shop/cart/add'e gider
    #[TestDox('Kartta adet sepete eklemeden önce seçilir: − adet + ve "Sepete ekle"; en çok stok − sepetteki adet; sepetteyse "Sepette: N adet"; seçici düğmeleri form göndermez')]
    public function testCardPicksQuantityBeforeAdding(): void
    {
        [$html, $warnings] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => 'A']],
            'selectedStore' => null,
            'products' => [self::product(1, 'Kalem', 25.5, 1, 'Merkez', 2), self::product(2, 'Defter', 40.0, 1, 'Merkez', 9)],
            'flashSuccess' => null, 'flashError' => null,
        ] + self::cartState([[1, 1, 'Kalem', 25.5, 2, 2]], [1 => 'Merkez']));
        $card = static function (string $html, string $key): string {
            return preg_match('#<div class="shop-card-cart" data-card-cart="' . $key . '"[^>]*>(.*?)</small>\s*</div>#s', $html, $m) === 1 ? $m[1] : '';
        };
        $full = $card($html, '1:1');      // stok 2, sepette 2: eklenecek yer yok
        $notInCart = $card($html, '2:1'); // stok 9, sepette yok

        $this->assertSame([], $warnings);
        // Seçici: etiketli sayı kutusu (JS yoksa yazılır), − ve + yalnızca seçim düğmesi (type="button")
        $this->assertMatchesRegularExpression('#<button class="shop-qty-btn" type="button" data-picker="decrease"[^>]*disabled#', $notInCart);
        $this->assertMatchesRegularExpression('#<label class="visually-hidden" for="qty-2-1">Defter için eklenecek adet</label>#', $notInCart);
        $this->assertMatchesRegularExpression('#id="qty-2-1" type="number" name="quantity" value="1" min="1" max="9"#', $notInCart);
        $this->assertMatchesRegularExpression('#type="button" data-picker="increase" aria-label="Defter: seçilen adedi artır"\s*>#', $notInCart);
        $this->assertMatchesRegularExpression('#<button class="btn btn-primary js-stock-add" type="submit"\s*>#', $notInCart);
        $this->assertStringContainsString('action="' . base_url('shop/cart/add') . '"', $notInCart);
        $this->assertMatchesRegularExpression('#data-field="in-cart"\s+hidden#', $notInCart);
        // Sepette stok kadar varsa seçim ve ekleme kapalı, "Sepette: 2 adet" yazar
        $this->assertMatchesRegularExpression('#data-field="pick-quantity"\s+disabled#', $full);
        $this->assertMatchesRegularExpression('#js-stock-add" type="submit" disabled#', $full);
        $this->assertMatchesRegularExpression('#Sepette: <span data-field="in-cart-count">2</span> adet#', $full);
        // Kartta artık sepeti değiştiren − adet + formu yok; sepet şeridindeki satırlarda var
        $this->assertStringNotContainsString('data-cart-action="update"', $full . $notInCart);
        $this->assertStringContainsString('data-cart-action="update"', $html);
        // Kontroller kart bağlantısının dışında ve üstünde (z-index)
        $this->assertMatchesRegularExpression('#</a>\s*</h3>.*?<div class="shop-card-cart" data-card-cart="2:1"#s', $html);

        $shopJs = self::source('public/assets/js/shop.js');
        $this->assertStringContainsString('data-picker', $shopJs);
        $this->assertStringContainsString('quantity: Number(girdi?.value) || 1', $shopJs);
    }

    #[TestDox('Sepet şeridinde − / +: adet ve tutar anında değişir, istek beklemeli (debounce) ve tek sırada gider, şerit yeniden kurulmaz, hata olursa eski değere döner, bekleyen istek varken sipariş verilemez')]
    public function testCartStepperIsOptimisticAndDebounced(): void
    {
        $shopJs = self::source('public/assets/js/shop.js');
        // Bekleme süresi ve basışların birleşmesi: önceki zamanlayıcı iptal edilir
        $this->assertMatchesRegularExpression('/const SEPET_BEKLEME_MS = \d{3};/', $shopJs);
        $this->assertStringContainsString('if (onceki) window.clearTimeout(onceki.zamanlayici);', $shopJs);
        // Tek sıra: istekler sırayla gider, eski yanıt yenisini ezmez
        $this->assertStringContainsString('durum.kuyruk = durum.kuyruk.then(is)', $shopJs);
        // Görünüm: onaylanan sepet + bekleyen adetler; satırlar aynıysa yerinde güncelleme
        $this->assertStringContainsString('function gosterilecekSepet()', $shopJs);
        $this->assertStringContainsString('if (!seridiYerindeGuncelle(sepet)) sepetSeridiniKur(sepet);', $shopJs);
        $this->assertStringContainsString('odak.closest("[hidden]")', $shopJs);
        // Hata: bekleyen değer silinir, satır sunucunun son onayladığı değere döner
        $this->assertMatchesRegularExpression('/if \(durum\.bekleyen\.get\(anahtarDegeri\) === kayit\) durum\.bekleyen\.delete\(anahtarDegeri\);\s*if \(yanit\) onaylananiUygula\(yanit\.data\);\s*else gorunumuCiz\(\);/', $shopJs);
        // Sipariş kilidi: düğmeler ve form gönderimi
        $this->assertStringContainsString('const verilebilir = Boolean(durum.sepet?.can_checkout) && !sepetMesgul();', $shopJs);
        $this->assertMatchesRegularExpression('/form\.addEventListener\("submit", \(olay\) => \{[^}]*if \(sepetMesgul\(\)\) \{\s*olay\.preventDefault\(\);/', $shopJs);
        // Eski davranış kalmadı: her basışta düğmeyi kilitleyip bütün sepeti yeniden çizmek
        $this->assertStringNotContainsString('sepetFormuGonder', $shopJs);
        $this->assertStringNotContainsString('innerHTML', $shopJs);
    }

    #[TestDox('Ürün detayı: satıcılar verilen sırada (en ucuz "En uygun"), fiyat, stok ve adresle; her satırda o kırtasiyeden sepete ekleme; JS yoksa formlar ürüne döner')]
    public function testProductPageListsOffers(): void
    {
        [$html, $warnings] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'product' => ['id' => 1, 'name' => 'Kalem', 'description' => 'Mavi', 'category_name' => 'Yazı', 'image_url' => ''],
            'offers' => [
                ['store_id' => 2, 'store_name' => 'Kuzey', 'store_address' => 'B', 'price' => 20.0, 'stock' => 3],
                ['store_id' => 1, 'store_name' => 'Merkez', 'store_address' => null, 'price' => 25.5, 'stock' => 7],
            ],
            'flashSuccess' => null, 'flashError' => null, 'reviews' => ['average' => null, 'count' => 0, 'reviews' => []],
        ] + self::cartState([[1, 2, 'Kalem', 20.0, 3, 1]], [2 => 'Kuzey']), 'product');

        $this->assertSame([], $warnings);
        $this->assertLessThan(strpos($html, 'Merkez'), strpos($html, 'Kuzey'));
        $this->assertSame(1, substr_count($html, 'En uygun'));
        $this->assertStringContainsString('20,00 ₺', $html);
        $this->assertStringContainsString('Stok: 7', $html);
        $this->assertStringContainsString('—', $html);
        $this->assertStringContainsString('data-card-cart="1:2"', $html);
        $this->assertStringContainsString('data-card-cart="1:1"', $html);
        $this->assertStringContainsString('name="return_product_id" value="1"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    #[TestDox('Ürün detayında kampüste satıcı yoksa boş durum ve mağazaya dönüş bağlantısı gösterilir')]
    public function testProductPageWithoutOffers(): void
    {
        [$html, $warnings] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'product' => ['id' => 4, 'name' => 'Kağıt', 'description' => null, 'category_name' => null, 'image_url' => ''],
            'offers' => [],
            'flashSuccess' => null, 'flashError' => 'Ürün sepete eklenemedi.', 'reviews' => null,
        ] + self::cartState([], []), 'product');

        $this->assertSame([], $warnings);
        $this->assertStringContainsString('Bu ürün kampüsünde şu anda stokta yok', $html);
        $this->assertStringContainsString('Mağazaya dön', $html);
        $this->assertStringContainsString('Ürün sepete eklenemedi.', $html);
        $this->assertStringNotContainsString('data-card-cart="4:', $html);
    }
}

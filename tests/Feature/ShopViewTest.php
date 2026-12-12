<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ShopService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/** /shop görünümü: partial'lar, dış JS/CSS, sepet şeridi, Sesli Oku ve erişilebilirlik. */
final class ShopViewTest extends TestCase
{
    private const PARTIALS = ['topbar', 'store-list', 'cart', 'cart-item', 'checkout-form', 'product-list', 'product-card', 'cart-fab'];

    private static function shopViewDir(): string
    {
        return self::root() . '/app/Views/shop';
    }

    /**
     * /shop görünümünü üst ve alt bilgi olmadan çizer.
     *
     * @param array<string, mixed> $vars
     * @return array{0: string, 1: list<string>} HTML ve PHP uyarıları
     */
    private static function renderShop(array $vars): array
    {
        $shopViewDir = self::shopViewDir();
        $warnings = [];
        set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$warnings): bool {
            $warnings[] = $msg . ' @ ' . basename($file) . ':' . $line;
            return true;
        });
        $code = preg_replace("#include dirname\(__DIR__\) \. '/partials/(header|footer)\.php';#", '', (string)file_get_contents($shopViewDir . '/index.php'));
        $code = str_replace("__DIR__ . '/partials/", "'" . $shopViewDir . "/partials/", (string)$code);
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

    /** @return array{0: string, 1: list<string>} Görünüm örnek veriyle (tek kırtasiye, sepette 2 kalem) */
    private static function renderSampleShop(): array
    {
        return self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => 'A']],
            'selectedStore' => ['id' => 1, 'name' => 'Merkez'],
            'products' => [['id' => 1, 'name' => 'Kalem', 'category_name' => 'Yazı', 'image_url' => '', 'sale_price' => 25.5, 'current_stock' => 7]],
            'cart' => ['cart_id' => 9, 'total' => 51.0, 'quantity' => 2, 'items' => [
                1 => ['id' => 1, 'name' => 'Kalem', 'image_url' => '', 'sale_price' => 25.5, 'current_stock' => 7, 'quantity' => 2, 'line_total' => 51.0, 'available' => true],
            ]],
            'deliveryOptions' => (new ShopService())->deliveryOptions(51.0),
            'canCheckout' => true,
            'shopFlash' => null,
        ]);
    }

    #[TestDox("/shop görünümü partial'lara bölündü; karşılama afişi kaldırıldı; satır içi <style>, <script> ve style özniteliği yok; index 100 satırın altında")]
    public function testShopViewIsSplitWithoutInlineAssets(): void
    {
        $shopViewDir = self::shopViewDir();
        $shopViewSources = array_map(fn (string $p): string => (string)file_get_contents($p), array_merge(
            [$shopViewDir . '/index.php'],
            array_map(fn (string $n): string => $shopViewDir . '/partials/' . $n . '.php', self::PARTIALS)
        ));
        $shopCss = self::source('public/assets/css/shop.css');
        $this->assertTrue(
            array_filter(self::PARTIALS, fn (string $n): bool => !is_file($shopViewDir . '/partials/' . $n . '.php')) === [] &&
            array_filter($shopViewSources, fn (string $s): bool => (bool)preg_match('/<style|<script|\sstyle="/i', $s)) === [] &&
            count((array)file($shopViewDir . '/index.php')) < 100 &&
            is_file(self::root() . '/public/assets/css/shop.css') && !str_contains($shopCss, '.shop-hero') && !is_file($shopViewDir . '/partials/hero.php') &&
            str_contains($shopCss, '.shop-layout {') && str_contains($shopCss, '.shop-qty {') &&
            preg_match_all('/^\.shop-cart-fab \{/m', $shopCss) === 1 && preg_match_all('/^\.shop-cart-count \{/m', $shopCss) === 1
        );
    }

    #[TestDox("shop.js ES modülü: sunucu isteği yalnızca api.js üzerinden (doğrudan fetch yok), Sesli Oku bağlı; kart numarası/CVV alanlarının name'i yok")]
    public function testShopJsUsesApiModule(): void
    {
        $shopJs = self::source('public/assets/js/shop.js');
        $this->assertTrue(
            str_contains($shopJs, 'import { api, ApiHatasi, MESAJLAR } from "./api.js";') && str_contains($shopJs, 'import { sesliOkuKur } from "./sesli-oku.js";') &&
            !str_contains($shopJs, 'fetch(') && str_contains($shopJs, 'api("shop/stock-snapshot?store_id="') &&
            self::cardInputsHaveNoName()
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

    #[TestDox("Kırtasiye seçiminde adı/adresi olmayan kırtasiye için uydurma metin yok ('—')")]
    public function testNoFabricatedStoreText(): void
    {
        $storeListSrc = self::source('app/Views/shop/partials/store-list.php');
        $this->assertTrue(
            !str_contains($storeListSrc, 'Kampüs Kırtasiyesi') && !str_contains($storeListSrc, 'Adres bilgisi bulunmuyor')
        );
    }

    // Görünüm örnek veriyle çizilir: uyarı yok, davranışın bağlı olduğu kimlikler ve Sesli Oku yerinde
    #[TestDox("/shop örnek veriyle uyarısız çizilir; JS'in kullandığı kimlikler, formlar ve Sesli Oku yerinde")]
    public function testShopRendersWithRequiredIds(): void
    {
        [$shopHtml, $shopWarnings] = self::renderSampleShop();
        $requiredIds = ['main-content', 'store-switch', 'cart', 'cart-heading', 'cart-items', 'cart-empty', 'cart-item-template', 'cart-total',
            'cart-count-badge', 'cart-stock-warning', 'cart-checkout-open', 'cart-fab-count', 'checkout-modal', 'checkout-form', 'demo-card-fields',
            'demo-payment-confirmed', 'checkout-total', 'checkout-submit', 'products', 'shop-search', 'shop-product-count', 'stock-sync-status',
            'shop-filter-empty', 'shop-notice'];
        $missingIds = array_values(array_filter($requiredIds, fn (string $id): bool => !str_contains($shopHtml, 'id="' . $id . '"')));
        $csrfFields = substr_count($shopHtml, 'name="_csrf_token"');
        $this->assertTrue(
            $shopWarnings === [] && $missingIds === [] &&
            str_contains($shopHtml, 'data-store-id="1"') && str_contains($shopHtml, 'data-sesli-oku') &&
            str_contains($shopHtml, 'data-sesli-metin="25,50 Türk lirası"') && $csrfFields >= 4 &&
            preg_match('/name="delivery_type"\s+value="shipping"/', $shopHtml) === 1 && str_contains($shopHtml, '/logout'),
            implode('; ', array_merge(
                array_slice($shopWarnings, 0, 3),
                array_map(fn (string $id): string => 'eksik #' . $id, $missingIds),
                str_contains($shopHtml, 'data-sesli-metin="25,50 Türk lirası"') ? [] : ['fiyat okuma metni yok'],
                $csrfFields >= 4 ? [] : ['csrf alanı ' . $csrfFields],
                str_contains($shopHtml, '/logout') ? [] : ['çıkış formu yok']
            ))
        );
    }

    // Erişilebilirlik: çizilen sayfada etiketler, alt metinleri, gruplar ve bağlantı hedefleri
    #[TestDox('Erişilebilirlik: her görünür alanın etiketi var, görsellerin alt özniteliği var, sayfa içi bağlantılar var olan yere gider, gruplar fieldset/legend')]
    public function testAccessibility(): void
    {
        [$a11yHtml, $a11yWarnings] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => null], ['id' => 2, 'name' => 'Kuzey', 'address' => 'B']],
            'selectedStore' => ['id' => 1, 'name' => 'Merkez'],
            'products' => [['id' => 1, 'name' => 'Kalem', 'category_name' => 'Yazı', 'image_url' => 'k.jpg', 'sale_price' => 25.5, 'current_stock' => 7]],
            'cart' => ['cart_id' => 9, 'total' => 25.5, 'quantity' => 1, 'items' => [
                1 => ['id' => 1, 'name' => 'Kalem', 'image_url' => 'k.jpg', 'sale_price' => 25.5, 'current_stock' => 7, 'quantity' => 1, 'line_total' => 25.5, 'available' => true],
            ]],
            'deliveryOptions' => (new ShopService())->deliveryOptions(25.5),
            'canCheckout' => true,
            'shopFlash' => null,
        ]);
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
            $a11yWarnings === [] && $unlabelled === [] && count($images[0]) >= 2 &&
            array_filter($images[0], fn (string $img): bool => !str_contains($img, 'alt=')) === [] &&
            $brokenAnchors === [] && substr_count($a11yHtml, '<legend') === 2 && str_contains($a11yHtml, 'for="store-switch"') &&
            preg_match('/<button[^>]*data-shop-filter="\*"[^>]*aria-pressed="true"/', $a11yHtml) === 1 &&
            str_contains($a11yHtml, 'ürününü sepetten çıkar'),
            implode('; ', array_merge(array_map(fn (string $f): string => 'etiketsiz: ' . substr($f, 0, 60), $unlabelled), array_map(fn (string $a): string => 'kırık #' . $a, $brokenAnchors)))
        );
    }

    #[TestDox("Kırtasiyesi olmayan öğrencide karşılama bağlantısı var olmayan #store-select-heading'e gitmez; görünür son kontrol saati canlı bölgenin dışında")]
    public function testNoStoreStudentAndLiveRegion(): void
    {
        // Üniversitesi olmayan öğrenci görünüme gelmez; ShopController onu /account/university'ye yönlendirir.
        [$noStoreHtml] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1], 'stores' => [], 'selectedStore' => null, 'products' => [],
            'cart' => ['cart_id' => null, 'items' => [], 'total' => 0.0, 'quantity' => 0], 'deliveryOptions' => [], 'canCheckout' => false, 'shopFlash' => null,
        ]);
        [$shopHtml] = self::renderSampleShop();
        $this->assertTrue(
            !str_contains($noStoreHtml, '#store-select-heading') &&
            str_contains(self::source('app/Controllers/ShopController.php'), "redirect('/account/university')") &&
            preg_match('#aria-live="polite">[^<]*</div>\s*<small id="stock-sync-time"#', $shopHtml) === 1 &&
            str_contains(self::source('public/assets/js/shop.js'), 'lastCheck.textContent')
        );
    }
    // Kart: sepette olmayan üründe "Sepete ekle", sepettekinde − adet +; JS yoksa formlar /shop/cart/* rotalarına gider
    #[TestDox('Kartta sepette olmayan ürün "Sepete ekle", sepetteki ürün − adet + gösterir; stok sınırında + kapalı; formlar JS olmadan da çalışır')]
    public function testCardShowsAddButtonOrQuantityStepper(): void
    {
        [$html, $warnings] = self::renderShop([
            'currentUser' => ['id' => '3', 'university_id' => 1],
            'stores' => [['id' => 1, 'name' => 'Merkez', 'address' => 'A']],
            'selectedStore' => ['id' => 1, 'name' => 'Merkez'],
            'products' => [
                ['id' => 1, 'name' => 'Kalem', 'category_name' => 'Yazı', 'image_url' => '', 'sale_price' => 25.5, 'current_stock' => 2],
                ['id' => 2, 'name' => 'Defter', 'category_name' => 'Kağıt', 'image_url' => '', 'sale_price' => 40.0, 'current_stock' => 9],
            ],
            'cart' => ['cart_id' => 9, 'total' => 51.0, 'quantity' => 2, 'items' => [
                1 => ['id' => 1, 'name' => 'Kalem', 'image_url' => '', 'sale_price' => 25.5, 'current_stock' => 2, 'quantity' => 2, 'line_total' => 51.0, 'available' => true],
            ]],
            'deliveryOptions' => (new ShopService())->deliveryOptions(51.0),
            'canCheckout' => true,
            'shopFlash' => null,
        ]);
        $card = static function (string $html, int $id): string {
            return preg_match('#<div class="shop-card-cart[^"]*" data-card-cart="' . $id . '">(.*?)</div>\s*</div>\s*</article>#s', $html, $m) === 1 ? $m[1] : '';
        };
        $inCart = $card($html, 1);
        $notInCart = $card($html, 2);

        $this->assertSame([], $warnings);
        $this->assertMatchesRegularExpression('#data-cart-action="add"[^>]*hidden#', $inCart);
        $this->assertMatchesRegularExpression('#<output[^>]*data-field="quantity"[^>]*>2</output>#', $inCart);
        $this->assertMatchesRegularExpression('#value="3" data-field="increase"[^>]*disabled#', $inCart);
        $this->assertMatchesRegularExpression('#data-cart-action="update"[^>]*hidden#', $notInCart);
        $this->assertStringContainsString('Sepete ekle', $notInCart);
        $this->assertStringContainsString('action="' . base_url('shop/cart/add') . '"', $notInCart);
        $this->assertStringContainsString('action="' . base_url('shop/cart/update') . '"', $inCart);
        $this->assertStringNotContainsString('type="number"', $inCart . $notInCart);
    }
}

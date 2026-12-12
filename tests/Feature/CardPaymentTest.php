<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Repositories\SupabaseOrderRepository;
use App\Services\ShopService;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Kart sahibi ve son 4 hane; ödeme ve kargo durumlarının Supabase betikleriyle (009–013) uyumu;
 * stok miktarı yalnızca hareketle değişir.
 */
final class CardPaymentTest extends TestCase
{
    private ShopService $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->data->carts = [];
        $this->shop = new ShopService();
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} demo kartlı kargo ve kart bilgisiyle gönderilmiş teslimde ödeme siparişi */
    private function cardAndCashOrders(): array
    {
        $this->shop->addToCart('3', 1, 1, 1, 1);
        $cardOrder = $this->shop->checkout('3', 1, 1, DeliveryType::Shipping, PaymentMethod::CardDemo, ' Ali Kaya ', '4242');
        $this->shop->addToCart('3', 1, 1, 1, 1);
        $cashOrder = $this->shop->checkout('3', 1, 1, DeliveryType::Pickup, PaymentMethod::PayOnDelivery, 'Ali Kaya', '4242');
        return [$cardOrder, $cashOrder];
    }

    /** Eksik, boş, uzun ad ve tam veya eksik kart numarası reddedilir (sepette ürün varken). */
    private function cardErrorsAreRejected(): bool
    {
        $shop = $this->shop;
        $shop->addToCart('3', 1, 1, 1, 1);
        $nameError = 'Kart üzerindeki adı girin (en fazla 100 karakter).';
        $numberError = 'Kart numarasını kontrol edin.';
        $checkout = fn (?string $holder = null, ?string $last4 = null) => $shop->checkout('3', 1, 1, DeliveryType::Pickup, PaymentMethod::CardDemo, $holder, $last4);
        $rejected = self::expectDomainError(fn () => $shop->checkout('3', 1, 1, DeliveryType::Pickup, PaymentMethod::CardDemo), 422, $nameError) &&
            self::expectDomainError(fn () => $checkout('  ', '1111'), 422, $nameError) &&
            self::expectDomainError(fn () => $checkout('Ali Kaya', '4111111111111111'), 422, $numberError) &&
            self::expectDomainError(fn () => $checkout('Ali Kaya', null), 422, $numberError) &&
            self::expectDomainError(fn () => $checkout(str_repeat('a', 101), '1111'), 422, $nameError);
        $shop->removeFromCart('3', 1, 1, 1);
        return $rejected;
    }

    #[TestDox('Demo kartta kart sahibi (kırpılmış) ve son 4 hane kaydedilir; teslimde ödemede kart bilgisi kaydedilmez; eksik/uzun/tam numara reddedilir')]
    public function testCardHolderAndLastFourAreStored(): void
    {
        $cardErrors = $this->cardErrorsAreRejected();
        [$cardOrder, $cashOrder] = $this->cardAndCashOrders();
        $cardRow = $this->data->orders[(int)$cardOrder['id']] ?? [];
        $cashRow = $this->data->orders[(int)$cashOrder['id']] ?? [];
        $this->assertTrue(
            $cardErrors && ($cardRow['card_holder'] ?? null) === 'Ali Kaya' && ($cardRow['card_last4'] ?? null) === '4242' &&
            !array_key_exists('card_number', $cardRow) && array_key_exists('card_holder', $cashRow) && $cashRow['card_holder'] === null &&
            array_key_exists('card_last4', $cashRow) && $cashRow['card_last4'] === null
        );
    }

    #[TestDox("Formdan yalnızca card_holder ve card_last4 gider (JS son 4 rakamı yazar); 009 RPC'si bunları doğrulayıp odeme'ye yazar, 008 imzasını kaldırır")]
    public function testOnlyHolderAndLastFourLeaveTheForm(): void
    {
        $checkoutFormSrc = self::source('app/Views/shop/partials/checkout-form.php');
        preg_match_all('/<input\b[^>]*>/i', $checkoutFormSrc, $checkoutInputs);
        $namedCardInputs = array_values(array_filter($checkoutInputs[0], fn (string $tag): bool => (bool)preg_match('/\sname="card_/', $tag)));
        $sql009 = self::source('database/supabase/009_order_card_details.sql');
        $this->assertTrue(
            count($namedCardInputs) === 2 && str_contains($checkoutFormSrc, 'name="card_holder"') && str_contains($checkoutFormSrc, 'name="card_last4"') &&
            self::cardInputsHaveNoName() && str_contains(self::source('public/assets/js/shop.js'), '.replace(/\D/g, "").slice(-4)') &&
            str_contains($sql009, 'drop function if exists public.campusstock_create_student_order(uuid, bigint, jsonb, numeric, text, numeric, text, boolean);') &&
            str_contains($sql009, "p_card_last4 !~ '^[0-9]{4}$'") && str_contains($sql009, 'kart_sahibi, kart_son4)') &&
            str_contains($sql009, 'elsif p_card_holder is not null or p_card_last4 is not null then') &&
            str_contains(self::source('app/Repositories/SupabaseOrderRepository.php'), "'p_card_last4'") &&
            str_contains($checkoutFormSrc, 'pattern="[ ]*([0-9][ ]*){4,}"')
        );
    }

    // 009 çalıştırılmadan kod yayınlansa da teslimde ödeme 008 imzasıyla çalışır: kart anahtarları yalnızca kartla ödemede gider
    #[TestDox("RPC'ye kart parametreleri yalnızca kartla ödemede eklenir; 009'da varsayılanları null, odeme kolonları ve kargo_id korumayla denetlenir")]
    public function testCardParamsOnlyForCardPayments(): void
    {
        $withCard = new ReflectionMethod(SupabaseOrderRepository::class, 'withCardDetails');
        $baseParams = ['p_clear_cart' => true];
        $cashParams = $withCard->invoke(null, ['payment_method' => PaymentMethod::PayOnDelivery, 'card_holder' => null, 'card_last4' => null], $baseParams);
        $cardParams = $withCard->invoke(null, ['payment_method' => PaymentMethod::CardDemo, 'card_holder' => 'Ali Kaya', 'card_last4' => '4242'], $baseParams);
        $sql009 = self::source('database/supabase/009_order_card_details.sql');
        $this->assertTrue(
            $cashParams === $baseParams &&
            $cardParams === $baseParams + ['p_card_holder' => 'Ali Kaya', 'p_card_last4' => '4242'] &&
            str_contains($sql009, 'p_card_holder text default null') && str_contains($sql009, 'p_card_last4 text default null') &&
            str_contains($sql009, "column_name in ('kart_sahibi', 'kart_son4')") && !str_contains($sql009, '008 uygulanmadı')
        );
    }

    // 010: ödeme durumları Supabase'deki odeme_durumu_check ile uyumlu (Simülasyon kısıtı ihlal ediyordu)
    #[TestDox("Ödeme durumları odeme_durumu_check'e uyar: enum, örnek veri ve 010 RPC'si 'Simülasyon' yazmaz")]
    public function testPaymentStatusesMatchCheckConstraint(): void
    {
        $this->cardAndCashOrders();
        $allowedPaymentStatuses = ['Bekliyor', 'Ödendi', 'Başarısız', 'İade edildi'];
        $sql010 = self::source('database/supabase/010_card_payment_status.sql');
        $sql010Body = substr($sql010, (int)strpos($sql010, 'create or replace function'));
        $mockPaymentStatuses = array_unique(array_column($this->data->orders, 'payment_status'));
        $this->assertTrue(
            in_array(PaymentMethod::CardDemo->initialStatus(), $allowedPaymentStatuses, true) &&
            in_array(PaymentMethod::PayOnDelivery->initialStatus(), $allowedPaymentStatuses, true) &&
            array_diff($mockPaymentStatuses, $allowedPaymentStatuses) === [] &&
            str_contains($sql010Body, "then 'Ödendi' else 'Bekliyor' end") && !str_contains($sql010Body, 'Simülasyon') &&
            str_contains($sql010Body, 'p_card_holder text default null') &&
            str_contains($sql010, "conname = 'odeme_durumu_check'"),
            implode(', ', array_diff($mockPaymentStatuses, $allowedPaymentStatuses))
        );
    }

    // 011: stok miktarı yalnızca stok_hareket ile değişir; uygulama miktarı hiçbir yerde doğrudan yazmaz
    #[TestDox('Stok miktarı yalnızca hareketle değişir: 011 doğrudan UPDATE\'i reddeder, uygulama stok yazarken mevcut_miktar göndermez')]
    public function testStockQuantityChangesOnlyViaMovements(): void
    {
        $sql011 = self::source('database/supabase/011_stock_quantity_only_via_movements.sql');
        $directStockWrites = [];
        foreach (self::filesIn('app') as $phpFile) {
            if ($phpFile->getExtension() !== 'php') {
                continue;
            }
            $code = (string)file_get_contents($phpFile->getPathname());
            // stok tablosuna yazan her çağrının gövdesinde mevcut_miktar geçmemeli
            if (preg_match_all("/->(?:update|upsert|insert)\\(\\s*'stok'.*?\\);/s", $code, $writes)) {
                foreach ($writes[0] as $write) {
                    if (str_contains($write, 'mevcut_miktar')) {
                        $directStockWrites[] = basename($phpFile->getPathname());
                    }
                }
            }
        }
        $this->assertTrue(
            $directStockWrites === [] &&
            str_contains($sql011, 'before update on public.stok') &&
            str_contains($sql011, "current_setting('campusstock.stok_hareketten', true)") &&
            substr_count($sql011, "set_config('campusstock.stok_hareketten', '', true)") === 2 &&
            str_contains($sql011, 'if not found then') && str_contains($sql011, 'drop trigger if exists stok_miktar_yalniz_hareketle_trg') &&
            str_contains(self::source('CLAUDE.md'), 'Stok miktarı hiçbir zaman doğrudan değiştirilmez'),
            implode(', ', $directStockWrites)
        );
    }

    // 012: sipariş durumu kargo kaydına aynı işlemde yansır; değerler kargo_durumu_check'e uyar
    #[TestDox('012: durum değişikliği kargo kaydına yansır (Kargoya verildi, Teslim edildi, İptal → Teslim edilemedi), Gel-Al atlanır ve kargoya verilemez')]
    public function testSql012UpdatesShipment(): void
    {
        $sql012 = self::source('database/supabase/012_order_status_updates_shipment.sql');
        $sql012Body = substr($sql012, (int)strpos($sql012, 'create or replace function'));
        $allowedShipmentStatuses = ['Hazırlanıyor', 'Kargoya verildi', 'Dağıtımda', 'Teslim edildi', 'Teslim edilemedi'];
        preg_match_all("/when '[^']+'\\s+then '([^']+)'\\s*\\n/u", substr($sql012Body, (int)strpos($sql012Body, 'set kargo_durumu')), $shipmentValues);
        $this->assertTrue(
            $shipmentValues[1] === ['Kargoya verildi', 'Teslim edildi', 'Teslim edilemedi'] &&
            array_diff($shipmentValues[1], $allowedShipmentStatuses) === [] &&
            str_contains($sql012Body, 'if v_kargolu and p_yeni_durum in') &&
            str_contains($sql012Body, "raise exception 'Gel-Al siparişi kargoya verilemez.'") &&
            strpos($sql012Body, 'update public.siparis') < strpos($sql012Body, 'update public.kargo') &&
            str_contains($sql012Body, "'Sipariş iptali #' || p_siparis_id") &&
            str_contains($sql012, 'grant execute on function public.campusstock_update_order_status(bigint, text, uuid) to service_role'),
            implode(', ', $shipmentValues[1])
        );
    }

    // 013: sipariş durumu ödemeye yansır; kargo 'Hazırlanıyor' ile başlar; stok koruması yalnızca trigger içinden açılır
    #[TestDox("013: teslim edilen teslimde ödeme 'Ödendi', iptal edilen ödenmiş sipariş 'İade edildi'; kargo 'Hazırlanıyor' başlar; stok koruması pg_trigger_depth ister")]
    public function testSql013PaymentFollowsOrderStatus(): void
    {
        [$cardOrder, $cashOrder] = $this->cardAndCashOrders();
        $sql013 = self::source('database/supabase/013_review_fixes_payment_shipment_stock.sql');
        $orderModel = new Order();
        $orderModel->changeStatus((int)$cardOrder['id'], OrderStatus::Cancelled, null);
        $orderModel->changeStatus((int)$cashOrder['id'], OrderStatus::Delivered, null);
        $mockOrders = $this->data->orders;
        $this->assertTrue(
            PaymentMethod::statusAfterOrderChange(OrderStatus::Delivered, 'Bekliyor') === 'Ödendi' &&
            PaymentMethod::statusAfterOrderChange(OrderStatus::Cancelled, 'Ödendi') === 'İade edildi' &&
            PaymentMethod::statusAfterOrderChange(OrderStatus::Cancelled, 'Bekliyor') === 'Bekliyor' &&
            PaymentMethod::statusAfterOrderChange(OrderStatus::Shipped, 'Ödendi') === 'Ödendi' &&
            ($mockOrders[$cardOrder['id']]['payment_status'] ?? null) === 'İade edildi' &&
            ($mockOrders[$cashOrder['id']]['payment_status'] ?? null) === 'Ödendi' &&
            str_contains($sql013, "set odeme_durumu = 'Ödendi'") && str_contains($sql013, "and odeme_durumu = 'Bekliyor';") &&
            str_contains($sql013, "set odeme_durumu = 'İade edildi'") && str_contains($sql013, "and odeme_durumu = 'Ödendi';") &&
            str_contains($sql013, "values (v_siparis_id, p_shipping_fee, 'Hazırlanıyor');") &&
            str_contains($sql013, 'and pg_trigger_depth() > 1') &&
            str_contains($sql013, "when 'İptal edildi'    then 'Teslim edilemedi'") &&
            str_contains($sql013, "then 'Ödendi' else 'Bekliyor' end") && !str_contains($sql013, 'Simülasyon') &&
            substr_count($sql013, 'grant execute on function') === 2 && str_ends_with(trim($sql013), 'commit;'),
            (string)json_encode([$mockOrders[$cardOrder['id']]['payment_status'] ?? null, $mockOrders[$cashOrder['id']]['payment_status'] ?? null])
        );
    }
}

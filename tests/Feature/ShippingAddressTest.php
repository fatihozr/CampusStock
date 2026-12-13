<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Helpers\Actor;
use App\Models\Order;
use App\Services\OrderService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/** Kargolu siparişte kırtasiye, paketi gönderebilmek için öğrencinin telefonunu ve profil adresini görür. */
final class ShippingAddressTest extends TestCase
{
    /** @return array<string, mixed> Öğrenci 3'ün (Ali Kaya) kırtasiye 1'den verdiği sipariş, tekrar okunmuş hâliyle */
    private static function orderOf(DeliveryType $delivery): array
    {
        $created = (new OrderService())->createOrder(
            '3',
            1,
            [['product_id' => 1, 'quantity' => 1]],
            $delivery,
            PaymentMethod::PayOnDelivery
        );
        return (array)(new Order())->findById((int)$created['id']);
    }

    /** @param array<string, mixed> $order */
    private static function renderDetail(array $order): string
    {
        [$html, $warnings] = self::renderPanelView('orders/detail', [
            'order' => $order, 'nextStatuses' => [], 'statusKnown' => true, 'canWrite' => true, 'awaitsPickup' => false,
            'canShip' => false, 'carriers' => [], 'shipInput' => [], 'shipErrors' => [],
        ]);
        return $warnings === [] ? $html : 'UYARI: ' . implode(' | ', $warnings);
    }

    #[TestDox('Kargolu siparişte öğrencinin profil adresi gelir; Gel-Al siparişinde adres yoktur (null)')]
    public function testShippingOrderCarriesStudentAddress(): void
    {
        $shipping = self::orderOf(DeliveryType::Shipping);
        $pickup = self::orderOf(DeliveryType::Pickup);
        $this->assertSame([
            'street' => 'Ayazağa Cad. No:4', 'neighborhood' => 'Maslak Mah.', 'district' => 'Sarıyer',
            'city' => 'İstanbul', 'zip_code' => '34469',
        ], $shipping['shipping_address']);
        $this->assertSame('0532 111 22 33', $shipping['student_phone']);
        $this->assertArrayHasKey('shipping_address', $pickup);
        $this->assertNull($pickup['shipping_address']);
    }

    #[TestDox('Sipariş detayında kargolu siparişin telefonu (tel: bağlantısı) ve adresi gösterilir, Gel-Al siparişinde gösterilmez')]
    public function testDetailShowsPhoneAndAddressOnlyForShipping(): void
    {
        $shippingHtml = self::renderDetail(self::orderOf(DeliveryType::Shipping));
        $pickupHtml = self::renderDetail(self::orderOf(DeliveryType::Pickup));

        $this->assertStringContainsString('<a href="tel:05321112233">0532 111 22 33</a>', $shippingHtml);
        $this->assertStringContainsString('Teslimat adresi', $shippingHtml);
        $this->assertStringContainsString('Ayazağa Cad. No:4', $shippingHtml);
        $this->assertStringContainsString('Sarıyer / İstanbul 34469', $shippingHtml);
        $this->assertStringNotContainsString('Teslimat adresi', $pickupHtml);
        $this->assertStringNotContainsString('0532 111 22 33', $pickupHtml);
    }

    #[TestDox('Adres ve telefon kaçırılarak basılır; eksik adreste ve telefonda "—" gösterilir')]
    public function testAddressIsEscapedAndMissingValuesShowDash(): void
    {
        $order = self::orderOf(DeliveryType::Shipping);
        $xssHtml = self::renderDetail([
            'student_phone' => '<b>0532</b>',
            'shipping_address' => ['street' => '<script>alert(1)</script>', 'neighborhood' => null, 'district' => null, 'city' => 'İzmir', 'zip_code' => null],
        ] + $order);
        $emptyHtml = self::renderDetail(['student_phone' => null, 'shipping_address' => null] + $order);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $xssHtml);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $xssHtml);
        $this->assertStringContainsString('&lt;b&gt;0532&lt;/b&gt;', $xssHtml);
        $this->assertStringContainsString('<span class="d-block">İzmir</span>', $xssHtml);
        $this->assertMatchesRegularExpression('#Telefon</dt>\s*<dd class="col-7">\s*—#u', $emptyHtml);
        $this->assertMatchesRegularExpression('#Teslimat adresi</dt>\s*<dd class="col-7">\s*—#u', $emptyHtml);
    }

    #[TestDox('Başka kırtasiyenin KAdmin\'i siparişe (ve dolayısıyla adrese) erişemez; öğrenci panel siparişini göremez')]
    public function testOnlyOwningStoreSeesAddress(): void
    {
        $order = self::orderOf(DeliveryType::Shipping);
        $storeId = (int)$order['store_id'];
        $this->assertTrue((new Actor('2', 'kadmin', [$storeId]))->canManageStore($storeId));
        $this->assertTrue((new Actor('1', 'admin'))->canManageStore($storeId));
        $this->assertFalse((new Actor('9', 'kadmin', [$storeId + 1]))->canManageStore($storeId));
        $this->assertFalse((new Actor('3', 'uye', [], 1))->canManageStore($storeId));
    }
}

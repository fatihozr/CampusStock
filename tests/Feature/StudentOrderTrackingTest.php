<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\AccountController;
use App\Enums\OrderStatus;
use App\Helpers\Auth;
use App\Services\PickupCode;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Öğrencinin sipariş takibi (/account/orders): adımlar (OrderStatus::studentSteps), Gel-Al teslim kodu,
 * kargo bilgisi. Tohum veride 1 numaralı sipariş 3 numaralı öğrencinin teslim edilmiş Gel-Al siparişi,
 * 2 numaralı sipariş 4 numaralı öğrencinin hazırlanan Gel-Al siparişidir.
 */
final class StudentOrderTrackingTest extends TestCase
{
    private function renderOrdersAs(string $studentId): string
    {
        Auth::login(['id' => $studentId, 'email' => 'ogrenci-' . $studentId . '@example.test', 'role_slug' => 'uye']);
        ob_start();
        try {
            (new AccountController())->orders();
        } finally {
            Auth::logout();
        }
        return (string)ob_get_clean();
    }

    /** @return list<string> */
    private static function states(OrderStatus $status, bool $shipping): array
    {
        return array_column($status->studentSteps($shipping), 'state');
    }

    #[TestDox('Adımlar: Gel-Al 3, kargo 4 adım; şu anki adım işaretli, teslimde hepsi tamam, iptalde adım yok')]
    public function testSteps(): void
    {
        $this->assertSame(
            [
                ['Sipariş alındı', 'Hazırlanıyor', 'Teslim edildi'],
                ['Sipariş alındı', 'Hazırlanıyor', 'Kargoda', 'Teslim edildi'],
                ['done', 'current', 'todo'],
                ['done', 'done', 'current', 'todo'],
                ['done', 'done', 'done', 'done'],
                ['current', 'todo', 'todo'],
                [],
            ],
            [
                array_column(OrderStatus::Preparing->studentSteps(false), 'label'),
                array_column(OrderStatus::Preparing->studentSteps(true), 'label'),
                self::states(OrderStatus::Preparing, false),
                self::states(OrderStatus::Shipped, true),
                self::states(OrderStatus::Delivered, true),
                self::states(OrderStatus::Approved, false),
                OrderStatus::Cancelled->studentSteps(true),
            ]
        );
    }

    #[TestDox('Hazırlanan Gel-Al siparişinde adımlar ve teslim kodu görünür; teslim edilmiş siparişte kod gösterilmez, başkasının kodu hiç görünmez')]
    public function testPickupOrderShowsCodeOnlyToOwner(): void
    {
        $owner = $this->renderOrdersAs('4');
        $other = $this->renderOrdersAs('3');

        $this->assertSame(
            ['adımlar' => true, 'kod' => true, 'teslimde kod yok' => true, 'başkası görmez' => true],
            [
                'adımlar'          => str_contains($owner, 'aria-current="step"') && str_contains($owner, 'Hazırlanıyor<span class="visually-hidden"> (şu an)</span>'),
                'kod'              => str_contains($owner, '<span class="pickup-code">' . PickupCode::for(2) . '</span>'),
                'teslimde kod yok' => !str_contains($other, PickupCode::for(1)) && str_contains($other, 'Teslim edildi<span class="visually-hidden"> (tamamlandı)</span>'),
                'başkası görmez'   => !str_contains($other, PickupCode::for(2)) && !str_contains($other, 'SIP-00002'),
            ]
        );
    }

    #[TestDox('Teslim edilmemiş siparişin içeriği (ürün, adet, tutar) görünür; iade ve puan formu yalnızca teslim edilmiş siparişte çıkar')]
    public function testItemsVisibleBeforeDelivery(): void
    {
        $preparing = $this->renderOrdersAs('4');
        $delivered = $this->renderOrdersAs('3');
        $productName = $this->data->products[9]['name'];

        $this->assertSame(
            ['içerik' => true, 'form yok' => true, 'teslimde form' => true],
            [
                'içerik'        => str_contains($preparing, e($productName)) && str_contains($preparing, '1 adet') && str_contains($preparing, 'aria-label="SIP-00002 ürünleri"'),
                'form yok'      => !str_contains($preparing, 'account/orders/2/returns') && !str_contains($preparing, 'account/orders/2/reviews'),
                'teslimde form' => str_contains($delivered, 'account/orders/1/returns') || str_contains($delivered, 'account/orders/1/reviews'),
            ]
        );
    }

    #[TestDox('Kargodaki siparişte firma, takip no ve tahmini teslim; bilgisi girilmemiş kargoda "—"; iptal edilen siparişte uyarı; siparişi olmayana boş durum')]
    public function testShippingCancelledAndEmpty(): void
    {
        $this->data->orders[2] = [
            'shipping_fee' => 49.9, 'shipment_status' => 'Kargoya verildi', 'order_status' => 'Kargoya verildi',
            'carrier' => 'Aras Kargo', 'tracking_no' => 'AR-<12345>', 'estimated_delivery' => '2026-12-20',
        ] + $this->data->orders[2];
        $shipped = $this->renderOrdersAs('4');
        $this->data->orders[2] = ['order_status' => 'Hazırlanıyor', 'carrier' => null, 'tracking_no' => null, 'estimated_delivery' => null] + $this->data->orders[2];
        $notShippedYet = $this->renderOrdersAs('4');
        $this->data->orders[2]['order_status'] = 'İptal edildi';
        $cancelled = $this->renderOrdersAs('4');
        $empty = $this->renderOrdersAs('ogrenci-siparissiz');

        $this->assertSame(
            ['kargo' => true, 'kaçış' => true, 'kargoda adımı' => true, 'bilgi yok' => true, 'iptal' => true, 'boş' => true],
            [
                'kargo'         => str_contains($shipped, 'Aras Kargo') && str_contains($shipped, '20.12.2026') && !str_contains($shipped, 'pickup-code'),
                'kaçış'         => str_contains($shipped, 'AR-&lt;12345&gt;') && !str_contains($shipped, 'AR-<12345>'),
                'kargoda adımı' => str_contains($shipped, 'Kargoda<span class="visually-hidden"> (şu an)</span>'),
                'bilgi yok'     => str_contains($notShippedYet, '<dd class="font-monospace">—</dd>'),
                'iptal'         => str_contains($cancelled, 'Bu sipariş iptal edildi.') && !str_contains($cancelled, 'class="order-steps"'),
                'boş'           => str_contains($empty, 'Henüz siparişin yok') && str_contains($empty, 'Mağazaya git'),
            ]
        );
    }
}

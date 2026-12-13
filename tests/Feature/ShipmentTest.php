<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Config\App;
use App\Controllers\Api\OrderApiController;
use App\Controllers\OrderController;
use App\Enums\OrderStatus;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Order;
use App\Services\InvalidInput;
use App\Services\OrderStatusService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\TestDox;
use RuntimeException;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Kargolu siparişi kargo firması ve takip numarasıyla kargoya verme: OrderStatusService::ship,
 * panel formu (POST /orders/ship), API (PUT /api/v1/orders/{id}/status) ve 018 betiğindeki kural.
 * Testte tohum verideki 2 numaralı sipariş (1 numaralı kırtasiye, "Hazırlanıyor") kargolu yapılır.
 */
final class ShipmentTest extends TestCase
{
    private const KADMIN = ['id' => '2', 'email' => 'kadmin@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [1]];

    private Actor $kadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kadmin = new Actor('2', 'kadmin', [1]);
        $this->data->orders[2]['shipping_fee'] = 49.9;
        $this->data->orders[2]['shipment_status'] = 'Hazırlanıyor';
    }

    private static function day(string $modify): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone(App::TIMEZONE)))->modify($modify)->format('Y-m-d');
    }

    /**
     * @param array<string, mixed> $input
     * @return list<string> reddedildiyse hatalı alanlar
     */
    private function invalidFields(array $input): array
    {
        try {
            (new OrderStatusService())->ship($this->kadmin, 2, $input);
            return [];
        } catch (InvalidInput $e) {
            return array_keys($e->fieldErrors);
        }
    }

    private function renderDetail(): string
    {
        Auth::login(self::KADMIN);
        $_GET = ['id' => '2'];
        ob_start();
        try {
            (new OrderController())->detail();
        } finally {
            $_GET = [];
            Auth::logout();
        }
        return (string)ob_get_clean();
    }

    #[TestDox('KAdmin kendi kırtasiyesinin kargolu siparişini firma, takip no ve tahmini teslimle kargoya verir; bilgiler siparişte okunur')]
    public function testManagerShipsOrder(): void
    {
        $result = (new OrderStatusService())->ship($this->kadmin, 2, [
            'carrier' => 'Yurtiçi Kargo', 'tracking_no' => ' yk-1234567 ', 'estimated_delivery' => self::day('+3 days'),
        ]);
        $order = (new Order())->findById(2);

        $this->assertSame(
            [['carrier' => 'Yurtiçi Kargo', 'tracking_no' => 'YK-1234567', 'estimated_delivery' => self::day('+3 days')], 'Kargoya verildi', 'Kargoya verildi', 'Yurtiçi Kargo', 'YK-1234567', self::day('+3 days')],
            [$result, $order['order_status'], $order['shipment_status'], $order['carrier'], $order['tracking_no'], $order['estimated_delivery']]
        );
    }

    #[TestDox('Hatalı kargo bilgisi alan alan reddedilir: bilinmeyen firma, kısa veya geçersiz takip no, takvimde olmayan, geçmiş ve 60 günden sonraki tarih')]
    public function testInvalidShipmentInput(): void
    {
        $valid = ['carrier' => 'Aras Kargo', 'tracking_no' => 'AR12345'];
        $this->assertSame(
            [
                ['carrier', 'tracking_no'], ['carrier'], ['tracking_no'], ['tracking_no'], ['tracking_no'],
                ['estimated_delivery'], ['estimated_delivery'], ['estimated_delivery'], ['estimated_delivery'],
                'Hazırlanıyor',
            ],
            [
                $this->invalidFields([]),
                $this->invalidFields(['carrier' => 'Uydurma Kargo'] + $valid),
                $this->invalidFields(['tracking_no' => 'AB12'] + $valid),
                $this->invalidFields(['tracking_no' => 'AB 12345'] + $valid),
                $this->invalidFields(['tracking_no' => str_repeat('A', 31)] + $valid),
                $this->invalidFields(['estimated_delivery' => '2026-02-30'] + $valid),
                $this->invalidFields(['estimated_delivery' => '13.12.2026'] + $valid),
                $this->invalidFields(['estimated_delivery' => self::day('-1 day')] + $valid),
                $this->invalidFields(['estimated_delivery' => self::day('+61 days')] + $valid),
                // Reddedilen girdiler siparişi değiştirmedi.
                $this->data->orders[2]['order_status'],
            ]
        );
    }

    #[TestDox('Kural: durum formu kargoya veremez, kargolu siparişi kargodan önce teslim edemez; Gel-Al, zaten kargodaki sipariş 422; başka kırtasiye 404; öğrenci 403; depo da reddeder')]
    public function testShipmentRules(): void
    {
        $service = new OrderStatusService();
        $input = ['carrier' => 'PTT Kargo', 'tracking_no' => 'PTT-55555'];
        $rejectedBeforeShipping =
            self::expectDomainError(fn () => $service->changeStatus($this->kadmin, 2, 'Kargoya verildi'), 422, 'Sipariş kargo firması ve takip numarasıyla kargoya verilir.') &&
            self::expectDomainError(fn () => $service->changeStatus($this->kadmin, 2, 'Teslim edildi'), 422, 'Kargolu sipariş önce kargoya verilir, sonra teslim edilir.') &&
            self::expectDomainError(fn () => $service->ship(new Actor('7', 'kadmin', [2]), 2, $input), 404) &&
            self::expectDomainError(fn () => $service->ship(new Actor('4', 'uye'), 2, $input), 403) &&
            $this->data->orders[2]['order_status'] === 'Hazırlanıyor';
        $service->ship($this->kadmin, 2, $input);
        // 1 numaralı sipariş Gel-Al'dır; kargoya verilebilecek duruma getirilir ki yalnızca Gel-Al kuralı denensin.
        $this->data->orders[1]['order_status'] = 'Hazırlanıyor';

        $shipAgainRejected = self::expectDomainError(fn () => $service->ship($this->kadmin, 2, $input), 422, 'Sipariş durumu "Kargoya verildi" iken "Kargoya verildi" yapılamaz.');
        $deliveredAfterShipping = $service->changeStatus($this->kadmin, 2, 'Teslim edildi') === OrderStatus::Delivered;
        $repositoryRejects = false;
        $this->data->orders[3] = ['id' => 3, 'tracking_no' => null, 'shipping_fee' => 49.9] + $this->data->orders[2];
        $this->data->orders[3]['order_status'] = 'Hazırlanıyor';
        try {
            (new Order())->changeStatus(3, OrderStatus::Shipped, null);
        } catch (RuntimeException $e) {
            $repositoryRejects = str_contains($e->getMessage(), 'takip numarası');
        }

        $this->assertTrue(
            $rejectedBeforeShipping && $shipAgainRejected &&
            // Alanlar boş olsa da önce siparişin kargoya verilemeyeceği söylenir (alan hatası değil).
            self::expectDomainError(fn () => $service->ship($this->kadmin, 1, []), 422, 'Gel-Al siparişi kargoya verilemez.') &&
            $repositoryRejects && $deliveredAfterShipping
        );
    }

    #[TestDox('018 betiği: kargo bilgisi ve durum tek fonksiyonda; durum fonksiyonu bilgisiz kargoyu reddeder; firma listesi PHP ile aynı uzunluk sınırında')]
    public function testSql018(): void
    {
        $sql = self::source('database/supabase/018_ship_order_with_tracking.sql');
        $this->assertTrue(
            str_contains($sql, 'create or replace function public.campusstock_ship_order(') &&
            str_contains($sql, "return public.campusstock_update_order_status(p_siparis_id, 'Kargoya verildi', p_yonetici_id);") &&
            str_contains($sql, "raise exception 'Kargo firması ve takip numarası girilmeden sipariş kargoya verilemez.';") &&
            str_contains($sql, "if p_yeni_durum = 'Teslim edildi' and v_kargolu and v_durum <> 'Kargoya verildi' then") &&
            str_contains($sql, "'^[A-Z0-9-]{5,30}$'") && str_contains($sql, 'v_bugun + 60') &&
            str_contains($sql, 'perform public.campusstock_assert_kadmin_store(p_yonetici_id, v_kirtasiye_id);') &&
            str_contains($sql, 'grant execute on function public.campusstock_ship_order(bigint, text, text, date, uuid) to service_role;') &&
            max(array_map(fn ($c): int => mb_strlen($c->value), \App\Enums\ShippingCarrier::cases())) <= 50 &&
            OrderStatusService::MAX_DELIVERY_DAYS === 60 &&
            str_contains(self::source('README.md'), '018_ship_order_with_tracking.sql')
        );
    }

    #[TestDox('Sipariş detayı: kargo formu etiketli ve CSRF\'li; durum listesinde "Kargoya verildi" ve (kargodan önce) "Teslim edildi" yok; hatalı gönderimde değerler ve alan hataları; kargodan sonra firma ve takip no görünür')]
    public function testDetailPage(): void
    {
        $before = $this->renderDetail();
        $_SESSION['ship_form'] = ['input' => ['carrier' => 'MNG Kargo', 'tracking_no' => '<b>x', 'estimated_delivery' => ''], 'errors' => ['tracking_no' => 'Takip numarası 5-30 karakter olmalı; yalnızca harf, rakam ve tire içerebilir.']];
        $withErrors = $this->renderDetail();
        (new OrderStatusService())->ship($this->kadmin, 2, ['carrier' => 'Sürat Kargo', 'tracking_no' => 'SR-777777']);
        $after = $this->renderDetail();

        $this->assertSame(
            ['form' => true, 'etiketler' => true, 'liste' => true, 'hata' => true, 'kaçış' => true, 'sonra' => true, 'oturum' => true],
            [
                'form'      => str_contains($before, 'action="' . base_url('orders/ship') . '"') && str_contains($before, 'name="_csrf_token"'),
                'etiketler' => str_contains($before, '<label for="ship-carrier"') && str_contains($before, '<label for="ship-tracking"') && str_contains($before, '<label for="ship-estimated"'),
                'liste'     => !str_contains($before, '<option value="Kargoya verildi">') && !str_contains($before, '<option value="Teslim edildi">') && str_contains($before, '<option value="İptal edildi">'),
                'hata'      => str_contains($withErrors, 'id="ship-tracking_no-error"') && str_contains($withErrors, '<option value="MNG Kargo" selected>'),
                'kaçış'     => !str_contains($withErrors, 'value="<b>x"') && str_contains($withErrors, '&lt;b&gt;x'),
                'sonra'     => str_contains($after, 'Sürat Kargo') && str_contains($after, 'SR-777777') && !str_contains($after, 'id="ship-form"'),
                'oturum'    => !isset($_SESSION['ship_form']),
            ]
        );
    }

    #[TestDox('API: PUT .../status "Kargoya verildi" kargo alanlarıyla 200 ve bilgiyi döner; alan eksikse, dizi ya da uzunsa 422 ve alan hataları (Validator)')]
    public function testApi(): void
    {
        $call = function (array $body): array {
            $api = new class () extends OrderApiController {
                protected function json(mixed $data, int $statusCode = 200): never
                {
                    throw new CapturedApiResponse($data, $statusCode);
                }
            };
            $_POST = $body;
            try {
                $api->updateStatus(2);
                return [0, null];
            } catch (CapturedApiResponse $r) {
                return [$r->status, $r->data];
            } finally {
                $_POST = [];
            }
        };
        Auth::login(self::KADMIN);
        [$badStatus, $badBody] = $call(['status' => 'Kargoya verildi', 'carrier' => 'Aras Kargo']);
        [$arrayStatus, $arrayBody] = $call(['status' => 'Kargoya verildi', 'carrier' => ['Aras Kargo'], 'tracking_no' => str_repeat('A', 31)]);
        [$okStatus, $okBody] = $call(['status' => 'Kargoya verildi', 'carrier' => 'Aras Kargo', 'tracking_no' => 'ar-998877']);
        Auth::logout();

        $this->assertSame(
            [422, ['tracking_no'], 422, ['carrier', 'tracking_no'], 200, 'Kargoya verildi', 'AR-998877', 'Aras Kargo'],
            [$badStatus, array_keys($badBody['errors'] ?? []), $arrayStatus, array_keys($arrayBody['errors'] ?? []), $okStatus, $okBody['data']['order_status'] ?? null, $okBody['data']['tracking_no'] ?? null, $okBody['data']['carrier'] ?? null]
        );
    }
}

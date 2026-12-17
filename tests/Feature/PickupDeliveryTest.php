<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\OrderApiController;
use App\Controllers\OrderController;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Order;
use App\Services\OrderStatusService;
use App\Services\PickupCode;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Gel-Al teslim kodu: imzalı kod (PickupCode), kodla sipariş bulma ve teslim (OrderStatusService),
 * panel sayfası (/orders/pickup, /orders/pickup/find) ve API (POST /api/v1/orders/pickup/lookup, POST /api/v1/orders/verify-pickup).
 * Kod hiçbir zaman adreste taşınmaz.
 * Tohum veride 2 numaralı sipariş 1 numaralı kırtasiyenin Gel-Al siparişidir ve "Hazırlanıyor"dadır.
 */
final class PickupDeliveryTest extends TestCase
{
    private const API_USERS = [
        'kadmin' => ['id' => '2', 'email' => 'kadmin@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [1]],
        'uye'    => ['id' => '4', 'email' => 'uye-pk@example.test', 'role_slug' => 'uye'],
    ];

    private Actor $kadmin;
    private Actor $otherKadmin;
    private Actor $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kadmin = new Actor('2', 'kadmin', [1]);
        $this->otherKadmin = new Actor('7', 'kadmin', [2]);
        $this->student = new Actor('4', 'uye');
    }

    private static function statusOf(int $orderId): ?string
    {
        return (new Order())->findById($orderId)['order_status'] ?? null;
    }

    /**
     * API controller'ını exit etmeden çağırır.
     *
     * @param array<string, mixed> $post
     * @return array{0: int, 1: mixed}
     */
    private static function api(string $method, mixed $arg = null, array $post = []): array
    {
        $api = new class () extends OrderApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
        $_POST = $post;
        try {
            $arg === null ? $api->$method() : $api->$method($arg);
            return [0, null];
        } catch (CapturedApiResponse $r) {
            return [$r->status, $r->data];
        } finally {
            $_POST = [];
        }
    }

    #[TestDox('Teslim kodu: CS-0012-XXXX-XXXX biçiminde, 8 karakterlik imzası APP_KEY ile; küçük harf, boşluk ve ortadaki tiresiz yazım kabul; eski kısa kod ve yanlış imza reddedilir')]
    public function testCodeFormatAndSignature(): void
    {
        $code = PickupCode::for(12);
        $savedKey = getenv('APP_KEY');
        putenv('APP_KEY=baska-bir-anahtar-0123456789abcdef01234');
        $codeWithOtherKey = PickupCode::for(12);
        putenv('APP_KEY=kisa');
        $missing = PickupCode::missingSettings();
        putenv('APP_KEY=' . $savedKey);
        $wrongSignature = substr($code, 0, -1) . (str_ends_with($code, 'A') ? 'B' : 'A');

        $this->assertSame(
            [true, 12, 12, 12, null, null, null, null, null, true, ['APP_KEY'], []],
            [
                preg_match('/^CS-0012-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $code) === 1,
                PickupCode::orderIdFrom($code),
                PickupCode::orderIdFrom('  ' . strtolower($code) . ' '),
                PickupCode::orderIdFrom(substr($code, 0, 12) . substr($code, 13)),
                PickupCode::orderIdFrom('CS-0012'),
                PickupCode::orderIdFrom(substr($code, 0, 12)),
                PickupCode::orderIdFrom($wrongSignature),
                PickupCode::orderIdFrom('CS-0000-' . substr($code, -9)),
                PickupCode::orderIdFrom(''),
                $codeWithOtherKey !== $code,
                $missing,
                PickupCode::missingSettings(),
            ]
        );
    }

    #[TestDox('KAdmin kendi kırtasiyesinin Gel-Al siparişini kodla bulur ve teslim eder; ödeme "Ödendi" olur, ikinci teslim reddedilir')]
    public function testManagerDeliversWithCode(): void
    {
        $code = PickupCode::for(2);
        $found = (new OrderStatusService())->findPickup($this->kadmin, ' ' . strtolower($code));
        $delivered = (new OrderStatusService())->deliverPickup($this->kadmin, $code);
        $after = (new Order())->findById(2);

        $this->assertTrue(
            $found['id'] === 2 && $delivered['order_no'] === 'SIP-00002' &&
            $after['order_status'] === 'Teslim edildi' && $after['payment_status'] === 'Ödendi' &&
            self::expectDomainError(fn () => (new OrderStatusService())->deliverPickup($this->kadmin, $code), 422, 'Sipariş durumu "Teslim edildi" iken "Teslim edildi" yapılamaz.')
        );
    }

    #[TestDox('Teslim kodu Genel Admin\'e kapalı: bulma ve teslim 403, sipariş değişmez')]
    public function testGeneralAdminCannotUsePickupCode(): void
    {
        $admin = new Actor('1', 'admin');
        $service = new OrderStatusService();
        $code = PickupCode::for(2);
        $this->assertTrue(
            self::expectDomainError(fn () => $service->findPickup($admin, $code), 403, 'Teslim kodu yalnızca kırtasiye yöneticisi tarafından kullanılır.') &&
            self::expectDomainError(fn () => $service->deliverPickup($admin, $code), 403) &&
            self::statusOf(2) === 'Hazırlanıyor'
        );
    }

    #[TestDox('Yanlış kod, kargolu sipariş, başka kırtasiyenin siparişi 404; boş veya uzun kod 422; öğrenci 403; sipariş değişmez')]
    public function testInvalidCodesAndUnauthorizedActors(): void
    {
        $service = new OrderStatusService();
        $code = PickupCode::for(2);
        $this->assertTrue(
            self::expectDomainError(fn () => $service->findPickup($this->kadmin, 'CS-0002'), 404, 'Bu teslim koduna ait bir Gel-Al siparişi bulunamadı.') &&
            self::expectDomainError(fn () => $service->findPickup($this->kadmin, PickupCode::for(999)), 404) &&
            self::expectDomainError(fn () => $service->deliverPickup($this->otherKadmin, $code), 404) &&
            self::expectDomainError(fn () => $service->deliverPickup($this->kadmin, '   '), 422, 'Teslim kodunu girin.') &&
            self::expectDomainError(fn () => $service->findPickup($this->kadmin, str_repeat('C', 31)), 422) &&
            self::expectDomainError(fn () => $service->deliverPickup($this->student, $code), 403) &&
            self::statusOf(2) === 'Hazırlanıyor'
        );
    }

    #[TestDox('Kargolu siparişin teslim kodu yoktur: kendi kimliğiyle imzalanmış kod da onu bulmaz')]
    public function testShippingOrderHasNoPickupCode(): void
    {
        $this->data->orders[2]['shipping_fee'] = 49.9;
        $this->data->orders[2]['shipment_status'] = 'Hazırlanıyor';
        $this->assertTrue(
            (new Order())->findById(2)['pickup_code'] === null &&
            self::expectDomainError(fn () => (new OrderStatusService())->findPickup($this->kadmin, PickupCode::for(2)), 404)
        );
    }

    #[TestDox('Durum formu Gel-Al siparişini teslim edemez (422); panel detayında kod görünmez, form "Teslim edildi" seçeneği sunmaz')]
    public function testStatusFormCannotDeliverPickup(): void
    {
        Auth::login(self::API_USERS['kadmin']);
        $_GET = ['id' => '2'];
        ob_start();
        try {
            (new OrderController())->detail();
        } finally {
            $html = (string)ob_get_clean();
            $_GET = [];
            Auth::logout();
        }

        $this->assertTrue(
            self::expectDomainError(fn () => (new OrderStatusService())->changeStatus($this->kadmin, 2, 'Teslim edildi'), 422) &&
            self::statusOf(2) === 'Hazırlanıyor' &&
            !str_contains($html, PickupCode::for(2)) && str_contains($html, 'teslim koduyla teslim edilir') &&
            !str_contains($html, '<option value="Teslim edildi">') && str_contains($html, '<option value="İptal edildi">')
        );
    }

    #[TestDox('Teslim kodu sayfası: arama POST ile (kod adrese yazılmaz); kodla sipariş ve "Teslim et" formu; yanlış kodda alan hatası; teslim hatası sayfayı kodla yeniden çizer; kodsuz boş durum')]
    public function testPickupPage(): void
    {
        Auth::login(self::API_USERS['kadmin']);
        $render = function (string $method, array $post = []): string {
            $_POST = $post;
            ob_start();
            try {
                (new OrderController())->$method();
            } finally {
                $_POST = [];
            }
            return (string)ob_get_clean();
        };
        $code = PickupCode::for(2);
        $found = $render('findPickup', ['code' => $code]);
        $wrong = $render('findPickup', ['code' => 'CS-0002-<b>']);
        $blank = $render('findPickup', []);
        $_GET = ['code' => $code];
        $empty = $render('pickup');
        $_GET = [];
        Auth::logout();
        Auth::login(['id' => '7', 'email' => 'baska@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [2]]);
        $failed = $render('deliverPickup', ['code' => $code]);
        Auth::logout();

        $this->assertSame(
            ['arama' => true, 'bulundu' => true, 'form' => true, 'yanlış' => true, 'kaçış' => true, 'kodsuz' => true, 'boş' => true, 'teslim hatası' => true],
            [
                'arama'   => str_contains($empty, '<form method="POST" action="' . base_url('orders/pickup/find') . '"') && !str_contains($empty, 'method="GET"'),
                'bulundu' => str_contains($found, 'SIP-00002') && str_contains($found, '<label for="pickup-code"'),
                'form'    => str_contains($found, 'action="' . base_url('orders/pickup') . '" data-confirm=')
                    && str_contains($found, 'name="_csrf_token"') && str_contains($found, '<input type="hidden" name="code" value="' . $code . '">'),
                'yanlış'  => str_contains($wrong, 'is-invalid') && str_contains($wrong, 'Bu teslim koduna ait bir Gel-Al siparişi bulunamadı.') && !str_contains($wrong, 'Teslim et</button>'),
                'kaçış'   => !str_contains($wrong, 'CS-0002-<b>') && str_contains($wrong, 'CS-0002-&lt;b&gt;'),
                'kodsuz'  => str_contains($blank, 'is-invalid') && str_contains($blank, 'Teslim kodunu girin'),
                'boş'     => str_contains($empty, 'Kod bekleniyor') && !str_contains($empty, 'is-invalid') && !str_contains($empty, 'SIP-00002'),
                'teslim hatası' => str_contains($failed, 'value="' . $code . '"') && str_contains($failed, 'bulunamadı') && self::statusOf(2) === 'Hazırlanıyor',
            ]
        );
    }

    #[TestDox('API: kodla bulma (POST lookup) 200/404/422, verify-pickup teslim eder (200), kodsuz 422, öğrenci 403, oturumsuz 401; yönetici listesinde kod yok')]
    public function testApi(): void
    {
        $code = PickupCode::for(2);
        [$anonStatus] = self::api('verifyPickup', null, ['pickup_code' => $code]);
        Auth::login(self::API_USERS['uye']);
        [$studentStatus] = self::api('verifyPickup', null, ['pickup_code' => $code]);
        $_GET = [];
        [, $studentList] = self::api('index');
        Auth::logout();
        Auth::login(self::API_USERS['kadmin']);
        [$findStatus, $findBody] = self::api('findPickup', null, ['pickup_code' => $code]);
        [$wrongStatus] = self::api('findPickup', null, ['pickup_code' => 'CS-0002-AAAA-AAAA']);
        [$arrayStatus] = self::api('findPickup', null, ['pickup_code' => [$code]]);
        [, $managerList] = self::api('index');
        [$missingStatus, $missingBody] = self::api('verifyPickup', null, []);
        [$deliverStatus, $deliverBody] = self::api('verifyPickup', null, ['pickup_code' => $code]);
        Auth::logout();

        $this->assertSame(
            [401, 403, true, 200, 2, 404, 422, false, 422, 'pickup_code', 200, 'Teslim edildi', 'Teslim edildi'],
            [
                $anonStatus, $studentStatus,
                ($studentList['data'][0]['pickup_code'] ?? null) === $code,
                $findStatus, $findBody['data']['id'] ?? null,
                $wrongStatus, $arrayStatus,
                array_key_exists('pickup_code', $managerList['data'][0] ?? []),
                $missingStatus, array_key_first($missingBody['errors'] ?? []),
                $deliverStatus, $deliverBody['data']['order_status'] ?? null,
                self::statusOf(2),
            ]
        );
    }

    #[TestDox('Rotalar ve açılış: /orders/pickup GET ve POST, /orders/pickup/find POST, API uçları POST; kodu adreste taşıyan rota yok; APP_KEY eksikse uygulama açılmaz')]
    public function testRoutesAndBootCheck(): void
    {
        $routes = self::routeKeys();
        $index = self::source('index.php');
        $this->assertTrue(
            in_array('GET /orders/pickup', $routes, true) && in_array('POST /orders/pickup', $routes, true) &&
            in_array('POST /orders/pickup/find', $routes, true) &&
            in_array('POST /api/v1/orders/pickup/lookup', $routes, true) && in_array('POST /api/v1/orders/verify-pickup', $routes, true) &&
            !in_array('GET /api/v1/orders/pickup/{code}', $routes, true) &&
            str_contains($index, 'PickupCode::missingSettings()') &&
            str_contains(self::source('.env.example'), "\nAPP_KEY=")
        );
    }
}

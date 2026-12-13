<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\HomeController;
use App\Services\RegistrationRejected;
use App\Services\RegistrationService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * KVKK aydınlatma metni (GET /kvkk) ve kayıtta zorunlu onay.
 */
final class PrivacyNoticeTest extends TestCase
{
    /** @return array<string, mixed> */
    private function registration(array $overrides = []): array
    {
        return $overrides + [
            'first_name' => 'Deniz', 'last_name' => 'Kaya', 'email' => 'onay@kampus.test',
            'password' => 'abc12345', 'password_confirmation' => 'abc12345', 'phone' => '05321234599',
            'university_id' => (string)array_key_first($this->data->universities), 'city' => 'Ankara', 'district' => 'Çankaya',
            'neighborhood' => 'Merkez', 'street' => 'Bir sokak', 'zipcode' => '06100', 'privacy_consent' => '1',
        ];
    }

    private function rejection(array $input): ?RegistrationRejected
    {
        try {
            (new RegistrationService())->register($input);
            return null;
        } catch (RegistrationRejected $e) {
            return $e;
        }
    }

    #[TestDox('Onaysız kayıt 422 ve privacy_consent hatası alır; hesap açılmaz')]
    public function testRegistrationWithoutConsentIsRejected(): void
    {
        $usersBefore = count($this->data->users);
        foreach ([null, '', '0', 'false', 'evet', ['1']] as $value) {
            $input = $this->registration();
            if ($value === null) {
                unset($input['privacy_consent']);
            } else {
                $input['privacy_consent'] = $value;
            }
            $rejected = $this->rejection($input);
            $this->assertSame(422, $rejected?->getCode(), var_export($value, true));
            $this->assertSame(['privacy_consent' => 'Aydınlatma metni onayı zorunludur.'], $rejected->fieldErrors);
        }
        $this->assertCount($usersBefore, $this->data->users);
    }

    #[TestDox('JSON true veya form değeri "1" ile onaylanan kayıt açılır')]
    public function testRegistrationWithConsentSucceeds(): void
    {
        $this->assertNull($this->rejection($this->registration(['privacy_consent' => true])));
        $this->assertNull($this->rejection($this->registration(['email' => 'onay2@kampus.test', 'phone' => '05321234598'])));
    }

    #[TestDox('GET /kvkk herkese açık; metin tam kart numarası ve CVV\'nin saklanmadığını söyler; kayıt formu ve ana sayfa bağlanır')]
    public function testPrivacyPageIsPublicAndLinked(): void
    {
        $route = array_values(array_filter(self::routes(), static fn (array $r): bool => $r['method'] === 'GET' && $r['path'] === '/kvkk'));
        $this->assertCount(1, $route);
        $this->assertSame([HomeController::class, 'privacy'], $route[0]['handler']);

        [$html, $warnings] = self::renderPanelView('home/kvkk', ['isLoggedIn' => false, 'homePath' => '/shop', 'homeLabel' => 'Mağazaya git']);
        $this->assertSame([], $warnings);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('Tam kart numarası ve CVV sunucuya gönderilmez', $html);
        $this->assertStringContainsString('KVKK m.5/2-c', $html);

        $register = self::source('app/Views/auth/register.php');
        $this->assertMatchesRegularExpression('#<input[^>]+type="checkbox"[^>]+name="privacy_consent"[^>]+required#s', $register);
        $this->assertStringContainsString('<label class="form-check-label" for="privacy_consent">', $register);
        $this->assertStringContainsString("base_url('kvkk')", $register);
        $this->assertStringContainsString("base_url('kvkk')", self::source('app/Views/home/index.php'));
        $this->assertStringContainsString('privacy_consent:', self::source('public/assets/js/register.js'));
    }
}

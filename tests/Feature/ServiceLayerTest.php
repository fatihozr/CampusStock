<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\ProductApiController;
use App\Controllers\Api\UniversityApiController;
use App\Controllers\StockController;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\University;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\AccountService;
use App\Services\DashboardService;
use App\Services\RegistrationRejected;
use App\Services\RegistrationService;
use App\Services\StockService;
use App\Services\StoreAccessService;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\CapturedApiResponse;
use Tests\Support\FakeAuthServer;
use Tests\TestCase;

/** İş mantığı servislerde: pano, hesap, kayıt, stok ekranı ve API'de kırtasiye erişimi. */
final class ServiceLayerTest extends TestCase
{
    /** @return int|null DomainException kodu; hata yoksa null */
    private static function domainErrorCode(callable $call): ?int
    {
        try {
            $call();
            return null;
        } catch (DomainException $e) {
            return $e->getCode();
        }
    }

    /** @return string|null DomainException mesajı; hata yoksa null */
    private static function domainErrorMessage(callable $call): ?string
    {
        try {
            $call();
            return null;
        } catch (DomainException $e) {
            return $e->getMessage();
        }
    }

    // Pano mantığı DashboardService'te: ay etiketleri art arda son üç ay, kategori grafiği
    // ürünü olan kategoriler, arama en az iki karakter, kırtasiye özeti yalnızca o kırtasiye.
    #[TestDox("Pano verisi DashboardService'ten gelir; aylar art arda, arama en az 2 karakter, kırtasiye özeti kırtasiyeye özel")]
    public function testDashboardService(): void
    {
        $dashboardService = new DashboardService();
        $adminOverview = $dashboardService->adminOverview();
        $expectedMonths = [];
        for ($back = 2; $back >= 0; $back--) {
            $expectedMonths[] = (new DateTimeImmutable('first day of this month'))->modify("-{$back} months")->format('Y-m');
        }
        $storeOverview = $dashboardService->storeOverview(1, null);
        $otherStoreOverview = $dashboardService->storeOverview(999, null);
        $searchResults = $dashboardService->searchProducts('  k ', null);
        $firstProductName = (string)((new Product())->getAll()[0]['name'] ?? '');
        $searchHits = $dashboardService->searchProducts(mb_substr($firstProductName, 0, 4), 1);
        $this->assertTrue(
            $adminOverview['chartTrendLabels'] === $expectedMonths
                && count($adminOverview['chartTrendData']) === 3
                && count($adminOverview['chartCategoryLabels']) === count($adminOverview['chartCategoryData'])
                && !in_array(0, $adminOverview['chartCategoryData'], true)
                && array_keys($adminOverview['stats']) === ['total_stock_items', 'critical_stock', 'member_count', 'daily_order_count', 'daily_revenue']
                && count($adminOverview['recentActivities']) <= DashboardService::RECENT_MOVEMENT_LIMIT
                && $storeOverview['stats']['total_stock_items'] > 0
                && $otherStoreOverview['stats']['total_stock_items'] === 0
                && $otherStoreOverview['recentActivities'] === []
                && $searchResults === []
                && $firstProductName !== '' && $searchHits !== []
                && array_keys($searchHits[0]) === ['type', 'title', 'subtitle', 'url']
        );
    }

    // Hesap işlemleri AccountService'te: üniversite seçimi listede olmalı; e-posta değişikliği
    // şifreyle yeniden doğrular, başka kullanıcının bilgisini ve kullanılamayan adresi reddeder.
    #[TestDox("Hesap işlemleri AccountService'te; controller SupabaseClient'ı doğrudan kullanmaz")]
    public function testAccountService(): void
    {
        $accountAuth = new FakeAuthServer([
            'ogrenci@kampus.test' => ['password' => 'Dogru.123', 'user' => ['id' => '3', 'email' => 'ogrenci@kampus.test']],
            'diger@kampus.test'   => ['password' => 'Dogru.123', 'user' => ['id' => '4', 'email' => 'diger@kampus.test']],
        ]);
        $accountService = new AccountService(authServer: $accountAuth);
        $message = fn (callable $call): ?string => self::domainErrorMessage($call);
        $universityId = (int)((new University())->getAll()[0]['id'] ?? 0);
        $accountChecks = [
            'geçersiz üniversite'   => $message(fn () => $accountService->changeUniversity('3', ['1'], [])) === 'Lütfen listeden geçerli bir üniversite seçin.',
            'listede olmayan'       => $message(fn () => $accountService->changeUniversity('3', '99999', [])) === 'Seçilen üniversite listede bulunamadı. Lütfen tekrar seçin.',
            'geçerli üniversite'    => $universityId > 0 && $accountService->changeUniversity('3', (string)$universityId, []) === $universityId,
            'aynı e-posta'          => $message(fn () => $accountService->requestEmailChange('3', 'ogrenci@kampus.test', 'Dogru.123', 'OGRENCI@kampus.test')) === 'Yeni e-posta mevcut e-postadan farklı olmalıdır.',
            'yanlış şifre'          => $message(fn () => $accountService->requestEmailChange('3', 'ogrenci@kampus.test', 'yanlis', 'yeni@kampus.test')) === 'Mevcut e-posta veya şifre doğrulanamadı.',
            'başka kullanıcı'       => $message(fn () => $accountService->requestEmailChange('3', 'diger@kampus.test', 'Dogru.123', 'yeni@kampus.test')) === 'Girilen bilgiler oturum açmış kullanıcıya ait değil.',
            'kullanılamayan adres'  => $message(fn () => $accountService->requestEmailChange('3', 'ogrenci@kampus.test', 'Dogru.123', 'alinmis@example.com')) === 'Yeni e-posta adresi kullanılamıyor veya başka bir hesaba bağlı.',
            'hiç güncelleme olmadı' => $accountAuth->emailUpdates === [],
            'başarılı istek'        => $message(fn () => $accountService->requestEmailChange('3', ' ogrenci@kampus.test ', 'Dogru.123', 'yeni@kampus.test')) === null
                && count($accountAuth->emailUpdates) === 1 && $accountAuth->emailUpdates[0]['email'] === 'yeni@kampus.test',
        ];
        $this->assertTrue(
            !in_array(false, $accountChecks, true) && !str_contains(self::source('app/Controllers/AccountController.php'), 'SupabaseClient'),
            implode(', ', array_keys(array_filter($accountChecks, fn (bool $ok): bool => !$ok)))
        );
    }

    // Kayıt RegistrationService'te: eksik alanlar 422 + alan hataları, listede olmayan üniversite 422,
    // kayıtlı e-posta (büyük/küçük harf farkıyla) 409; controller yalnızca yanıtı yazar.
    #[TestDox("Kayıt RegistrationService'te: 422 alan hataları, listede olmayan üniversite 422, kayıtlı e-posta 409")]
    public function testRegistrationService(): void
    {
        $registrationBase = [
            'first_name' => 'Deniz', 'last_name' => 'Kaya', 'email' => 'deniz@kampus.test',
            'password' => 'abc12345', 'password_confirmation' => 'abc12345', 'phone' => '05321234568',
            'university_id' => '1', 'city' => 'Ankara', 'district' => 'Çankaya',
            'neighborhood' => 'Merkez', 'street' => 'Bir sokak', 'zipcode' => '06100', 'privacy_consent' => '1',
        ];
        $rejection = static function (array $input): ?RegistrationRejected {
            try {
                (new RegistrationService())->register($input);
                return null;
            } catch (RegistrationRejected $e) {
                return $e;
            }
        };
        $missingFields = $rejection(['email' => 'x']);
        $unknownUniversity = $rejection(['university_id' => '99999'] + $registrationBase);
        $firstRegistration = $rejection($registrationBase);
        $repeatRegistration = $rejection(['email' => 'DENIZ@kampus.test'] + $registrationBase);
        // 3NF: posta kodu il ve ilçeyi belirler; aynı posta kodu başka il/ilçeyle yazılamaz, harf farkı sayılmaz.
        $samePostalCode = $rejection(['email' => 'ayni.il@kampus.test', 'city' => 'ANKARA', 'district' => 'cankaya'] + $registrationBase);
        $conflictingPostalCode = $rejection(['email' => 'celisen@kampus.test', 'city' => 'İzmir', 'district' => 'Konak'] + $registrationBase);
        $this->assertTrue(
            $missingFields?->getCode() === 422 && isset($missingFields->fieldErrors['first_name'], $missingFields->fieldErrors['email'])
                && $unknownUniversity?->getCode() === 422 && array_keys($unknownUniversity->fieldErrors) === ['university_id']
                && $firstRegistration === null
                && $repeatRegistration?->getCode() === 409 && array_keys($repeatRegistration->fieldErrors) === ['email']
                && $samePostalCode === null
                && $conflictingPostalCode?->getCode() === 422 && array_keys($conflictingPostalCode->fieldErrors) === ['zipcode']
                && $conflictingPostalCode->fieldErrors['zipcode'] === UserRepository::POSTAL_CODE_MISMATCH
                && !array_key_exists('celisen@kampus.test', array_column($this->data->users, 'id', 'email'))
                && !str_contains(self::source('app/Controllers/Api/AuthApiController.php'), 'Validator::make')
        );
    }

    // Stok ekranı StockService'te: özet sayılar, sekme süzmesi ve elle stok hareketi kuralları.
    // Elle hareket yalnızca atanmış KAdmin'le, pozitif miktarla, kırtasiyedeki ürüne yapılır ve
    // stok_hareket kaydı oluşturur. Dönüş adresi yalnızca uygulamanın kendi sayfası olabilir.
    #[TestDox("Stok ekranı StockService'te: özet ve sekme doğru; elle hareket kuralları, stok_hareket kaydı ve yerel dönüş adresi")]
    public function testStockService(): void
    {
        $stockService = new StockService();
        $stockOverview = $stockService->overview(1, '', '', StockService::TAB_ALL);
        $outOfStockOverview = $stockService->overview(1, '', '', StockService::TAB_OUT_OF_STOCK);
        $productId = (int)($stockOverview['products'][0]['id'] ?? 0);
        $stockBefore = (float)((new Product())->find($productId, 1)['current_stock'] ?? 0);
        $movementCountBefore = count((new StockMovement())->getAll(['product_id' => $productId, 'store_id' => 1]));
        $rule = static function (callable $call): int|string {
            try {
                $call();
                return 'ok';
            } catch (DomainException $e) {
                return $e->getCode() === 403 ? 403 : $e->getMessage();
            }
        };
        $manager = new Actor('k1', 'kadmin', [1]);
        $quantityError = 'Miktar 1 veya daha büyük bir tam sayı olmalıdır.';
        $stockRules = [
            'oturum yok'          => $rule(fn () => $stockService->recordManualMovement(null, 1, $productId, '2', 1, 'not')) === 403,
            'genel admin'         => $rule(fn () => $stockService->recordManualMovement(new Actor('a1', 'admin'), 1, $productId, '2', 1, 'not')) === 403,
            'atanmamış kırtasiye' => $rule(fn () => $stockService->recordManualMovement($manager, 2, $productId, '2', 1, 'not')) === 403,
            'sıfır miktar'        => $rule(fn () => $stockService->recordManualMovement($manager, 1, $productId, '0', 1, 'not')) === $quantityError,
            'sayı olmayan miktar' => $rule(fn () => $stockService->recordManualMovement($manager, 1, $productId, 'iki', 1, 'not')) === $quantityError,
            'bilinmeyen ürün'     => $rule(fn () => $stockService->recordManualMovement($manager, 1, 99999, '2', 1, 'not')) === 'Bu ürün seçili kırtasiyede bulunamadı.',
            'giriş'               => $rule(fn () => $stockService->recordManualMovement($manager, 1, $productId, '3', 1, 'Elle giriş')) === 'ok',
            'çıkış'               => $rule(fn () => $stockService->recordManualMovement($manager, 1, $productId, '1', -1, 'Elle çıkış')) === 'ok',
        ];
        $stockAfter = (float)((new Product())->find($productId, 1)['current_stock'] ?? 0);
        $movementCountAfter = count((new StockMovement())->getAll(['product_id' => $productId, 'store_id' => 1]));
        // Dönüş adresi isteğin sunucusuyla karşılaştırılır; APP_URL'deki adres farklı olabilir (localhost / 127.0.0.1).
        $savedHttpHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $returnBasePath = rtrim('/' . trim((string)parse_url(base_url(), PHP_URL_PATH), '/'), '/');
        $returnOrigin = 'http://127.0.0.1:8000' . $returnBasePath;
        $returnChecks = [
            'aynı sunucu'     => StockController::localReturnPath($returnOrigin . '/products/detail?id=3&store_id=2', '/products') === '/products/detail?id=3&store_id=2',
            'başka site'      => StockController::localReturnPath('https://kotu.example/products', '/products') === '/products',
            'başka port'      => StockController::localReturnPath('http://127.0.0.1:9999' . $returnBasePath . '/products/detail?id=3', '/products') === '/products',
            'çift eğik çizgi' => StockController::localReturnPath($returnOrigin . '//kotu.example', '/products') === '/products',
            'dizi'            => StockController::localReturnPath(['dizi'], '/products') === '/products',
            'yok'             => StockController::localReturnPath(null, '/products') === '/products',
        ];
        $_SERVER['HTTP_HOST'] = '';
        $returnChecks['sunucu bilinmiyor'] = StockController::localReturnPath($returnOrigin . '/products/detail?id=3', '/products') === '/products';
        if ($savedHttpHost === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $savedHttpHost;
        }
        $stockRules['kesirli miktar'] = $rule(fn () => $stockService->recordManualMovement($manager, 1, $productId, '2.5', 1, 'not')) === $quantityError;
        $stockRules['yetersiz stok'] = str_starts_with((string)$rule(fn () => $stockService->recordManualMovement($manager, 1, $productId, (string)((int)$stockAfter + 1), -1, 'not')), 'Yetersiz stok: ');
        $this->assertTrue(
            $productId > 0
                && $stockOverview['totalProductCount'] === count($stockOverview['products'])
                && count($outOfStockOverview['products']) === $stockOverview['outOfStockCount']
                && !in_array(false, $stockRules, true)
                && abs($stockAfter - ($stockBefore + 2)) < 0.001
                && $movementCountAfter === $movementCountBefore + 2
                && !in_array(false, $returnChecks, true),
            implode(', ', array_keys(array_filter($stockRules + $returnChecks, fn (bool $ok): bool => !$ok)))
        );
    }

    // API'de kırtasiye/üniversite erişimi tek yerde (StoreAccessService): birden fazla kırtasiyeye
    // atanmış KAdmin hepsini görür (yalnızca birincisini değil); öğrenci kendi üniversitesini.
    #[TestDox("API kırtasiye/üniversite erişimi StoreAccessService'te; çok kırtasiyeli KAdmin hepsini görür")]
    public function testStoreAccessService(): void
    {
        $storeAccess = new StoreAccessService();
        $multiManager = Actor::fromUser(['id' => 'k9', 'role_slug' => 'kadmin', 'store_ids' => [1, 3]]);
        $student = Actor::fromUser(['id' => '3', 'role_slug' => 'uye', 'university_id' => 2]);
        $admin = Actor::fromUser(['id' => 'a1', 'role_slug' => 'admin']);
        $storeIdsOf = static fn (array $stores): array => array_map(fn (array $s): int => (int)$s['id'], $stores);
        $code = fn (callable $call): ?int => self::domainErrorCode($call);
        $apiControllerSources = implode('', array_map('file_get_contents', (array)glob(self::root() . '/app/Controllers/Api/*.php')));
        $accessChecks = [
            'kadmin kırtasiyeleri'    => $storeIdsOf($storeAccess->visibleStores($multiManager)) === [1, 3],
            'kadmin süzgeçli'         => $storeIdsOf($storeAccess->visibleStores($multiManager, 2)) === [3],
            'kadmin ikinci kırtasiye' => $storeAccess->canViewStore($multiManager, ['id' => 3, 'university_id' => 2])
                && !$storeAccess->canViewStore($multiManager, ['id' => 2, 'university_id' => 1]),
            'kadmin üniversiteleri'   => $storeAccess->visibleUniversityIds($multiManager) === [1, 2],
            'öğrenci kırtasiyeleri'   => $storeIdsOf($storeAccess->visibleStores($student)) === [3]
                && $storeAccess->visibleStores($student, 1) === [],
            'öğrenci üniversitesi'    => $storeAccess->canViewUniversity($student, 2) && !$storeAccess->canViewUniversity($student, 1),
            'admin hepsi'             => count($storeAccess->visibleStores($admin)) === 3 && $storeAccess->visibleUniversityIds($admin) === null,
            'yönetim kırtasiyesi'     => $storeAccess->managedStoreId($multiManager, null) === 1
                && $storeAccess->managedStoreId($multiManager, 3) === 3
                && $code(fn () => $storeAccess->managedStoreId($multiManager, 2)) === 403
                && $code(fn () => $storeAccess->managedStoreId(Actor::fromUser(['id' => 'k0', 'role_slug' => 'kadmin']), null)) === 403
                && $code(fn () => $storeAccess->managedStoreId($student, null)) === 403
                && $storeAccess->managedStoreId($admin, null) === null,
            'controller\'da rol dalı yok' => !str_contains($apiControllerSources, "(\$user['store_id'] ?? 0)")
                && !str_contains($apiControllerSources, 'function assignedStoreId')
                && !str_contains($apiControllerSources, 'function getAllowedUniversityId'),
        ];
        $this->assertTrue(
            !in_array(false, $accessChecks, true),
            implode(', ', array_keys(array_filter($accessChecks, fn (bool $ok): bool => !$ok)))
        );
    }

    // API (code-review düzeltmeleri): KAdmin atamaları oturumdaki kopyadan değil depodan okunur;
    // geçersiz ?store_id= 400 döner; /universities/{id}/stores KAdmin'e yalnızca atandığı kırtasiyeleri verir.
    #[TestDox('API: geri alınan KAdmin ataması hemen geçerli, geçersiz store_id 400, üniversitenin kırtasiyeleri KAdmin\'e süzülür')]
    public function testApiReadsAssignmentsFromRepository(): void
    {
        $captureApi = static function (object $controller, string $method, array $args, array $query): array {
            $_GET = $query;
            try {
                $controller->$method(...$args);
                return [0, null];
            } catch (CapturedApiResponse $r) {
                return [$r->status, $r->data];
            } finally {
                $_GET = [];
            }
        };
        $productApi = new class () extends ProductApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
        $universityApi = new class () extends UniversityApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
        $apiManager = (new User())->storeUser([
            'email' => 'api-kadmin@example.test', 'password' => 'Yonetici.2026', 'role_id' => 2,
            'first_name' => 'Api', 'last_name' => 'Yonetici', 'store_ids' => [3],
        ]);
        Auth::login((array)(new User())->find($apiManager['id']));
        [$beforeRevokeStatus] = $captureApi($productApi, 'index', [], ['store_id' => '3']);
        (new User())->updateUser($apiManager['id'], ['first_name' => 'Api', 'last_name' => 'Yonetici', 'store_ids' => [2]]);
        [$afterRevokeStatus] = $captureApi($productApi, 'index', [], ['store_id' => '3']);
        [$zeroStoreStatus] = $captureApi($productApi, 'index', [], ['store_id' => '0']);
        [$textStoreStatus] = $captureApi($productApi, 'index', [], ['store_id' => 'abc']);
        [$ownStoreStatus] = $captureApi($productApi, 'index', [], ['store_id' => '2']);
        [$universityStoresStatus, $universityStores] = $captureApi($universityApi, 'stores', ['1'], []);
        Auth::logout();
        $universityStoreIds = array_map(fn (array $s): int => (int)$s['id'], $universityStores['data'] ?? []);
        $this->assertTrue(
            $beforeRevokeStatus === 200 && $afterRevokeStatus === 403
                && $zeroStoreStatus === 400 && $textStoreStatus === 400 && $ownStoreStatus === 200
                && $universityStoresStatus === 200 && $universityStoreIds === [2],
            (string)json_encode([$beforeRevokeStatus, $afterRevokeStatus, $zeroStoreStatus, $textStoreStatus, $ownStoreStatus, $universityStoresStatus, $universityStoreIds])
        );
    }
}

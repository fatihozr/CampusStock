<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\StoreApplicationApiController;
use App\Enums\StoreApplicationStatus;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Customer;
use App\Models\User;
use App\Repositories\FileStoreApplicationRepository;
use App\Services\CatalogRejected;
use App\Services\StoreApplicationService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Kırtasiye başvurusu: öğrenci başvurur, Genel Admin onaylar (öğrenci KAdmin olur) ya da reddeder.
 * Tohum veride 3, 4, 5 numaralı kullanıcılar 1 numaralı üniversitenin öğrencisidir.
 */
final class StoreApplicationTest extends TestCase
{
    private const VALID = [
        'store_name' => 'Maslak Kırtasiye', 'address' => 'Maslak Mah. No:1, Sarıyer/İstanbul',
        'phone' => '0212 111 22 33', 'tax_number' => '5555555555', 'opens_at' => '08:30', 'closes_at' => '19:00',
    ];

    private static function student(string $id = '3'): Actor
    {
        return new Actor($id, 'uye', [], 1);
    }

    private static function admin(): Actor
    {
        return new Actor('1', 'admin');
    }

    /** İşlemin CatalogRejected kodu; hata yoksa 0. */
    private static function rejectionCode(callable $fn): int
    {
        try {
            $fn();
        } catch (CatalogRejected $e) {
            return $e->getCode();
        }
        return 0;
    }

    #[TestDox('Başvuru onaylanınca kırtasiye öğrencinin üniversitesinde açılır, hesap aynı şifreyle KAdmin olarak girer ve üye listesinde görünmez')]
    public function testApprovedStudentBecomesStoreManager(): void
    {
        $service = new StoreApplicationService();
        $application = $service->apply(self::student(), self::VALID);
        $adminList = $service->listFor(self::admin());
        $approved = $service->approve(self::admin(), (int)$application['id']);

        $storeId = (int)$approved['store_id'];
        $store = $this->data->stores[$storeId] ?? [];
        $profile = (new User())->authenticate('ali.kaya@itu.edu.tr', 'Test.1234');
        $memberIds = array_column((new Customer())->getAll(), 'id');

        $this->assertSame(StoreApplicationStatus::Pending->value, $application['status']);
        $this->assertSame('Ali Kaya', $adminList[0]['applicant_name'] ?? null);
        $this->assertSame(StoreApplicationStatus::Approved->value, $approved['status']);
        $this->assertSame(['Maslak Kırtasiye', 1, '5555555555'], [$store['name'] ?? null, $store['university_id'] ?? null, $store['tax_number'] ?? null]);
        $this->assertSame(['kadmin', [$storeId]], [$profile['role_slug'] ?? null, $profile['store_ids'] ?? null]);
        $this->assertNotContains('3', $memberIds);
        $this->assertSame(0, $service->pendingCount());
    }

    #[TestDox('Hatalı başvuru alan alan reddedilir (422); kullanılan vergi no ve ikinci bekleyen başvuru 409; üniversitesi veya profili olmayan öğrenci 422; hiçbir şey kaydedilmez')]
    public function testInvalidApplicationsAreRejected(): void
    {
        $service = new StoreApplicationService();
        $errors = [];
        try {
            $service->apply(self::student(), ['store_name' => '', 'address' => '', 'phone' => '', 'tax_number' => '12ab', 'opens_at' => '25:00']);
        } catch (CatalogRejected $e) {
            $errors = $e->fieldErrors;
        }
        $lateOpening = self::rejectionCode(fn () => $service->apply(self::student(), ['opens_at' => '19:00', 'closes_at' => '08:00'] + self::VALID));
        $takenTax = self::rejectionCode(fn () => $service->apply(self::student(), ['tax_number' => '1234567890'] + self::VALID));

        $service->apply(self::student(), self::VALID);
        $secondPending = self::rejectionCode(fn () => $service->apply(self::student(), ['tax_number' => '6666666666'] + self::VALID));
        $pendingTax = self::rejectionCode(fn () => $service->apply(self::student('4'), self::VALID));
        $noUniversity = self::rejectionCode(fn () => $service->apply(self::student('99'), ['tax_number' => '7777777777'] + self::VALID));

        $this->assertSame(['store_name', 'address', 'phone', 'tax_number', 'opens_at'], array_keys($errors));
        $this->assertSame('Vergi no 10 veya 11 haneli olmalıdır.', $errors['tax_number']);
        $this->assertSame([422, 409, 409, 409, 422], [$lateOpening, $takenTax, $secondPending, $pendingTax, $noUniversity]);
        $this->assertCount(1, $service->listFor(self::admin()));
    }

    #[TestDox('Yetkisiz işlemler reddedilir: yönetici başvuramaz, öğrenci onaylayamaz, başkasının başvurusu görünmez, sonuçlanmış başvuru değişmez, gerekçesiz ret 422')]
    public function testUnauthorizedAndInvalidDecisionsAreRejected(): void
    {
        $service = new StoreApplicationService();
        $own = $service->apply(self::student(), self::VALID);
        $id = (int)$own['id'];

        $codes = [
            'kadmin başvurusu'      => self::rejectionCode(fn () => $service->apply(new Actor('2', 'kadmin', [1]), self::VALID)),
            'admin başvurusu'       => self::rejectionCode(fn () => $service->apply(self::admin(), self::VALID)),
            'oturumsuz liste'       => self::rejectionCode(fn () => $service->listFor(null)),
            'öğrenci onayı'         => self::rejectionCode(fn () => $service->approve(self::student(), $id)),
            'kadmin reddi'          => self::rejectionCode(fn () => $service->reject(new Actor('2', 'kadmin', [1]), $id, ['reason' => 'x'])),
            'başkasının başvurusu'  => self::rejectionCode(fn () => $service->show(self::student('4'), $id)),
            'başkası geri çekemez'  => self::rejectionCode(fn () => $service->withdraw(self::student('4'), $id)),
            'gerekçesiz ret'        => self::rejectionCode(fn () => $service->reject(self::admin(), $id, ['reason' => '  '])),
            'geçersiz durum'        => self::rejectionCode(fn () => $service->decide(self::admin(), $id, ['status' => 'Beklemede'])),
            'olmayan başvuru'       => self::rejectionCode(fn () => $service->approve(self::admin(), 999)),
        ];
        $service->reject(self::admin(), $id, ['reason' => 'Vergi levhası eksik.']);
        $codes['ikinci karar'] = self::rejectionCode(fn () => $service->approve(self::admin(), $id));
        $codes['sonuçlanmışı geri çekme'] = self::rejectionCode(fn () => $service->withdraw(self::student(), $id));

        $this->assertSame([
            'kadmin başvurusu' => 403, 'admin başvurusu' => 403, 'oturumsuz liste' => 403, 'öğrenci onayı' => 403,
            'kadmin reddi' => 403, 'başkasının başvurusu' => 404, 'başkası geri çekemez' => 404, 'gerekçesiz ret' => 422,
            'geçersiz durum' => 422, 'olmayan başvuru' => 404, 'ikinci karar' => 409, 'sonuçlanmışı geri çekme' => 409,
        ], $codes);
        $this->assertSame('Vergi levhası eksik.', $service->show(self::student(), $id)['rejection_reason']);
        $this->assertSame('uye', (new User())->find('3')['role_slug'] ?? null);
    }

    /**
     * Başvuru API controller'ını exit etmeden çağırır.
     *
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private static function call(string $method, array $args = [], array $body = []): array
    {
        $api = new class () extends StoreApplicationApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
        $_POST = $body;
        try {
            $api->$method(...$args);
            return [0, []];
        } catch (CapturedApiResponse $r) {
            return [$r->status, is_array($r->data) ? $r->data : []];
        } finally {
            $_POST = [];
        }
    }

    #[TestDox('API: POST 201, GET liste ve tek başvuru 200, PUT ile onay ve ret 200, DELETE 200; oturumsuz 401, öğrencinin PUT\'u 403, hatalı girdi 422, geçersiz kimlik 400')]
    public function testApiCoversApplicationLifecycle(): void
    {
        $statuses = [];
        [$statuses['oturumsuz liste']] = self::call('index');

        Auth::login(['id' => '3', 'email' => 'ali.kaya@itu.edu.tr', 'role_slug' => 'uye', 'university_id' => 1]);
        [$statuses['eksik alan'], $invalid] = self::call('store', [], ['store_name' => 'Ad']);
        [$statuses['başvuru'], $created] = self::call('store', [], self::VALID);
        $id = (string)($created['data']['id'] ?? '');
        [$statuses['öğrenci listesi'], $list] = self::call('index');
        [$statuses['öğrencinin onayı'], ] = self::call('update', [$id], ['status' => 'Onaylandı']);
        [$statuses['geri çekme'], ] = self::call('destroy', [$id]);
        [, $second] = self::call('store', [], self::VALID);
        $secondId = (string)($second['data']['id'] ?? '');
        Auth::logout();

        Auth::login(['id' => '1', 'email' => 'admin@kampus.test', 'role_slug' => 'admin']);
        [$statuses['geçersiz kimlik']] = self::call('show', ['abc']);
        [$statuses['tek başvuru'], ] = self::call('show', [$secondId]);
        [$statuses['geçersiz durum']] = self::call('update', [$secondId], ['status' => 'Bilinmiyor']);
        [$statuses['onay'], $approved] = self::call('update', [$secondId], ['status' => 'Onaylandı']);
        Auth::logout();

        $this->assertSame([
            'oturumsuz liste' => 401, 'eksik alan' => 422, 'başvuru' => 201, 'öğrenci listesi' => 200,
            'öğrencinin onayı' => 403, 'geri çekme' => 200, 'geçersiz kimlik' => 400, 'tek başvuru' => 200,
            'geçersiz durum' => 422, 'onay' => 200,
        ], $statuses);
        $this->assertArrayHasKey('address', $invalid['errors'] ?? []);
        $this->assertCount(1, $list['data'] ?? []);
        $this->assertIsInt($approved['data']['store_id'] ?? null);
        $this->assertSame('kadmin', (new User())->find('3')['role_slug'] ?? null);
    }

    #[TestDox('Rotalar tanımlı, menüden ulaşılıyor; başvuru formunda her alanın etiketi ve hata yeri var, yönetici formu tek kırtasiye seçtirir')]
    public function testRoutesMenuAndViews(): void
    {
        $routes = self::routeKeys();
        foreach ([
            'GET /store-application', 'POST /store-application', 'POST /store-application/withdraw',
            'GET /store-applications', 'POST /store-applications/approve', 'POST /store-applications/reject',
            'GET /api/v1/store-applications', 'POST /api/v1/store-applications', 'GET /api/v1/store-applications/{id}',
            'PUT /api/v1/store-applications/{id}', 'DELETE /api/v1/store-applications/{id}',
        ] as $route) {
            $this->assertContains($route, $routes);
        }
        // Öğrenci başvuruya üst çubuktaki hesap menüsünden, Genel Admin kenar menüden ulaşır.
        $this->assertStringContainsString("'/store-application'", self::source('app/Views/partials/student-topbar.php'));
        $this->assertStringContainsString("base_url('store-applications')", self::source('app/Views/partials/sidebar.php'));

        $application = ['id' => 1, 'user_id' => '3', 'university_id' => 1, 'university_name' => 'İTÜ', 'store_name' => '<b>Kırtasiye</b>',
            'address' => 'Adres', 'phone' => '0212', 'tax_number' => '5555555555', 'opens_at' => null, 'closes_at' => null,
            'status' => 'Beklemede', 'rejection_reason' => null, 'store_id' => null, 'created_at' => '2026-12-12 10:00:00',
            'decided_at' => null, 'decided_by' => null, 'applicant_name' => 'Ali Kaya', 'applicant_email' => 'ali.kaya@itu.edu.tr'];
        [$formHtml, $formWarnings] = self::renderPanelView('store-applications/apply', [
            'applications' => [], 'hasPending' => false, 'old' => [], 'fieldErrors' => [], 'flashSuccess' => null, 'flashError' => null,
        ]);
        [$adminHtml, $adminWarnings] = self::renderPanelView('store-applications/index', [
            'applications' => [$application], 'flashSuccess' => null, 'flashError' => null,
        ]);

        foreach (['store_name', 'address', 'phone', 'tax_number', 'opens_at', 'closes_at'] as $field) {
            $this->assertStringContainsString('<label for="' . $field . '"', $formHtml);
            $this->assertStringContainsString('id="' . $field . '-hata"', $formHtml);
        }
        $this->assertStringContainsString('Henüz başvurun yok.', $formHtml);
        $this->assertStringContainsString('&lt;b&gt;Kırtasiye&lt;/b&gt;', $adminHtml);
        $this->assertStringContainsString('<label for="reason-1"', $adminHtml);
        $this->assertSame([], [...$formWarnings, ...$adminWarnings]);
    }

    #[TestDox('Geçici dosya deposu: kaydeder, okur, günceller, siler; dosya yoksa boş liste döner')]
    public function testFileRepositoryRoundTrip(): void
    {
        $path = sys_get_temp_dir() . '/campusstock-applications-' . bin2hex(random_bytes(4)) . '/store-applications.json';
        $repository = new FileStoreApplicationRepository($path);
        try {
            $empty = $repository->findAll();
            $first = $repository->create(['store_name' => 'Bir', 'status' => 'Beklemede']);
            $second = $repository->create(['store_name' => 'İki', 'status' => 'Beklemede']);
            $updated = $repository->update($first['id'], ['status' => 'Reddedildi', 'id' => 99]);
            $deleted = $repository->delete($second['id']);
            $reopened = (new FileStoreApplicationRepository($path))->findAll();

            $this->assertSame([], $empty);
            $this->assertSame([1, 2], [$first['id'], $second['id']]);
            $this->assertSame(['Reddedildi', 1], [$updated['status'] ?? null, $updated['id'] ?? null]);
            $this->assertTrue($deleted);
            $this->assertFalse($repository->delete(42));
            $this->assertNull($repository->update(42, ['status' => 'x']));
            $this->assertSame(['Bir'], array_column($reopened, 'store_name'));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
            rmdir(dirname($path));
        }
    }
}

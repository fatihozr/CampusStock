<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\CategoryApiController;
use App\Controllers\Api\StoreApiController;
use App\Controllers\Api\UniversityApiController;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\Category;
use App\Models\Role;
use App\Models\Store;
use App\Models\University;
use App\Repositories\CategoryRepository;
use App\Repositories\StoreRepository;
use App\Repositories\SupabaseStoreRepository;
use App\Services\CatalogRejected;
use App\Services\CatalogService;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use RuntimeException;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Katalog yazma: kategori, üniversite ve kırtasiyeyi yalnızca Genel Admin ekler ve düzenler;
 * yetki tek yerde (Role 'catalog' → Actor::canManageCatalog → CatalogService).
 * Ürün kataloğunun kuralları ProductManagementTest'tedir.
 */
final class CatalogWriteTest extends TestCase
{
    private const API_USERS = [
        'admin'  => ['id' => 'admin-k10', 'email' => 'admin-k10@example.test', 'role_slug' => 'admin'],
        'kadmin' => ['id' => 'kadmin-k10', 'email' => 'kadmin-k10@example.test', 'role_slug' => 'kadmin', 'store_ids' => [1]],
        'uye'    => ['id' => 'uye-k10', 'email' => 'uye-k10@example.test', 'role_slug' => 'uye'],
    ];

    private Actor $admin;
    private Actor $manager;
    private Actor $student;
    private CatalogService $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new Actor('admin-k10', 'admin');
        $this->manager = new Actor('kadmin-k10', 'kadmin', [1]);
        $this->student = new Actor('uye-k10', 'uye', [], 1);
        $this->catalog = new CatalogService();
    }

    /** @return array{0: int, 1: array<string, string>}|null reddedildiyse kod ve alan hataları */
    private static function rejection(callable $call): ?array
    {
        try {
            $call();
            return null;
        } catch (CatalogRejected $e) {
            return [$e->getCode(), $e->fieldErrors];
        }
    }

    /**
     * Katalog API controller'ını exit etmeden çağırır.
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $body
     * @return array{0: int, 1: mixed} durum kodu ve yanıt
     */
    private static function catalogApi(string $controller, string $method, array $args, array $body): array
    {
        $api = match ($controller) {
            'category' => new class () extends CategoryApiController {
                protected function json(mixed $data, int $statusCode = 200): never
                {
                    throw new CapturedApiResponse($data, $statusCode);
                }
            },
            'university' => new class () extends UniversityApiController {
                protected function json(mixed $data, int $statusCode = 200): never
                {
                    throw new CapturedApiResponse($data, $statusCode);
                }
            },
            'store' => new class () extends StoreApiController {
                protected function json(mixed $data, int $statusCode = 200): never
                {
                    throw new CapturedApiResponse($data, $statusCode);
                }
            },
            default => throw new \InvalidArgumentException("Bilinmeyen katalog controller'ı: {$controller}"),
        };
        $_POST = $body;
        try {
            $api->$method(...$args);
            return [0, null];
        } catch (CapturedApiResponse $r) {
            return [$r->status, $r->data];
        } finally {
            $_POST = [];
        }
    }

    /** @param array<string, bool> $checks */
    private static function failedChecks(array $checks): string
    {
        return implode(', ', array_keys(array_filter($checks, fn (bool $ok): bool => !$ok)));
    }

    private static function appSources(): string
    {
        $appSources = '';
        foreach (self::filesIn('app') as $file) {
            $appSources .= (string)file_get_contents($file->getPathname());
        }
        return $appSources;
    }

    #[TestDox("Katalog yetkisi tek kaynakta: yalnızca Genel Admin'in rolünde 'catalog' var; canWriteManagementData ve manage_catalog kalmadı")]
    public function testCatalogPermissionHasSingleSource(): void
    {
        $appSources = self::appSources();
        $this->assertTrue(
            $this->admin->canManageCatalog() && !$this->manager->canManageCatalog() && !$this->student->canManageCatalog() &&
            array_key_exists('catalog', Role::getAvailableModules()) &&
            !method_exists(Auth::class, 'canWriteManagementData') && !method_exists(Auth::class, 'denyManagementWrite') &&
            !str_contains($appSources, 'canWriteManagementData') && !str_contains($appSources, 'manage_catalog')
        );
    }

    #[TestDox('Kategori: Genel Admin ekler ve düzenler; boş ad 422, aynı ad 409 (yarışta da), olmayan 404; KAdmin, öğrenci ve oturumsuz 403')]
    public function testCategoryWrites(): void
    {
        $catalog = $this->catalog;
        $admin = $this->admin;
        $createdCategory = $catalog->createCategory($admin, ['name' => '  Sanat Malzemeleri ']);
        $renamedCategory = $catalog->updateCategory($admin, (int)$createdCategory['id'], ['name' => 'Sanat & Hobi']);
        $checks = [
            'ekleme' => $createdCategory['name'] === 'Sanat Malzemeleri' && (new Category())->find((int)$createdCategory['id']) !== null,
            'düzenleme' => $renamedCategory['name'] === 'Sanat & Hobi' && (new Category())->find((int)$createdCategory['id'])['name'] === 'Sanat & Hobi',
            'kendi adını korur' => ($catalog->updateCategory($admin, 1, ['name' => 'Kalem & Yazı Gereçleri'])['name'] ?? null) === 'Kalem & Yazı Gereçleri',
            'boş ad 422' => self::rejection(fn () => $catalog->createCategory($admin, ['name' => '   ']))[0] === 422,
            'uydurma varsayılan ad yok' => !str_contains(self::appSources(), 'Yeni Kategori\''),
            'büyük/küçük harf farkıyla aynı ad 409' => self::rejection(fn () => $catalog->createCategory($admin, ['name' => 'sanat & hobi']))
                === [409, ['name' => 'Bu adla bir kategori zaten var.']],
            'başka kategorinin adı 409' => self::rejection(fn () => $catalog->updateCategory($admin, 2, ['name' => 'Kalem & Yazı Gereçleri']))[0] === 409,
            'olmayan kategori 404' => self::rejection(fn () => $catalog->updateCategory($admin, 999, ['name' => 'Yok']))[0] === 404,
            'KAdmin 403' => self::rejection(fn () => $catalog->createCategory($this->manager, ['name' => 'KAdmin Kategorisi']))[0] === 403,
            'öğrenci 403' => self::rejection(fn () => $catalog->updateCategory($this->student, 1, ['name' => 'Öğrenci']))[0] === 403,
            'oturumsuz 403' => self::rejection(fn () => $catalog->createCategory(null, ['name' => 'Oturumsuz']))[0] === 403,
            'reddedilen yazma yok' => count((new Category())->getAll()) === 6,
        ];
        // Ön kontrolden sonra oluşan tekillik ihlali (aynı anda iki istek) 409'a çevrilir; yabancı anahtar 409'u çevrilmez.
        $raceCategories = new Category(new class () implements CategoryRepository {
            public string $failure = 'duplicate key value violates unique constraint "kategori_kategori_adi_key"';
            public function findAll(): array
            {
                return [];
            }
            public function find(int $id): ?array
            {
                return null;
            }
            public function create(string $name): int
            {
                throw new RuntimeException('Supabase Hatası (409): ' . $this->failure, 409);
            }
            public function update(int $id, string $name): ?array
            {
                return null;
            }
            public function delete(int $id): void
            {
            }
        });
        $checks['yarışta UNIQUE ihlali 409'] = self::rejection(fn () => (new CatalogService($raceCategories))->createCategory($admin, ['name' => 'Aynı anda']))[0] === 409;
        try {
            $raceStores = new Store(new class () implements StoreRepository {
                public function findAll(?int $universityId = null): array
                {
                    return [];
                }
                public function find(int $id): ?array
                {
                    return null;
                }
                public function create(array $store): array
                {
                    throw new RuntimeException('Supabase Hatası (409): insert or update on table "kirtasiye" violates foreign key constraint "kirtasiye_universite_id_fkey"', 409);
                }
                public function update(int $id, array $store): ?array
                {
                    return null;
                }
                public function delete(int $id): void
                {
                }
            });
            (new CatalogService(new Category(), new University(), $raceStores))->createStore($admin, ['university_id' => '1', 'name' => 'FK Şube']);
            $checks['yabancı anahtar 409 tekillik sayılmaz'] = false;
        } catch (CatalogRejected) {
            $checks['yabancı anahtar 409 tekillik sayılmaz'] = false;
        } catch (RuntimeException $e) {
            $checks['yabancı anahtar 409 tekillik sayılmaz'] = $e->getCode() === 409;
        }
        $this->assertTrue(!in_array(false, $checks, true), self::failedChecks($checks));
    }

    #[TestDox('Üniversite: Genel Admin ekler ve düzenler (ad ve il zorunlu, boş adres/telefon null); KAdmin ve öğrenci 403')]
    public function testUniversityWrites(): void
    {
        $catalog = $this->catalog;
        $admin = $this->admin;
        $createdUniversity = $catalog->createUniversity($admin, ['name' => 'Ege Üniversitesi', 'city' => 'İzmir', 'address' => '', 'phone' => '0232 311 10 10']);
        $updatedUniversity = $catalog->updateUniversity($admin, (int)$createdUniversity['id'], ['name' => 'Ege Üniversitesi', 'city' => 'İzmir', 'address' => 'Bornova', 'phone' => '']);
        $checks = [
            'ekleme' => $createdUniversity['city'] === 'İzmir' && $createdUniversity['address'] === null && $createdUniversity['phone'] === '0232 311 10 10',
            'düzenleme' => $updatedUniversity['address'] === 'Bornova' && $updatedUniversity['phone'] === null,
            'il zorunlu 422' => (self::rejection(fn () => $catalog->createUniversity($admin, ['name' => 'İlsiz']))[1]['city'] ?? null) === 'İl zorunludur.',
            'dizi alan 422' => self::rejection(fn () => $catalog->createUniversity($admin, ['name' => ['dizi'], 'city' => 'Sivas']))[0] === 422,
            'olmayan üniversite 404' => self::rejection(fn () => $catalog->updateUniversity($admin, 999, ['name' => 'Yok', 'city' => 'Yok']))[0] === 404,
            'KAdmin 403' => self::rejection(fn () => $catalog->createUniversity($this->manager, ['name' => 'X', 'city' => 'Y']))[0] === 403,
            'öğrenci 403' => self::rejection(fn () => $catalog->updateUniversity($this->student, 1, ['name' => 'X', 'city' => 'Y']))[0] === 403,
            'reddedilen yazma yok' => count((new University())->getAll()) === 4 && (new University())->find(1)['name'] === 'İstanbul Teknik Üniversitesi (İTÜ)',
        ];
        $this->assertTrue(!in_array(false, $checks, true), self::failedChecks($checks));
    }

    #[TestDox('Kırtasiye: Genel Admin ekler ve düzenler (üniversite var olmalı, saat SS:DD, vergi no tekil 409); KAdmin ve öğrenci 403')]
    public function testStoreWrites(): void
    {
        $catalog = $this->catalog;
        $admin = $this->admin;
        $createdStore = $catalog->createStore($admin, [
            'university_id' => '3', 'name' => 'Boğaziçi Kuzey Kırtasiye', 'address' => 'Kuzey Kampüs', 'phone' => '0212 359 00 00',
            'tax_number' => '5554443332', 'opens_at' => '09:00', 'closes_at' => '17:30',
        ]);
        $updatedStore = $catalog->updateStore($admin, (int)$createdStore['id'], [
            'university_id' => '1', 'name' => 'Boğaziçi Kuzey Kırtasiye', 'tax_number' => '5554443332', 'opens_at' => '08:00', 'closes_at' => '',
        ]);
        $checks = [
            'ekleme' => $createdStore['university_name'] === 'Boğaziçi Üniversitesi' && $createdStore['opens_at'] === '09:00' && $createdStore['closes_at'] === '17:30',
            'düzenleme' => $updatedStore['university_id'] === 1 && $updatedStore['university_name'] === 'İstanbul Teknik Üniversitesi (İTÜ)'
                && $updatedStore['opens_at'] === '08:00' && $updatedStore['closes_at'] === null && $updatedStore['address'] === null,
            'olmayan üniversite 422' => (self::rejection(fn () => $catalog->createStore($admin, ['university_id' => '99', 'name' => 'Sahipsiz']))[1]['university_id'] ?? null) === 'Seçilen üniversite bulunamadı.',
            'üniversite zorunlu 422' => isset(self::rejection(fn () => $catalog->createStore($admin, ['name' => 'Üniversitesiz']))[1]['university_id']),
            'saat biçimi 422' => isset(self::rejection(fn () => $catalog->createStore($admin, ['university_id' => '1', 'name' => 'Saatli', 'opens_at' => '25:00']))[1]['opens_at']),
            'başka kırtasiyenin vergi no 409' => self::rejection(fn () => $catalog->createStore($admin, ['university_id' => '1', 'name' => 'Kopya', 'tax_number' => '1234567890']))
                === [409, ['tax_number' => 'Bu vergi numarası başka bir kırtasiyede kayıtlı.']],
            'düzenlemede başkasının vergi no 409' => self::rejection(fn () => $catalog->updateStore($admin, 1, ['university_id' => '1', 'name' => 'İTÜ', 'tax_number' => '9876543210']))[0] === 409,
            'olmayan kırtasiye 404' => self::rejection(fn () => $catalog->updateStore($admin, 999, ['university_id' => '1', 'name' => 'Yok']))[0] === 404,
            'KAdmin kendi kırtasiyesini de düzenleyemez 403' => self::rejection(fn () => $catalog->updateStore($this->manager, 1, ['university_id' => '1', 'name' => 'KAdmin']))[0] === 403,
            'öğrenci 403' => self::rejection(fn () => $catalog->createStore($this->student, ['university_id' => '1', 'name' => 'Öğrenci']))[0] === 403,
            'reddedilen yazma yok' => count((new Store())->getAll()) === 4 && (new Store())->find(1)['name'] === 'İTÜ Ayazağa Merkez Kırtasiye',
        ];
        $this->assertTrue(!in_array(false, $checks, true), self::failedChecks($checks));
    }

    // API: aynı servis; Genel Admin 201/200, KAdmin ve öğrenci 403, oturumsuz 401, geçersiz kimlik 400.
    #[TestDox("API: kategori, üniversite ve kırtasiye ekleme (201) ve düzenleme (200) Genel Admin'e açık; KAdmin ve öğrenci 403, oturumsuz 401")]
    public function testCatalogApi(): void
    {
        $results = [];
        $results['oturumsuz kategori'] = self::catalogApi('category', 'store', [], ['name' => 'Oturumsuz'])[0] === 401;
        Auth::login(self::API_USERS['admin']);
        [$status, $response] = self::catalogApi('category', 'store', [], ['name' => 'API Kategorisi']);
        $results['admin kategori ekler 201'] = $status === 201 && ($response['data']['name'] ?? null) === 'API Kategorisi';
        $apiCategoryId = (int)($response['data']['id'] ?? 0);
        [$status, $response] = self::catalogApi('category', 'update', [(string)$apiCategoryId], ['name' => 'API Kategorisi 2']);
        $results['admin kategori düzenler 200'] = $status === 200 && ($response['data']['name'] ?? null) === 'API Kategorisi 2';
        [$status, $response] = self::catalogApi('category', 'store', [], ['name' => 'API Kategorisi 2']);
        $results['aynı ad 409 alan hatasıyla'] = $status === 409 && isset($response['errors']['name']);
        $results['geçersiz kimlik 400'] = self::catalogApi('category', 'update', ['abc'], ['name' => 'X'])[0] === 400;
        [$status, $response] = self::catalogApi('university', 'store', [], ['name' => 'API Üniversitesi', 'city' => 'Eskişehir']);
        $results['admin üniversite ekler 201'] = $status === 201 && ($response['data']['city'] ?? null) === 'Eskişehir';
        $results['admin üniversite düzenler 200'] = self::catalogApi('university', 'update', ['1'], ['name' => 'İTÜ', 'city' => 'İstanbul'])[0] === 200
            && (new University())->find(1)['name'] === 'İTÜ';
        [$status, $response] = self::catalogApi('university', 'store', [], ['name' => 'İlsiz']);
        $results['eksik il 422'] = $status === 422 && isset($response['errors']['city']);
        [$status, $response] = self::catalogApi('store', 'store', [], ['university_id' => '2', 'name' => 'API Şube', 'opens_at' => '10:00', 'closes_at' => '16:00']);
        $results['admin kırtasiye ekler 201'] = $status === 201 && ($response['data']['university_name'] ?? null) === 'Orta Doğu Teknik Üniversitesi (ODTÜ)';
        $results['admin kırtasiye düzenler 200'] = self::catalogApi('store', 'update', ['3'], ['university_id' => '2', 'name' => 'ODTÜ Çarşı'])[0] === 200
            && (new Store())->find(3)['name'] === 'ODTÜ Çarşı';
        foreach (['kadmin', 'uye'] as $role) {
            Auth::logout();
            Auth::login(self::API_USERS[$role]);
            $results[$role . ' 403'] = self::catalogApi('category', 'store', [], ['name' => $role . ' kategorisi'])[0] === 403
                && self::catalogApi('category', 'update', ['1'], ['name' => $role])[0] === 403
                && self::catalogApi('university', 'store', [], ['name' => $role, 'city' => 'X'])[0] === 403
                && self::catalogApi('university', 'update', ['1'], ['name' => $role, 'city' => 'X'])[0] === 403
                && self::catalogApi('store', 'store', [], ['university_id' => '1', 'name' => $role])[0] === 403
                && self::catalogApi('store', 'update', ['1'], ['university_id' => '1', 'name' => $role])[0] === 403;
        }
        Auth::logout();
        $results['reddedilenler yazılmadı'] = count((new Category())->getAll()) === 6 && (new Category())->find(1)['name'] === 'Kalem & Yazı Gereçleri'
            && (new Store())->find(1)['name'] === 'İTÜ Ayazağa Merkez Kırtasiye';
        $this->assertTrue(!in_array(false, $results, true), self::failedChecks($results));
    }

    #[TestDox('Silme: bağlı verisi olmayan kategori, üniversite ve kırtasiye silinir; ürünü, kırtasiyesi/öğrencisi, stoğu/siparişi/yöneticisi olan 409 ve nedeni söylenir; olmayan 404; KAdmin ve öğrenci 403')]
    public function testCatalogDeletes(): void
    {
        $catalog = $this->catalog;
        $admin = $this->admin;
        $emptyCategoryId = $catalog->createCategory($admin, ['name' => 'Boş Kategori'])['id'];
        $emptyUniversityId = $catalog->createUniversity($admin, ['name' => 'Boş Üniversite', 'city' => 'Sivas'])['id'];
        $emptyStoreId = $catalog->createStore($admin, ['university_id' => (string)$emptyUniversityId, 'name' => 'Boş Şube'])['id'];

        $checks = [
            'ürünü olan kategori 409' => self::rejection(fn () => $catalog->deleteCategory($admin, 1))[0] === 409,
            'kırtasiyesi olan üniversite 409' => self::rejection(fn () => $catalog->deleteUniversity($admin, (int)$emptyUniversityId))[0] === 409,
            'stoğu ve yöneticisi olan kırtasiye 409' => self::rejection(fn () => $catalog->deleteStore($admin, 1))[0] === 409,
            'KAdmin 403' => self::rejection(fn () => $catalog->deleteStore($this->manager, (int)$emptyStoreId))[0] === 403,
            'öğrenci 403' => self::rejection(fn () => $catalog->deleteCategory($this->student, (int)$emptyCategoryId))[0] === 403,
            'oturumsuz 403' => self::rejection(fn () => $catalog->deleteUniversity(null, (int)$emptyUniversityId))[0] === 403,
            'olmayan kategori 404' => self::rejection(fn () => $catalog->deleteCategory($admin, 999))[0] === 404,
            'olmayan üniversite 404' => self::rejection(fn () => $catalog->deleteUniversity($admin, 999))[0] === 404,
            'olmayan kırtasiye 404' => self::rejection(fn () => $catalog->deleteStore($admin, 999))[0] === 404,
            'reddedilenler silinmedi' => (new Category())->find(1) !== null && (new Store())->find(1) !== null && (new Store())->find((int)$emptyStoreId) !== null,
        ];
        // Kırtasiye silinince üniversitesi de boşalır ve silinebilir.
        $catalog->deleteStore($admin, (int)$emptyStoreId);
        $catalog->deleteUniversity($admin, (int)$emptyUniversityId);
        $catalog->deleteCategory($admin, (int)$emptyCategoryId);
        $checks['boş kırtasiye silindi'] = (new Store())->find((int)$emptyStoreId) === null;
        $checks['boşalan üniversite silindi'] = (new University())->find((int)$emptyUniversityId) === null;
        $checks['boş kategori silindi'] = (new Category())->find((int)$emptyCategoryId) === null;
        $checks['nedeni kullanıcıya söylenir'] = str_contains((string)(function () use ($catalog, $admin): string {
            try {
                $catalog->deleteCategory($admin, 1);
                return '';
            } catch (CatalogRejected $e) {
                return $e->getMessage();
            }
        })(), 'ürün var');
        $this->assertTrue(!in_array(false, $checks, true), self::failedChecks($checks));
    }

    #[TestDox("API: DELETE kategori, üniversite ve kırtasiye Genel Admin'e açık (200); bağlı veri 409, olmayan 404, geçersiz kimlik 400, KAdmin ve öğrenci 403, oturumsuz 401")]
    public function testCatalogDeleteApi(): void
    {
        $results = [];
        $results['oturumsuz 401'] = self::catalogApi('category', 'destroy', ['1'], [])[0] === 401;
        Auth::login(self::API_USERS['admin']);
        $categoryId = (string)$this->catalog->createCategory($this->admin, ['name' => 'Silinecek'])['id'];
        $universityId = (string)$this->catalog->createUniversity($this->admin, ['name' => 'Silinecek Üniv.', 'city' => 'Kars'])['id'];
        $storeId = (string)$this->catalog->createStore($this->admin, ['university_id' => $universityId, 'name' => 'Silinecek Şube'])['id'];
        foreach (['kadmin', 'uye'] as $role) {
            Auth::logout();
            Auth::login(self::API_USERS[$role]);
            $results[$role . ' 403'] = self::catalogApi('category', 'destroy', [$categoryId], [])[0] === 403
                && self::catalogApi('university', 'destroy', [$universityId], [])[0] === 403
                && self::catalogApi('store', 'destroy', [$storeId], [])[0] === 403;
        }
        Auth::logout();
        Auth::login(self::API_USERS['admin']);
        [$status, $response] = self::catalogApi('store', 'destroy', ['1'], []);
        $results['stoğu olan kırtasiye 409'] = $status === 409 && str_contains((string)($response['message'] ?? ''), 'silinemez');
        $results['kırtasiyesi olan üniversite 409'] = self::catalogApi('university', 'destroy', [$universityId], [])[0] === 409;
        $results['ürünü olan kategori 409'] = self::catalogApi('category', 'destroy', ['1'], [])[0] === 409;
        $results['olmayan 404'] = self::catalogApi('category', 'destroy', ['999'], [])[0] === 404;
        $results['geçersiz kimlik 400'] = self::catalogApi('store', 'destroy', ['abc'], [])[0] === 400;
        [$status, $response] = self::catalogApi('store', 'destroy', [$storeId], []);
        $results['kırtasiye silindi 200'] = $status === 200 && ($response['data']['id'] ?? null) === (int)$storeId;
        $results['üniversite silindi 200'] = self::catalogApi('university', 'destroy', [$universityId], [])[0] === 200;
        $results['kategori silindi 200'] = self::catalogApi('category', 'destroy', [$categoryId], [])[0] === 200
            && (new Category())->find((int)$categoryId) === null;
        Auth::logout();
        $this->assertTrue(!in_array(false, $results, true), self::failedChecks($results));
    }

    #[TestDox('Ürün ve katalog yazma rotaları kayıtlı; API\'den stok ve teslim kodu uçları kapalı kalır')]
    public function testWriteRoutesAreRegistered(): void
    {
        $routeKeys = self::routeKeys();
        $productRoutes = ['GET /products/create', 'POST /products/store', 'GET /products/edit', 'POST /products/update', 'POST /products/delete',
            'GET /products/catalog', 'POST /products/add-to-store', 'POST /products/price', 'POST /api/v1/products',
            'PUT /api/v1/products/{id}', 'DELETE /api/v1/products/{id}', 'POST /api/v1/stores/{id}/products',
            'PUT /api/v1/stores/{id}/products/{productId}'];
        $catalogRoutes = ['POST /categories/store', 'POST /categories/update', 'POST /universities/store', 'POST /universities/update',
            'POST /stores/store', 'POST /stores/update', 'POST /api/v1/categories', 'PUT /api/v1/categories/{id}',
            'POST /api/v1/universities', 'PUT /api/v1/universities/{id}', 'POST /api/v1/stores', 'PUT /api/v1/stores/{id}',
            'POST /categories/delete', 'POST /universities/delete', 'POST /stores/delete', 'DELETE /api/v1/categories/{id}',
            'DELETE /api/v1/universities/{id}', 'DELETE /api/v1/stores/{id}'];
        $missing = array_diff(array_merge($productRoutes, $catalogRoutes), $routeKeys);
        $this->assertTrue(
            $missing === [] &&
            in_array('POST /api/v1/products/adjust-stock', $routeKeys, true) && in_array('POST /api/v1/orders/verify-pickup', $routeKeys, true),
            implode(', ', $missing)
        );
    }

    // Panel: ekleme/düzenleme pencereleri yalnızca Genel Admin'e çizilir; ürün yazma öğeleri hiç yok.
    #[TestDox("Panel: kategori, üniversite ve kırtasiye ekleme/düzenleme pencereleri yalnızca Genel Admin'e")]
    public function testPanelShowsCatalogFormsOnlyToAdmin(): void
    {
        Auth::login(self::API_USERS['admin']);
        [$adminCategoryHtml, $adminCategoryWarnings] = self::renderPanelView('category/index', ['categories' => (new Category())->getAll()]);
        [$adminStoresHtml, $adminStoresWarnings] = self::renderPanelView('stores/index', [
            'universities' => (new University())->getAll(), 'stores' => (new Store())->getAll(), 'flashSuccess' => null, 'flashError' => 'Uyarı <b>',
        ]);
        Auth::logout();
        Auth::login(self::API_USERS['kadmin']);
        [$managerCategoryHtml] = self::renderPanelView('category/index', ['categories' => (new Category())->getAll()]);
        [$managerStoresHtml] = self::renderPanelView('stores/index', ['universities' => (new University())->getAll(), 'stores' => (new Store())->getAll()]);
        Auth::logout();
        $catalogJs = self::source('public/assets/js/catalog.js');
        $checks = [
            'uyarısız' => $adminCategoryWarnings === [] && $adminStoresWarnings === [],
            'kategori penceresi ve düzenle düğmeleri' => str_contains($adminCategoryHtml, 'id="categoryFormModal"')
                && substr_count($adminCategoryHtml, 'data-bs-target="#categoryFormModal" data-record=') === 5
                && str_contains($adminCategoryHtml, 'categories/update'),
            'üniversite ve kırtasiye pencereleri' => str_contains($adminStoresHtml, 'id="universityFormModal"') && str_contains($adminStoresHtml, 'id="storeFormModal"')
                && substr_count($adminStoresHtml, 'data-bs-target="#storeFormModal" data-record=') === 3
                && substr_count($adminStoresHtml, 'data-bs-target="#universityFormModal" data-record=') === 3
                && str_contains($adminStoresHtml, 'universities/update') && str_contains($adminStoresHtml, 'stores/update'),
            'flash kaçışlı' => str_contains($adminStoresHtml, 'Uyarı &lt;b&gt;'),
            'KAdmin pencere görmez' => !str_contains($managerCategoryHtml, 'categoryFormModal') && !str_contains($managerStoresHtml, 'FormModal'),
            'catalog.js metni value ile yazar' => !str_contains($catalogJs, 'innerHTML') && str_contains($catalogJs, "querySelectorAll('[data-catalog-modal]')"),
        ];
        $this->assertTrue(!in_array(false, $checks, true), self::failedChecks($checks));
    }

    // Code review düzeltmeleri: eski biçimli saatler SS:DD'ye çevrilir (düzenlemede kaybolmaz),
    // kategori tekilliği Türkçe I/ı ve İ/i'yi tanır, kategori yanıtı liste biçimindedir,
    // düzenleme uçlarında oturum kontrolü yol kimliğinden önce gelir.
    #[TestDox('Katalog: eski saatler (9-18) SS:DD olur; Türkçe I/ı ve İ/i aynı kategori sayılır; kategori yanıtı liste biçiminde; oturumsuz PUT 401')]
    public function testReviewFixes(): void
    {
        $splitHours = new ReflectionMethod(SupabaseStoreRepository::class, 'splitHours');
        $hourCases = [
            '9-18'          => ['09:00', '18:00'],
            '08:30 - 19:30' => ['08:30', '19:30'],
            '9.30 - 18'     => ['09:30', '18:00'],
            'Hafta içi'     => ['Hafta içi', null],
            '25-18'         => ['25', '18:00'],
            ''              => [null, null],
        ];
        $hourProblems = [];
        foreach ($hourCases as $input => $expected) {
            $actual = $splitHours->invoke(null, (string)$input);
            if ($actual !== $expected) {
                $hourProblems[] = $input . ' → ' . json_encode($actual, JSON_UNESCAPED_UNICODE);
            }
        }
        $catalog = $this->catalog;
        $admin = $this->admin;
        $turkishCategory = $catalog->createCategory($admin, ['name' => 'Işık Kalem']);
        $checks = [
            'saatler SS:DD' => $hourProblems === [],
            'SS:DD saat düzenlemede geçerli' => ($catalog->updateStore($admin, 1, [
                'university_id' => '1', 'name' => 'İTÜ Ayazağa Merkez Kırtasiye', 'tax_number' => '1234567890', 'opens_at' => '09:00', 'closes_at' => '18:00',
            ])['opens_at'] ?? null) === '09:00',
            'ışık kalem 409' => self::rejection(fn () => $catalog->createCategory($admin, ['name' => 'ışık kalem']))[0] === 409,
            'ince uç / İnce Uç 409' => $catalog->createCategory($admin, ['name' => 'İnce Uç']) !== []
                && self::rejection(fn () => $catalog->createCategory($admin, ['name' => 'ince uç']))[0] === 409,
            'ekleme yanıtında product_count' => array_key_exists('product_count', $turkishCategory) && $turkishCategory['product_count'] === 0,
            'düzenleme yanıtında product_count' => ($catalog->updateCategory($admin, 1, ['name' => 'Kalem & Yazı Gereçleri'])['product_count'] ?? null) === 4,
        ];
        Auth::logout();
        $checks['oturumsuz geçersiz kimlik 401'] = self::catalogApi('store', 'update', ['abc'], ['name' => 'X'])[0] === 401
            && self::catalogApi('category', 'update', ['abc'], ['name' => 'X'])[0] === 401
            && self::catalogApi('university', 'update', ['abc'], ['name' => 'X'])[0] === 401;
        $this->assertTrue(
            !in_array(false, $checks, true),
            implode(', ', array_merge(array_keys(array_filter($checks, fn (bool $ok): bool => !$ok)), $hourProblems))
        );
    }
}

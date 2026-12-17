<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\StockMovementApiController;
use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Models\StockMovement;
use App\Services\InvalidFilter;
use App\Services\StockMovementService;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/**
 * Stok hareketi süzme ve sayfalama: StockMovementService, /products/movements sayfası ve
 * GET /api/v1/stock-movements. Tohum veride 1 numaralı kırtasiyede 4 hareket var:
 * iki Giriş (2 gün önce ve bugün), iki Satış (dün ve bugün).
 */
final class StockMovementFilterTest extends TestCase
{
    private const API_USERS = [
        'admin'  => ['id' => 'admin-sm', 'email' => 'admin-sm@example.test', 'role_slug' => 'admin'],
        // API, KAdmin'in kırtasiyelerini kullanıcı deposundan okur: tohum verideki KAdmin (1 numaralı kırtasiye).
        'kadmin' => ['id' => '2', 'email' => 'kadmin@kampus.test', 'role_slug' => 'kadmin', 'store_ids' => [1]],
        'uye'    => ['id' => 'uye-sm', 'email' => 'uye-sm@example.test', 'role_slug' => 'uye'],
    ];

    private StockMovementService $service;
    private Actor $admin;
    private Actor $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new StockMovementService();
        $this->admin = new Actor('admin-sm', 'admin');
        $this->manager = new Actor('kadmin-sm', 'kadmin', [1]);
    }

    /** @param array<string, mixed> $input */
    private function total(Actor $actor, array $input): int
    {
        return $this->service->search($actor, $input)['total'];
    }

    /**
     * @param array<string, mixed> $input
     * @return list<string> reddedildiyse hatalı alanlar, kabul edildiyse boş
     */
    private function invalidFields(array $input): array
    {
        try {
            $this->service->search($this->admin, $input);
            return [];
        } catch (InvalidFilter $e) {
            return array_keys($e->fieldErrors);
        }
    }

    /**
     * API controller'ını exit etmeden çağırır.
     *
     * @param array<string, string> $query
     * @return array{0: int, 1: mixed}
     */
    private static function api(array $query): array
    {
        $api = new class () extends StockMovementApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
        $_GET = $query;
        try {
            $api->index();
            return [0, null];
        } catch (CapturedApiResponse $r) {
            return [$r->status, $r->data];
        } finally {
            $_GET = [];
        }
    }

    #[TestDox('Süzgeç: ürün, yön, tür ve tarih aralığı (İstanbul günü, bitiş günü dahil) birlikte çalışır')]
    public function testFiltersNarrowTheList(): void
    {
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $checks = [
            'süzgeçsiz 4' => $this->total($this->admin, []) === 4,
            'çıkış 2' => $this->total($this->admin, ['direction' => 'out']) === 2,
            'giriş 2' => $this->total($this->admin, ['direction' => 'in']) === 2,
            'tür Satış 2' => $this->total($this->admin, ['type' => 'Satış']) === 2,
            'ürün 1 için 2' => $this->total($this->admin, ['product_id' => '1']) === 2,
            'bugünden itibaren 2' => $this->total($this->admin, ['from' => $today]) === 2,
            'düne kadar (dün dahil) 2' => $this->total($this->admin, ['to' => $yesterday]) === 2,
            'yalnızca dün 1' => $this->total($this->admin, ['from' => $yesterday, 'to' => $yesterday]) === 1,
            'birlikte: bugün + çıkış 1' => $this->total($this->admin, ['from' => $today, 'direction' => 'out']) === 1,
            'başka kırtasiye 0' => $this->total($this->admin, ['store_id' => '2']) === 0,
        ];
        $result = $this->service->search($this->admin, ['direction' => 'out', 'type' => 'Satış']);
        $checks['süzgeç geri döner'] = $result['filters'] === [
            'store_id' => null, 'product_id' => null, 'direction' => 'out', 'type' => 'Satış', 'from' => null, 'to' => null,
        ];
        $checks['en yeni önce'] = array_column($result['movements'], 'id') === [3, 2];
        $this->assertSame([], array_keys(array_filter($checks, fn (bool $ok): bool => !$ok)));
    }

    #[TestDox('Tek "Hareket" filtresi: in/out yönü, tür adı türü seçer; ayrı yön/tür alanı varsa onu ezmez; bilinmeyen değer 422')]
    public function testCombinedMovementFilter(): void
    {
        $outward = $this->service->search($this->admin, ['movement' => 'out']);
        $this->assertSame(
            [2, 'out', null, 2, 'in', 2, 'Satış', 0, ['movement']],
            [
                $outward['total'],
                $outward['filters']['direction'],
                $outward['filters']['type'],
                $this->total($this->admin, ['movement' => 'in']),
                $this->service->search($this->admin, ['movement' => 'in'])['filters']['direction'],
                $this->total($this->admin, ['movement' => 'Satış']),
                $this->service->search($this->admin, ['movement' => 'Satış'])['filters']['type'],
                $this->total($this->admin, ['movement' => 'in', 'direction' => 'out', 'type' => 'Giriş']),
                $this->invalidFields(['movement' => 'yukari']),
            ]
        );
    }

    #[TestDox('Sayfalama: sayfa başına 25 hareket; toplam ve sayfa sayısı yanıtta, son sayfadan ötesi istenirse son sayfa döner')]
    public function testPagination(): void
    {
        for ($i = 0; $i < 30; $i++) {
            (new StockMovement())->record(['product_id' => 1, 'store_id' => 1, 'movement_type' => 'giris', 'quantity' => 1, 'user_id' => 'kadmin-sm']);
        }
        $first = $this->service->search($this->admin, []);
        $second = $this->service->search($this->admin, ['page' => '2']);
        $beyond = $this->service->search($this->admin, ['page' => '9']);

        $this->assertSame(
            [34, 2, 25, 9, 2, 2, 9],
            [$first['total'], $first['page_count'], count($first['movements']), count($second['movements']), $second['page'],
                $beyond['page'], count($beyond['movements'])]
        );
        $this->assertSame([], array_intersect(array_column($first['movements'], 'id'), array_column($second['movements'], 'id')));
    }

    #[TestDox('Hatalı süzgeç 422 ve alan alan mesaj: bilinmeyen yön ve tür, takvimde olmayan tarih, ters aralık, sıfır sayfa, sayı olmayan kimlik')]
    public function testInvalidFiltersAreRejected(): void
    {
        $this->assertSame(
            [['direction'], ['type'], ['from'], ['to'], ['page'], ['store_id'], ['product_id'], ['to']],
            [
                $this->invalidFields(['direction' => 'yukari']),
                $this->invalidFields(['type' => 'Hırsızlık']),
                $this->invalidFields(['from' => '2026-02-30']),
                $this->invalidFields(['from' => '2026-12-10', 'to' => '2026-12-01']),
                $this->invalidFields(['page' => '0']),
                $this->invalidFields(['store_id' => 'abc']),
                $this->invalidFields(['product_id' => ['1']]),
                $this->invalidFields(['to' => '13.12.2026']),
            ]
        );
    }

    #[TestDox('Yetki: KAdmin yalnızca kendi kırtasiyesini görür (başkası 403), öğrenci 403')]
    public function testStoreScope(): void
    {
        $this->data->movements[99] = [
            'id' => 99, 'product_id' => 1, 'store_id' => 3, 'movement_type' => 'Giriş', 'quantity' => 5, 'notes' => '',
            'reference_type' => 'manual', 'reference_id' => null, 'user_id' => null, 'created_at' => date('Y-m-d H:i:s'),
        ];
        $this->assertSame(
            [true, true, true, true, true],
            [
                $this->total($this->admin, []) === 5,
                $this->total($this->manager, []) === 4,
                $this->service->search($this->manager, [])['filters']['store_id'] === 1,
                self::expectDomainError(fn () => $this->service->search($this->manager, ['store_id' => '3']), 403),
                self::expectDomainError(fn () => $this->service->search(new Actor('uye-sm', 'uye', [], 1), []), 403),
            ]
        );
    }

    #[TestDox('API: GET /api/v1/stock-movements oturumsuz 401, öğrenci 403, KAdmin 200 (kendi kırtasiyesi), hatalı süzgeç 422, başka kırtasiye 403')]
    public function testApi(): void
    {
        $results = ['oturumsuz 401' => self::api([])[0] === 401];
        Auth::login(self::API_USERS['uye']);
        $results['öğrenci 403'] = self::api([])[0] === 403;
        Auth::logout();
        Auth::login(self::API_USERS['kadmin']);
        [$status, $response] = self::api(['direction' => 'in']);
        $results['KAdmin 200'] = $status === 200 && ($response['data']['total'] ?? null) === 2
            && ($response['data']['filters']['store_id'] ?? null) === 1 && ($response['data']['per_page'] ?? null) === 25;
        [$status, $response] = self::api(['from' => 'dün']);
        $results['hatalı tarih 422'] = $status === 422 && isset($response['errors']['from']);
        $results['başka kırtasiye 403'] = self::api(['store_id' => '3'])[0] === 403;
        Auth::logout();
        $this->assertSame([], array_keys(array_filter($results, fn (bool $ok): bool => !$ok)));
        $this->assertContains('GET /api/v1/stock-movements', self::routeKeys());
    }

    #[TestDox('Sayfa: hatalı süzgeçte yalnızca hatalı alan atılır; kırtasiye ve doğru alanlar korunur, uyarı gösterilir')]
    public function testInvalidFilterKeepsValidFields(): void
    {
        Auth::login(self::API_USERS['kadmin']);
        $_GET = ['store_id' => '1', 'direction' => 'out', 'from' => '2026-02-30'];
        ob_start();
        try {
            (new \App\Controllers\StockController())->movements();
        } finally {
            $html = (string)ob_get_clean();
            $_GET = [];
            Auth::logout();
        }

        $this->assertSame(
            [true, true, true, true],
            [
                str_contains($html, 'Filtre uygulanmadı.'),
                str_contains($html, '<option value="out" selected>'),
                str_contains($html, '<input type="hidden" name="store_id" value="1">'),
                str_contains($html, 'id="filter-from" name="from" value=""'),
            ]
        );
    }

    #[TestDox('Sayfa: süzgeç alanlarının etiketi var, seçilen değerler korunur, hatalı süzgeç uyarısı ve sayfalama çizilir; boş sonuçta boş durum')]
    public function testPageRendersFiltersAndPagination(): void
    {
        Auth::login(self::API_USERS['admin']);
        $base = [
            'fieldErrors' => [], 'movementTypes' => StockMovement::TYPES, 'products' => [['id' => 1, 'name' => 'Kalem <b>']],
            'stores' => [['id' => 1, 'name' => 'İTÜ'], ['id' => 2, 'name' => 'Maçka']], 'selectedStoreId' => null,
        ];
        $result = $this->service->search($this->admin, ['direction' => 'out', 'store_id' => '1']);
        [$html, $warnings] = self::renderPanelView('stock/movements', $base + $result);
        $withError = ['fieldErrors' => ['from' => 'Başlangıç tarihi YYYY-AA-GG biçiminde geçerli bir tarih olmalıdır.']] + $base;
        [$emptyHtml, $emptyWarnings] = self::renderPanelView('stock/movements', $withError + $this->service->search($this->admin, ['store_id' => '2']));
        // renderPanelView tek kelimelik partial'ları (header, pagination...) çıkardığı için sayfalama ayrıca çizilir.
        [$pagerHtml, $pagerWarnings] = self::renderPanelView('partials/pagination', ['pagination' => [
            'page' => 1, 'page_count' => 3, 'path' => 'products/movements', 'query' => $result['filters'],
        ]]);
        [$singlePageHtml] = self::renderPanelView('partials/pagination', ['pagination' => [
            'page' => 1, 'page_count' => 1, 'path' => 'products/movements', 'query' => [],
        ]]);
        [$beyondHtml, $beyondWarnings] = self::renderPanelView('partials/pagination', ['pagination' => [
            'page' => 100, 'page_count' => 2, 'path' => 'products/movements', 'query' => [],
        ]]);
        [$rangeHtml] = self::renderPanelView('stock/movements', $base + $this->service->search($this->admin, ['from' => '2026-12-01', 'to' => '2026-12-10']));
        Auth::logout();

        $checks = [
            'uyarı yok' => $warnings === [] && $emptyWarnings === [] && $pagerWarnings === [],
            'etiketler' => substr_count($html, '<label for="filter-') === 5,
            'yön seçili' => str_contains($html, '<option value="out" selected>'),
            'kırtasiye seçili' => str_contains($html, '<option value="1" selected>İTÜ</option>'),
            'kaçış' => str_contains($html, 'Kalem &lt;b&gt;') && !str_contains($html, 'Kalem <b>'),
            'sayfalama süzgeci korur' => str_contains($pagerHtml, 'aria-label="Sayfalar"')
                && str_contains($pagerHtml, 'store_id=1&amp;direction=out&amp;page=2') && str_contains($pagerHtml, 'aria-current="page"'),
            'tek sayfada sayfalama yok' => trim($singlePageHtml) === '',
            'sınır dışı sayfa son sayfaya iner' => $beyondWarnings === [] && str_contains($beyondHtml, 'Sayfa 2 / 2')
                && substr_count($beyondHtml, 'class="page-link"') === 4,
            'tarih kısıtları' => str_contains($rangeHtml, 'id="movement-filter"') && str_contains($rangeHtml, 'max="2026-12-10"')
                && str_contains($rangeHtml, 'min="2026-12-01"') && !str_contains($rangeHtml, 'novalidate'),
            'boş durum' => str_contains($emptyHtml, 'Filtreye uyan hareket yok'),
            'hatalı süzgeç uyarısı' => str_contains($emptyHtml, 'Filtre uygulanmadı.'),
        ];
        $this->assertSame([], array_keys(array_filter($checks, fn (bool $ok): bool => !$ok)));
    }
}

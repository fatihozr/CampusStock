<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Api\StoreApiController;
use App\Helpers\Auth;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\CapturedApiResponse;
use Tests\TestCase;

/** Profilde uydurma değer yok; kullanıcı sayfası ve mağaza ürünleri API'si. */
final class UserPageTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private static function managerRows(): array
    {
        return array_values(array_filter((new User())->getAllUsers(), fn (array $u): bool => $u['user_type'] === 'yonetici'));
    }

    /** @return array<string, mixed> */
    private static function generalAdmin(): array
    {
        return array_values(array_filter(self::managerRows(), fn (array $u): bool => $u['role_slug'] === 'admin'))[0];
    }

    /**
     * Kullanıcı sayfası Genel Admin oturumuyla çizilir (kullanıcı formu yalnızca ona görünür).
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function renderUserPage(): array
    {
        Auth::login(self::generalAdmin());
        $page = self::renderPanelView('user/index', [
            'currentUser' => ['id' => 'admin-test'], 'activeTab' => 'users', 'usersList' => (new User())->getAllUsers(),
            'stores' => (new Store())->getAll(), 'rolesList' => (new Role())->getAll(), 'allModules' => Role::getAvailableModules(),
            'flashSuccess' => null, 'flashError' => null,
        ]);
        Auth::logout();
        return $page;
    }

    /**
     * @param array<string, string> $query
     * @return array{0: int, 1: mixed, 2: list<string>} durum kodu, yanıt ve PHP uyarıları
     */
    private static function captureStoreProducts(array $query): array
    {
        $_GET = $query;
        $warnings = [];
        set_error_handler(function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = $msg;
            return true;
        });
        $api = new class () extends StoreApiController {
            protected function json(mixed $data, int $statusCode = 200): never
            {
                throw new CapturedApiResponse($data, $statusCode);
            }
        };
        try {
            $api->products('1');
            $result = [0, null];
        } catch (CapturedApiResponse $r) {
            $result = [$r->status, $r->data];
        } finally {
            restore_error_handler();
            $_GET = [];
        }
        $result[] = $warnings;
        return $result;
    }

    #[TestDox('Profilde uydurma değer yok: hesap durumu (status) kalktı, yöneticinin telefonu null')]
    public function testProfileHasNoFabricatedValues(): void
    {
        $profileRows = (new User())->getAllUsers();
        $managerRows = self::managerRows();
        $this->assertTrue(
            $profileRows !== [] && $managerRows !== [] &&
            array_filter($profileRows, fn (array $u): bool => array_key_exists('status', $u)) === [] &&
            array_filter($managerRows, fn (array $u): bool => $u['phone'] !== null) === []
        );
    }

    #[TestDox('Kullanıcı sayfasında rotası olmayan formlar yok (rol yetkisi kaydetme, SMTP); rol matrisi salt okunur')]
    public function testUserPageHasNoDeadForms(): void
    {
        [$userPageHtml, $userPageWarnings] = self::renderUserPage();
        $this->assertTrue(
            str_contains($userPageHtml, 'id="userFormModal"') && $userPageWarnings === [] && str_contains($userPageHtml, 'id="roles-pane"') &&
            !str_contains($userPageHtml, 'roles/permissions') && !str_contains($userPageHtml, 'settings/smtp') &&
            !str_contains($userPageHtml, 'smtp') && !str_contains($userPageHtml, 'name="permissions[]"') &&
            !str_contains($userPageHtml, 'name="status"'),
            implode(' | ', $userPageWarnings)
        );
    }

    // Düzenleme verisi düğmenin data-user özniteliğinde kaçışlı JSON; inline betik ve on* işleyicisi yok.
    #[TestDox("Kullanıcı sayfası: betik users.js'te, düzenleme verisi yalnızca formun alanlarını taşır")]
    public function testUserEditPayloadCarriesOnlyFormFields(): void
    {
        [$userPageHtml] = self::renderUserPage();
        $userEditPayloads = preg_match_all('#data-user="([^"]*)"#', $userPageHtml, $userEditMatches)
            ? array_map(fn (string $raw): mixed => json_decode(html_entity_decode($raw, ENT_QUOTES, 'UTF-8'), true), $userEditMatches[1])
            : [];
        $this->assertTrue(
            count($userEditPayloads) === count((new User())->getAllUsers())
                && array_filter($userEditPayloads, fn (mixed $p): bool => !is_array($p)
                    || array_keys($p) !== ['id', 'username', 'email', 'role_id', 'store_ids', 'first_name', 'last_name']) === []
                && !str_contains($userPageHtml, '<script')
                && preg_match('#\son[a-z]+=#', $userPageHtml) === 0
                && str_contains($userPageHtml, 'data-slug="kadmin"')
                && str_contains($userPageHtml, 'data-bs-target="#deleteUserModal"')
        );
    }

    #[TestDox("Mağaza ürünleri API'si page/per_page ile sayfalar; yanıtta var olmayan slug yok ve uyarı çıkmaz")]
    public function testStoreProductsApiPaginates(): void
    {
        Auth::login(self::generalAdmin());
        [$pageStatus, $page1, $storeApiWarnings] = self::captureStoreProducts(['per_page' => '3', 'page' => '1']);
        [, $page2] = self::captureStoreProducts(['per_page' => '3', 'page' => '2']);
        [, $allPage] = self::captureStoreProducts([]);
        Auth::logout();
        $page1Ids = array_column($page1['data']['products'] ?? [], 'id');
        $page2Ids = array_column($page2['data']['products'] ?? [], 'id');
        $this->assertTrue(
            $pageStatus === 200 && count($page1Ids) === 3 && count($page2Ids) === 3 && array_intersect($page1Ids, $page2Ids) === [] &&
            count($allPage['data']['products'] ?? []) === min(20, count((new Product())->getAll(['store_id' => 1]))) &&
            array_keys($page1['data']['store'] ?? []) === ['id', 'name'] && $storeApiWarnings === [],
            implode(' | ', $storeApiWarnings)
        );
    }
}

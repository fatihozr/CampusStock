<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Actor;
use App\Helpers\Auth;
use App\Helpers\UploadedImage;
use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogRejected;
use App\Services\ProductCatalogService;
use Throwable;

/**
 * Paneldeki ürün kataloğu ekranları: yeni ürün, düzenleme, silme, katalogdan kırtasiyeye ekleme
 * ve fiyat değiştirme. Kurallar ve yetki ProductCatalogService'tedir; burası formu okur ve
 * sonucu flash mesajıyla gösterir. Hatalı formda girilen değerler ve alan hataları korunur.
 */
final class ProductController
{
    private const OLD_INPUT = 'product_form_old';
    private const FIELD_ERRORS = 'product_form_errors';

    public function __construct()
    {
        Auth::requireRole(['admin', 'kadmin']);
    }

    /** GET /products/create */
    public function create(): void
    {
        $this->renderForm('Yeni ürün', null);
    }

    /** POST /products/store */
    public function store(): void
    {
        $storeId = $this->selectedStoreId();
        $this->run(
            fn (ProductCatalogService $service, ?Actor $actor): array
                => $service->createProduct($actor, $storeId, $_POST, UploadedImage::fromRequest()),
            'Ürün eklendi.',
            fn (array $product): string => $this->detailPath((int)$product['id'], $storeId),
            'products/create' . self::storeQuery($storeId, '?')
        );
    }

    /** GET /products/edit?id= */
    public function edit(): void
    {
        $id = self::intInput($_GET, 'id');
        $storeId = $this->selectedStoreId();
        $product = (new Product())->find($id);
        if ($product === null) {
            $_SESSION['flash_error'] = 'Ürün bulunamadı.';
            redirect('/products' . self::storeQuery($storeId, '?'));
        }
        if (!(new ProductCatalogService())->canEdit(Actor::fromAuth(), $storeId, $id)) {
            http_response_code(403);
            echo '403 - Bu ürünü başka kırtasiyeler de satıyor veya ürün sizin kırtasiyenizde değil; yalnızca Genel Admin düzenleyebilir.';
            exit;
        }
        $this->renderForm('Ürünü düzenle', $product);
    }

    /** POST /products/update */
    public function update(): void
    {
        $id = self::intInput($_POST, 'id');
        $storeId = $this->selectedStoreId();
        $this->run(
            fn (ProductCatalogService $service, ?Actor $actor): array
                => $service->updateProduct($actor, $storeId, $id, $_POST, UploadedImage::fromRequest()),
            'Ürün güncellendi.',
            fn (): string => $this->detailPath($id, $storeId),
            'products/edit?id=' . $id . self::storeQuery($storeId, '&')
        );
    }

    /** POST /products/delete (yalnızca Genel Admin) */
    public function delete(): void
    {
        $id = self::intInput($_POST, 'id');
        $this->run(
            function (ProductCatalogService $service, ?Actor $actor) use ($id): array {
                $service->deleteProduct($actor, $id);
                return [];
            },
            'Ürün silindi.',
            fn (): string => 'products',
            'products/detail?id=' . $id,
            false
        );
    }

    /** GET /products/catalog: KAdmin'in kırtasiyesinde henüz satılmayan katalog ürünleri */
    public function catalog(): void
    {
        $storeId = $this->selectedStoreId();
        $search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
        try {
            $products = (new ProductCatalogService())->catalogForStore(Actor::fromAuth(), $storeId, $search);
        } catch (CatalogRejected $e) {
            http_response_code($e->getCode());
            echo e($e->getCode() . ' - ' . $e->getMessage());
            exit;
        }

        // Katalog sayfasında alan yok; alan hataları ortak mesajın sonuna eklenir.
        $old = $_SESSION[self::OLD_INPUT] ?? [];
        $fieldErrors = array_unique(array_map('strval', $_SESSION[self::FIELD_ERRORS] ?? []));
        $flash = self::takeFlash();
        if (!empty($flash['flashError']) && $fieldErrors !== []) {
            $flash['flashError'] .= ' ' . implode(' ', $fieldErrors);
        }

        view('products.catalog', [
            'pageTitle'       => 'Katalogdan ürün ekle',
            'currentUser'     => Auth::user(),
            'products'        => $products,
            'search'          => $search,
            'selectedStoreId' => $storeId,
            'old'             => $old,
        ] + $flash);
    }

    /** POST /products/add-to-store */
    public function addToStore(): void
    {
        $id = self::intInput($_POST, 'id');
        $storeId = $this->selectedStoreId();
        $this->run(
            fn (ProductCatalogService $service, ?Actor $actor): array => $service->addToStore($actor, $storeId, $id, $_POST),
            'Ürün kırtasiyenizde satışa açıldı.',
            fn (): string => $this->detailPath($id, $storeId),
            StockController::localReturnPath($_SERVER['HTTP_REFERER'] ?? null, '/products/catalog'),
            true,
            ['id' => (string)$id]
        );
    }

    /** POST /products/price */
    public function updatePrice(): void
    {
        $id = self::intInput($_POST, 'id');
        $storeId = $this->selectedStoreId();
        $this->run(
            fn (ProductCatalogService $service, ?Actor $actor): array => $service->updatePrice($actor, $storeId, $id, $_POST),
            'Satış fiyatı güncellendi.',
            fn (): string => $this->detailPath($id, $storeId),
            $this->detailPath($id, $storeId),
            false
        );
    }

    /**
     * İşlemi servise yaptırır. Başarıda flash mesajıyla hedefe, hatada forma döner; yetki reddi 403'tür.
     *
     * @param callable(ProductCatalogService, ?Actor): array<string, mixed> $action
     * @param callable(array<string, mixed>): string $successPath
     * @param array<string, string> $extraOld hatada forma geri yazılacak ek alanlar
     */
    private function run(
        callable $action,
        string $successMessage,
        callable $successPath,
        string $failurePath,
        bool $keepInput = true,
        array $extraOld = []
    ): never {
        unset($_SESSION[self::OLD_INPUT], $_SESSION[self::FIELD_ERRORS]);
        try {
            $result = $action(new ProductCatalogService(), Actor::fromAuth());
            $_SESSION['flash_success'] = $successMessage;
            redirect('/' . ltrim($successPath($result), '/'));
        } catch (CatalogRejected $e) {
            if ($e->getCode() === 403) {
                http_response_code(403);
                echo '403 - ' . e($e->getMessage());
                exit;
            }
            $_SESSION['flash_error'] = $e->getMessage();
            if ($keepInput) {
                $_SESSION[self::OLD_INPUT] = self::textInput($_POST) + $extraOld;
                $_SESSION[self::FIELD_ERRORS] = $e->fieldErrors;
            } elseif ($e->fieldErrors !== []) {
                $_SESSION['flash_error'] = implode(' ', array_unique($e->fieldErrors));
            }
        } catch (Throwable $e) {
            error_log('Ürün kaydı yazılamadı: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'Kayıt kaydedilemedi. Lütfen daha sonra tekrar deneyin.';
            if ($keepInput) {
                $_SESSION[self::OLD_INPUT] = self::textInput($_POST) + $extraOld;
            }
        }

        redirect('/' . ltrim($failurePath, '/'));
    }

    /** @param array<string, mixed>|null $product düzenlenen ürün; yeni üründe null */
    private function renderForm(string $title, ?array $product): void
    {
        $storeId = $this->selectedStoreId();
        $actor = Actor::fromAuth();
        $service = new ProductCatalogService();

        view('products.form', [
            'pageTitle'       => $title,
            'currentUser'     => Auth::user(),
            'product'         => $product,
            'categories'      => (new Category())->getAll(),
            'selectedStoreId' => $storeId,
            'withListing'     => $product === null && $actor !== null && $actor->isStoreManager(),
            'canDelete'       => $product !== null && $service->canDelete($actor),
            'maxImageBytes'   => ProductCatalogService::MAX_IMAGE_BYTES,
            'old'             => $_SESSION[self::OLD_INPUT] ?? [],
            'errors'          => $_SESSION[self::FIELD_ERRORS] ?? [],
        ] + self::takeFlash());
    }

    /** @return array{flashSuccess: ?string, flashError: ?string} */
    private static function takeFlash(): array
    {
        $flash = ['flashSuccess' => $_SESSION['flash_success'] ?? null, 'flashError' => $_SESSION['flash_error'] ?? null];
        unset($_SESSION['flash_success'], $_SESSION['flash_error'], $_SESSION[self::OLD_INPUT], $_SESSION[self::FIELD_ERRORS]);
        return $flash;
    }

    /**
     * Forma geri yazılacak metin alanları (CSRF belirteci hariç).
     *
     * @return array<string, string>
     */
    private static function textInput(array $input): array
    {
        $old = [];
        foreach (['name', 'description', 'category_id', 'price', 'quantity'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $old[$key] = $input[$key];
            }
        }
        return $old;
    }

    private static function intInput(array $input, string $key): int
    {
        $raw = $input[$key] ?? null;
        return is_string($raw) && preg_match('/^[1-9]\d{0,9}$/', $raw) === 1 ? (int)$raw : 0;
    }

    /** KAdmin'in çalıştığı kırtasiye (atanmamışsa 403); Genel Admin için null. */
    private function selectedStoreId(): ?int
    {
        if (!Auth::hasRole('kadmin')) {
            return null;
        }
        $rawId = $_POST['store_id'] ?? $_GET['store_id'] ?? null;
        return Auth::requireAssignedStoreId(is_string($rawId) && $rawId !== '' ? (int)$rawId : null);
    }

    private function detailPath(int $id, ?int $storeId): string
    {
        return 'products/detail?id=' . $id . self::storeQuery($storeId, '&');
    }

    private static function storeQuery(?int $storeId, string $separator): string
    {
        return $storeId !== null ? $separator . 'store_id=' . $storeId : '';
    }
}

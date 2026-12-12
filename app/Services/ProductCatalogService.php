<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Actor;
use App\Helpers\Validator;
use App\Models\Category;
use App\Models\Product;
use App\Repositories\ProductImageRepository;
use App\Repositories\ProductRepository;
use App\Repositories\RecordInUse;
use App\Repositories\Repositories;
use Throwable;

/**
 * Tek ürün kataloğu: ürün ekleme, düzenleme, silme ve kırtasiyede satışa açma.
 * Kurallar (yetkinin tek kontrol noktası burasıdır; web rotaları ve API bu servisi çağırır):
 * - Genel Admin katalog ürünü ekler, her ürünü düzenler ve siler.
 * - KAdmin önce kataloğa bakar; ürün yoksa kendi kırtasiyesi için fiyat ve açılış stoğuyla ekler.
 * - KAdmin bir ürünü yalnızca kendi kırtasiyesi o ürünün tek satıcısıyken düzenler; başka
 *   kırtasiye de satmaya başlayınca düzenleme Genel Admin'e geçer. Satıcı bilgisi stok tablosundandır.
 * - Katalogdaki ürünü kırtasiyede satışa açmak ve fiyatını değiştirmek KAdmin'in işidir.
 * - Satışı, sepeti veya stok hareketi olan ürün silinmez (veritabanı da reddeder).
 * Fiyat ve miktar urun tablosunda değil, stok satırındadır; miktar yalnızca hareketle değişir.
 */
final class ProductCatalogService
{
    public const MAX_IMAGE_BYTES = 2 * 1024 * 1024;

    private const INVALID = 'Lütfen işaretli alanları düzeltin.';
    private const NAME_TAKEN = 'Katalogda bu adla bir ürün zaten var. Yeni ürün açmak yerine katalogdan ekleyin.';
    private const FORBIDDEN_CREATE = 'Ürünü yalnızca Genel Admin veya kırtasiyesine atanmış yönetici (KAdmin) ekleyebilir.';
    private const FORBIDDEN_EDIT = 'Bu ürünü başka kırtasiyeler de satıyor veya ürün sizin kırtasiyenizde değil; yalnızca Genel Admin düzenleyebilir.';
    private const FORBIDDEN_DELETE = 'Ürünü yalnızca Genel Admin silebilir.';
    private const FORBIDDEN_LISTING = 'Kırtasiyede satışa açma ve fiyat değişikliğini yalnızca kırtasiyeye atanmış yönetici (KAdmin) yapabilir.';
    private const NOT_FOUND = 'Ürün bulunamadı.';
    private const IN_USE = 'Bu ürünün satış, sepet veya stok hareketi geçmişi var; geçmiş bozulmasın diye silinemez.';
    private const ALREADY_LISTED = 'Bu ürün kırtasiyenizde zaten satışta; fiyatını ürün sayfasından değiştirebilirsiniz.';
    private const NOT_LISTED = 'Bu ürün kırtasiyenizde satılmıyor.';

    /** getimagesize türü => [uzantı, içerik türü]; yalnızca bunlar kabul edilir. */
    private const IMAGE_TYPES = [
        IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
        IMAGETYPE_PNG  => ['png', 'image/png'],
        IMAGETYPE_WEBP => ['webp', 'image/webp'],
    ];

    private const LABELS = [
        'name'        => 'Ürün adı',
        'description' => 'Açıklama',
        'category_id' => 'Kategori',
        'price'       => 'Satış fiyatı',
        'quantity'    => 'Açılış stoğu',
    ];

    private readonly ProductRepository $repository;
    private readonly ProductImageRepository $images;

    public function __construct(
        ?ProductRepository $repository = null,
        ?ProductImageRepository $images = null,
        private readonly Product $products = new Product(),
        private readonly Category $categories = new Category()
    ) {
        $this->repository = $repository ?? Repositories::products();
        $this->images = $images ?? Repositories::productImages();
    }

    /**
     * Yeni ürün. Genel Admin için yalnızca katalog kaydıdır; KAdmin için aynı işlemde ürün kendi
     * kırtasiyesinde fiyatıyla satışa açılır ve açılış stoğu giriş hareketi olarak yazılır.
     *
     * @param int|null $storeId KAdmin'in kırtasiyesi (Genel Admin için yok sayılır)
     * @param array{tmp_path: string, size: int, error: int}|null $image yüklenen görsel; yoksa null
     * @return array<string, mixed> oluşturulan ürün
     */
    public function createProduct(?Actor $actor, ?int $storeId, array $input, ?array $image = null): array
    {
        $isManager = $actor !== null && $actor->isStoreManager();
        if ($actor === null || !($actor->canManageCatalog() || ($isManager && $actor->canAdjustStock($storeId)))) {
            throw new CatalogRejected(self::FORBIDDEN_CREATE, 403);
        }

        $rules = ['name' => 'required|max:150', 'description' => 'max:1000', 'category_id' => 'required|int'];
        if ($isManager) {
            $rules += ['price' => 'required|price', 'quantity' => 'required|count'];
        }
        $fields = $this->validFields($input, $rules, $image, null);

        $listing = null;
        if ($isManager) {
            $listing = [
                'store_id'   => (int)$storeId,
                'price'      => self::toPrice($input['price']),
                'quantity'   => (int)$input['quantity'],
                'manager_id' => $actor->id,
            ];
        }

        $imageUrl = $image !== null ? $this->storeImage($image) : '';
        try {
            $id = $this->write(fn (): int => $this->repository->create($fields + ['image_url' => $imageUrl], $listing));
        } catch (Throwable $e) {
            if ($imageUrl !== '') {
                $this->images->delete($imageUrl);
            }
            throw $e;
        }

        return $this->products->find($id, $isManager ? $storeId : null) ?? ['id' => $id] + $fields;
    }

    /**
     * Ürünün ad, açıklama, kategori ve görselini değiştirir; fiyat ve stok burada değişmez.
     * remove_image = '1' görseli kaldırır; yeni görsel eskisinin yerine geçer.
     *
     * @param array{tmp_path: string, size: int, error: int}|null $image
     * @return array<string, mixed> güncellenen ürün
     */
    public function updateProduct(?Actor $actor, ?int $storeId, int $id, array $input, ?array $image = null): array
    {
        $current = $this->requireProduct($id);
        if (!$this->canEdit($actor, $storeId, $id)) {
            throw new CatalogRejected(self::FORBIDDEN_EDIT, 403);
        }
        $fields = $this->validFields(
            $input,
            ['name' => 'required|max:150', 'description' => 'max:1000', 'category_id' => 'required|int'],
            $image,
            $id
        );

        $oldUrl = (string)($current['image_url'] ?? '');
        $newUrl = $oldUrl;
        if ($image !== null) {
            $newUrl = $this->storeImage($image);
        } elseif (($input['remove_image'] ?? '') === '1') {
            $newUrl = '';
        }

        try {
            $updated = $this->write(fn (): bool => $this->repository->update($id, $fields + ['image_url' => $newUrl]));
        } catch (Throwable $e) {
            if ($newUrl !== $oldUrl && $newUrl !== '') {
                $this->images->delete($newUrl);
            }
            throw $e;
        }
        if (!$updated) {
            throw new CatalogRejected(self::NOT_FOUND, 404);
        }
        if ($oldUrl !== '' && $oldUrl !== $newUrl) {
            $this->deleteImageQuietly($oldUrl);
        }

        return $this->products->find($id, $actor !== null && $actor->isStoreManager() ? $storeId : null) ?? $current;
    }

    /** Yalnızca Genel Admin; geçmişi olan ürün 409 ile reddedilir. */
    public function deleteProduct(?Actor $actor, int $id): void
    {
        if ($actor === null || !$actor->canManageCatalog()) {
            throw new CatalogRejected(self::FORBIDDEN_DELETE, 403);
        }
        $current = $this->requireProduct($id);

        try {
            $deleted = $this->repository->delete($id);
        } catch (RecordInUse) {
            throw new CatalogRejected(self::IN_USE, 409);
        }
        if (!$deleted) {
            throw new CatalogRejected(self::NOT_FOUND, 404);
        }
        if ((string)($current['image_url'] ?? '') !== '') {
            $this->deleteImageQuietly((string)$current['image_url']);
        }
    }

    /**
     * Katalogdaki ürünü KAdmin'in kırtasiyesinde fiyat ve açılış stoğuyla satışa açar.
     *
     * @return array<string, mixed> kırtasiyedeki ürün satırı
     */
    public function addToStore(?Actor $actor, ?int $storeId, int $productId, array $input): array
    {
        $manager = $this->authorizeListing($actor, $storeId);
        $this->requireProduct($productId);
        $this->validate($input, ['price' => 'required|price', 'quantity' => 'required|count']);
        if (in_array((int)$storeId, $this->repository->sellerStoreIds($productId), true)) {
            throw new CatalogRejected(self::ALREADY_LISTED, 409);
        }

        $this->write(fn () => $this->repository->addToStore(
            $productId,
            (int)$storeId,
            self::toPrice($input['price']),
            (int)$input['quantity'],
            $manager->id
        ));

        return $this->products->find($productId, $storeId) ?? ['id' => $productId];
    }

    /**
     * KAdmin'in kırtasiyesindeki satış fiyatını değiştirir.
     *
     * @return array<string, mixed> kırtasiyedeki ürün satırı
     */
    public function updatePrice(?Actor $actor, ?int $storeId, int $productId, array $input): array
    {
        $this->authorizeListing($actor, $storeId);
        $this->validate($input, ['price' => 'required|price']);
        if (!$this->repository->updatePrice($productId, (int)$storeId, self::toPrice($input['price']))) {
            throw new CatalogRejected(self::NOT_LISTED, 404);
        }

        return $this->products->find($productId, $storeId) ?? ['id' => $productId];
    }

    /** Genel Admin her ürünü; KAdmin yalnızca tek satıcısı kendi kırtasiyesi olan ürünü düzenler. */
    public function canEdit(?Actor $actor, ?int $storeId, int $productId): bool
    {
        if ($actor === null) {
            return false;
        }
        if ($actor->canManageCatalog()) {
            return true;
        }
        return $actor->canAdjustStock($storeId) && $this->repository->sellerStoreIds($productId) === [(int)$storeId];
    }

    public function canDelete(?Actor $actor): bool
    {
        return $actor !== null && $actor->canManageCatalog();
    }

    /**
     * KAdmin'in kırtasiyesinde henüz satılmayan katalog ürünleri (arama ad, açıklama ve kategoride).
     * Fiyat ve miktar gösterilmez: bunlar kırtasiyeye özeldir.
     *
     * @return list<array{id: int, name: string, description: string, category_name: ?string, image_url: string}>
     */
    public function catalogForStore(?Actor $actor, ?int $storeId, string $search): array
    {
        $this->authorizeListing($actor, $storeId);
        $listed = $this->products->getStoreStockSnapshot((int)$storeId);

        $rows = [];
        foreach ($this->products->getAll(['search' => $search]) as $product) {
            if (array_key_exists((int)$product['id'], $listed)) {
                continue;
            }
            $rows[] = [
                'id'            => (int)$product['id'],
                'name'          => (string)$product['name'],
                'description'   => (string)$product['description'],
                'category_name' => $product['category_name'],
                'image_url'     => (string)$product['image_url'],
            ];
        }
        return $rows;
    }

    /** @return Actor kırtasiyeye atanmış KAdmin */
    private function authorizeListing(?Actor $actor, ?int $storeId): Actor
    {
        if ($actor === null || !$actor->canAdjustStock($storeId)) {
            throw new CatalogRejected(self::FORBIDDEN_LISTING, 403);
        }
        return $actor;
    }

    /** @return array<string, mixed> */
    private function requireProduct(int $id): array
    {
        $product = $id > 0 ? $this->products->find($id) : null;
        if ($product === null) {
            throw new CatalogRejected(self::NOT_FOUND, 404);
        }
        return $product;
    }

    /**
     * Ürün alanlarını ve görseli birlikte doğrular (tüm hatalar tek seferde döner), sonra adın
     * katalogda tek olduğunu denetler.
     *
     * @param array<string, string> $rules
     * @param array{tmp_path: string, size: int, error: int}|null $image
     * @return array{name: string, description: string, category_id: int}
     */
    private function validFields(array $input, array $rules, ?array $image, ?int $exceptId): array
    {
        $errors = Validator::make($input, $rules, self::LABELS)->errors();
        if (!isset($errors['category_id']) && $this->categories->find((int)$input['category_id']) === null) {
            $errors['category_id'] = 'Seçilen kategori bulunamadı.';
        }
        $imageError = $image !== null ? self::imageError($image) : null;
        if ($imageError !== null) {
            $errors['image'] = $imageError;
        }
        if ($errors !== []) {
            throw new CatalogRejected(self::INVALID, 422, $errors);
        }

        $name = trim((string)$input['name']);
        $key = self::foldCase($name);
        foreach ($this->products->getAll() as $product) {
            if ((int)$product['id'] !== $exceptId && self::foldCase((string)$product['name']) === $key) {
                throw new CatalogRejected(self::NAME_TAKEN, 409, ['name' => self::NAME_TAKEN]);
            }
        }

        return [
            'name'        => $name,
            'description' => trim((string)($input['description'] ?? '')),
            'category_id' => (int)$input['category_id'],
        ];
    }

    /**
     * Görsel denetimi sunucuda: yükleme hatası, boyut ve dosyanın gerçekten JPEG, PNG veya WebP
     * olması (uzantıya veya tarayıcının bildirdiği türe güvenilmez; dosyanın içi okunur).
     *
     * @param array{tmp_path: string, size: int, error: int} $image
     */
    private static function imageError(array $image): ?string
    {
        if (in_array($image['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $image['size'] > self::MAX_IMAGE_BYTES) {
            return 'Görsel en fazla 2 MB olabilir.';
        }
        if ($image['error'] !== UPLOAD_ERR_OK || !is_file($image['tmp_path'])) {
            return 'Görsel yüklenemedi; lütfen tekrar deneyin.';
        }
        $info = @getimagesize($image['tmp_path']);
        if ($info === false || !isset(self::IMAGE_TYPES[$info[2]])) {
            return 'Görsel JPEG, PNG veya WebP biçiminde olmalıdır.';
        }
        return null;
    }

    /** @param array{tmp_path: string, size: int, error: int} $image doğrulanmış görsel */
    private function storeImage(array $image): string
    {
        $info = getimagesize($image['tmp_path']);
        [$extension, $mimeType] = self::IMAGE_TYPES[$info === false ? 0 : $info[2]] ?? ['', ''];
        $bytes = file_get_contents($image['tmp_path']);
        if ($extension === '' || $bytes === false) {
            throw new CatalogRejected(self::INVALID, 422, ['image' => 'Görsel okunamadı; lütfen tekrar deneyin.']);
        }
        return $this->images->store($bytes, $extension, $mimeType);
    }

    /** Eski görsel silinemezse ürün kaydı geri alınmaz; yalnızca loga yazılır. */
    private function deleteImageQuietly(string $url): void
    {
        try {
            $this->images->delete($url);
        } catch (Throwable $e) {
            error_log('Eski ürün görseli silinemedi: ' . $e->getMessage());
        }
    }

    /** @param array<string, string> $rules */
    private function validate(array $input, array $rules): void
    {
        $validator = Validator::make($input, $rules, self::LABELS);
        if ($validator->fails()) {
            throw new CatalogRejected(self::INVALID, 422, $validator->errors());
        }
    }

    /**
     * Yazma işlemini çalıştırır. Ön kontrolden sonra başka bir istekle oluşan durumları
     * (veritabanının döndürdüğü işaretler) kullanıcıya anlamlı hataya çevirir.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    private function write(callable $write): mixed
    {
        try {
            return $write();
        } catch (Throwable $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'urun_magazada_var')) {
                throw new CatalogRejected(self::ALREADY_LISTED, 409);
            }
            if (str_contains($message, 'kirtasiye_yetkisi_yok')) {
                throw new CatalogRejected(self::FORBIDDEN_LISTING, 403);
            }
            if (str_contains($message, 'urun_bulunamadi')) {
                throw new CatalogRejected(self::NOT_FOUND, 404);
            }
            throw $e;
        }
    }

    /** "12,50" ve "12.50" aynı tutardır (Validator price kuralından geçmiş değer). */
    private static function toPrice(mixed $value): float
    {
        return round((float)str_replace(',', '.', trim((string)$value)), 2);
    }

    /** Türkçe kurallarla küçük harfe çevirir (I → ı, İ → i). */
    private static function foldCase(string $text): string
    {
        return mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], trim($text)), 'UTF-8');
    }
}

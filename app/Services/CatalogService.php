<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Actor;
use App\Helpers\Validator;
use App\Models\Category;
use App\Models\Store;
use App\Models\University;
use App\Repositories\RecordInUse;
use Throwable;

/**
 * Kategori, üniversite ve kırtasiye tanımlarının eklenmesi, düzenlenmesi ve silinmesi (K10).
 * Yetkinin tek kontrol noktası burasıdır: Actor::canManageCatalog (rolün 'catalog' yetkisi,
 * yalnızca Genel Admin). Web rotaları ve API uçları bu servisi çağırır.
 * Ürün kataloğu ayrı servistedir: ProductCatalogService.
 */
final class CatalogService
{
    public const FORBIDDEN = 'Kategori, üniversite ve kırtasiye tanımlarını yalnızca Genel Admin değiştirebilir.';
    private const CATEGORY_TAKEN = 'Bu adla bir kategori zaten var.';
    private const TAX_NUMBER_TAKEN = 'Bu vergi numarası başka bir kırtasiyede kayıtlı.';
    private const INVALID = 'Lütfen işaretli alanları düzeltin.';
    private const TIME_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(
        private readonly Category $categories = new Category(),
        private readonly University $universities = new University(),
        private readonly Store $stores = new Store()
    ) {
    }

    /** @return array<string, mixed> oluşturulan kategori */
    public function createCategory(?Actor $actor, array $input): array
    {
        $this->authorize($actor);
        $name = $this->validCategoryName($input, null);
        $id = $this->write(fn (): int => $this->categories->create($name));

        return $this->listedCategory($id) ?? ['id' => $id, 'name' => $name];
    }

    /** @return array<string, mixed> güncellenen kategori */
    public function updateCategory(?Actor $actor, int $id, array $input): array
    {
        $this->authorize($actor);
        $this->requireExisting($this->categories->find($id), 'Kategori bulunamadı.');
        $name = $this->validCategoryName($input, $id);

        $updated = $this->requireExisting($this->write(fn (): ?array => $this->categories->update($id, $name)), 'Kategori bulunamadı.');

        return $this->listedCategory($id) ?? $updated;
    }

    /** Kategori, liste ucundaki biçimiyle (product_count dahil); yoksa null. */
    private function listedCategory(int $id): ?array
    {
        foreach ($this->categories->getAll() as $category) {
            if ((int)$category['id'] === $id) {
                return $category;
            }
        }
        return null;
    }

    /** @return array<string, mixed> oluşturulan üniversite */
    public function createUniversity(?Actor $actor, array $input): array
    {
        $this->authorize($actor);
        $data = $this->validUniversity($input);

        return $this->write(fn (): array => $this->universities->create($data));
    }

    /** @return array<string, mixed> güncellenen üniversite */
    public function updateUniversity(?Actor $actor, int $id, array $input): array
    {
        $this->authorize($actor);
        $this->requireExisting($this->universities->find($id), 'Üniversite bulunamadı.');
        $data = $this->validUniversity($input);

        return $this->requireExisting($this->write(fn (): ?array => $this->universities->update($id, $data)), 'Üniversite bulunamadı.');
    }

    /** @return array<string, mixed> oluşturulan kırtasiye */
    public function createStore(?Actor $actor, array $input): array
    {
        $this->authorize($actor);
        $data = $this->validStore($input, null);
        $created = $this->write(fn (): array => $this->stores->create($data));

        return $this->stores->find((int)$created['id']) ?? $created;
    }

    /** @return array<string, mixed> güncellenen kırtasiye */
    public function updateStore(?Actor $actor, int $id, array $input): array
    {
        $this->authorize($actor);
        $this->requireExisting($this->stores->find($id), 'Kırtasiye bulunamadı.');
        $data = $this->validStore($input, $id);

        return $this->requireExisting($this->write(fn (): ?array => $this->stores->update($id, $data)), 'Kırtasiye bulunamadı.');
    }

    /** Ürünü olan kategori silinmez (409). */
    public function deleteCategory(?Actor $actor, int $id): void
    {
        $this->authorize($actor);
        $this->requireExisting($this->categories->find($id), 'Kategori bulunamadı.');
        $this->deleteUnlessInUse(
            fn () => $this->categories->delete($id),
            'Bu kategoride ürün var. Önce ürünleri başka bir kategoriye taşıyın.'
        );
    }

    /** Kırtasiyesi veya öğrencisi olan üniversite silinmez (409). */
    public function deleteUniversity(?Actor $actor, int $id): void
    {
        $this->authorize($actor);
        $this->requireExisting($this->universities->find($id), 'Üniversite bulunamadı.');
        $this->deleteUnlessInUse(
            fn () => $this->universities->delete($id),
            'Bu üniversiteye bağlı kırtasiye veya öğrenci var; üniversite silinemez.'
        );
    }

    /** Stoğu, siparişi veya yöneticisi olan kırtasiye silinmez (409); sipariş geçmişi korunur. */
    public function deleteStore(?Actor $actor, int $id): void
    {
        $this->authorize($actor);
        $this->requireExisting($this->stores->find($id), 'Kırtasiye bulunamadı.');
        $this->deleteUnlessInUse(
            fn () => $this->stores->delete($id),
            'Bu kırtasiyenin stok, sipariş veya yönetici kaydı var; kırtasiye silinemez.'
        );
    }

    /**
     * Silmeyi çalıştırır. Bağlı kayıt kontrolünü veritabanındaki yabancı anahtarlar yapar;
     * reddedilirse kullanıcıya nedeni 409 ile söylenir.
     *
     * @param callable(): void $delete
     */
    private function deleteUnlessInUse(callable $delete, string $inUseMessage): void
    {
        try {
            $delete();
        } catch (RecordInUse) {
            throw new CatalogRejected($inUseMessage, 409);
        }
    }

    private function authorize(?Actor $actor): void
    {
        if ($actor === null || !$actor->canManageCatalog()) {
            throw new CatalogRejected(self::FORBIDDEN, 403);
        }
    }

    private function validCategoryName(array $input, ?int $exceptId): string
    {
        $this->validate($input, ['name' => 'required|max:100'], ['name' => 'Kategori adı']);
        $name = trim((string)$input['name']);

        $key = self::foldCase($name);
        foreach ($this->categories->getAll() as $category) {
            if ((int)$category['id'] !== $exceptId && self::foldCase((string)$category['name']) === $key) {
                throw new CatalogRejected(self::CATEGORY_TAKEN, 409, ['name' => self::CATEGORY_TAKEN]);
            }
        }
        return $name;
    }

    /** @return array<string, mixed> */
    private function validUniversity(array $input): array
    {
        $this->validate($input, [
            'name'    => 'required|max:150',
            'city'    => 'required|max:60',
            'address' => 'max:255',
            'phone'   => 'max:30',
        ], ['name' => 'Üniversite adı', 'city' => 'İl', 'address' => 'Adres', 'phone' => 'Telefon']);

        return self::pick($input, ['name', 'city', 'address', 'phone']);
    }

    /** @return array<string, mixed> */
    private function validStore(array $input, ?int $exceptId): array
    {
        $this->validate($input, [
            'university_id' => 'required|int',
            'name'          => 'required|max:150',
            'address'       => 'max:255',
            'phone'         => 'max:30',
            'tax_number'    => 'max:20',
            'opens_at'      => 'max:5',
            'closes_at'     => 'max:5',
        ], [
            'university_id' => 'Üniversite', 'name' => 'Kırtasiye adı', 'address' => 'Adres', 'phone' => 'Telefon',
            'tax_number' => 'Vergi no', 'opens_at' => 'Açılış saati', 'closes_at' => 'Kapanış saati',
        ]);

        $errors = [];
        if ($this->universities->find((int)$input['university_id']) === null) {
            $errors['university_id'] = 'Seçilen üniversite bulunamadı.';
        }
        foreach (['opens_at' => 'Açılış saati', 'closes_at' => 'Kapanış saati'] as $field => $label) {
            $time = trim((string)($input[$field] ?? ''));
            if ($time !== '' && preg_match(self::TIME_PATTERN, $time) !== 1) {
                $errors[$field] = $label . ' SS:DD biçiminde olmalıdır (ör. 08:30).';
            }
        }
        if ($errors !== []) {
            throw new CatalogRejected(self::INVALID, 422, $errors);
        }

        $data = self::pick($input, ['university_id', 'name', 'address', 'phone', 'tax_number', 'opens_at', 'closes_at']);
        $taxNumber = trim((string)($data['tax_number'] ?? ''));
        if ($taxNumber !== '') {
            foreach ($this->stores->getAll() as $store) {
                if ((int)$store['id'] !== $exceptId && ($store['tax_number'] ?? null) === $taxNumber) {
                    throw new CatalogRejected(self::TAX_NUMBER_TAKEN, 409, ['tax_number' => self::TAX_NUMBER_TAKEN]);
                }
            }
        }
        return $data;
    }

    /**
     * @param array<string, string> $rules
     * @param array<string, string> $labels
     */
    private function validate(array $input, array $rules, array $labels): void
    {
        $validator = Validator::make($input, $rules, $labels);
        if ($validator->fails()) {
            throw new CatalogRejected(self::INVALID, 422, $validator->errors());
        }
    }

    /**
     * Yazma işlemini çalıştırır. Ön kontrolden sonra oluşan tekillik ihlalini (aynı anda iki istek)
     * 409'a çevirir. PostgREST yabancı anahtar hatasını da 409 ile verdiği için yalnızca koda
     * bakılmaz; kısıt adı mesajdan okunur. Diğer hatalar olduğu gibi fırlatılır.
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
            if ((int)$e->getCode() === 409 && str_contains($message, 'kategori_kategori_adi_key')) {
                throw new CatalogRejected(self::CATEGORY_TAKEN, 409, ['name' => self::CATEGORY_TAKEN]);
            }
            if ((int)$e->getCode() === 409 && str_contains($message, 'kirtasiye_vergi_no_key')) {
                throw new CatalogRejected(self::TAX_NUMBER_TAKEN, 409, ['tax_number' => self::TAX_NUMBER_TAKEN]);
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>
     */
    private function requireExisting(?array $row, string $message): array
    {
        if ($row === null) {
            throw new CatalogRejected($message, 404);
        }
        return $row;
    }

    /** Türkçe kurallarla küçük harfe çevirir (I → ı, İ → i); mb_strtolower tek başına I'yı i yapar. */
    private static function foldCase(string $text): string
    {
        return mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $text), 'UTF-8');
    }

    /**
     * Girdiden yalnızca bilinen alanları alır (doğrulamadan geçtikleri için hepsi metindir).
     *
     * @param list<string> $fields
     * @return array<string, string|null>
     */
    private static function pick(array $input, array $fields): array
    {
        $data = [];
        foreach ($fields as $field) {
            $data[$field] = isset($input[$field]) ? (string)$input[$field] : null;
        }
        return $data;
    }
}

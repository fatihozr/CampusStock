<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\App;
use App\Helpers\Actor;
use App\Helpers\Validator;
use App\Models\StockMovement;
use App\Repositories\StockMovementFilter;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Stok hareketi listesi: süzme ve sayfalama. Web sayfası (/products/movements) ve
 * API (GET /api/v1/stock-movements) aynı kuralları buradan alır.
 * Genel Admin bütün kırtasiyeleri (isterse birini), KAdmin yalnızca atandığı kırtasiyeyi görür.
 */
final class StockMovementService
{
    public const PER_PAGE = 25;

    public function __construct(
        private readonly StockMovement $movements = new StockMovement(),
        private readonly StoreAccessService $access = new StoreAccessService(),
    ) {
    }

    /**
     * @param array<string, mixed> $input store_id, product_id, movement (in|out|tür) ya da direction (in|out) ve type,
     *                                    from, to (YYYY-AA-GG), page
     * @return array{movements: list<array<string, mixed>>, filters: array{store_id: ?int, product_id: ?int, direction: ?string, type: ?string, from: ?string, to: ?string},
     *               page: int, per_page: int, total: int, page_count: int}
     * @throws \DomainException 403 rol veya kırtasiye yetkisi yoksa
     * @throws InvalidFilter 422 süzgeç geçersizse
     */
    public function search(Actor $actor, array $input): array
    {
        $validator = Validator::make($input, [
            'store_id'   => 'int',
            'product_id' => 'int',
            'page'       => 'int',
        ], ['store_id' => 'Kırtasiye', 'product_id' => 'Ürün', 'page' => 'Sayfa']);
        $errors = $validator->errors();

        $input = self::expandMovement($input, $errors);
        $direction = self::text($input, 'direction');
        if ($direction !== null && !in_array($direction, [StockMovementFilter::DIRECTION_IN, StockMovementFilter::DIRECTION_OUT], true)) {
            $errors['direction'] = 'Yön giriş (in) veya çıkış (out) olmalıdır.';
        }
        $type = self::text($input, 'type');
        if ($type !== null && !in_array($type, StockMovement::TYPES, true)) {
            $errors['type'] = 'Hareket türü şunlardan biri olmalıdır: ' . implode(', ', StockMovement::TYPES) . '.';
        }
        $from = self::day($input, 'from', 'Başlangıç tarihi', $errors);
        $to = self::day($input, 'to', 'Bitiş tarihi', $errors);
        if ($from !== null && $to !== null && $from > $to) {
            $errors['to'] = 'Bitiş tarihi başlangıç tarihinden önce olamaz.';
        }
        if ($errors !== []) {
            throw new InvalidFilter($errors);
        }

        // Yetki: KAdmin başka kırtasiye isterse 403; istemezse kendi kırtasiyesi seçilir.
        $requestedStoreId = self::text($input, 'store_id') !== null ? (int)$input['store_id'] : null;
        $storeId = $this->access->managedStoreId($actor, $requestedStoreId);
        $productId = self::text($input, 'product_id') !== null ? (int)$input['product_id'] : null;
        $page = self::text($input, 'page') !== null ? (int)$input['page'] : 1;

        $filter = new StockMovementFilter($storeId, $productId, $direction, $type, $from, $to?->modify('+1 day'));
        $result = $this->movements->findPage($filter, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        // Son sayfadan ötesi istenirse (ör. eski bağlantı, elle yazılan adres) son sayfa gösterilir.
        $lastPage = max(1, (int)ceil($result['total'] / self::PER_PAGE));
        if ($page > $lastPage) {
            $page = $lastPage;
            $result = $this->movements->findPage($filter, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        }

        return [
            'movements'  => $result['rows'],
            'filters'    => [
                'store_id'   => $storeId,
                'product_id' => $productId,
                'direction'  => $direction,
                'type'       => $type,
                'from'       => $from?->format('Y-m-d'),
                'to'         => $to?->format('Y-m-d'),
            ],
            'page'       => $page,
            'per_page'   => self::PER_PAGE,
            'total'      => $result['total'],
            'page_count' => $lastPage,
        ];
    }

    /**
     * Paneldeki tek "Hareket" seçimi (movement): "in" / "out" bütün girişler / çıkışlar, ya da bir hareket
     * türü (Giriş, Satış...). Yön ve tür ayrı ayrı da gönderilebilir (API, sayfalama bağlantıları);
     * ayrı alan da verilmişse movement onun üzerine yazmaz.
     *
     * @param array<string, mixed> $input
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private static function expandMovement(array $input, array &$errors): array
    {
        $movement = self::text($input, 'movement');
        unset($input['movement']);
        if ($movement === null) {
            return $input;
        }
        if (in_array($movement, [StockMovementFilter::DIRECTION_IN, StockMovementFilter::DIRECTION_OUT], true)) {
            $input['direction'] ??= $movement;
        } elseif (in_array($movement, StockMovement::TYPES, true)) {
            $input['type'] ??= $movement;
        } else {
            $errors['movement'] = 'Hareket, tüm girişler, tüm çıkışlar veya şu türlerden biri olmalıdır: ' . implode(', ', StockMovement::TYPES) . '.';
        }
        return $input;
    }

    /** Boş olmayan metin değeri; yoksa veya metin değilse null (dizi Validator'da reddedilir). */
    private static function text(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;
        return is_string($value) && trim($value) !== '' ? trim($value) : (is_int($value) ? (string)$value : null);
    }

    /**
     * YYYY-AA-GG tarihini İstanbul saatiyle gün başına çevirir; takvimde olmayan tarih hata ekler.
     *
     * @param array<string, string> $errors
     */
    private static function day(array $input, string $key, string $label, array &$errors): ?DateTimeImmutable
    {
        $raw = $input[$key] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        $text = is_string($raw) ? trim($raw) : '';
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone(App::TIMEZONE));
        if ($day === false || $day->format('Y-m-d') !== $text) {
            $errors[$key] = $label . ' YYYY-AA-GG biçiminde geçerli bir tarih olmalıdır.';
            return null;
        }
        return $day;
    }
}

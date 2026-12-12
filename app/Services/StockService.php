<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Actor;
use App\Models\Product;
use DomainException;

/**
 * Panelin ürün ve stok ekranı: liste süzme, özet sayılar ve elle stok giriş/çıkışı (Admin Hareket).
 * Stok miktarı yalnızca Product::adjustStock ile, yani stok_hareket kaydıyla değişir.
 * DomainException mesajları kullanıcıya gösterilebilir; 403 kodu yetki reddidir.
 */
final class StockService
{
    public const TAB_ALL = 'all';
    public const TAB_CRITICAL = 'critical';
    public const TAB_OUT_OF_STOCK = 'out_of_stock';

    public function __construct(private readonly Product $products = new Product())
    {
    }

    /**
     * @param int|null $storeId null: tüm kırtasiyeler (Genel Admin)
     * @return array{products: array, totalProductCount: int, outOfStockCount: int, totalQuantity: float, inventoryValue: float}
     */
    public function overview(?int $storeId, string $search, string $categoryId, string $tab): array
    {
        $storeFilters = $storeId !== null ? ['store_id' => $storeId] : [];
        $allProducts = $this->products->getAll($storeFilters);

        $filters = $storeFilters;
        if ($search !== '') {
            $filters['search'] = $search;
        }
        if ($categoryId !== '') {
            $filters['category_id'] = (int)$categoryId;
        }
        if ($tab === self::TAB_CRITICAL) {
            $filters['low_stock'] = true;
        }

        $products = $this->products->getAll($filters);
        if ($tab === self::TAB_OUT_OF_STOCK) {
            $products = array_values(array_filter($products, [self::class, 'isOutOfStock']));
        }

        return [
            'products'          => $products,
            'totalProductCount' => count($allProducts),
            'outOfStockCount'   => count(array_filter($allProducts, [self::class, 'isOutOfStock'])),
            'totalQuantity'     => array_sum(array_map(fn (array $p): float => (float)($p['current_stock'] ?? 0), $allProducts)),
            'inventoryValue'    => $this->products->getInventoryValue($storeId),
        ];
    }

    /**
     * Elle stok girişi ($sign = 1) veya çıkışı ($sign = -1). Yalnızca kırtasiyeye atanmış KAdmin yapar
     * (Actor::canAdjustStock); hareketi yapan yöneticinin kimliği kaydedilir.
     */
    public function recordManualMovement(?Actor $actor, ?int $storeId, int $productId, string $quantity, int $sign, string $notes): void
    {
        if ($actor === null || !$actor->canAdjustStock($storeId)) {
            throw new DomainException('Stok giriş/çıkışını yalnızca kırtasiyeye atanmış yönetici (KAdmin) yapabilir.', 403);
        }
        // Stok miktarı tam sayıdır; 2.5 gibi bir değer yuvarlanıp sessizce değişmesin diye reddedilir.
        $amount = filter_var(trim($quantity), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($amount === false) {
            throw new DomainException('Miktar 1 veya daha büyük bir tam sayı olmalıdır.');
        }
        $product = $productId > 0 ? $this->products->find($productId, $storeId) : null;
        if ($product === null) {
            throw new DomainException('Bu ürün seçili kırtasiyede bulunamadı.');
        }
        $available = (float)($product['current_stock'] ?? 0);
        if ($sign < 0 && $amount > $available) {
            throw new DomainException('Yetersiz stok: ' . (string)($product['name'] ?? '') . ' için mevcut stok ' . (int)$available . '.');
        }

        $type = $sign > 0 ? 'purchase' : 'sale';
        $this->products->adjustStock($productId, ($sign > 0 ? 1 : -1) * $amount, $type, 'manual', null, $notes, $actor->id, $storeId);
    }

    private static function isOutOfStock(array $product): bool
    {
        // Hiçbir kırtasiyede satılmayan katalog ürünü "stokta olmayan" sayılmaz.
        return $product['store_id'] !== null && (float)($product['current_stock'] ?? 0) <= 0;
    }
}

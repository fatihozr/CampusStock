<?php

declare(strict_types=1);

namespace App\Models;

use App\Repositories\CartRepository;
use App\Repositories\Repositories;
use DomainException;
use RuntimeException;

/**
 * Öğrenci sepeti: öğrenci başına tek sepet, sunucuda tutulur. Satırlar kırtasiye × ürün adedidir;
 * sepet kırtasiyeye göre gruplanarak okunur. Fiyat ve stok her okumada kırtasiyenin güncel stok
 * satırından gelir. Veri erişimi CartRepository'dedir.
 * Ürün satışta değilse veya stok yetmiyorsa DomainException (422) fırlatılır; mesajı kullanıcıya gösterilebilir.
 */
final class Cart
{
    private Product $productModel;
    private CartRepository $repository;

    public function __construct(?CartRepository $repository = null, ?Product $productModel = null)
    {
        $this->repository = $repository ?? Repositories::carts();
        $this->productModel = $productModel ?? new Product();
    }

    /**
     * Sepetin tamamı, kırtasiyeye göre gruplu (kırtasiye kimliğine göre artan).
     *
     * @return array{cart_id: int|null, groups: array<int, array{store_id: int, items: array<int, array>, total: float, quantity: int}>}
     */
    public function getAll(int|string $userId): array
    {
        $cart = $this->repository->findAll($this->normalizeUserId($userId));
        $groups = [];
        foreach ($cart['quantities'] as $storeId => $quantities) {
            $groups[(int)$storeId] = ['store_id' => (int)$storeId] + $this->formatCartItems($quantities, (int)$storeId);
        }
        return ['cart_id' => $cart['cart_id'], 'groups' => $groups];
    }

    /**
     * Sepetin tek kırtasiyeye ait kısmı.
     *
     * @return array{items: array<int, array>, total: float, quantity: int}
     */
    public function getForStore(int|string $userId, int $storeId): array
    {
        if ($storeId <= 0) {
            throw new RuntimeException('Geçerli bir kırtasiye seçilmelidir.');
        }
        $quantities = $this->repository->findAll($this->normalizeUserId($userId))['quantities'][$storeId] ?? [];
        return $this->formatCartItems($quantities, $storeId);
    }

    public function addItem(int|string $userId, int $storeId, int $productId, int $quantity): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0 || $productId <= 0 || $quantity <= 0) {
            throw new RuntimeException('Sepete eklenecek ürün ve miktar geçerli olmalıdır.');
        }

        $product = $this->requireAvailableProduct($productId, $storeId);
        $current = $this->repository->findAll($userId)['quantities'][$storeId][$productId] ?? 0;
        $newQuantity = $current + $quantity;
        $this->assertStockAvailable($product, $newQuantity);

        $this->repository->setQuantity($userId, $storeId, $productId, $newQuantity);
    }

    public function setQuantity(int|string $userId, int $storeId, int $productId, int $quantity): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0 || $productId <= 0 || $quantity < 0) {
            throw new RuntimeException('Sepet miktarı geçersiz.');
        }

        if ($quantity === 0) {
            $this->removeItem($userId, $storeId, $productId);
            return;
        }

        $product = $this->requireAvailableProduct($productId, $storeId);
        $this->assertStockAvailable($product, $quantity);

        $this->repository->setQuantity($userId, $storeId, $productId, $quantity);
    }

    public function removeItem(int|string $userId, int $storeId, int $productId): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0 || $productId <= 0) {
            throw new RuntimeException('Sepetten çıkarılacak ürün geçersiz.');
        }

        $this->repository->removeItem($userId, $storeId, $productId);
    }

    /**
     * @param array<int, int> $quantities ürün kimliği => adet
     * @return array{items: array<int, array>, total: float, quantity: int}
     */
    private function formatCartItems(array $quantities, int $storeId): array
    {
        $products = [];
        foreach ($this->productModel->getAll(['store_id' => $storeId]) as $product) {
            $products[(int)$product['id']] = $product;
        }

        $items = [];
        $total = 0.0;
        $totalQuantity = 0;
        foreach ($quantities as $productId => $quantity) {
            $productId = (int)$productId;
            $quantity = (int)$quantity;
            if ($productId <= 0 || $quantity <= 0) {
                continue;
            }

            $product = $products[$productId] ?? null;
            $price = (float)($product['sale_price'] ?? 0);
            $lineTotal = round($price * $quantity, 2);
            $items[$productId] = [
                'id'            => $productId,
                'store_id'      => $storeId,
                'name'          => $product['name'] ?? null,
                'category_name' => $product['category_name'] ?? null,
                'image_url'     => $product['image_url'] ?? '',
                'sale_price'    => $price,
                'current_stock' => (int)floor((float)($product['current_stock'] ?? 0)),
                'quantity'      => $quantity,
                'line_total'    => $lineTotal,
                'available'     => $product !== null,
            ];
            $total += $lineTotal;
            $totalQuantity += $quantity;
        }

        return [
            'items'    => $items,
            'total'    => round($total, 2),
            'quantity' => $totalQuantity,
        ];
    }

    private function requireAvailableProduct(int $productId, int $storeId): array
    {
        $product = $this->productModel->find($productId, $storeId);
        if (!$product) {
            throw new DomainException('Ürün bu kırtasiyede bulunamadı veya satışta değil.', 422);
        }
        return $product;
    }

    private function assertStockAvailable(array $product, int $quantity): void
    {
        $stock = (int)floor((float)($product['current_stock'] ?? 0));
        if ($quantity > $stock) {
            throw new DomainException("Yetersiz stok: {$product['name']} için en fazla {$stock} adet eklenebilir.", 422);
        }
    }

    private function normalizeUserId(int|string $userId): string
    {
        $userId = trim((string)$userId);
        if ($userId === '') {
            throw new RuntimeException('Oturum açmış öğrenci bulunamadı.');
        }
        return $userId;
    }
}

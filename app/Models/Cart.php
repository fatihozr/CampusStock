<?php

declare(strict_types=1);

namespace App\Models;

use App\Repositories\CartRepository;
use App\Repositories\Repositories;
use RuntimeException;

/**
 * Öğrenci sepeti: kırtasiye başına ayrı, sunucuda tutulur. Fiyat ve stok her okumada
 * kırtasiyenin güncel stok satırından gelir. Veri erişimi CartRepository'dedir.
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

    public function getForStore(int|string $userId, int $storeId): array
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0) {
            throw new RuntimeException('Geçerli bir kırtasiye seçilmelidir.');
        }

        $cart = $this->repository->find($userId, $storeId);
        return $this->formatCartItems($cart['quantities'], $storeId, $cart['cart_id']);
    }

    public function addItem(int|string $userId, int $storeId, int $productId, int $quantity): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0 || $productId <= 0 || $quantity <= 0) {
            throw new RuntimeException('Sepete eklenecek ürün ve miktar geçerli olmalıdır.');
        }

        $product = $this->requireAvailableProduct($productId, $storeId);
        $current = $this->repository->find($userId, $storeId)['quantities'][$productId] ?? 0;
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

    public function clearStore(int|string $userId, int $storeId): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0) {
            throw new RuntimeException('Geçerli bir kırtasiye seçilmelidir.');
        }

        $this->repository->clear($userId, $storeId);
    }

    /** @param array<int, int> $quantities */
    private function formatCartItems(array $quantities, int $storeId, ?int $cartId): array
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
                'name'          => $product['name'] ?? ('Ürün #' . $productId),
                'category_name' => $product['category_name'] ?? '',
                'image_url'     => $product['image_url'] ?? '',
                'sale_price'    => $price,
                'current_stock' => (int)floor((float)($product['current_stock'] ?? 0)),
                'quantity'      => $quantity,
                'line_total'    => $lineTotal,
                'available'     => $product !== null && ($product['status'] ?? 'active') === 'active',
            ];
            $total += $lineTotal;
            $totalQuantity += $quantity;
        }

        return [
            'cart_id'  => $cartId,
            'items'    => $items,
            'total'    => round($total, 2),
            'quantity' => $totalQuantity,
        ];
    }

    private function requireAvailableProduct(int $productId, int $storeId): array
    {
        $product = $this->productModel->find($productId, $storeId);
        if (!$product || ($product['status'] ?? 'active') !== 'active') {
            throw new RuntimeException('Ürün bu kırtasiyede bulunamadı veya satışta değil.');
        }
        return $product;
    }

    private function assertStockAvailable(array $product, int $quantity): void
    {
        $stock = (int)floor((float)($product['current_stock'] ?? 0));
        if ($quantity > $stock) {
            throw new RuntimeException("Yetersiz stok: {$product['name']} için en fazla {$stock} adet eklenebilir.");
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

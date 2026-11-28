<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\SupabaseClient;
use RuntimeException;

final class Cart
{
    private Product $productModel;

    public function __construct()
    {
        $this->productModel = new Product();
    }

    public function getForStore(int|string $userId, int $storeId): array
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0) {
            throw new RuntimeException('Geçerli bir kırtasiye seçilmelidir.');
        }

        if (!SupabaseClient::isEnabled()) {
            $cart = $this->getMockCart($userId, $storeId);
            return $this->formatCartItems($cart, $storeId, null);
        }

        $cartRow = $this->findStoreCart($userId, $storeId);
        if ($cartRow === null) {
            return ['cart_id' => null, 'items' => [], 'total' => 0.0, 'quantity' => 0];
        }

        $cartId = (int)$cartRow['sepet_id'];
        $lines = SupabaseClient::getInstance()->select('sepet_urun', [
            'select'       => 'urun_id,adet',
            'kullanici_id' => 'eq.' . $userId,
            'sepet_id'     => 'eq.' . $cartId,
            'kirtasiye_id' => 'eq.' . $storeId,
            'limit'        => 1000,
        ], false);

        $quantities = [];
        foreach ($lines as $line) {
            $productId = (int)($line['urun_id'] ?? 0);
            $quantity = (int)($line['adet'] ?? 0);
            if ($productId > 0 && $quantity > 0) {
                $quantities[$productId] = $quantity;
            }
        }

        return $this->formatCartItems($quantities, $storeId, $cartId);
    }

    public function addItem(int|string $userId, int $storeId, int $productId, int $quantity): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0 || $productId <= 0 || $quantity <= 0) {
            throw new RuntimeException('Sepete eklenecek ürün ve miktar geçerli olmalıdır.');
        }

        $product = $this->requireAvailableProduct($productId, $storeId);
        $cart = $this->getForStore($userId, $storeId);
        $newQuantity = (int)($cart['items'][$productId]['quantity'] ?? 0) + $quantity;
        $this->assertStockAvailable($product, $newQuantity);

        if (!SupabaseClient::isEnabled()) {
            $mockCart =& $this->getMockCart($userId, $storeId);
            $mockCart[$productId] = $newQuantity;
            return;
        }

        $cartRow = $this->getOrCreateStoreCart($userId, $storeId);
        $filters = $this->lineFilters($userId, (int)$cartRow['sepet_id'], $productId, $storeId);
        $supabase = SupabaseClient::getInstance();
        $existing = $supabase->findOne('sepet_urun', $filters, 'urun_id');

        if ($existing) {
            $supabase->update('sepet_urun', $filters, ['adet' => $newQuantity], false);
            return;
        }

        $supabase->insert('sepet_urun', [
            'kullanici_id' => $userId,
            'sepet_id'     => (int)$cartRow['sepet_id'],
            'urun_id'      => $productId,
            'kirtasiye_id' => $storeId,
            'adet'         => $newQuantity,
        ], false);
    }

    public function setQuantity(int|string $userId, int $storeId, int $productId, int $quantity): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0 || $productId <= 0 || $quantity < 0) {
            throw new RuntimeException('Sepet miktarı geçersiz.');
        }

        $cart = $this->getForStore($userId, $storeId);
        if ($quantity === 0) {
            $this->removeItem($userId, $storeId, $productId);
            return;
        }

        $product = $this->requireAvailableProduct($productId, $storeId);
        $this->assertStockAvailable($product, $quantity);

        if (!SupabaseClient::isEnabled()) {
            $mockCart =& $this->getMockCart($userId, $storeId);
            $mockCart[$productId] = $quantity;
            return;
        }

        $cartId = (int)($cart['cart_id'] ?? 0);
        if ($cartId <= 0) {
            throw new RuntimeException('Sepet bulunamadı. Lütfen sayfayı yenileyip tekrar deneyin.');
        }

        $filters = $this->lineFilters($userId, $cartId, $productId, $storeId);
        $supabase = SupabaseClient::getInstance();
        $existing = $supabase->findOne('sepet_urun', $filters, 'urun_id');
        if ($existing) {
            $supabase->update('sepet_urun', $filters, ['adet' => $quantity], false);
            return;
        }

        $supabase->insert('sepet_urun', [
            'kullanici_id' => $userId,
            'sepet_id'     => $cartId,
            'urun_id'      => $productId,
            'kirtasiye_id' => $storeId,
            'adet'         => $quantity,
        ], false);
    }

    public function removeItem(int|string $userId, int $storeId, int $productId): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0 || $productId <= 0) {
            throw new RuntimeException('Sepetten çıkarılacak ürün geçersiz.');
        }

        if (!SupabaseClient::isEnabled()) {
            $mockCart =& $this->getMockCart($userId, $storeId);
            unset($mockCart[$productId]);
            return;
        }

        $cartRow = $this->findStoreCart($userId, $storeId);
        if ($cartRow === null) {
            return;
        }

        SupabaseClient::getInstance()->delete(
            'sepet_urun',
            $this->lineFilters($userId, (int)$cartRow['sepet_id'], $productId, $storeId)
        );
    }

    public function clearStore(int|string $userId, int $storeId): void
    {
        $userId = $this->normalizeUserId($userId);
        if ($storeId <= 0) {
            throw new RuntimeException('Geçerli bir kırtasiye seçilmelidir.');
        }

        if (!SupabaseClient::isEnabled()) {
            $mockCart =& $this->getMockCart($userId, $storeId);
            $mockCart = [];
            return;
        }

        $cartRow = $this->findStoreCart($userId, $storeId);
        if ($cartRow === null) {
            return;
        }

        SupabaseClient::getInstance()->delete('sepet_urun', [
            'kullanici_id' => 'eq.' . $userId,
            'sepet_id'     => 'eq.' . (int)$cartRow['sepet_id'],
            'kirtasiye_id' => 'eq.' . $storeId,
        ]);
    }

    private function &getMockCart(string $userId, int $storeId): array
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        if (!isset($_SESSION['campus_mock_carts'][$userId][$storeId])) {
            $_SESSION['campus_mock_carts'][$userId][$storeId] = [];
        }

        return $_SESSION['campus_mock_carts'][$userId][$storeId];
    }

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

    private function findStoreCart(string $userId, int $storeId): ?array
    {
        $supabase = SupabaseClient::getInstance();
        $carts = $supabase->select('sepet', [
            'select'       => 'kullanici_id,sepet_id',
            'kullanici_id' => 'eq.' . $userId,
            'order'        => 'sepet_id.desc',
            'limit'        => 100,
        ], false);

        $emptyCart = null;
        foreach ($carts as $cart) {
            $cartId = (int)($cart['sepet_id'] ?? 0);
            if ($cartId <= 0) {
                continue;
            }

            $lines = $supabase->select('sepet_urun', [
                'select'       => 'kirtasiye_id',
                'kullanici_id' => 'eq.' . $userId,
                'sepet_id'     => 'eq.' . $cartId,
                'limit'        => 1000,
            ], false);

            if ($lines === []) {
                $emptyCart ??= $cart;
                continue;
            }

            foreach ($lines as $line) {
                if ((int)($line['kirtasiye_id'] ?? 0) === $storeId) {
                    return $cart;
                }
            }
        }

        return $emptyCart;
    }

    private function getOrCreateStoreCart(string $userId, int $storeId): array
    {
        $cart = $this->findStoreCart($userId, $storeId);
        if ($cart !== null) {
            return $cart;
        }

        $created = SupabaseClient::getInstance()->insert('sepet', [
            'kullanici_id'      => $userId,
            'olusturma_tarihi' => date('c'),
        ]);
        $cart = $created[0] ?? $created;
        if (!is_array($cart) || (int)($cart['sepet_id'] ?? 0) <= 0) {
            throw new RuntimeException('Supabase sepet kaydı oluşturulamadı.');
        }
        return $cart;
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

    private function lineFilters(string $userId, int $cartId, int $productId, int $storeId): array
    {
        return [
            'kullanici_id' => 'eq.' . $userId,
            'sepet_id'     => 'eq.' . $cartId,
            'urun_id'      => 'eq.' . $productId,
            'kirtasiye_id' => 'eq.' . $storeId,
        ];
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

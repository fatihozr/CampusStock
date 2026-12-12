<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\CartRepository;

/** Testler için bellek içi sepet: öğrenci × kırtasiye başına bir sepet. */
final class InMemoryCartRepository implements CartRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function find(string $userId, int $storeId): array
    {
        $cart = $this->findCart($userId, $storeId);
        return [
            'cart_id'    => $cart['id'] ?? null,
            'quantities' => array_filter($cart['lines'] ?? [], fn (int $q): bool => $q > 0),
        ];
    }

    public function setQuantity(string $userId, int $storeId, int $productId, int $quantity): void
    {
        $cart = $this->findCart($userId, $storeId);
        if ($cart === null) {
            $id = InMemoryData::nextId($this->db->carts);
            $this->db->carts[$id] = ['id' => $id, 'user_id' => $userId, 'store_id' => $storeId, 'lines' => []];
            $cart = $this->db->carts[$id];
        }
        $this->db->carts[$cart['id']]['lines'][$productId] = $quantity;
    }

    public function removeItem(string $userId, int $storeId, int $productId): void
    {
        $cart = $this->findCart($userId, $storeId);
        if ($cart !== null) {
            unset($this->db->carts[$cart['id']]['lines'][$productId]);
        }
    }

    public function clear(string $userId, int $storeId): void
    {
        $cart = $this->findCart($userId, $storeId);
        if ($cart !== null) {
            $this->db->carts[$cart['id']]['lines'] = [];
        }
    }

    private function findCart(string $userId, int $storeId): ?array
    {
        foreach ($this->db->carts as $cart) {
            if ($cart['user_id'] === $userId && $cart['store_id'] === $storeId) {
                return $cart;
            }
        }
        return null;
    }
}

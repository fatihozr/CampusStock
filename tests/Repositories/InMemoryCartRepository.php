<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\CartRepository;

/** Testler için bellek içi sepet: Supabase'deki gibi öğrenci başına tek sepet, satırlar kırtasiye × ürün. */
final class InMemoryCartRepository implements CartRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function findAll(string $userId): array
    {
        $cart = $this->findCart($userId);
        $quantities = [];
        foreach ($cart['lines'] ?? [] as $storeId => $lines) {
            $positive = array_filter($lines, fn (int $q): bool => $q > 0);
            if ($positive !== []) {
                ksort($positive);
                $quantities[$storeId] = $positive;
            }
        }
        ksort($quantities);
        return ['cart_id' => $cart['id'] ?? null, 'quantities' => $quantities];
    }

    public function setQuantity(string $userId, int $storeId, int $productId, int $quantity): void
    {
        $cart = $this->findCart($userId);
        if ($cart === null) {
            $id = InMemoryData::nextId($this->db->carts);
            $this->db->carts[$id] = ['id' => $id, 'user_id' => $userId, 'lines' => []];
            $cart = $this->db->carts[$id];
        }
        $this->db->carts[$cart['id']]['lines'][$storeId][$productId] = $quantity;
    }

    public function removeItem(string $userId, int $storeId, int $productId): void
    {
        $cart = $this->findCart($userId);
        if ($cart !== null) {
            unset($this->db->carts[$cart['id']]['lines'][$storeId][$productId]);
        }
    }

    private function findCart(string $userId): ?array
    {
        foreach ($this->db->carts as $cart) {
            if ($cart['user_id'] === $userId) {
                return $cart;
            }
        }
        return null;
    }
}

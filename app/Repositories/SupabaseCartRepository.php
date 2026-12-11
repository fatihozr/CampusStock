<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;
use RuntimeException;

/**
 * Sepet Supabase'de: sepet (kullanici_id, sepet_id) ve sepet_urun (kullanici_id, sepet_id,
 * urun_id, kirtasiye_id, adet). Bir sepetin satırları tek kırtasiyeye aittir; boş sepet
 * herhangi bir kırtasiye için yeniden kullanılır.
 */
final class SupabaseCartRepository implements CartRepository
{
    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function find(string $userId, int $storeId): array
    {
        $cartRow = $this->findStoreCart($userId, $storeId);
        if ($cartRow === null) {
            return ['cart_id' => null, 'quantities' => []];
        }

        $cartId = (int)$cartRow['sepet_id'];
        $lines = $this->client()->select('sepet_urun', [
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

        return ['cart_id' => $cartId, 'quantities' => $quantities];
    }

    public function setQuantity(string $userId, int $storeId, int $productId, int $quantity): void
    {
        $cartId = (int)$this->getOrCreateStoreCart($userId, $storeId)['sepet_id'];
        $filters = $this->lineFilters($userId, $cartId, $productId, $storeId);
        $sb = $this->client();

        if ($sb->findOne('sepet_urun', $filters, 'urun_id')) {
            $sb->update('sepet_urun', $filters, ['adet' => $quantity], false);
            return;
        }

        $sb->insert('sepet_urun', [
            'kullanici_id' => $userId,
            'sepet_id'     => $cartId,
            'urun_id'      => $productId,
            'kirtasiye_id' => $storeId,
            'adet'         => $quantity,
        ], false);
    }

    public function removeItem(string $userId, int $storeId, int $productId): void
    {
        $cartRow = $this->findStoreCart($userId, $storeId);
        if ($cartRow === null) {
            return;
        }

        $this->client()->delete(
            'sepet_urun',
            $this->lineFilters($userId, (int)$cartRow['sepet_id'], $productId, $storeId)
        );
    }

    public function clear(string $userId, int $storeId): void
    {
        $cartRow = $this->findStoreCart($userId, $storeId);
        if ($cartRow === null) {
            return;
        }

        $this->client()->delete('sepet_urun', [
            'kullanici_id' => 'eq.' . $userId,
            'sepet_id'     => 'eq.' . (int)$cartRow['sepet_id'],
            'kirtasiye_id' => 'eq.' . $storeId,
        ]);
    }

    /** Kırtasiyenin satırlarını taşıyan sepet; yoksa ilk boş sepet; o da yoksa null. */
    private function findStoreCart(string $userId, int $storeId): ?array
    {
        $sb = $this->client();
        $carts = $sb->select('sepet', [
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

            $lines = $sb->select('sepet_urun', [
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

        $created = $this->client()->insert('sepet', [
            'kullanici_id'     => $userId,
            'olusturma_tarihi' => date('c'),
        ]);
        $cart = $created[0] ?? $created;
        if (!is_array($cart) || (int)($cart['sepet_id'] ?? 0) <= 0) {
            throw new RuntimeException('Supabase sepet kaydı oluşturulamadı.');
        }
        return $cart;
    }

    /** @return array<string, string> */
    private function lineFilters(string $userId, int $cartId, int $productId, int $storeId): array
    {
        return [
            'kullanici_id' => 'eq.' . $userId,
            'sepet_id'     => 'eq.' . $cartId,
            'urun_id'      => 'eq.' . $productId,
            'kirtasiye_id' => 'eq.' . $storeId,
        ];
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

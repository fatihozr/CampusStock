<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseClient;
use RuntimeException;

/**
 * Sepet Supabase'de: sepet (kullanici_id, sepet_id; kullanici_id tekil) ve sepet_urun
 * (kullanici_id, sepet_id, urun_id, kirtasiye_id, adet). Öğrencinin tek sepeti vardır; farklı
 * kırtasiyelerin satırları aynı sepette kirtasiye_id ile ayrılır.
 */
final class SupabaseCartRepository implements CartRepository
{
    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function findAll(string $userId): array
    {
        $cartId = $this->findCartId($userId);
        if ($cartId === null) {
            return ['cart_id' => null, 'quantities' => []];
        }

        $lines = $this->client()->select('sepet_urun', [
            'select'       => 'urun_id,kirtasiye_id,adet',
            'kullanici_id' => 'eq.' . $userId,
            'sepet_id'     => 'eq.' . $cartId,
            'order'        => 'kirtasiye_id.asc,urun_id.asc',
            'limit'        => 1000,
        ], false);

        $quantities = [];
        foreach ($lines as $line) {
            $storeId = (int)($line['kirtasiye_id'] ?? 0);
            $productId = (int)($line['urun_id'] ?? 0);
            $quantity = (int)($line['adet'] ?? 0);
            if ($storeId > 0 && $productId > 0 && $quantity > 0) {
                $quantities[$storeId][$productId] = $quantity;
            }
        }

        return ['cart_id' => $cartId, 'quantities' => $quantities];
    }

    public function setQuantity(string $userId, int $storeId, int $productId, int $quantity): void
    {
        $cartId = $this->findCartId($userId) ?? $this->createCart($userId);
        $filters = $this->lineFilters($userId, $cartId, $productId, $storeId);
        $sb = $this->client();

        if ($sb->select('sepet_urun', array_merge($filters, ['select' => 'urun_id', 'limit' => 1]), false) !== []) {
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
        $cartId = $this->findCartId($userId);
        if ($cartId !== null) {
            $this->client()->delete('sepet_urun', $this->lineFilters($userId, $cartId, $productId, $storeId));
        }
    }

    private function findCartId(string $userId): ?int
    {
        $carts = $this->client()->select('sepet', [
            'select'       => 'sepet_id',
            'kullanici_id' => 'eq.' . $userId,
            'limit'        => 1,
        ], false);
        $cartId = (int)($carts[0]['sepet_id'] ?? 0);
        return $cartId > 0 ? $cartId : null;
    }

    private function createCart(string $userId): int
    {
        $created = $this->client()->insert('sepet', [
            'kullanici_id'     => $userId,
            'olusturma_tarihi' => date('c'),
        ]);
        $cart = $created[0] ?? $created;
        if (!is_array($cart) || (int)($cart['sepet_id'] ?? 0) <= 0) {
            throw new RuntimeException('Supabase sepet kaydı oluşturulamadı.');
        }
        return (int)$cart['sepet_id'];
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

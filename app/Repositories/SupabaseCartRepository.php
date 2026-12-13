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
    /**
     * Bulunan sepet kimlikleri (kullanıcı => sepet_id). Sepet bir kez açılınca değişmediği için aynı
     * istekte yazma ve ardından gelen okuma sepeti iki kez sorgulamaz.
     *
     * @var array<string, int>
     */
    private array $cartIds = [];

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

        // Satır varsa adedi değişir, yoksa eklenir: tek istek (birincil anahtar üzerinde upsert).
        // Önceden önce okunup sonra güncelleniyor ya da ekleniyordu (iki istek).
        $this->client()->upsert('sepet_urun', [
            'kullanici_id' => $userId,
            'sepet_id'     => $cartId,
            'urun_id'      => $productId,
            'kirtasiye_id' => $storeId,
            'adet'         => $quantity,
        ], 'kullanici_id,sepet_id,urun_id,kirtasiye_id', false);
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
        if (isset($this->cartIds[$userId])) {
            return $this->cartIds[$userId];
        }
        $carts = $this->client()->select('sepet', [
            'select'       => 'sepet_id',
            'kullanici_id' => 'eq.' . $userId,
            'limit'        => 1,
        ], false);
        $cartId = (int)($carts[0]['sepet_id'] ?? 0);
        if ($cartId <= 0) {
            return null;
        }
        return $this->cartIds[$userId] = $cartId;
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
        return $this->cartIds[$userId] = (int)$cart['sepet_id'];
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

<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Kırtasiye (kirtasiye) veri erişimi.
 *
 * Kırtasiye satırı: id, university_id, university_name, name, address, phone, tax_number,
 * opens_at, closes_at. Supabase'de boş olan alanlar (üniversite adı, adres, telefon, vergi no,
 * saatler) null döner.
 */
interface StoreRepository
{
    /** @return list<array<string, mixed>> id'ye göre artan; $universityId verilirse yalnızca o üniversitenin */
    public function findAll(?int $universityId = null): array;

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array;

    /**
     * @param array{university_id: int|null, name: string, address: string|null, phone: string|null, tax_number: string|null, opens_at: string|null, closes_at: string|null} $store
     * @return array<string, mixed> oluşturulan satır
     */
    public function create(array $store): array;

    /**
     * @param array{university_id: int|null, name: string, address: string|null, phone: string|null, tax_number: string|null, opens_at: string|null, closes_at: string|null} $store
     * @return array<string, mixed>|null güncellenen satır; kırtasiye yoksa null
     */
    public function update(int $id, array $store): ?array;

    /**
     * Kırtasiyeyi siler; satır yoksa hiçbir şey yapmaz.
     *
     * @throws RecordInUse stok, sipariş veya yönetici kaydı varsa (veritabanındaki yabancı anahtar silmeyi reddeder)
     */
    public function delete(int $id): void;
}

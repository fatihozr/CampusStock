<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Kırtasiye başvuruları. Şimdilik Supabase'de tablosu yok; uygulama
 * FileStoreApplicationRepository ile sunucudaki bir dosyada tutar. Tablo açılınca yalnızca
 * bu arayüzün Supabase uygulaması yazılır, servis ve ekranlar değişmez.
 *
 * Başvuru satırı: id, user_id, university_id, store_name, address, phone, tax_number,
 * opens_at, closes_at, status (StoreApplicationStatus değeri), rejection_reason, store_id
 * (onaydan sonra açılan kırtasiye), created_at, decided_at, decided_by.
 */
interface StoreApplicationRepository
{
    /** @return list<array<string, mixed>> en yeni başvuru önce */
    public function findAll(): array;

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array;

    /**
     * @param array<string, mixed> $application id ve created_at dışındaki alanlar
     * @return array<string, mixed> kaydedilen satır
     */
    public function create(array $application): array;

    /**
     * @param array<string, mixed> $changes değişen alanlar
     * @return array<string, mixed>|null güncel satır; başvuru yoksa null
     */
    public function update(int $id, array $changes): ?array;

    public function delete(int $id): bool;
}

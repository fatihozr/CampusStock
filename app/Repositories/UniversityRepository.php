<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Üniversite (universite) veri erişimi.
 *
 * Üniversite satırı: id, name, city, address, phone. Boş adres ve telefon null döner.
 */
interface UniversityRepository
{
    /** @return list<array<string, mixed>> id'ye göre artan */
    public function findAll(): array;

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array;

    /**
     * @param array{name: string, city: string, address: string|null, phone: string|null} $university
     * @return array<string, mixed> oluşturulan satır
     */
    public function create(array $university): array;

    /**
     * @param array{name: string, city: string, address: string|null, phone: string|null} $university
     * @return array<string, mixed>|null güncellenen satır; üniversite yoksa null
     */
    public function update(int $id, array $university): ?array;
}

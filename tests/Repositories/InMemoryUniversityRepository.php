<?php

declare(strict_types=1);

namespace Tests\Repositories;

use App\Repositories\UniversityRepository;

/** Testler için bellek içi üniversite verisi. */
final class InMemoryUniversityRepository implements UniversityRepository
{
    public function __construct(private InMemoryData $db)
    {
    }

    public function findAll(): array
    {
        return array_values(array_map([$this, 'formatRow'], $this->db->universities));
    }

    public function find(int $id): ?array
    {
        return isset($this->db->universities[$id]) ? $this->formatRow($this->db->universities[$id]) : null;
    }

    public function create(array $university): array
    {
        $id = InMemoryData::nextId($this->db->universities);
        $this->db->universities[$id] = ['id' => $id] + $university;
        return $this->formatRow($this->db->universities[$id]);
    }

    public function update(int $id, array $university): ?array
    {
        if (!isset($this->db->universities[$id])) {
            return null;
        }
        $this->db->universities[$id] = ['id' => $id] + $university;
        return $this->formatRow($this->db->universities[$id]);
    }

    /** @return array<string, mixed> */
    private function formatRow(array $u): array
    {
        return [
            'id'        => $u['id'],
            'name'      => $u['name'],
            'city'      => $u['city'],
            'address'   => $u['address'],
            'phone'     => $u['phone'],
        ];
    }
}

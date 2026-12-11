<?php

namespace App\Models;

use App\Repositories\Repositories;
use App\Services\MockDataService;
use App\Services\SupabaseClient;

class Category
{
    private const TABLE = 'categories';
    private const CATEGORY_CACHE_TTL = 300;
    private const PRODUCT_CACHE_TTL = 60;

    public function getAll(): array
    {
        if (!SupabaseClient::isEnabled()) {
            $cats = MockDataService::all(self::TABLE);
            $products = Repositories::products()->findAll();

            foreach ($cats as &$c) {
                $count = 0;
                foreach ($products as $p) {
                    if ((int)($p['category_id'] ?? 0) === (int)$c['id']) {
                        $count++;
                    }
                }
                $c['product_count'] = $count;
            }
            return $cats;
        }

        $sb = SupabaseClient::getInstance();
        $cats = $sb->select('kategori', [
            'select' => 'kategori_id,kategori_adi',
            'order'  => 'kategori_id.asc',
        ], true, self::CATEGORY_CACHE_TTL);
        $products = $sb->select(
            'urun',
            ['select' => 'urun_id,kategori_id'],
            true,
            self::PRODUCT_CACHE_TTL
        );

        $counts = [];
        foreach ($products as $p) {
            $cid = (int)($p['kategori_id'] ?? 0);
            $counts[$cid] = ($counts[$cid] ?? 0) + 1;
        }

        return array_map(function (array $c) use ($counts) {
            $id = (int)$c['kategori_id'];
            $name = trim((string)($c['kategori_adi'] ?? ''));
            return [
                'id'            => $id,
                'kategori_id'   => $id,
                'name'          => $name,
                'kategori_adi'  => $name,
                'slug'          => strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')),
                'description'   => '',
                'product_count' => $counts[$id] ?? 0,
            ];
        }, $cats);
    }

    public function find(int $id): ?array
    {
        if (!SupabaseClient::isEnabled()) {
            return MockDataService::find(self::TABLE, $id);
        }

        $c = SupabaseClient::getInstance()->findOne(
            'kategori',
            ['kategori_id' => 'eq.' . $id],
            '*',
            self::CATEGORY_CACHE_TTL
        );
        if (!$c) {
            return null;
        }
        $name = trim((string)($c['kategori_adi'] ?? ''));
        return [
            'id'           => (int)$c['kategori_id'],
            'kategori_id'  => (int)$c['kategori_id'],
            'name'         => $name,
            'kategori_adi' => $name,
            'slug'         => strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')),
            'description'  => '',
        ];
    }

    public function store(array $data): int
    {
        return $this->create($data);
    }

    public function create(array $data): int
    {
        $name = trim((string)($data['name'] ?? $data['kategori_adi'] ?? 'Yeni Kategori'));

        if (!SupabaseClient::isEnabled()) {
            $rows = MockDataService::all(self::TABLE);
            $newId = MockDataService::nextId(self::TABLE);

            $rows[] = [
                'id'            => $newId,
                'name'          => $name,
                'slug'          => strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name)),
                'description'   => trim($data['description'] ?? ''),
                'product_count' => 0
            ];

            MockDataService::saveAll(self::TABLE, $rows);
            return $newId;
        }

        $inserted = SupabaseClient::getInstance()->insert('kategori', [
            'kategori_adi' => $name,
        ]);
        $row = $inserted[0] ?? $inserted;
        return (int)($row['kategori_id'] ?? 0);
    }
}

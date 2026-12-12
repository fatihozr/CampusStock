<?php

declare(strict_types=1);

namespace App\Models;

class Role
{
    private array $roles = [
        [
            'id'          => 1,
            'slug'        => 'admin',
            'name'        => 'Genel Admin',
            'description' => 'Tüm üniversitelerin stok, hareket ve sipariş bilgilerini görüntüler; sipariş durumunu ve iade kararını yönetir; kategori, üniversite ve kırtasiye tanımlarını ekler ve düzenler.',
            'permissions' => ['dashboard', 'inventory', 'stocks', 'reports', 'users', 'order_management', 'catalog']
        ],
        [
            'id'          => 2,
            'slug'        => 'kadmin',
            'name'        => 'Kırtasiye Yöneticisi (KAdmin)',
            'description' => 'Atandığı kırtasiyelerin ürün ve sipariş bilgilerini görüntüler, stok giriş/çıkışı yapar, sipariş durumunu ve iade kararını yönetir.',
            'permissions' => ['dashboard', 'inventory', 'stocks', 'reports', 'order_management']
        ],
        [
            'id'          => 3,
            'slug'        => 'uye',
            'name'        => 'Üye (Öğrenci / Müşteri)',
            'description' => 'Kırtasiye ürünlerini görüntüler, sepete ekler, sipariş verir ve iade talebi oluşturur.',
            'permissions' => ['dashboard', 'shop', 'orders', 'profile']
        ]
    ];

    public function getAll(): array
    {
        return $this->roles;
    }

    public function find(int $id): ?array
    {
        foreach ($this->roles as $role) {
            if ($role['id'] === $id) {
                return $role;
            }
        }
        return null;
    }

    public function findBySlug(string $slug): ?array
    {
        $slug = strtolower($slug);
        foreach ($this->roles as $role) {
            if ($role['slug'] === $slug) {
                return $role;
            }
        }
        return null;
    }

    public static function getAvailableModules(): array
    {
        return [
            'dashboard' => 'Kontrol Paneli',
            'inventory' => 'Ürün & Stok Görüntüleme',
            'stocks'    => 'Stok Hareketleri & Siparişler',
            'reports'   => 'Raporlar',
            'users'     => 'Kullanıcı & Rol Yönetimi',
            'order_management' => 'Sipariş Durumu & İade Kararı',
            'catalog'   => 'Kategori, Üniversite & Kırtasiye Tanımları',
            'shop'      => 'Kampüs Kırtasiyeleri',
            'orders'    => 'Kendi Siparişleri',
            'profile'   => 'Profil'
        ];
    }
}

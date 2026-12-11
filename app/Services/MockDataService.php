<?php

declare(strict_types=1);

namespace App\Services;

/**
 * CampusStock Kırtasiye Mock Veri Servisi
 *
 * docs/er-diyagrami.drawio şemasıyla uyumlu varlıkları (Üniversite, Kırtasiye,
 * Kategori, Ürün, Stok Hareket, Sepet, Sipariş, Sipariş Detay, Ödeme, Kargo, İade, Kullanıcı)
 * session tabanlı kalıcı MOCK veri olarak yönetir.
 */
final class MockDataService
{
    // Şema değişince sürüm artırılır; eski oturumlardaki mock veri yeniden yüklenir.
    private const SESSION_KEY = 'campus_mock_db_v2';

    public static function init(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        if (!isset($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = self::getDefaultData();
        }
    }

    public static function reset(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
        $_SESSION[self::SESSION_KEY] = self::getDefaultData();
    }

    public static function all(string $table): array
    {
        self::init();
        return $_SESSION[self::SESSION_KEY][$table] ?? [];
    }

    public static function saveAll(string $table, array $rows): void
    {
        self::init();
        $_SESSION[self::SESSION_KEY][$table] = array_values($rows);
    }

    public static function find(string $table, int $id): ?array
    {
        foreach (self::all($table) as $row) {
            if ((int)($row['id'] ?? 0) === $id) {
                return $row;
            }
        }
        return null;
    }

    public static function nextId(string $table): int
    {
        $max = 0;
        foreach (self::all($table) as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id > $max) {
                $max = $id;
            }
        }
        return $max + 1;
    }

    private static function getDefaultData(): array
    {
        return [
        ];
    }
}

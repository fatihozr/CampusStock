<?php

declare(strict_types=1);

namespace App\Repositories;

use RuntimeException;

/**
 * GEÇİCİ: Kırtasiye başvuruları Supabase'de bir tablo açılana kadar sunucuda tek bir JSON
 * dosyasında tutulur (storage/applications/store-applications.json).
 *
 * - storage/ klasörü web'den sunulmaz (.htaccess ve router.php yalnızca public/ altını açar)
 *   ve dosya git'e girmez (.gitignore).
 * - Okuma ve yazma dosya kilidiyle (flock) yapılır; aynı anda gelen iki istek birbirinin
 *   kaydını silmez.
 * - Sunucu diski kalıcı değilse (ör. ücretsiz barındırma) başvurular yeniden başlatmada kaybolur.
 *   Bu yüzden kalıcı çözüm başvuru tablosudur.
 */
final class FileStoreApplicationRepository implements StoreApplicationRepository
{
    private string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? dirname(__DIR__, 2) . '/storage/applications/store-applications.json';
    }

    public function findAll(): array
    {
        $rows = array_values($this->withLock(LOCK_SH, fn (array $rows): array => [$rows, $rows])[0]);
        usort($rows, static fn (array $a, array $b): int => $b['id'] <=> $a['id']);
        return $rows;
    }

    public function find(int $id): ?array
    {
        return $this->withLock(LOCK_SH, fn (array $rows): array => [$rows, $rows[$id] ?? null])[1];
    }

    public function create(array $application): array
    {
        return $this->withLock(LOCK_EX, function (array $rows) use ($application): array {
            $id = $rows === [] ? 1 : max(array_keys($rows)) + 1;
            $row = ['id' => $id] + $application + ['created_at' => date('Y-m-d H:i:s')];
            $rows[$id] = $row;
            return [$rows, $row];
        })[1];
    }

    public function update(int $id, array $changes): ?array
    {
        return $this->withLock(LOCK_EX, function (array $rows) use ($id, $changes): array {
            if (!isset($rows[$id])) {
                return [$rows, null];
            }
            unset($changes['id']);
            $rows[$id] = array_merge($rows[$id], $changes);
            return [$rows, $rows[$id]];
        })[1];
    }

    public function delete(int $id): bool
    {
        return $this->withLock(LOCK_EX, function (array $rows) use ($id): array {
            $found = isset($rows[$id]);
            unset($rows[$id]);
            return [$rows, $found];
        })[1];
    }

    /**
     * Dosyayı kilitleyip okur, $work'ü çalıştırır; yazma kilidinde dönen satırları geri yazar.
     *
     * @param callable(array<int, array<string, mixed>>): array{0: array<int, array<string, mixed>>, 1: mixed} $work
     * @return array{0: array<int, array<string, mixed>>, 1: mixed}
     */
    private function withLock(int $lock, callable $work): array
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Başvuru klasörü oluşturulamadı.');
        }
        $handle = fopen($this->path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Başvuru dosyası açılamadı.');
        }
        try {
            if (!flock($handle, $lock)) {
                throw new RuntimeException('Başvuru dosyası kilitlenemedi.');
            }
            $json = stream_get_contents($handle);
            $decoded = $json !== false && $json !== '' ? json_decode($json, true) : [];
            $rows = [];
            foreach (is_array($decoded) ? $decoded : [] as $row) {
                if (is_array($row) && isset($row['id'])) {
                    $rows[(int)$row['id']] = $row;
                }
            }

            $result = $work($rows);

            if ($lock === LOCK_EX) {
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, (string)json_encode(array_values($result[0]), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                fflush($handle);
            }
            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

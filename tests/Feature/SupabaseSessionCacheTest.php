<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\SupabaseClient;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use Tests\TestCase;

/** Supabase okuma önbelleği oturumda tutulur; tablo bazında temizlenir, süresi dolan kayıt kullanılmaz. */
final class SupabaseSessionCacheTest extends TestCase
{
    private SupabaseClient $client;
    private string $cacheKey;

    /** @var array<string, string> */
    private array $cacheQuery = ['select' => 'universite_id,ad'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = SupabaseClient::getInstance();
        $this->client->clearCache();
        $queryBuilder = new ReflectionMethod(SupabaseClient::class, 'buildQueryString');
        $this->cacheKey = 'universite:' . hash('sha256', $queryBuilder->invoke($this->client, $this->cacheQuery));
    }

    protected function tearDown(): void
    {
        $this->client->clearCache();
        parent::tearDown();
    }

    private function putInSessionCache(int $expiresAt, string $name): void
    {
        $_SESSION['campusstock_supabase_select_cache'][$this->cacheKey] = [
            'expires_at' => $expiresAt,
            'data'       => [['universite_id' => 999, 'ad' => $name]],
        ];
    }

    #[TestDox('Sabit Supabase verisi oturum önbelleğinden okunur')]
    public function testReadsFromSessionCache(): void
    {
        $this->putInSessionCache(time() + 60, 'Önbellek Testi');
        $cachedUniversities = $this->client->select('universite', $this->cacheQuery, true, 60);
        $this->assertTrue(($cachedUniversities[0]['ad'] ?? '') === 'Önbellek Testi');
    }

    #[TestDox('Supabase önbelleği tablo bazında temizlenir')]
    public function testClearsCachePerTable(): void
    {
        $this->putInSessionCache(time() + 60, 'Önbellek Testi');
        $this->client->select('universite', $this->cacheQuery, true, 60);
        $this->client->clearCache('universite');
        $this->assertTrue(!isset($_SESSION['campusstock_supabase_select_cache'][$this->cacheKey]));
    }

    #[TestDox('Süresi dolan Supabase oturum verisi kullanılmaz')]
    public function testExpiredEntryIsIgnored(): void
    {
        $sessionCacheReader = new ReflectionMethod(SupabaseClient::class, 'getSessionCache');
        $this->putInSessionCache(time() - 1, 'Süresi Dolmuş');
        $this->assertTrue($sessionCacheReader->invoke($this->client, $this->cacheKey) === null);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/** Veritabanı yalnızca sunucudan erişilebilir: 014 betiği ve istemcinin kullandığı anahtar. */
final class DatabaseAccessTest extends TestCase
{
    #[TestDox('014: bütün public tablolarda RLS açılır, anon ve authenticated yetkileri geri alınır, politika yazılmaz')]
    public function testSql014ClosesPublicAccess(): void
    {
        $sql = self::source('database/supabase/014_enable_rls_revoke_public_access.sql');

        self::assertStringContainsString("format('alter table %s enable row level security', v_tablo.ad)", $sql);
        self::assertStringContainsString('revoke all on all tables in schema public from anon, authenticated;', $sql);
        self::assertStringContainsString('revoke all on all sequences in schema public from anon, authenticated;', $sql);
        self::assertStringNotContainsStringIgnoringCase('create policy', $sql);
        self::assertStringNotContainsStringIgnoringCase('from service_role', $sql);
    }

    #[TestDox('REST istekleri service key ile gider; anon key okunmaz (RLS politikasız açık kalabilir)')]
    public function testClientUsesOnlyServiceKey(): void
    {
        $client = self::source('app/Services/SupabaseClient.php');

        self::assertStringContainsString("App::get('SUPABASE_SERVICE_KEY'", $client);
        self::assertStringNotContainsString('SUPABASE_ANON_KEY', $client);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

/**
 * API girişinde kullanılan kimlik sunucusu (Supabase Auth). Testlerde sahte bir uygulama verilir.
 *
 * Oturum dizisi Supabase'in döndürdüğü biçimdedir: access_token, refresh_token, expires_in,
 * expires_at (unix saniye) ve user (en az id ve email).
 *
 * Kimlik bilgisi veya token reddedilirse yöntemler null döner; bağlantı ya da sunucu hatasında
 * istisna fırlatır.
 */
interface AuthServer
{
    /** @return array<string, mixed>|null */
    public function signInWithPassword(string $email, string $password): ?array;

    /** @return array<string, mixed>|null */
    public function refreshSession(string $refreshToken): ?array;

    /** @return array<string, mixed>|null token geçerliyse Auth kullanıcısı */
    public function getUser(string $accessToken): ?array;

    /** Token'ın oturumunu kapatır. Token zaten geçersizse sessizce döner. */
    public function signOut(string $accessToken): void;

    /**
     * Oturumun e-postasını değiştirir; Supabase yeni adrese doğrulama bağlantısı gönderir.
     * Adres kabul edilmezse (geçersiz ya da başka hesapta) false döner.
     */
    public function updateEmail(string $accessToken, string $newEmail): bool;
}

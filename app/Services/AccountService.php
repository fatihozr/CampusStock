<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\University;
use App\Models\User;
use DomainException;
use RuntimeException;

/**
 * Kullanıcının kendi hesabıyla ilgili işlemler: öğrencinin üniversite seçimi ve e-posta değişikliği.
 * DomainException mesajları kullanıcıya gösterilebilir; diğer istisnalar beklenmeyen hatadır.
 */
final class AccountService
{
    private ?AuthServer $authServer;

    public function __construct(
        private readonly User $users = new User(),
        private readonly University $universities = new University(),
        ?AuthServer $authServer = null,
    ) {
        $this->authServer = $authServer;
    }

    /**
     * Öğrencinin üniversitesini listedeki bir üniversiteyle değiştirir.
     *
     * @param array<string, mixed> $profile oturumdaki profil (profil satırı yoksa açmak için)
     */
    public function changeUniversity(string $userId, mixed $rawUniversityId, array $profile): int
    {
        $universityId = is_scalar($rawUniversityId)
            ? filter_var((string)$rawUniversityId, FILTER_VALIDATE_INT)
            : false;
        if ($universityId === false || $universityId <= 0) {
            throw new DomainException('Lütfen listeden geçerli bir üniversite seçin.');
        }

        $listed = array_filter(
            $this->universities->getAll(),
            fn (array $university): bool => (int)$university['id'] === $universityId
        );
        if ($listed === []) {
            throw new DomainException('Seçilen üniversite listede bulunamadı. Lütfen tekrar seçin.');
        }

        if (!$this->users->updateUniversity($userId, $universityId, $profile)) {
            throw new DomainException('Üniversite seçimi kaydedilemedi. Lütfen tekrar deneyin.');
        }

        return $universityId;
    }

    /**
     * Mevcut e-posta ve şifreyle yeniden doğrular, sonra Supabase Auth'tan e-posta değişikliği ister.
     * Supabase yeni adrese doğrulama bağlantısı gönderir; doğrulanana kadar eski adres geçerlidir.
     */
    public function requestEmailChange(string $userId, string $currentEmail, string $currentPassword, string $newEmail): void
    {
        $currentEmail = trim($currentEmail);
        $newEmail = trim($newEmail);
        if (
            $userId === ''
            || filter_var($currentEmail, FILTER_VALIDATE_EMAIL) === false
            || $currentPassword === ''
            || filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new DomainException('Mevcut e-posta, şifre ve geçerli yeni e-posta gereklidir.');
        }
        if (strcasecmp($currentEmail, $newEmail) === 0) {
            throw new DomainException('Yeni e-posta mevcut e-postadan farklı olmalıdır.');
        }

        $server = $this->authServer ??= BearerAuth::server();
        $session = $server->signInWithPassword($currentEmail, $currentPassword);
        if ($session === null) {
            throw new DomainException('Mevcut e-posta veya şifre doğrulanamadı.');
        }
        if ((string)($session['user']['id'] ?? '') !== $userId) {
            throw new DomainException('Girilen bilgiler oturum açmış kullanıcıya ait değil.');
        }

        $accessToken = (string)($session['access_token'] ?? '');
        if ($accessToken === '') {
            throw new RuntimeException('Supabase doğrulaması erişim belirteci döndürmedi.');
        }
        if (!$server->updateEmail($accessToken, $newEmail)) {
            throw new DomainException('Yeni e-posta adresi kullanılamıyor veya başka bir hesaba bağlı.');
        }
    }
}

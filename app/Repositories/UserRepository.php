<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Kullanıcılar: yöneticiler (Genel Admin, KAdmin) ve üyeler (öğrenciler). Kimlik doğrulama
 * Supabase Auth'tadır; profil satırları yonetici/genel_admin/kadmin ve kullanici tablolarında.
 */
interface UserRepository
{
    /** Kayıtta yazılan posta kodu, daha önce kayıtlı il/ilçeyle çelişirse create() bu mesajla 422 verir. */
    public const POSTAL_CODE_MISMATCH = 'Bu posta kodu girdiğiniz il ve ilçeyle eşleşmiyor.';

    /**
     * Yöneticiler: Genel Admin kaydı ve KAdmin olarak atandıkları kırtasiyeler (artan sırada).
     *
     * @return list<array{id: string, first_name: ?string, last_name: ?string, email: ?string,
     *     is_general_admin: bool, store_ids: list<int>}>
     */
    public function findManagers(): array;

    /**
     * Üyeler (öğrenciler), profil tablosundaki alanlarıyla.
     *
     * @return list<array{id: string, first_name: ?string, last_name: ?string, email: ?string, phone: ?string,
     *     city: ?string, district: ?string, neighborhood: ?string, street: ?string, zip_code: ?string, university_id: ?int}>
     */
    public function findMembers(): array;

    /**
     * Kimlik doğrulama: başarılıysa Auth kullanıcısını (en az id, email) döndürür, e-posta veya şifre
     * yanlışsa null. Auth hizmetine ulaşılamazsa istisna fırlatır (yanlış şifre sayılmaz).
     *
     * @return array<string, mixed>|null
     */
    public function signIn(string $email, string $password): ?array;

    /**
     * Auth hesabını ve rolüne göre profil satırlarını oluşturur, yeni kimliği döndürür.
     * Profil yazılamazsa Auth hesabı geri silinir. Üyede il/ilçe, posta kodu tablosunda (posta_kodu) tutulur;
     * posta kodu kayıtlı il/ilçeyle çelişirse Auth hesabı açılmadan DomainException(POSTAL_CODE_MISMATCH, 422) atılır.
     *
     * @param array{email: string, password: string, first_name: string, last_name: string, role_id: int,
     *     store_ids: list<int>, phone: string, city: string, district: string, neighborhood: string,
     *     street: string, zip_code: string, university_id: ?int} $user
     */
    public function create(array $user): string;

    /** E-posta herhangi bir üye veya yönetici profilinde kayıtlı mı (büyük/küçük harf duyarsız). */
    public function emailExists(string $email): bool;

    /** @param list<int>|null $storeIds KAdmin için yeni kırtasiye listesi; null ise atamalar değişmez. */
    public function updateManager(string $id, string $firstName, string $lastName, ?array $storeIds): bool;

    public function updateMember(string $id, string $firstName, string $lastName, string $phone): bool;

    public function setMemberUniversity(string $id, int $universityId): bool;

    /** Auth'da olup profili olmayan üye için profil satırı açar (varsa günceller). */
    public function createMemberProfile(string $id, string $firstName, string $lastName, string $email, int $universityId): bool;

    public function setPassword(string $id, string $password): void;

    /** Yöneticinin atandığı kırtasiyeler (her istekte güncel okunur). @return list<int> */
    public function managerStoreIds(string $id): array;

    public function delete(string $id, bool $isManager): void;

    /**
     * Öğrenciyi yeni bir kırtasiyenin yöneticisi yapar (onaylanan başvuru). Kırtasiye öğrencinin
     * üniversitesinde açılır; kırtasiye, yönetici ve atama tek işlemde yazılır. Öğrenci profili
     * silinmez (eski siparişleri için); yönetici olan hesap üye listelerinde görünmez.
     *
     * @param array{name: string, address: string, phone: string, tax_number: string, opens_at: string|null, closes_at: string|null} $store
     * @return int açılan kırtasiyenin kimliği
     * @throws \DomainException 404 öğrenci yok, 409 hesap zaten yönetici veya vergi no kullanımda
     */
    public function promoteToStoreManager(string $memberId, array $store): int;
}

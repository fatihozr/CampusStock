<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\SupabaseAuthServer;
use App\Services\SupabaseClient;
use Throwable;

/**
 * Kullanıcılar Supabase'de: Auth hesabı (auth.users) + profil satırları. Yöneticiler yonetici
 * (ad, soyad, email), genel_admin ve kadmin (yonetici_id × kirtasiye_id) tablolarında; üyeler
 * kullanici tablosunda (telefon, mahalle, sokak, zipcode, universite_id). Il ve ilçe posta kodunun
 * bağımlısıdır (3NF): posta_kodu tablosunda durur, kullanici.zipcode ona bağlıdır (019).
 */
final class SupabaseUserRepository implements UserRepository
{
    public function __construct(private ?SupabaseClient $client = null)
    {
    }

    public function findManagers(): array
    {
        $sb = $this->client();
        // Sayfalı okunur (1000 satır sınırı); aynı istekte tekrar okunursa istek içi önbellekten gelir.
        $managers = $sb->selectAllPages('yonetici', ['select' => '*', 'order' => 'yonetici_id.asc'], 0, true);
        $generalAdmins = $sb->selectAllPages('genel_admin', ['select' => 'yonetici_id', 'order' => 'yonetici_id.asc'], 0, true);
        $storeAdmins = $sb->selectAllPages('kadmin', ['select' => 'yonetici_id,kirtasiye_id', 'order' => 'yonetici_id.asc,kirtasiye_id.asc'], 0, true);

        $generalSet = [];
        foreach ($generalAdmins as $row) {
            $generalSet[(string)$row['yonetici_id']] = true;
        }

        $storeMap = [];
        foreach ($storeAdmins as $row) {
            $storeId = (int)($row['kirtasiye_id'] ?? 0);
            if ($storeId > 0) {
                $storeMap[(string)$row['yonetici_id']][] = $storeId;
            }
        }

        $rows = [];
        foreach ($managers as $m) {
            $id = (string)$m['yonetici_id'];
            $storeIds = array_values(array_unique($storeMap[$id] ?? []));
            sort($storeIds, SORT_NUMERIC);
            $rows[] = [
                'id'               => $id,
                'first_name'       => $m['ad'] ?? null,
                'last_name'        => $m['soyad'] ?? null,
                'email'            => $m['email'] ?? null,
                'is_general_admin' => isset($generalSet[$id]),
                'store_ids'        => $storeIds,
            ];
        }
        return $rows;
    }

    public function findMembers(): array
    {
        $rows = $this->client()->selectAllPages('kullanici', [
            'select' => 'kullanici_id,ad,soyad,email,telefon,mahalle,sokak,zipcode,universite_id,posta_kodu(il,ilce)',
            'order'  => 'kullanici_id.asc',
        ], 0, true);
        // Başvurusu onaylanıp KAdmin olan öğrencinin kullanici satırı eski siparişleri için kalır;
        // yonetici satırı olan hesap yalnızca yönetici olarak gösterilir.
        $managerIds = array_flip(array_map(
            static fn (array $m): string => (string)$m['yonetici_id'],
            $this->client()->selectAllPages('yonetici', ['select' => 'yonetici_id', 'order' => 'yonetici_id.asc'], 0, true)
        ));

        $members = [];
        foreach ($rows as $r) {
            if (isset($managerIds[(string)$r['kullanici_id']])) {
                continue;
            }
            $members[] = [
                'id'            => (string)$r['kullanici_id'],
                'first_name'    => $r['ad'] ?? null,
                'last_name'     => $r['soyad'] ?? null,
                'email'         => $r['email'] ?? null,
                'phone'         => $r['telefon'] ?? null,
                'city'          => self::postalPart($r, 'il'),
                'district'      => self::postalPart($r, 'ilce'),
                'neighborhood'  => $r['mahalle'] ?? null,
                'street'        => $r['sokak'] ?? null,
                'zip_code'      => $r['zipcode'] ?? null,
                'university_id' => isset($r['universite_id']) ? (int)$r['universite_id'] : null,
            ];
        }
        return $members;
    }

    public function signIn(string $email, string $password): ?array
    {
        try {
            $auth = $this->client()->authSignInWithPassword($email, $password);
        } catch (\RuntimeException $e) {
            // 400/401/422...: e-posta veya şifre yanlış. Diğerleri (5xx, bağlantı) hizmet hatasıdır ve yukarı gider.
            if (SupabaseAuthServer::isRejection($e)) {
                return null;
            }
            throw $e;
        }
        $user = $auth['user'] ?? null;
        return is_array($user) && !empty($user['id']) ? $user : null;
    }

    public function create(array $user): string
    {
        $sb = $this->client();
        // Posta kodu çelişkisi Auth hesabı açılmadan yakalanır; geri alınacak bir şey kalmaz.
        if ($user['role_id'] !== 1 && $user['role_id'] !== 2) {
            $this->ensurePostalCode($sb, $user);
        }
        $authUser = $sb->authAdminCreateUser($user['email'], $user['password'], [
            'first_name' => $user['first_name'],
            'last_name'  => $user['last_name'],
            'role_id'    => $user['role_id'],
        ]);
        $uuid = (string)($authUser['id'] ?? '');
        if ($uuid === '') {
            throw new \RuntimeException('Supabase Auth kullanıcısı oluşturulamadı.');
        }

        // Auth hesabı ile profil satırı tek transaction'da değildir; profil eklenemezse Auth hesabı
        // geri silinir. Aksi halde profili olmayan, aynı e-postayla tekrar kayıt olunamayan bir hesap kalırdı.
        try {
            $this->insertProfileRows($sb, $uuid, $user);
        } catch (Throwable $e) {
            $this->rollbackAuthUser($sb, $uuid, $user['role_id']);
            throw $e;
        }
        return $uuid;
    }

    /** @param array<string, mixed> $user create() ile aynı biçim */
    private function insertProfileRows(SupabaseClient $sb, string $uuid, array $user): void
    {
        $roleId = (int)$user['role_id'];
        if ($roleId === 1 || $roleId === 2) {
            $sb->insert('yonetici', [
                'yonetici_id' => $uuid,
                'ad'          => $user['first_name'],
                'soyad'       => $user['last_name'],
                'email'       => $user['email'],
            ]);

            if ($roleId === 1) {
                $sb->insert('genel_admin', ['yonetici_id' => $uuid]);
            } else {
                foreach ($user['store_ids'] as $storeId) {
                    $sb->insert('kadmin', [
                        'yonetici_id'  => $uuid,
                        'kirtasiye_id' => $storeId,
                    ]);
                }
            }
            return;
        }

        $sb->insert('kullanici', [
            'kullanici_id'  => $uuid,
            'ad'            => $user['first_name'],
            'soyad'         => $user['last_name'],
            'email'         => $user['email'],
            'telefon'       => $user['phone'],
            'mahalle'       => $user['neighborhood'],
            'sokak'         => $user['street'],
            'zipcode'       => $user['zip_code'],
            'universite_id' => $user['university_id'],
        ]);
    }

    /**
     * Posta kodunu posta_kodu tablosuna ekler ya da kayıtlı il/ilçeyle eşleştirir (campusstock_ensure_posta_kodu).
     * Tek RPC: aynı anda iki kayıt gelse de tablo tutarlı kalır.
     *
     * @param array<string, mixed> $user create() ile aynı biçim
     */
    private function ensurePostalCode(SupabaseClient $sb, array $user): void
    {
        try {
            $sb->rpc('campusstock_ensure_posta_kodu', [
                'p_zipcode' => $user['zip_code'],
                'p_il'      => $user['city'],
                'p_ilce'    => $user['district'],
            ]);
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'posta_kodu_uyusmuyor')) {
                throw new \DomainException(self::POSTAL_CODE_MISMATCH, 422, $e);
            }
            throw $e;
        } finally {
            $sb->clearCache('posta_kodu');
        }
    }

    /**
     * Gömülü posta_kodu satırından il veya ilçeyi okur (posta kodu boşsa null).
     *
     * @param array<string, mixed> $row
     */
    private static function postalPart(array $row, string $column): ?string
    {
        $postal = $row['posta_kodu'] ?? null;
        return is_array($postal) && isset($postal[$column]) ? (string)$postal[$column] : null;
    }

    /** Profil eklenemediğinde yarım kalan kayıtları ve Auth hesabını temizler; temizlik hatası asıl hatayı gizlemez. */
    private function rollbackAuthUser(SupabaseClient $sb, string $uuid, int $roleId): void
    {
        try {
            if ($roleId === 1 || $roleId === 2) {
                $sb->delete('genel_admin', ['yonetici_id' => 'eq.' . $uuid]);
                $sb->delete('kadmin', ['yonetici_id' => 'eq.' . $uuid]);
                $sb->delete('yonetici', ['yonetici_id' => 'eq.' . $uuid]);
            }
            $sb->authAdminDeleteUser($uuid);
        } catch (Throwable $cleanupError) {
            error_log('Yarım kalan kayıt temizlenemedi (' . $uuid . '): ' . $cleanupError->getMessage());
        }
    }

    public function emailExists(string $email): bool
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        foreach (['kullanici', 'yonetici'] as $table) {
            if ($this->client()->select($table, ['select' => 'email', 'email' => 'ilike.' . self::escapeLike($email), 'limit' => 1], false) !== []) {
                return true;
            }
        }
        return false;
    }

    /** ilike'ta joker olan karakterleri (* ve %) kaçışlar; büyük/küçük harf duyarsız tam eşleşme kalır. */
    private static function escapeLike(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '*' => '\\*', '%' => '\\%', '_' => '\\_']);
    }

    public function updateManager(string $id, string $firstName, string $lastName, ?array $storeIds): bool
    {
        $sb = $this->client();
        $updated = $sb->update('yonetici', ['yonetici_id' => 'eq.' . $id], [
            'ad'    => $firstName,
            'soyad' => $lastName,
        ]);
        if ($updated === []) {
            return false;
        }
        if ($storeIds === null) {
            return true;
        }

        // Önce eski atama silinir: kadmin'de yonetici_id birincil anahtar olduğu için
        // yeni kırtasiye eskisi durdukça eklenemez.
        $existingStoreIds = $this->managerStoreIds($id);
        foreach (array_diff($existingStoreIds, $storeIds) as $storeId) {
            $sb->delete('kadmin', [
                'yonetici_id'  => 'eq.' . $id,
                'kirtasiye_id' => 'eq.' . $storeId,
            ]);
        }
        foreach (array_diff($storeIds, $existingStoreIds) as $storeId) {
            $sb->insert('kadmin', [
                'yonetici_id'  => $id,
                'kirtasiye_id' => $storeId,
            ]);
        }
        return true;
    }

    public function updateMember(string $id, string $firstName, string $lastName, string $phone): bool
    {
        return $this->client()->update('kullanici', ['kullanici_id' => 'eq.' . $id], [
            'ad'      => $firstName,
            'soyad'   => $lastName,
            'telefon' => $phone,
        ]) !== [];
    }

    public function setMemberUniversity(string $id, int $universityId): bool
    {
        return $this->client()->update('kullanici', ['kullanici_id' => 'eq.' . $id], [
            'universite_id' => $universityId,
        ]) !== [];
    }

    public function createMemberProfile(string $id, string $firstName, string $lastName, string $email, int $universityId): bool
    {
        return $this->client()->upsert('kullanici', [
            'kullanici_id'  => $id,
            'ad'            => $firstName,
            'soyad'         => $lastName,
            'email'         => $email,
            'universite_id' => $universityId,
        ], 'kullanici_id') !== [];
    }

    public function setPassword(string $id, string $password): void
    {
        $this->client()->authAdminUpdateUser($id, ['password' => $password]);
    }

    public function managerStoreIds(string $id): array
    {
        $rows = $this->client()->select('kadmin', [
            'select'      => 'kirtasiye_id',
            'yonetici_id' => 'eq.' . $id,
        ], false);
        $storeIds = array_values(array_unique(array_filter(
            array_map(static fn (array $row): int => (int)$row['kirtasiye_id'], $rows),
            static fn (int $storeId): bool => $storeId > 0
        )));
        sort($storeIds, SORT_NUMERIC);
        return $storeIds;
    }

    public function delete(string $id, bool $isManager): void
    {
        $sb = $this->client();
        if ($isManager) {
            $sb->delete('genel_admin', ['yonetici_id' => 'eq.' . $id]);
            $sb->delete('kadmin', ['yonetici_id' => 'eq.' . $id]);
            $sb->delete('yonetici', ['yonetici_id' => 'eq.' . $id]);
        } else {
            $sb->delete('kullanici', ['kullanici_id' => 'eq.' . $id]);
        }

        try {
            $sb->authAdminDeleteUser($id);
        } catch (Throwable $e) {
            // Profil silindi; Auth hesabı kalırsa yalnızca loglanır (önceden sessizce yutuluyordu).
            error_log('Auth hesabı silinemedi (' . $id . '): ' . $e->getMessage());
        }
    }

    public function promoteToStoreManager(string $memberId, array $store): int
    {
        $sb = $this->client();
        try {
            $storeId = (int)$sb->rpc('campusstock_approve_store_application', [
                'p_kullanici_id'      => $memberId,
                'p_ad'                => $store['name'],
                'p_adres'             => $store['address'],
                'p_telefon'           => $store['phone'],
                'p_vergi_no'          => $store['tax_number'],
                'p_calisma_saatleri'  => $store['opens_at'] !== null || $store['closes_at'] !== null
                    ? ($store['opens_at'] ?? '') . ' - ' . ($store['closes_at'] ?? '')
                    : null,
            ]);
        } catch (Throwable $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'ogrenci_bulunamadi')) {
                throw new \DomainException('Başvuran öğrencinin hesabı bulunamadı.', 404, $e);
            }
            if (str_contains($message, 'zaten_yonetici')) {
                throw new \DomainException('Bu hesap zaten bir yönetici hesabı.', 409, $e);
            }
            if (str_contains($message, 'vergi_no_kullanimda') || str_contains($message, 'kirtasiye_vergi_no_key')) {
                throw new \DomainException('Bu vergi numarası başka bir kırtasiyede kayıtlı.', 409, $e);
            }
            throw $e;
        } finally {
            foreach (['kirtasiye', 'yonetici', 'kadmin', 'kullanici'] as $table) {
                $sb->clearCache($table);
            }
        }
        if ($storeId <= 0) {
            throw new \RuntimeException('Kırtasiye açılamadı.');
        }
        return $storeId;
    }

    private function client(): SupabaseClient
    {
        return $this->client ??= SupabaseClient::getInstance();
    }
}

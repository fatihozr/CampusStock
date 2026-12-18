<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Validator;
use App\Models\Role;
use App\Models\University;
use App\Models\User;
use App\Repositories\UserRepository;
use DomainException;
use Throwable;

/**
 * Öğrenci kaydı: alanları doğrular, üniversitenin listede olduğunu ve e-postanın boş olduğunu
 * denetler, hesabı Supabase Auth ve kullanici tablosunda açar. Oturum açmaz.
 * Parola Supabase Auth'ta hash'lenmiş saklanır; kullanici tablosuna ve günlüğe yazılmaz.
 */
final class RegistrationService
{
    private const RULES = [
        'first_name'            => 'required|max:50',
        'last_name'             => 'required|max:50',
        'email'                 => 'required|email|max:254',
        'password'              => 'required|' . User::PASSWORD_RULE,
        'password_confirmation' => 'required|same:password',
        'phone'                 => 'required|phone',
        'university_id'         => 'required|int',
        'city'                  => 'required|max:50',
        'district'              => 'required|max:50',
        'neighborhood'          => 'required|max:100',
        'street'                => 'required|max:200',
        'zipcode'               => 'required|zipcode',
    ];

    private const LABELS = [
        'first_name'            => 'Ad',
        'last_name'             => 'Soyad',
        'email'                 => 'E-posta',
        'password'              => 'Parola',
        'password_confirmation' => 'Parola tekrarı',
        'phone'                 => 'Telefon',
        'university_id'         => 'Üniversite',
        'city'                  => 'İl',
        'district'              => 'İlçe',
        'neighborhood'          => 'Mahalle',
        'street'                => 'Açık adres',
        'zipcode'               => 'Posta kodu',
    ];

    private const EMAIL_TAKEN = 'Bu e-posta adresiyle zaten bir hesap var.';
    private const CONSENT_REQUIRED = 'Aydınlatma metni onayı zorunludur.';
    private const PHONE_TAKEN = 'Bu telefon numarasıyla kayıtlı bir hesap var.';

    public function __construct(
        private readonly User $users = new User(),
        private readonly University $universities = new University(),
    ) {
    }

    /**
     * @param array<string, mixed> $input kayıt formunun gövdesi
     * @return array{id: mixed, email: string, first_name: string}
     * @throws RegistrationRejected 422 alan hataları, 409 kayıtlı e-posta veya telefon
     * @throws Throwable beklenmeyen hata (bağlantı, sunucu)
     */
    public function register(array $input): array
    {
        // Giriş (web ve API) şifreyi kırptığı için kayıt da kırpılmış şifreyi doğrular ve saklar;
        // böylece doğrulanan değer User::storeUser'ın kaydettiği değerle aynıdır.
        foreach (['password', 'password_confirmation'] as $passwordField) {
            if (is_string($input[$passwordField] ?? null)) {
                $input[$passwordField] = trim($input[$passwordField]);
            }
        }

        $errors = Validator::make($input, self::RULES, self::LABELS)->errors();
        // Üniversite listede olmalı; istemcideki açılır liste değiştirilerek başka id gönderilebilir
        if (!isset($errors['university_id']) && $this->universities->find((int)$input['university_id']) === null) {
            $errors['university_id'] = 'Geçerli bir üniversite seçin.';
        }
        // KVKK m.10: aydınlatma metninin okunduğu onaylanmadan hesap açılmaz. Onay kaydedilmez
        // (şemada alanı yok); onaysız kayıt olamayacağı için her hesap onayla açılmıştır.
        if (!in_array($input['privacy_consent'] ?? null, [true, 1, '1', 'on', 'true'], true)) {
            $errors['privacy_consent'] = self::CONSENT_REQUIRED;
        }
        if ($errors !== []) {
            $count = count($errors);
            throw new RegistrationRejected($count . ' alanı düzeltmeniz gerekiyor.', 422, $errors);
        }

        $email = mb_strtolower(trim((string)$input['email']), 'UTF-8');
        if ($this->users->emailExists($email)) {
            throw new RegistrationRejected(self::EMAIL_TAKEN, 409, ['email' => self::EMAIL_TAKEN]);
        }

        $firstName = trim((string)$input['first_name']);
        try {
            $newUser = $this->users->storeUser([
                'username'      => $email,
                'email'         => $email,
                'password'      => (string)$input['password'],
                'first_name'    => $firstName,
                'last_name'     => trim((string)$input['last_name']),
                'phone'         => Validator::normalizePhone($input['phone']),
                'university_id' => (int)$input['university_id'],
                'city'          => trim((string)$input['city']),
                'district'      => trim((string)$input['district']),
                'neighborhood'  => trim((string)$input['neighborhood']),
                'street'        => trim((string)$input['street']),
                'zip_code'      => trim((string)$input['zipcode']),
                'role_id'       => (int)((new Role())->findBySlug('uye')['id'] ?? 0),
                'title'         => 'Öğrenci / Müşteri',
            ]);
        } catch (Throwable $e) {
            throw self::postalMismatchFrom($e) ?? self::duplicateFrom($e) ?? $e;
        }

        return [
            'id'         => $newUser['id'],
            'email'      => $email,
            'first_name' => $newUser['first_name'] ?? $firstName,
        ];
    }

    /** Posta kodu kayıtlı il/ilçeyle çelişirse (UserRepository::POSTAL_CODE_MISMATCH) posta kodu alanına 422 verir. */
    private static function postalMismatchFrom(Throwable $e): ?RegistrationRejected
    {
        if (!$e instanceof DomainException || $e->getMessage() !== UserRepository::POSTAL_CODE_MISMATCH) {
            return null;
        }
        return new RegistrationRejected($e->getMessage(), 422, ['zipcode' => $e->getMessage()]);
    }

    /**
     * Ön kontrolden sonra oluşan tekillik ihlallerini (aynı anda iki kayıt) 409'a çevirir.
     * Supabase Auth aynı e-postada 422 "already been registered", PostgREST UNIQUE ihlalinde
     * 409 "duplicate key ... kullanici_<sütun>_key" döner. PostgREST yabancı anahtar hatasını da
     * 409 ile verdiği için yalnızca koda bakılmaz; mesajdan hangi alanın çakıştığı çıkarılır.
     * Tekillik dışı hatalarda null döner.
     */
    private static function duplicateFrom(Throwable $e): ?RegistrationRejected
    {
        $message = $e->getMessage();
        $code = (int)$e->getCode();

        $authDuplicate = $code === 422 && stripos($message, 'already') !== false;
        $tableDuplicate = $code === 409 && (stripos($message, 'duplicate key') !== false || str_contains($message, '23505'));
        if (!$authDuplicate && !$tableDuplicate) {
            return null;
        }
        if ($authDuplicate || stripos($message, 'email') !== false) {
            return new RegistrationRejected(self::EMAIL_TAKEN, 409, ['email' => self::EMAIL_TAKEN]);
        }
        if (stripos($message, 'telefon') !== false) {
            return new RegistrationRejected(self::PHONE_TAKEN, 409, ['phone' => self::PHONE_TAKEN]);
        }
        return new RegistrationRejected('Bu bilgilerle kayıtlı bir hesap var.', 409);
    }
}

<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Sunucu tarafı form doğrulaması.
 *
 * Kullanım:
 *   $v = Validator::make($govde, [
 *       'email'    => 'required|email|max:254',
 *       'password' => 'required|password|max:72',
 *   ], ['email' => 'E-posta', 'password' => 'Parola']);
 *   if ($v->fails()) { 422 ve $v->errors() }
 *
 * Her alan için yalnızca ilk hata döner; mesajlar arayüzde alanın altına yazılacak
 * biçimde Türkçedir. İstemci doğrulaması (validate.js) aynı kuralları uygular ama
 * güvenilmez; asıl kontrol buradadır.
 *
 * Kurallar: required, email, min:N, max:N (karakter), password (en az bir harf ve bir rakam),
 * phone (05XX XXX XX XX), zipcode (5 hane), int (pozitif tam sayı),
 * id (pozitif tam sayı veya UUID), same:alan, price (0 veya pozitif tutar, en fazla 2 ondalık; virgül de olur),
 * count (0 veya pozitif tam sayı, ör. stok miktarı).
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $rules
     * @param array<string, string> $labels alan adı => kullanıcıya görünen ad
     */
    private function __construct(
        private readonly array $data,
        private readonly array $rules,
        private readonly array $labels
    ) {
        foreach ($this->rules as $field => $ruleString) {
            $this->validateField($field, explode('|', $ruleString));
        }
    }

    public static function make(array $data, array $rules, array $labels = []): self
    {
        return new self($data, $rules, $labels);
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** Telefonu boşluk, tire ve parantezden arındırıp 05XXXXXXXXX biçimine getirir; uymuyorsa null. */
    public static function normalizePhone(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', (string)$value) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '90')) {
            $digits = '0' . substr($digits, 2);      // +90 5XX ...
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '5')) {
            $digits = '0' . $digits;                  // 5XX ...
        }

        return preg_match('/^05\d{9}$/', $digits) === 1 ? $digits : null;
    }

    /** @param list<string> $rules */
    private function validateField(string $field, array $rules): void
    {
        $raw = $this->data[$field] ?? null;
        $label = $this->labels[$field] ?? $field;

        // Dizi veya nesne gönderilmesi metin alanında geçersizdir
        if ($raw !== null && !is_scalar($raw)) {
            $this->errors[$field] = $label . ' geçersiz.';
            return;
        }

        // Parola ve parola tekrarı (same:) dışındaki alanlarda baştaki/sondaki boşluk sayılmaz
        $value = $raw === null ? '' : (string)$raw;
        $keepRaw = in_array('password', $rules, true)
            || array_filter($rules, static fn (string $r): bool => str_starts_with($r, 'same:')) !== [];
        $check = $keepRaw ? $value : trim($value);

        if ($check === '') {
            if (in_array('required', $rules, true)) {
                $this->errors[$field] = $label . ' zorunludur.';
            }
            return; // boş ve zorunlu değilse diğer kurallar uygulanmaz
        }

        foreach ($rules as $rule) {
            [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
            $message = $this->check($name, $param, $check, $label);
            if ($message !== null) {
                $this->errors[$field] = $message;
                return;
            }
        }
    }

    private function check(string $rule, ?string $param, string $value, string $label): ?string
    {
        return match ($rule) {
            'required' => null,
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false
                ? null : 'Geçerli bir e-posta adresi girin.',
            'min' => mb_strlen($value, 'UTF-8') >= (int)$param
                ? null : sprintf('%s en az %d karakter olmalıdır.', $label, (int)$param),
            'max' => mb_strlen($value, 'UTF-8') <= (int)$param
                ? null : sprintf('%s en fazla %d karakter olabilir.', $label, (int)$param),
            'password' => preg_match('/\p{L}/u', $value) === 1 && preg_match('/\d/', $value) === 1
                ? null : 'Parola en az bir harf ve bir rakam içermelidir.',
            'phone' => self::normalizePhone($value) !== null
                ? null : 'Telefon numarası 05XX XXX XX XX biçiminde olmalıdır.',
            'zipcode' => preg_match('/^\d{5}$/', $value) === 1
                ? null : 'Posta kodu 5 haneli olmalıdır.',
            'int' => preg_match('/^[1-9]\d{0,9}$/', $value) === 1
                ? null : sprintf('Geçerli bir %s seçin.', mb_strtolower($label, 'UTF-8')),
            'id' => preg_match('/^[1-9]\d{0,9}$/', $value) === 1
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1
                ? null : sprintf('Geçersiz %s.', mb_strtolower($label, 'UTF-8')),
            'price' => preg_match('/^\d{1,6}([.,]\d{1,2})?$/', $value) === 1
                ? null : sprintf('%s 0 veya pozitif bir tutar olmalıdır (ör. 12,50).', $label),
            'count' => preg_match('/^\d{1,6}$/', $value) === 1
                ? null : sprintf('%s 0 veya pozitif bir tam sayı olmalıdır.', $label),
            'taxno' => preg_match('/^\d{10,11}$/', $value) === 1
                ? null : sprintf('%s 10 veya 11 haneli olmalıdır.', $label),
            'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1
                ? null : sprintf('%s SS:DD biçiminde olmalıdır (ör. 08:30).', $label),
            'same' => isset($this->data[(string)$param]) && is_scalar($this->data[(string)$param])
                && hash_equals((string)$this->data[(string)$param], $value)
                ? null : 'Parolalar eşleşmiyor.',
            default => throw new \LogicException('Bilinmeyen doğrulama kuralı: ' . $rule),
        };
    }
}

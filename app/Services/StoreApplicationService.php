<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\StoreApplicationStatus;
use App\Helpers\Actor;
use App\Helpers\Validator;
use App\Models\University;
use App\Repositories\Repositories;
use App\Repositories\StoreApplicationRepository;
use App\Repositories\UserRepository;
use DomainException;
use Throwable;

/**
 * Kırtasiye başvurusu: öğrenci kendi üniversitesinde bir kırtasiye açmak için başvurur, Genel Admin
 * onaylar ya da gerekçesiyle reddeder. Onaylanınca öğrencinin hesabı o kırtasiyenin KAdmin'i olur
 * (aynı e-posta ve şifre). Web rotaları ve API uçları bu servisi çağırır; yetki burada denetlenir.
 * Hatalar CatalogRejected'dır: kod HTTP durumu, alan hataları forma yazılır.
 */
final class StoreApplicationService
{
    private const INVALID = 'Lütfen işaretli alanları düzeltin.';
    private const NOT_FOUND = 'Başvuru bulunamadı.';
    private const ADMIN_ONLY = 'Başvuruları yalnızca Genel Admin değerlendirebilir.';
    private const STUDENT_ONLY = 'Kırtasiye başvurusunu yalnızca öğrenciler yapabilir.';
    private const TAX_NUMBER_TAKEN = 'Bu vergi numarası başka bir kırtasiyede kayıtlı.';
    private const TAX_NUMBER_PENDING = 'Bu vergi numarasıyla bekleyen bir başvuru var.';
    private const NOT_PENDING = 'Bu başvuru zaten sonuçlanmış.';

    private const LABELS = [
        'store_name' => 'Kırtasiye adı', 'address' => 'Adres', 'phone' => 'Telefon', 'tax_number' => 'Vergi no',
        'opens_at' => 'Açılış saati', 'closes_at' => 'Kapanış saati', 'reason' => 'Ret gerekçesi', 'status' => 'Durum',
    ];

    private StoreApplicationRepository $applications;
    private UserRepository $users;

    public function __construct(?StoreApplicationRepository $applications = null, ?UserRepository $users = null)
    {
        $this->applications = $applications ?? Repositories::storeApplications();
        $this->users = $users ?? Repositories::users();
    }

    /**
     * Genel Admin bütün başvuruları (bekleyenler önce), öğrenci yalnızca kendininkileri görür.
     *
     * @return list<array<string, mixed>>
     */
    public function listFor(?Actor $actor): array
    {
        if ($actor?->isAdmin()) {
            $rows = $this->applications->findAll();
            usort($rows, static fn (array $a, array $b): int =>
                ($b['status'] === StoreApplicationStatus::Pending->value) <=> ($a['status'] === StoreApplicationStatus::Pending->value));
            return $this->withDetails($rows);
        }
        $student = $this->requireStudent($actor);
        return $this->withDetails(array_values(array_filter(
            $this->applications->findAll(),
            static fn (array $row): bool => $row['user_id'] === $student->id
        )));
    }

    /** @return array<string, mixed> Genel Admin her başvuruyu, öğrenci yalnızca kendininkini görür */
    public function show(?Actor $actor, int $id): array
    {
        $row = $this->applications->find($id);
        if ($actor?->isAdmin() !== true) {
            $student = $this->requireStudent($actor);
            if ($row !== null && $row['user_id'] !== $student->id) {
                $row = null; // başkasının başvurusu "yok" sayılır, varlığı sızmaz
            }
        }
        if ($row === null) {
            throw new CatalogRejected(self::NOT_FOUND, 404);
        }
        return $this->withDetails([$row])[0];
    }

    public function pendingCount(): int
    {
        return count(array_filter(
            $this->applications->findAll(),
            static fn (array $row): bool => $row['status'] === StoreApplicationStatus::Pending->value
        ));
    }

    /** @return array<string, mixed> kaydedilen başvuru */
    public function apply(?Actor $actor, array $input): array
    {
        $student = $this->requireStudent($actor);
        $member = $this->member($student->id);
        if ($member === null || $member['university_id'] === null) {
            throw new CatalogRejected('Başvuru için önce üniversitenizi seçin.', 422);
        }

        $all = $this->applications->findAll();
        foreach ($all as $row) {
            if ($row['user_id'] === $student->id && $row['status'] === StoreApplicationStatus::Pending->value) {
                throw new CatalogRejected('Bekleyen bir başvurunuz var. Sonuçlanmasını bekleyin veya geri çekin.', 409);
            }
        }

        $data = $this->validApplication($input);
        foreach (Repositories::stores()->findAll() as $store) {
            if (($store['tax_number'] ?? null) === $data['tax_number']) {
                throw new CatalogRejected(self::TAX_NUMBER_TAKEN, 409, ['tax_number' => self::TAX_NUMBER_TAKEN]);
            }
        }
        foreach ($all as $row) {
            if ($row['tax_number'] === $data['tax_number'] && $row['status'] === StoreApplicationStatus::Pending->value) {
                throw new CatalogRejected(self::TAX_NUMBER_PENDING, 409, ['tax_number' => self::TAX_NUMBER_PENDING]);
            }
        }

        $created = $this->applications->create($data + [
            'user_id'          => $student->id,
            'university_id'    => $member['university_id'],
            'status'           => StoreApplicationStatus::Pending->value,
            'rejection_reason' => null,
            'store_id'         => null,
            'decided_at'       => null,
            'decided_by'       => null,
        ]);
        return $this->withDetails([$created])[0];
    }

    /** Öğrenci bekleyen başvurusunu geri çeker (siler). */
    public function withdraw(?Actor $actor, int $id): void
    {
        $student = $this->requireStudent($actor);
        $row = $this->applications->find($id);
        if ($row === null || $row['user_id'] !== $student->id) {
            throw new CatalogRejected(self::NOT_FOUND, 404);
        }
        if ($row['status'] !== StoreApplicationStatus::Pending->value) {
            throw new CatalogRejected('Yalnızca bekleyen başvuru geri çekilebilir.', 409);
        }
        $this->applications->delete($id);
    }

    /**
     * API'nin PUT ucu: status "Onaylandı" ise onaylar, "Reddedildi" ise gerekçeyle reddeder.
     *
     * @return array<string, mixed>
     */
    public function decide(?Actor $actor, int $id, array $input): array
    {
        $status = is_string($input['status'] ?? null) ? trim($input['status']) : '';
        return match ($status) {
            StoreApplicationStatus::Approved->value => $this->approve($actor, $id),
            StoreApplicationStatus::Rejected->value => $this->reject($actor, $id, $input),
            default => throw new CatalogRejected(self::INVALID, 422, ['status' => 'Durum "Onaylandı" veya "Reddedildi" olmalıdır.']),
        };
    }

    /**
     * Onay: kırtasiye açılır, öğrenci KAdmin olur (UserRepository::promoteToStoreManager, tek işlem).
     *
     * @return array<string, mixed>
     */
    public function approve(?Actor $actor, int $id): array
    {
        $admin = $this->requireAdmin($actor);
        $row = $this->pending($id);

        try {
            $storeId = $this->users->promoteToStoreManager((string)$row['user_id'], [
                'name'       => (string)$row['store_name'],
                'address'    => (string)$row['address'],
                'phone'      => (string)$row['phone'],
                'tax_number' => (string)$row['tax_number'],
                'opens_at'   => $row['opens_at'],
                'closes_at'  => $row['closes_at'],
            ]);
        } catch (DomainException $e) {
            throw new CatalogRejected($e->getMessage(), $e->getCode() === 404 ? 404 : 409);
        }

        $changes = [
            'status'     => StoreApplicationStatus::Approved->value,
            'store_id'   => $storeId,
            'decided_at' => date('Y-m-d H:i:s'),
            'decided_by' => $admin->id,
        ];
        try {
            $updated = $this->applications->update($id, $changes) ?? array_merge($row, $changes);
        } catch (Throwable $e) {
            // Kırtasiye açıldı; yalnızca başvurunun durumu yazılamadı. Tekrar onaylamak "zaten yönetici" der.
            error_log('Başvuru #' . $id . ' onaylandı (kırtasiye #' . $storeId . ') ama durumu kaydedilemedi: ' . $e->getMessage());
            $updated = array_merge($row, $changes);
        }
        return $this->withDetails([$updated])[0];
    }

    /** @return array<string, mixed> */
    public function reject(?Actor $actor, int $id, array $input): array
    {
        $admin = $this->requireAdmin($actor);
        $this->pending($id);
        $this->validate($input, ['reason' => 'required|max:500']);

        $updated = $this->applications->update($id, [
            'status'           => StoreApplicationStatus::Rejected->value,
            'rejection_reason' => trim((string)$input['reason']),
            'decided_at'       => date('Y-m-d H:i:s'),
            'decided_by'       => $admin->id,
        ]);
        if ($updated === null) {
            throw new CatalogRejected(self::NOT_FOUND, 404);
        }
        return $this->withDetails([$updated])[0];
    }

    /** @return array{store_name: string, address: string, phone: string, tax_number: string, opens_at: ?string, closes_at: ?string} */
    private function validApplication(array $input): array
    {
        $this->validate($input, [
            'store_name' => 'required|max:150',
            'address'    => 'required|max:255',
            'phone'      => 'required|max:30',
            'tax_number' => 'required|taxno',
            'opens_at'   => 'time',
            'closes_at'  => 'time',
        ]);

        $text = static fn (string $field): ?string => trim((string)($input[$field] ?? '')) !== '' ? trim((string)$input[$field]) : null;
        $opensAt = $text('opens_at');
        $closesAt = $text('closes_at');
        if ($opensAt !== null && $closesAt !== null && $closesAt <= $opensAt) {
            throw new CatalogRejected(self::INVALID, 422, ['closes_at' => 'Kapanış saati açılış saatinden sonra olmalıdır.']);
        }

        return [
            'store_name' => (string)$text('store_name'),
            'address'    => (string)$text('address'),
            'phone'      => (string)$text('phone'),
            'tax_number' => (string)$text('tax_number'),
            'opens_at'   => $opensAt,
            'closes_at'  => $closesAt,
        ];
    }

    /** @param array<string, string> $rules */
    private function validate(array $input, array $rules): void
    {
        $validator = Validator::make($input, $rules, self::LABELS);
        if ($validator->fails()) {
            throw new CatalogRejected(self::INVALID, 422, $validator->errors());
        }
    }

    /** @return array<string, mixed> bekleyen başvuru */
    private function pending(int $id): array
    {
        $row = $this->applications->find($id);
        if ($row === null) {
            throw new CatalogRejected(self::NOT_FOUND, 404);
        }
        if ($row['status'] !== StoreApplicationStatus::Pending->value) {
            throw new CatalogRejected(self::NOT_PENDING, 409);
        }
        return $row;
    }

    private function requireStudent(?Actor $actor): Actor
    {
        if ($actor === null || !$actor->isStudent()) {
            throw new CatalogRejected(self::STUDENT_ONLY, 403);
        }
        return $actor;
    }

    private function requireAdmin(?Actor $actor): Actor
    {
        if ($actor === null || !$actor->isAdmin()) {
            throw new CatalogRejected(self::ADMIN_ONLY, 403);
        }
        return $actor;
    }

    /** @return array<string, mixed>|null öğrenci profili; yönetici olmuş hesap için null */
    private function member(string $id): ?array
    {
        foreach ($this->users->findMembers() as $member) {
            if ($member['id'] === $id) {
                return $member;
            }
        }
        return null;
    }

    /**
     * Başvurulara başvuranın adını, e-postasını ve üniversite adını ekler. Başvuru dosyasında
     * yalnızca kimlikler tutulur; ad ve e-posta profilden okunur (aynı veri iki yerde tutulmaz).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withDetails(array $rows): array
    {
        $people = [];
        foreach ([...$this->users->findMembers(), ...$this->users->findManagers()] as $person) {
            $people[$person['id']] = $person;
        }
        $universityNames = [];
        foreach ((new University())->getAll() as $university) {
            $universityNames[(int)$university['id']] = (string)$university['name'];
        }

        return array_map(static function (array $row) use ($people, $universityNames): array {
            $person = $people[(string)$row['user_id']] ?? null;
            return $row + [
                'applicant_name'  => $person !== null ? trim($person['first_name'] . ' ' . $person['last_name']) : null,
                'applicant_email' => $person['email'] ?? null,
                'university_name' => $universityNames[(int)$row['university_id']] ?? null,
            ];
        }, $rows);
    }
}

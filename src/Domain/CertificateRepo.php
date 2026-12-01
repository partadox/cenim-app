<?php

declare(strict_types=1);

namespace Cenim\Domain;

use Cenim\Core\Audit;
use Cenim\Core\Db;
use Cenim\Core\Numbering;

/**
 * Sertifikat: author, presenter, participant, committee, workshop, award,
 * reviewer, keynote speaker, invited speaker, moderator.
 *
 * Prinsipnya on-demand: baris sertifikat (beserta kode verifikasinya) dibuat
 * saat pertama kali dibutuhkan — baik oleh author yang mengunduh maupun oleh
 * admin yang menerbitkan massal — lalu PDF-nya dibuat dan di-cache saat diunduh.
 */
final class CertificateRepo
{
    public const TYPE_AUTHOR      = 'author';
    public const TYPE_PRESENTER   = 'presenter';
    public const TYPE_PARTICIPANT = 'participant';
    public const TYPE_COMMITTEE   = 'committee';
    public const TYPE_WORKSHOP    = 'workshop';
    public const TYPE_AWARD       = 'award';
    public const TYPE_REVIEWER    = 'reviewer';
    public const TYPE_KEYNOTE     = 'keynote';
    public const TYPE_INVITED     = 'invited';
    public const TYPE_MODERATOR   = 'moderator';

    /** Jenis yang diterbitkan manual oleh admin (bukan dari data registrasi/panitia). */
    public const MANUAL_TYPES = [self::TYPE_AWARD, self::TYPE_REVIEWER, self::TYPE_KEYNOTE, self::TYPE_INVITED, self::TYPE_MODERATOR];

    /** Jenis manual yang penerimanya ditulis bebas (bukan dipilih dari author). */
    public const PERSON_TYPES = [self::TYPE_REVIEWER, self::TYPE_KEYNOTE, self::TYPE_INVITED, self::TYPE_MODERATOR];

    public static function isManual(string $type): bool
    {
        return in_array($type, self::MANUAL_TYPES, true);
    }

    /** Kolom CSV untuk import penerima sertifikat (field => alias header, huruf kecil). */
    public const CSV_COLUMNS = [
        'name'        => ['name', 'nama', 'full name', 'recipient', 'recipient name'],
        'affiliation' => ['affiliation', 'afiliasi', 'institution', 'instansi', 'university'],
        'email'       => ['email', 'e-mail', 'mail'],
        'subject'     => ['subject', 'title', 'judul', 'award', 'role', 'session', 'workshop', 'paper title', 'speech title'],
        'paper_id'    => ['paper_id', 'paper id', 'paperid', 'edas id', '#'],
    ];

    /** Jenis yang subjeknya wajib diisi saat diterbitkan manual. */
    public const SUBJECT_REQUIRED = [self::TYPE_AUTHOR, self::TYPE_PRESENTER, self::TYPE_COMMITTEE, self::TYPE_WORKSHOP,
        self::TYPE_AWARD, self::TYPE_KEYNOTE, self::TYPE_INVITED, self::TYPE_MODERATOR];

    /** Jenis yang tidak memakai subjek sama sekali. */
    public const SUBJECT_NONE = [self::TYPE_PARTICIPANT, self::TYPE_REVIEWER];

    /**
     * Terbitkan satu sertifikat jenis apa pun dari form "Issue certificate"
     * (manual, pilih dari database, atau baris CSV).
     *
     * $r: name, affiliation, email, subject, ref_type (paper_author|committee|speaker|manual), ref_id.
     * Subjek kosong diisi otomatis: judul paper (author/presenter), peran panitia (committee).
     * Dilewati bila orang yang sama sudah punya sertifikat jenis ini dengan subjek yang sama.
     *
     * @return array{certificate:?array<string,mixed>, created:bool, error:?string}
     */
    public static function issueCustom(int $editionId, string $type, array $r): array
    {
        $refType = (string) ($r['ref_type'] ?? 'manual');
        $refId   = (int) ($r['ref_id'] ?? 0) > 0 ? (int) $r['ref_id'] : null;
        if ($refId === null) {
            $refType = 'manual';
        }
        $name    = trim((string) ($r['name'] ?? ''));
        $subject = trim((string) ($r['subject'] ?? ''));

        if ($subject === '' && $refType === 'paper_author' && in_array($type, [self::TYPE_AUTHOR, self::TYPE_PRESENTER], true)) {
            $subject = (string) (Db::value(
                'SELECT a.paper_title FROM paper_authors pa JOIN authors a ON a.id = pa.author_id WHERE pa.id = ?',
                [$refId]
            ) ?? '');
        }
        if ($subject === '' && $refType === 'committee' && $type === self::TYPE_COMMITTEE) {
            $subject = (string) (Db::value('SELECT role FROM committee WHERE id = ?', [$refId]) ?? '');
        }
        if (in_array($type, self::SUBJECT_NONE, true)) {
            $subject = '';
        }

        if (mb_strlen($name) < 2) {
            return ['certificate' => null, 'created' => false, 'error' => 'name is empty'];
        }
        if ($subject === '' && in_array($type, self::SUBJECT_REQUIRED, true)) {
            return ['certificate' => null, 'created' => false, 'error' => 'subject is empty'];
        }

        $existing = $refType === 'manual'
            ? Db::one(
                "SELECT * FROM certificates WHERE edition_id = ? AND type = ? AND recipient_ref_type = 'manual'
                 AND LOWER(recipient_name) = LOWER(?) AND IFNULL(subject_title, '') = ? LIMIT 1",
                [$editionId, $type, $name, $subject]
            )
            : Db::one(
                "SELECT * FROM certificates WHERE edition_id = ? AND type = ? AND recipient_ref_type = ? AND recipient_ref_id = ?
                 AND IFNULL(subject_title, '') = ? LIMIT 1",
                [$editionId, $type, $refType, $refId, $subject]
            );
        if ($existing !== null) {
            return ['certificate' => $existing, 'created' => false, 'error' => 'already issued'];
        }

        $email = trim((string) ($r['email'] ?? ''));

        return ['certificate' => self::insertRow([
            'edition_id'            => $editionId,
            'type'                  => $type,
            'recipient_name'        => $name,
            'recipient_email'       => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
            'recipient_affiliation' => $r['affiliation'] ?? null,
            'recipient_ref_type'    => $refType,
            'recipient_ref_id'      => $refId,
            'subject_title'         => $subject !== '' ? $subject : null,
        ]), 'created' => true, 'error' => null];
    }

    /** @return array<int,string> */
    public static function types(): array
    {
        return array_keys((array) cfg('certificate_types', []));
    }

    public static function label(string $type): string
    {
        return (string) (cfg('certificate_types.' . $type . '.label') ?? ucfirst($type));
    }

    public static function typeCode(string $type): string
    {
        return (string) (cfg('certificate_types.' . $type . '.code') ?? strtoupper(substr($type, 0, 3)));
    }

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM certificates WHERE id = ?', [$id]);
    }

    public static function findByCode(string $code): ?array
    {
        return Db::one(
            'SELECT c.*, e.name AS edition_name, e.year AS edition_year
             FROM certificates c
             LEFT JOIN editions e ON e.id = c.edition_id
             WHERE UPPER(c.code) = UPPER(?)',
            [trim($code)]
        );
    }

    /** Apakah sertifikat sudah boleh dibuka author? */
    public static function isReleased(?array $edition): bool
    {
        $releaseAt = (string) ($edition['certificate_release_at'] ?? '');

        if ($releaseAt === '') {
            return false;
        }

        return strtotime($releaseAt . ' UTC') !== false && strtotime($releaseAt . ' UTC') <= time();
    }

    /**
     * Jenis sertifikat yang menjadi hak SATU ORANG (baris paper_authors) pada
     * satu paper, beserta judul subjeknya. Hanya jenis yang templatenya aktif.
     *
     *   registrasi presenter + lunas  → Author untuk semua author paper,
     *                                   Presenter untuk author bertanda penyaji
     *   registrasi non-presenter + lunas → Participant untuk author bertanda penyaji
     *
     * @return array<string,string> type => subject_title
     */
    public static function eligibleTypesForPerson(int $editionId, array $paper, array $person, ?array $registration, ?array $invoice): array
    {
        if ($registration === null || $invoice === null || (string) $invoice['status'] !== InvoiceRepo::STATUS_PAID) {
            return [];
        }

        $paperTitle  = (string) ($paper['paper_title'] ?? '');
        $isPresenter = (int) ($person['is_presenter'] ?? 0) === 1;

        $types = (string) $registration['participant_type'] === 'non_presenter'
            ? ($isPresenter ? [self::TYPE_PARTICIPANT => ''] : [])
            : [self::TYPE_AUTHOR => $paperTitle] + ($isPresenter ? [self::TYPE_PRESENTER => $paperTitle] : []);

        $eligible = [];
        foreach ($types as $type => $subject) {
            $template = CertificateTemplateRepo::forType($editionId, $type);
            if ($template !== null && (int) $template['is_active'] === 1) {
                $eligible[$type] = $subject;
            }
        }

        return $eligible;
    }

    /** Terbitkan sertifikat yang menjadi hak seseorang (idempoten). */
    public static function ensureForPerson(int $editionId, array $person, array $eligible): void
    {
        foreach ($eligible as $type => $subject) {
            self::ensure([
                'edition_id'            => $editionId,
                'type'                  => $type,
                'recipient_name'        => (string) $person['name'],
                'recipient_email'       => $person['email'] ?? null,
                'recipient_affiliation' => $person['affiliation'] ?? null,
                'recipient_ref_type'    => 'paper_author',
                'recipient_ref_id'      => (int) $person['id'],
                'subject_title'         => $subject,
            ]);
        }
    }

    /**
     * Sertifikat Participant untuk orang yang diajak (keranjang registrasi, bukan
     * author) — idempoten, hanya bila registrasinya lunas dan template aktif.
     */
    public static function ensureForGuests(int $editionId, ?array $registration, ?array $invoice): void
    {
        if ($registration === null || $invoice === null || (string) $invoice['status'] !== InvoiceRepo::STATUS_PAID) {
            return;
        }
        $template = CertificateTemplateRepo::forType($editionId, self::TYPE_PARTICIPANT);
        if ($template === null || (int) $template['is_active'] !== 1) {
            return;
        }

        foreach (RegistrationRepo::attendees((int) $registration['id']) as $guest) {
            if ($guest['paper_author_id'] !== null) {
                continue;
            }
            self::ensure([
                'edition_id'            => $editionId,
                'type'                  => self::TYPE_PARTICIPANT,
                'recipient_name'        => (string) $guest['name'],
                'recipient_email'       => $guest['email'] ?? null,
                'recipient_affiliation' => $guest['affiliation'] ?? null,
                'recipient_ref_type'    => 'registration_attendee',
                'recipient_ref_id'      => (int) $guest['id'],
                'subject_title'         => null,
            ]);
        }
    }

    /**
     * Sertifikat untuk baris registration_attendees tertentu.
     *
     * @param array<int,int> $attendeeIds
     * @return array<int,array<string,mixed>>
     */
    public static function forGuests(int $editionId, array $attendeeIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $attendeeIds)));
        if ($ids === []) {
            return [];
        }

        return Db::all(
            "SELECT * FROM certificates WHERE edition_id = ? AND recipient_ref_type = 'registration_attendee'
             AND recipient_ref_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY recipient_name',
            array_merge([$editionId], $ids)
        );
    }

    /** Data penerima sertifikat workshop dari satu baris workshop_registrations. */
    private static function workshopRecipient(array $row): array
    {
        return [
            'recipient_name'        => (string) $row['name'],
            'recipient_email'       => $row['email'] ?? null,
            'recipient_affiliation' => $row['affiliation'] ?? null,
            'recipient_ref_type'    => 'workshop_registration',
            'recipient_ref_id'      => (int) $row['id'],
            'subject_title'         => (string) ($row['workshop_title'] ?? ''),
        ];
    }

    /**
     * Sertifikat workshop milik email ini (idempoten): terbit bila tanggal rilis
     * sertifikat sudah lewat, workshop aktif di edisi ini, dan template aktif.
     *
     * @return array<int,array<string,mixed>> sertifikat workshop orang ini
     */
    public static function workshopCertificates(int $editionId, string $email, bool $issue): array
    {
        $rows = Db::all(
            'SELECT r.*, w.title AS workshop_title FROM workshop_registrations r JOIN workshops w ON w.id = r.workshop_id
             WHERE r.edition_id = ? AND r.email = ?',
            [$editionId, mb_strtolower(trim($email))]
        );
        if ($rows === []) {
            return [];
        }

        $template = CertificateTemplateRepo::forType($editionId, self::TYPE_WORKSHOP);
        if ($issue && WorkshopRepo::enabled($editionId) && $template !== null && (int) $template['is_active'] === 1) {
            foreach ($rows as $row) {
                self::ensure(self::workshopRecipient($row) + ['edition_id' => $editionId, 'type' => self::TYPE_WORKSHOP]);
            }
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);

        return Db::all(
            "SELECT * FROM certificates WHERE edition_id = ? AND type = 'workshop' AND recipient_ref_type = 'workshop_registration'
             AND recipient_ref_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY subject_title',
            array_merge([$editionId], $ids)
        );
    }

    /** Sertifikat committee untuk baris-baris panitia milik seseorang (idempoten). */
    public static function ensureForCommittee(int $editionId, array $committeeRows): void
    {
        $template = CertificateTemplateRepo::forType($editionId, self::TYPE_COMMITTEE);
        if ($template === null || (int) $template['is_active'] !== 1) {
            return;
        }

        foreach ($committeeRows as $row) {
            self::ensure(self::committeeRecipient($row) + ['edition_id' => $editionId, 'type' => self::TYPE_COMMITTEE]);
        }
    }

    /**
     * Buat baris sertifikat bila belum ada (idempoten per penerima + jenis).
     *
     * @param array{
     *   edition_id:int, type:string, recipient_name:string, recipient_email:?string,
     *   recipient_ref_type:string, recipient_ref_id:?int, subject_title:?string
     * } $data
     */
    public static function ensure(array $data): array
    {
        $existing = self::findFor(
            (int) $data['edition_id'],
            (string) $data['type'],
            (string) $data['recipient_ref_type'],
            $data['recipient_ref_id'] !== null ? (int) $data['recipient_ref_id'] : null
        );

        if ($existing !== null) {
            return $existing;
        }

        return self::insertRow($data);
    }

    /** Sisipkan satu baris sertifikat (kode verifikasi + nomor) tanpa cek duplikat. */
    private static function insertRow(array $data): array
    {
        $editionId = (int) $data['edition_id'];
        $type      = (string) $data['type'];
        $template  = CertificateTemplateRepo::ensure($editionId, $type);
        $year      = (int) (EditionRepo::find($editionId)['year'] ?? date('Y'));

        $id = Db::insert('certificates', [
            'edition_id'         => $editionId,
            'type'               => $type,
            'template_id'        => (int) ($template['id'] ?? 0) ?: null,
            'recipient_name'     => mb_substr(trim((string) $data['recipient_name']), 0, 190),
            'recipient_email'    => $data['recipient_email'] !== null && trim((string) $data['recipient_email']) !== ''
                ? mb_substr(trim((string) $data['recipient_email']), 0, 190)
                : null,
            'recipient_affiliation' => self::nullableText($data['recipient_affiliation'] ?? null, 255),
            'recipient_ref_type' => (string) $data['recipient_ref_type'],
            'recipient_ref_id'   => $data['recipient_ref_id'] !== null ? (int) $data['recipient_ref_id'] : null,
            'subject_title'      => $data['subject_title'] !== null && trim((string) $data['subject_title']) !== ''
                ? mb_substr(trim((string) $data['subject_title']), 0, 500)
                : null,
            'code'               => Numbering::certificate($editionId, $year, self::typeCode($type)),
            'number'             => self::nextNumber($editionId, $template),
            'issued_at'          => now(),
            'created_at'         => now(),
        ]);

        return self::find($id) ?? [];
    }

    /**
     * Nomor sertifikat dari nomor induk template + urutan. Urutan terpisah per
     * nomor induk, jadi mengganti nomor induk memulai lagi dari 1.
     *   - "XXXX" (2+ huruf X berurutan) diganti urutan selebar jumlah X:
     *     XXXX.1/IT2.IX.5.1.3/B/DL.07/XI/2026 → 0115.1/IT2.IX.5.1.3/B/DL.07/XI/2026
     *   - "{n}" diganti urutan tanpa nol di depan
     *   - tanpa penanda: urutan 3 digit ditambahkan di belakang ("…/2026-001")
     * null bila nomor induk kosong.
     */
    public static function nextNumber(int $editionId, ?array $template): ?string
    {
        $base = trim((string) ($template['number_base'] ?? ''));
        if ($base === '') {
            return null;
        }

        return self::formatNumber($base, Numbering::next($editionId, self::numberKey($template)));
    }

    public static function formatNumber(string $base, int $sequence): string
    {
        if (str_contains($base, '{n}')) {
            return str_replace('{n}', (string) $sequence, $base);
        }
        if (preg_match('/X{2,}/', $base, $match, PREG_OFFSET_CAPTURE) === 1) {
            [$run, $offset] = $match[0];

            return substr_replace($base, str_pad((string) $sequence, strlen($run), '0', STR_PAD_LEFT), $offset, strlen($run));
        }

        return $base . '-' . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    private static function numberKey(array $template): string
    {
        return 'certno-' . (string) $template['type'] . '-' . substr(md5(trim((string) $template['number_base'])), 0, 10);
    }

    /**
     * Nomori ulang SEMUA sertifikat satu jenis sesuai urutan terbit, mulai dari 1
     * (setelah nomor induk diganti, atau nomor lama formatnya salah).
     */
    public static function renumberAll(int $editionId, array $template): int
    {
        if (trim((string) ($template['number_base'] ?? '')) === '') {
            return 0;
        }

        $key  = self::numberKey($template);
        $rows = Db::all(
            'SELECT id FROM certificates WHERE edition_id = ? AND type = ? ORDER BY issued_at, id',
            [$editionId, (string) $template['type']]
        );

        Db::transaction(static function () use ($editionId, $key, $rows, $template): void {
            Db::run('DELETE FROM number_sequences WHERE edition_id = ? AND "key" = ?', [$editionId, $key]);
            foreach ($rows as $row) {
                Db::update('certificates', [
                    'number'      => self::nextNumber($editionId, $template),
                    'template_id' => (int) $template['id'],
                    'pdf_cache'   => null,
                    'updated_at'  => now(),
                ], 'id = :target_id', ['target_id' => (int) $row['id']]);
            }
        });

        return count($rows);
    }

    /** Beri nomor ke sertifikat satu template yang belum bernomor (urut terbit). */
    public static function assignMissingNumbers(int $editionId, array $template): int
    {
        if (trim((string) ($template['number_base'] ?? '')) === '') {
            return 0;
        }

        $rows = Db::all(
            'SELECT id FROM certificates WHERE edition_id = ? AND type = ? AND (number IS NULL OR number = \'\') ORDER BY issued_at, id',
            [$editionId, (string) $template['type']]
        );

        foreach ($rows as $row) {
            Db::update('certificates', [
                'number'     => self::nextNumber($editionId, $template),
                'template_id' => (int) $template['id'],
                'updated_at' => now(),
            ], 'id = :target_id', ['target_id' => (int) $row['id']]);
        }

        return count($rows);
    }

    private static function nullableText(mixed $value, int $max): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /** Data penerima dari satu baris committee. */
    private static function committeeRecipient(array $row): array
    {
        return [
            'recipient_name'        => (string) $row['name'],
            'recipient_email'       => $row['email'] ?? null,
            'recipient_affiliation' => $row['affiliation'] ?? null,
            'recipient_ref_type'    => 'committee',
            'recipient_ref_id'      => (int) $row['id'],
            'subject_title'         => $row['role'] ?? null,
        ];
    }

    public static function findFor(int $editionId, string $type, string $refType, ?int $refId): ?array
    {
        if ($refId === null) {
            return null;
        }

        return Db::one(
            'SELECT * FROM certificates
             WHERE edition_id = ? AND type = ? AND recipient_ref_type = ? AND recipient_ref_id = ?
             ORDER BY id DESC LIMIT 1',
            [$editionId, $type, $refType, $refId]
        );
    }

    /**
     * Terbitkan massal untuk satu jenis.
     *
     * @return array{issued:int, existing:int, skipped:int}
     */
    public static function issueBulk(int $editionId, string $type, string $actor = 'admin'): array
    {
        $issued   = 0;
        $existing = 0;

        foreach (self::recipientsFor($editionId, $type) as $recipient) {
            $before = self::findFor($editionId, $type, $recipient['recipient_ref_type'], $recipient['recipient_ref_id']);
            self::ensure($recipient + ['edition_id' => $editionId, 'type' => $type]);
            $before === null ? $issued++ : $existing++;
        }

        if ($issued > 0) {
            Audit::log('certificate.issued_bulk', [
                'actor_type' => 'admin',
                'actor_id'   => $actor,
                'meta'       => ['type' => $type, 'issued' => $issued, 'existing' => $existing],
            ]);
        }

        return ['issued' => $issued, 'existing' => $existing, 'skipped' => 0];
    }

    /**
     * Calon penerima untuk satu jenis sertifikat.
     *
     * @return array<int,array{recipient_name:string,recipient_email:?string,recipient_ref_type:string,recipient_ref_id:?int,subject_title:?string}>
     */
    public static function recipientsFor(int $editionId, string $type): array
    {
        if ($type === self::TYPE_COMMITTEE) {
            return array_map(static fn (array $row): array => self::committeeRecipient($row), CommitteeRepo::all($editionId));
        }

        if (self::isManual($type)) {
            return []; // award, reviewer, keynote, invited, moderator: diterbitkan manual oleh admin
        }

        if ($type === self::TYPE_WORKSHOP) {
            return array_map(static fn (array $row): array => self::workshopRecipient($row), WorkshopRepo::registrants($editionId));
        }

        $condition = match ($type) {
            self::TYPE_PARTICIPANT => "r.participant_type = 'non_presenter' AND pa.is_presenter = 1",
            self::TYPE_PRESENTER   => "r.participant_type = 'presenter' AND pa.is_presenter = 1",
            default                => "r.participant_type = 'presenter'",
        };

        $rows = Db::all(
            "SELECT pa.id, pa.name, pa.email, pa.affiliation, a.paper_title
             FROM registrations r
             JOIN authors a        ON a.id = r.author_id
             JOIN paper_authors pa ON pa.author_id = a.id
             JOIN invoices i       ON i.registration_id = r.id AND i.status = '" . InvoiceRepo::STATUS_PAID . "'
             WHERE r.edition_id = ? AND {$condition}
             ORDER BY a.paper_id, pa.position",
            [$editionId]
        );

        $recipients = array_map(
            static fn (array $row): array => [
                'recipient_name'        => (string) $row['name'],
                'recipient_email'       => $row['email'] ?? null,
                'recipient_affiliation' => $row['affiliation'] ?? null,
                'recipient_ref_type'    => 'paper_author',
                'recipient_ref_id'      => (int) $row['id'],
                'subject_title'         => $type === self::TYPE_PARTICIPANT ? null : ($row['paper_title'] ?? null),
            ],
            $rows
        );

        // Tamu non-presenter dari keranjang Registration form (bukan author, jadi
        // tidak bisa login — sertifikatnya diterbitkan & dikirim panitia).
        if ($type === self::TYPE_PARTICIPANT) {
            foreach (Db::all(
                "SELECT ra.id, ra.name, ra.email, ra.affiliation
                 FROM registration_attendees ra
                 JOIN registrations r ON r.id = ra.registration_id
                 JOIN invoices i ON i.registration_id = r.id AND i.status = '" . InvoiceRepo::STATUS_PAID . "'
                 WHERE r.edition_id = ? AND ra.paper_author_id IS NULL
                 ORDER BY ra.name",
                [$editionId]
            ) as $row) {
                $recipients[] = [
                    'recipient_name'        => (string) $row['name'],
                    'recipient_email'       => $row['email'] ?? null,
                    'recipient_affiliation' => $row['affiliation'] ?? null,
                    'recipient_ref_type'    => 'registration_attendee',
                    'recipient_ref_id'      => (int) $row['id'],
                    'subject_title'         => null,
                ];
            }
        }

        return $recipients;
    }

    /** Sertifikat milik satu orang (baris paper_authors) yang sudah diterbitkan. */
    public static function forPerson(int $editionId, int $paperAuthorId): array
    {
        return Db::all(
            "SELECT * FROM certificates
             WHERE edition_id = ? AND recipient_ref_type = 'paper_author' AND recipient_ref_id = ?
             ORDER BY type",
            [$editionId, $paperAuthorId]
        );
    }

    /**
     * Sertifikat seluruh author satu paper (baris paper_authors), termasuk award.
     *
     * @param  array<int,int> $paperAuthorIds
     * @return array<int,array<string,mixed>>
     */
    public static function forPaperAuthors(int $editionId, array $paperAuthorIds): array
    {
        $paperAuthorIds = array_values(array_filter(array_map('intval', $paperAuthorIds)));
        if ($paperAuthorIds === []) {
            return [];
        }

        return Db::all(
            "SELECT * FROM certificates
             WHERE edition_id = ? AND recipient_ref_type = 'paper_author'
               AND recipient_ref_id IN (" . implode(',', array_fill(0, count($paperAuthorIds), '?')) . ")
             ORDER BY CASE type WHEN 'author' THEN 0 WHEN 'presenter' THEN 1 WHEN 'participant' THEN 2 ELSE 3 END, id",
            array_merge([$editionId], $paperAuthorIds)
        );
    }

    /**
     * Sertifikat committee untuk baris-baris panitia tertentu.
     *
     * @param array<int,int> $committeeIds
     */
    public static function forCommittee(int $editionId, array $committeeIds): array
    {
        $committeeIds = array_values(array_filter(array_map('intval', $committeeIds)));
        if ($committeeIds === []) {
            return [];
        }

        return Db::all(
            "SELECT * FROM certificates
             WHERE edition_id = ? AND recipient_ref_type = 'committee'
               AND recipient_ref_id IN (" . implode(',', array_fill(0, count($committeeIds), '?')) . ')
             ORDER BY type, id',
            array_merge([$editionId], $committeeIds)
        );
    }

    /**
     * Boleh dilihat orang yang login? Miliknya sendiri (sebagai author di paper
     * mana pun, atau sebagai panitia).
     *
     * @param array<int,int> $paperAuthorIds
     * @param array<int,int> $committeeIds
     * @param array<int,int> $guestIds  registration_attendees milik registrasi orang ini
     * @param array<int,int> $workshopIds workshop_registrations milik email orang ini
     */
    public static function belongsTo(array $certificate, array $paperAuthorIds, array $committeeIds, array $guestIds = [], array $workshopIds = []): bool
    {
        $refId = (int) $certificate['recipient_ref_id'];

        return match ((string) $certificate['recipient_ref_type']) {
            'paper_author'          => in_array($refId, array_map('intval', $paperAuthorIds), true),
            'committee'             => in_array($refId, array_map('intval', $committeeIds), true),
            'registration_attendee' => in_array($refId, array_map('intval', $guestIds), true),
            'workshop_registration' => in_array($refId, array_map('intval', $workshopIds), true),
            default                 => false,
        };
    }

    /** @return array<int,array<string,mixed>> */
    public static function byType(int $editionId, string $type): array
    {
        return Db::all(
            'SELECT * FROM certificates WHERE edition_id = ? AND type = ? ORDER BY recipient_name',
            [$editionId, $type]
        );
    }

    /** @return array<string,int> */
    public static function countsByType(int $editionId): array
    {
        $counts = array_fill_keys(self::types(), 0);

        foreach (Db::all(
            'SELECT type, COUNT(*) AS total FROM certificates
             WHERE edition_id = ? AND revoked_at IS NULL GROUP BY type',
            [$editionId]
        ) as $row) {
            $counts[(string) $row['type']] = (int) $row['total'];
        }

        return $counts;
    }

    /** Jumlah calon penerima yang belum punya sertifikat, per jenis. */
    public static function pendingCounts(int $editionId): array
    {
        $pending = [];

        foreach (self::types() as $type) {
            if (self::isManual($type)) {
                $pending[$type] = 0;
                continue;
            }

            $count = 0;
            foreach (self::recipientsFor($editionId, $type) as $recipient) {
                if (self::findFor($editionId, $type, $recipient['recipient_ref_type'], $recipient['recipient_ref_id']) === null) {
                    $count++;
                }
            }
            $pending[$type] = $count;
        }

        return $pending;
    }

    public static function revoke(int $id, string $reason, string $actor = 'admin'): void
    {
        Db::update('certificates', [
            'revoked_at'    => now(),
            'revoke_reason' => mb_substr($reason, 0, 300),
            'pdf_cache'     => null,
            'updated_at'    => now(),
        ], 'id = :target_id', ['target_id' => $id]);

        Audit::log('certificate.revoked', [
            'actor_type'  => 'admin',
            'actor_id'    => $actor,
            'target_type' => 'certificate',
            'target_id'   => $id,
            'meta'        => ['reason' => $reason],
        ]);
    }

    /**
     * Ubah data penerima & subjek satu sertifikat (koreksi admin). Hanya baris
     * sertifikat yang berubah, bukan data author/panitia asalnya. Kode dan nomor tetap.
     */
    public static function updateDetails(int $id, string $name, ?string $affiliation, ?string $email, ?string $subject, string $actor = 'admin'): void
    {
        $before = self::find($id);
        $email  = trim((string) $email);

        Db::update('certificates', [
            'recipient_name'        => mb_substr(trim($name), 0, 190),
            'recipient_affiliation' => self::nullableText($affiliation, 255),
            'recipient_email'       => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? mb_substr($email, 0, 190) : null,
            'subject_title'         => self::nullableText($subject, 500),
            'pdf_cache'             => null,
            'updated_at'            => now(),
        ], 'id = :target_id', ['target_id' => $id]);

        Audit::log('certificate.edited', [
            'actor_type'  => 'admin',
            'actor_id'    => $actor,
            'target_type' => 'certificate',
            'target_id'   => $id,
            'meta'        => ['code' => $before['code'] ?? null, 'before' => [
                'name' => $before['recipient_name'] ?? null, 'affiliation' => $before['recipient_affiliation'] ?? null,
                'email' => $before['recipient_email'] ?? null, 'subject' => $before['subject_title'] ?? null,
            ]],
        ]);
    }

    /** Hapus sertifikat (link verifikasinya ikut tidak berlaku). */
    public static function delete(int $id, string $actor = 'admin'): void
    {
        $certificate = self::find($id);
        Db::run('DELETE FROM certificates WHERE id = ?', [$id]);

        Audit::log('certificate.deleted', [
            'actor_type'  => 'admin',
            'actor_id'    => $actor,
            'target_type' => 'certificate',
            'target_id'   => $id,
            'meta'        => [
                'code'      => $certificate['code'] ?? null,
                'type'      => $certificate['type'] ?? null,
                'recipient' => $certificate['recipient_name'] ?? null,
                'subject'   => $certificate['subject_title'] ?? null,
            ],
        ]);
    }

    public static function restore(int $id, string $actor = 'admin'): void
    {
        Db::update('certificates', [
            'revoked_at'    => null,
            'revoke_reason' => null,
            'updated_at'    => now(),
        ], 'id = :target_id', ['target_id' => $id]);

        Audit::log('certificate.restored', [
            'actor_type'  => 'admin',
            'actor_id'    => $actor,
            'target_type' => 'certificate',
            'target_id'   => $id,
        ]);
    }

    public static function markDownloaded(int $id): void
    {
        Db::run(
            'UPDATE certificates SET download_count = download_count + 1, last_downloaded_at = :now WHERE id = :id',
            ['now' => now(), 'id' => $id]
        );
    }

    /**
     * Sertifikat yang bisa diunduh lewat halaman publik (tab Download) untuk satu
     * email: diterbitkan dulu bila sudah menjadi haknya (sama seperti di portal:
     * author/presenter/participant dari paper lunas, panitia, workshop), lalu
     * semua sertifikat ber-email itu yang belum dicabut dan edisinya sudah rilis.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function downloadableForEmail(string $email): array
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return [];
        }

        $released = [];
        $isReleased = static function (int $editionId) use (&$released): bool {
            return $released[$editionId] ??= self::isReleased(EditionRepo::find($editionId));
        };

        foreach (PaperAuthorRepo::papersForEmailAllEditions($email) as $paper) {
            $editionId = (int) $paper['edition_id'];
            $person    = PaperAuthorRepo::find((int) $paper['me_id']);
            if ($person === null || !$isReleased($editionId) || AuthorRepo::isWithdrawn($paper)) {
                continue;
            }
            $registration = RegistrationRepo::findByAuthor((int) $paper['id']);
            $invoice      = InvoiceRepo::findForAuthor((int) $paper['id']);
            self::ensureForPerson($editionId, $person, self::eligibleTypesForPerson($editionId, $paper, $person, $registration, $invoice));
        }

        $committee = [];
        foreach (CommitteeRepo::forEmailAllEditions($email) as $row) {
            $committee[(int) $row['edition_id']][] = $row;
        }
        foreach ($committee as $editionId => $rows) {
            if ($isReleased($editionId)) {
                self::ensureForCommittee($editionId, $rows);
            }
        }

        foreach (Db::all('SELECT DISTINCT edition_id FROM workshop_registrations WHERE email = ?', [$email]) as $row) {
            if ($isReleased((int) $row['edition_id'])) {
                self::workshopCertificates((int) $row['edition_id'], $email, true);
            }
        }

        $rows = Db::all(
            'SELECT c.*, e.name AS edition_name, e.year AS edition_year
             FROM certificates c JOIN editions e ON e.id = c.edition_id
             WHERE LOWER(TRIM(c.recipient_email)) = ? AND c.revoked_at IS NULL
             ORDER BY e.year DESC, c.type, c.subject_title',
            [$email]
        );

        return array_values(array_filter($rows, static fn (array $c): bool => $isReleased((int) $c['edition_id'])));
    }

    /** Token link unduh publik untuk satu kode (HMAC, tidak bisa ditebak dari kodenya). */
    public static function linkToken(string $code): string
    {
        $file = storage_path('keys/certificate-link.key');
        if (!is_file($file)) {
            if (!is_dir(dirname($file))) {
                @mkdir(dirname($file), 0750, true);
            }
            @file_put_contents($file, bin2hex(random_bytes(32)), LOCK_EX);
            @chmod($file, 0640);
        }
        $secret = trim((string) @file_get_contents($file));
        if ($secret === '') {
            throw new \RuntimeException('Certificate link key is not available.');
        }

        return substr(hash_hmac('sha256', mb_strtoupper(trim($code)), $secret), 0, 32);
    }

    /** Link publik untuk membuka/mengunduh satu sertifikat (tab Download). */
    public static function downloadUrl(string $code): string
    {
        return abs_url('verify.php?view=' . urlencode($code) . '&t=' . self::linkToken($code));
    }

    public static function verifyUrl(string $code): string
    {
        return abs_url('verify.php?code=' . urlencode($code));
    }

    public static function isRevoked(array $certificate): bool
    {
        return ($certificate['revoked_at'] ?? null) !== null;
    }
}

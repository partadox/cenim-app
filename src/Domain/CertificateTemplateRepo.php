<?php

declare(strict_types=1);

namespace Cenim\Domain;

use Cenim\Core\Db;
use Cenim\Storage\StorageManager;

/**
 * Template sertifikat per jenis: ukuran halaman, gambar latar (opsional),
 * dan posisi setiap elemen.
 *
 * Koordinat disimpan dalam PERSEN lebar/tinggi halaman (0–100), bukan mm,
 * supaya tata letak tetap benar walau ukuran halaman diganti dan supaya
 * editor drag-and-drop di browser bisa langsung memakai angka yang sama.
 *
 * Jenis field (kind):
 *   text    → tulisan tetap (isi di field.value)
 *   name    → nama penerima
 *   affiliation → instansi penerima (field.value = awalan opsional, mis. "From")
 *   number  → nomor sertifikat (nomor induk template + "-001")
 *   subject → judul paper / nama penghargaan
 *   paper   → judul paper penerima (berguna di Award: subject = nama penghargaan)
 *   date    → tanggal terbit (field.value = tempat, bawaan "Surabaya, Indonesia")
 *   code    → kode verifikasi
 *   qr        → QR menuju halaman verifikasi (size = lebar dalam mm)
 *   signature → tanda tangan (size = lebar dalam mm): gambar template bila diunggah, kalau
 *               tidak tanda tangan chair dari Settings (sama dengan surat/LoA) + stempel konferensi
 *   line    → garis hias (size = tebal dalam 0,1 mm, width = panjang, color = warna)
 */
final class CertificateTemplateRepo
{
    public const KINDS = ['text', 'name', 'affiliation', 'number', 'subject', 'paper', 'date', 'code', 'qr', 'signature', 'line'];

    public const PAGE_SIZES   = ['A4', 'LETTER'];
    public const ORIENTATIONS = ['L', 'P'];

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM certificate_templates WHERE id = ?', [$id]);
    }

    public static function forType(int $editionId, string $type): ?array
    {
        return Db::one(
            'SELECT * FROM certificate_templates WHERE edition_id = ? AND type = ? ORDER BY id DESC LIMIT 1',
            [$editionId, $type]
        );
    }

    /** @return array<int,array<string,mixed>> semua jenis, dibuat bila belum ada */
    public static function allEnsured(int $editionId): array
    {
        $templates = [];

        foreach (array_keys((array) cfg('certificate_types', [])) as $type) {
            $templates[$type] = self::ensure($editionId, (string) $type);
        }

        return $templates;
    }

    /** Ambil template; buat dengan tata letak bawaan bila belum ada. */
    public static function ensure(int $editionId, string $type): array
    {
        $existing = self::forType($editionId, $type);
        if ($existing !== null) {
            return $existing;
        }

        // Jenis baru ikut memakai gambar latar template lain di edisi ini (mis. Award).
        $background = Db::value(
            'SELECT background_file_id FROM certificate_templates WHERE edition_id = ? AND background_file_id IS NOT NULL
             ORDER BY (type = \'award\') DESC, id LIMIT 1',
            [$editionId]
        );

        $id = Db::insert('certificate_templates', [
            'background_file_id' => $background !== null ? (int) $background : null,
            'edition_id'  => $editionId,
            'type'        => $type,
            'name'        => (string) (cfg('certificate_types.' . $type . '.label') ?? ucfirst($type)) . ' certificate',
            'page_size'   => 'A4',
            'orientation' => 'L',
            'fields_json' => json_encode(self::defaultFields($type), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            // Workshop tidak selalu ada tiap edisi: diaktifkan admin (Admin → Workshops).
            'is_active'   => $type === 'workshop' ? 0 : 1,
            'created_at'  => now(),
        ]);

        return self::find($id) ?? [];
    }

    public static function save(int $id, array $data): void
    {
        Db::update('certificate_templates', [
            'name'        => mb_substr(trim((string) ($data['name'] ?? '')), 0, 190),
            'page_size'   => in_array($data['page_size'] ?? '', self::PAGE_SIZES, true) ? $data['page_size'] : 'A4',
            'orientation' => in_array($data['orientation'] ?? '', self::ORIENTATIONS, true) ? $data['orientation'] : 'L',
            'is_active'   => !empty($data['is_active']) ? 1 : 0,
            'updated_at'  => now(),
        ], 'id = :target_id', ['target_id' => $id]);
    }

    /** Simpan tata letak hasil editor. */
    public static function saveFields(int $id, array $fields): void
    {
        Db::update('certificate_templates', [
            'fields_json' => json_encode(self::sanitizeFields($fields), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'updated_at'  => now(),
        ], 'id = :target_id', ['target_id' => $id]);

        // Tata letak berubah → PDF yang sudah tersimpan tidak valid lagi.
        self::invalidateCertificates($id);
    }

    public static function setBackground(int $id, ?int $fileId): void
    {
        Db::update('certificate_templates', [
            'background_file_id' => $fileId,
            'updated_at'         => now(),
        ], 'id = :target_id', ['target_id' => $id]);

        self::invalidateCertificates($id);
    }

    public static function setSignature(int $id, ?int $fileId): void
    {
        Db::update('certificate_templates', [
            'signature_file_id' => $fileId,
            'updated_at'        => now(),
        ], 'id = :target_id', ['target_id' => $id]);

        self::invalidateCertificates($id);
    }

    /** Buang cache PDF semua sertifikat yang memakai template ini. */
    public static function invalidateCertificates(int $templateId): int
    {
        return Db::update(
            'certificates',
            ['pdf_cache' => null, 'updated_at' => now()],
            'template_id = :template_id',
            ['template_id' => $templateId]
        );
    }

    /**
     * Field template tersimpan, dilengkapi field standar yang belum ada (mis.
     * template lama sebelum ada field instansi & nomor) dengan posisi bawaan —
     * jadi langsung muncul di editor tanpa perlu reset tata letak.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function fields(?array $template): array
    {
        $decoded = json_decode((string) ($template['fields_json'] ?? '[]'), true);
        $fields  = is_array($decoded) ? self::sanitizeFields($decoded) : [];

        if ($fields === []) {
            return $fields;
        }

        $keys = array_column($fields, 'key');
        foreach (self::defaultFields((string) ($template['type'] ?? 'author')) as $default) {
            if (in_array($default['kind'], ['affiliation', 'number'], true) && !in_array($default['key'], $keys, true)) {
                $fields[] = self::sanitizeFields([$default])[0];
            }
        }

        return $fields;
    }

    /** Simpan nomor induk sertifikat untuk template ini. */
    /** Aktif/nonaktifkan satu jenis sertifikat (template dibuat bila belum ada). */
    public static function setActive(int $editionId, string $type, bool $active): void
    {
        $template = self::ensure($editionId, $type);
        Db::update('certificate_templates', ['is_active' => $active ? 1 : 0, 'updated_at' => now()], 'id = :target_id', ['target_id' => (int) $template['id']]);
    }

    public static function setNumberBase(int $id, string $base): void
    {
        Db::update('certificate_templates', [
            'number_base' => mb_substr(trim($base), 0, 120) ?: null,
            'updated_at'  => now(),
        ], 'id = :target_id', ['target_id' => $id]);
    }

    public static function backgroundPath(?array $template): ?string
    {
        $fileId = (int) ($template['background_file_id'] ?? 0);
        if ($fileId <= 0) {
            return null;
        }

        $file = FileRepo::find($fileId);
        if ($file === null) {
            return null;
        }

        $path = StorageManager::forFile($file)->localPath($file);

        return $path !== null && is_file($path) ? $path : null;
    }

    public static function signaturePath(?array $template): ?string
    {
        $fileId = (int) ($template['signature_file_id'] ?? 0);
        if ($fileId <= 0) {
            return null;
        }

        $file = FileRepo::find($fileId);
        if ($file === null) {
            return null;
        }

        $path = StorageManager::forFile($file)->localPath($file);

        return $path !== null && is_file($path) ? $path : null;
    }

    /**
     * Tata letak bawaan (persen halaman, landscape) bergaya CENIM 2026, sama untuk
     * semua jenis: judul "Certificate", nomor, nama + garis emas, "From" instansi,
     * nama peran besar, judul paper / sesi bila ada, keterangan konferensi,
     * tanggal + "General Chair,", tanda tangan chair dari Settings, QR & kode.
     *
     * Per jenis yang berbeda hanya kalimatnya:
     *   reason  → baris sebelum peran       role    → teks peran (null = isi subject)
     *   lead    → baris sebelum judul       subject → kind isi judul (subject/paper/null)
     */
    public static function defaultFields(string $type): array
    {
        $spec = self::TYPE_TEXT[$type] ?? self::TYPE_TEXT['author'];

        return self::styledFields($spec);
    }

    /** Kalimat per jenis sertifikat (lihat defaultFields). */
    public const TYPE_TEXT = [
        'author'      => ['intro' => 'This certificate is awarded to', 'reason' => 'for the contribution as', 'role' => 'Author',
                          'lead' => 'of the paper entitled:', 'subject' => 'subject'],
        'presenter'   => ['intro' => 'This certificate is awarded to', 'reason' => 'for the contribution as', 'role' => 'Presenter',
                          'lead' => 'of the paper entitled:', 'subject' => 'subject'],
        'participant' => ['intro' => 'This certificate is awarded to', 'reason' => 'for the participation as', 'role' => 'Participant',
                          'lead' => null, 'subject' => null],
        'committee'   => ['intro' => 'This certificate is awarded to', 'reason' => 'for the dedication and contribution as', 'role' => null,
                          'lead' => null, 'subject' => 'subject'],
        'workshop'    => ['intro' => 'This certificate is awarded to', 'reason' => 'for participating in the', 'role' => null,
                          'lead' => null, 'subject' => 'subject'],
        'award'       => ['intro' => 'This certificate is proudly awarded to', 'reason' => 'in recognition of the', 'role' => null,
                          'lead' => 'for the paper entitled:', 'subject' => 'paper'],
        'reviewer'    => ['intro' => 'This certificate is awarded to', 'reason' => 'in appreciation of the valuable contribution as', 'role' => 'Reviewer',
                          'lead' => null, 'subject' => null],
        'keynote'     => ['intro' => 'This certificate is proudly awarded to', 'reason' => 'in appreciation of the contribution as', 'role' => 'Keynote Speaker',
                          'lead' => 'with the speech entitled:', 'subject' => 'subject'],
        'invited'     => ['intro' => 'This certificate is proudly awarded to', 'reason' => 'in appreciation of the contribution as', 'role' => 'Invited Speaker',
                          'lead' => 'in the', 'subject' => 'subject'],
        'moderator'   => ['intro' => 'This certificate is proudly awarded to', 'reason' => 'in appreciation of the contribution as', 'role' => 'Moderator',
                          'lead' => 'of the', 'subject' => 'subject'],
    ];

    private static function styledFields(array $t): array
    {
        $f = static fn (string $key, string $kind, string $label, string $value, float $y, int $size, bool $bold, string $color, float $width, string $font = 'sans', float $x = 50, bool $hidden = false): array
            => compact('key', 'kind', 'label', 'value', 'x', 'y', 'size', 'bold', 'color', 'width', 'font', 'hidden') + ['align' => 'C'];

        $hasLead = $t['lead'] !== null;
        // Tanpa judul paper/sesi di bawah peran → keterangan konferensi naik.
        $confY = $hasLead ? 66.6 : 58.6;

        $fields = [
            $f('heading', 'text', 'Heading', 'Certificate', 13.2, 58, true, '#033A80', 80, 'serif'),
            $f('number', 'number', 'Certificate number', 'No.', 25.6, 11, false, '#33415C', 70),
            $f('intro', 'text', 'Intro line', (string) $t['intro'], 28.6, 13, false, '#33415C', 80),
            $f('name', 'name', 'Recipient name', '', 31.6, 36, true, '#0B1A3E', 88),
            $f('gold_line', 'line', 'Gold line', '', 40.7, 14, false, '#F2B417', 53),
            $f('affiliation', 'affiliation', 'Affiliation', 'From', 42.4, 13, false, '#0B1A3E', 86),
            $f('for_line', 'text', 'Reason line', (string) $t['reason'], 47.4, 12, false, '#33415C', 80),
        ];

        if ($t['role'] !== null) {
            // Peran tetap (Author, Reviewer, ...) besar; subject (judul) di bawahnya.
            $fields[] = $f('role', 'text', 'Role', (string) $t['role'], 50.0, 23, true, '#033A80', 86);
            if ($hasLead) {
                $fields[] = $f('paper_line', 'text', 'Title line', (string) $t['lead'], 55.8, 12, false, '#33415C', 70);
                $fields[] = $f('subject', (string) $t['subject'], 'Paper / session title', '', 58.4, 15, true, '#0B1A3E', 77);
            }
        } else {
            // Peran dari subject (nama penghargaan, jabatan panitia, judul workshop).
            $fields[] = $f('subject', 'subject', 'Award / role / workshop', '', 50.0, 23, true, '#033A80', 86);
            if ($hasLead) {
                $fields[] = $f('paper_line', 'text', 'Title line', (string) $t['lead'], 55.8, 12, false, '#33415C', 70);
                $fields[] = $f('paper', (string) $t['subject'], 'Paper title', '', 58.4, 15, true, '#0B1A3E', 77);
            }
        }

        return array_merge($fields, [
            $f('conference', 'text', 'Conference', 'The 7th International Conference on Computer Engineering, Network, and Intelligent Multimedia (CENIM 2026)', $confY, 11, false, '#0B1A3E', 88),
            $f('venue', 'text', 'Venue', 'Hybrid Conference, 24-25 November 2026, Banyuwangi, Indonesia', $confY + 3.0, 11, false, '#33415C', 80),
            $f('place_date', 'text', 'Place and date', "Banyuwangi, 25 November 2026\nGeneral Chair,", 74.2, 11, false, '#33415C', 50),
            $f('date', 'date', 'Issue date', 'Banyuwangi, Indonesia', 74.2, 11, false, '#33415C', 50, 'sans', 50, true),
            ['key' => 'signature', 'kind' => 'signature', 'label' => 'Signature', 'value' => '', 'x' => 50, 'y' => 78.2, 'size' => 40, 'bold' => false, 'align' => 'C', 'color' => '#000000', 'width' => 40, 'font' => 'sans', 'hidden' => false],
            $f('signatory', 'text', 'Signatory', '', 86.4, 11, true, '#0B1A3E', 40),
            ['key' => 'qr', 'kind' => 'qr', 'label' => 'QR code', 'value' => '', 'x' => 14, 'y' => 71, 'size' => 22, 'bold' => false, 'align' => 'C', 'color' => '#000000', 'width' => 22, 'font' => 'sans', 'hidden' => false],
            $f('code', 'code', 'Verification code', '', 82.2, 7, false, '#33415C', 24, 'sans', 14),
        ]);
    }

    /** Bersihkan & batasi nilai field dari editor sebelum disimpan. */
    public static function sanitizeFields(array $fields): array
    {
        $clean = [];

        foreach ($fields as $field) {
            if (!is_array($field) || ($field['key'] ?? '') === '') {
                continue;
            }

            $kind = in_array($field['kind'] ?? '', self::KINDS, true) ? (string) $field['kind'] : 'text';

            $clean[] = [
                'key'    => mb_substr(preg_replace('/[^a-z0-9_]/i', '', (string) $field['key']) ?? '', 0, 40),
                'kind'   => $kind,
                'label'  => mb_substr(trim((string) ($field['label'] ?? $field['key'])), 0, 60),
                'value'  => mb_substr((string) ($field['value'] ?? ''), 0, 300),
                'x'      => self::clamp((float) ($field['x'] ?? 50), 0, 100),
                'y'      => self::clamp((float) ($field['y'] ?? 50), 0, 100),
                'size'   => (int) self::clamp((float) ($field['size'] ?? 12), 5, 60),
                'bold'   => !empty($field['bold']),
                'align'  => in_array($field['align'] ?? 'C', ['L', 'C', 'R'], true) ? (string) $field['align'] : 'C',
                'color'  => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($field['color'] ?? '')) === 1
                    ? (string) $field['color']
                    : '#101e41',
                'width'  => self::clamp((float) ($field['width'] ?? 60), 5, 100),
                'hidden' => !empty($field['hidden']),
                'font'   => in_array($field['font'] ?? '', ['sans', 'serif', 'script'], true) ? (string) $field['font'] : 'sans',
            ];
        }

        return $clean;
    }

    private static function clamp(float $value, float $min, float $max): float
    {
        return round(max($min, min($max, $value)), 2);
    }
}

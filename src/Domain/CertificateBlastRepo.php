<?php

declare(strict_types=1);

namespace Cenim\Domain;

use Cenim\Core\Audit;
use Cenim\Core\Db;
use Cenim\Core\Mailer;

/**
 * Email blast sertifikat (Admin → Certificates → Email blast).
 *
 * Satu blast = satu jenis sertifikat + subject + isi email (HTML dari editor).
 * Penerima = sertifikat valid jenis itu yang punya email, satu email per
 * sertifikat; link di email langsung membuka sertifikat orang itu di halaman
 * Download (CertificateRepo::downloadUrl). Pengiriman berjalan per kelompok
 * kecil dari browser (api/certificate-blast-send.php) sehingga tidak terkena
 * batas waktu PHP dan bisa dilanjutkan kapan saja.
 */
final class CertificateBlastRepo
{
    public const STATUSES = ['draft', 'sending', 'done'];

    /** Variabel yang bisa dipakai di subject dan isi email => keterangan. */
    public const VARIABLES = [
        'name'             => 'Recipient name',
        'certificate_type' => 'Certificate type (e.g. Presenter)',
        'subject_title'    => 'Paper title / award / role on the certificate',
        'code'             => 'Verification code',
        'download_link'    => 'Link to open and download the certificate',
        'download_button'  => 'Button that opens the certificate',
        'edition_name'     => 'Conference name (e.g. CENIM 2026)',
    ];

    public static function defaultSubject(): string
    {
        return '[{edition_name}] Your {certificate_type} Certificate';
    }

    public static function defaultBody(): string
    {
        return '<p>Dear {name},</p>'
            . '<p>Thank you for taking part in {edition_name}. Your <strong>{certificate_type} certificate</strong> is now available.</p>'
            . '<p>{download_button}</p>'
            . '<p>If the button does not work, open this link: {download_link}</p>'
            . '<p>The certificate opens in your browser. Click <strong>Download PDF</strong> to save it. '
            . 'You can check that it is genuine with the verification code <strong>{code}</strong>.</p>'
            . '<p>If your name or details are not correct, please reply to this email.</p>';
    }

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM certificate_blasts WHERE id = ?', [$id]);
    }

    /** @return array<int,array<string,mixed>> blast + jumlah per status */
    public static function all(int $editionId): array
    {
        return Db::all(
            "SELECT b.*,
                    (SELECT COUNT(*) FROM certificate_blast_items i WHERE i.blast_id = b.id) AS total,
                    (SELECT COUNT(*) FROM certificate_blast_items i WHERE i.blast_id = b.id AND i.status = 'sent') AS sent,
                    (SELECT COUNT(*) FROM certificate_blast_items i WHERE i.blast_id = b.id AND i.status = 'failed') AS failed
             FROM certificate_blasts b WHERE b.edition_id = ? ORDER BY b.id DESC",
            [$editionId]
        );
    }

    public static function create(int $editionId, string $type, string $subject, string $body): int
    {
        return Db::insert('certificate_blasts', [
            'edition_id' => $editionId,
            'type'       => $type,
            'subject'    => mb_substr(trim($subject), 0, 255),
            'body_html'  => $body,
            'status'     => 'draft',
            'created_at' => now(),
        ]);
    }

    public static function update(int $id, string $type, string $subject, string $body): void
    {
        Db::update('certificate_blasts', [
            'type'       => $type,
            'subject'    => mb_substr(trim($subject), 0, 255),
            'body_html'  => $body,
            'updated_at' => now(),
        ], 'id = :target_id', ['target_id' => $id]);
    }

    public static function delete(int $id): void
    {
        Db::run('DELETE FROM certificate_blast_items WHERE blast_id = ?', [$id]);
        Db::run('DELETE FROM certificate_blasts WHERE id = ?', [$id]);
    }

    /** Sertifikat valid jenis ini yang punya email (calon penerima). */
    public static function candidates(int $editionId, string $type): array
    {
        return array_values(array_filter(
            Db::all(
                'SELECT * FROM certificates WHERE edition_id = ? AND type = ? AND revoked_at IS NULL
                 AND recipient_email IS NOT NULL AND TRIM(recipient_email) != \'\' ORDER BY recipient_name',
                [$editionId, $type]
            ),
            static fn (array $c): bool => filter_var(trim((string) $c['recipient_email']), FILTER_VALIDATE_EMAIL) !== false
        ));
    }

    /** Jumlah sertifikat jenis ini yang TIDAK punya email (tidak bisa dikirimi). */
    public static function withoutEmail(int $editionId, string $type): int
    {
        return (int) Db::value(
            "SELECT COUNT(*) FROM certificates WHERE edition_id = ? AND type = ? AND revoked_at IS NULL
             AND (recipient_email IS NULL OR TRIM(recipient_email) = '')",
            [$editionId, $type]
        );
    }

    /**
     * Tambahkan penerima yang belum ada (sertifikat yang terbit setelah blast dibuat
     * ikut masuk). Penerima yang sudah ada tidak berubah statusnya.
     */
    public static function syncItems(array $blast): int
    {
        $added = 0;
        foreach (self::candidates((int) $blast['edition_id'], (string) $blast['type']) as $certificate) {
            $exists = Db::value('SELECT 1 FROM certificate_blast_items WHERE blast_id = ? AND certificate_id = ?',
                [(int) $blast['id'], (int) $certificate['id']]);
            if ($exists !== null) {
                continue;
            }
            Db::insert('certificate_blast_items', [
                'blast_id'       => (int) $blast['id'],
                'certificate_id' => (int) $certificate['id'],
                'email'          => mb_strtolower(trim((string) $certificate['recipient_email'])),
                'name'           => (string) $certificate['recipient_name'],
                'status'         => 'pending',
                'created_at'     => now(),
            ]);
            $added++;
        }

        return $added;
    }

    /** @return array<int,array<string,mixed>> penerima + data sertifikat */
    public static function items(int $blastId): array
    {
        return Db::all(
            'SELECT i.*, c.code, c.subject_title, c.revoked_at
             FROM certificate_blast_items i LEFT JOIN certificates c ON c.id = i.certificate_id
             WHERE i.blast_id = ? ORDER BY i.name, i.id',
            [$blastId]
        );
    }

    /** @return array{total:int,pending:int,sent:int,failed:int} */
    public static function counts(int $blastId): array
    {
        $counts = ['total' => 0, 'pending' => 0, 'sent' => 0, 'failed' => 0];
        foreach (Db::all('SELECT status, COUNT(*) AS n FROM certificate_blast_items WHERE blast_id = ? GROUP BY status', [$blastId]) as $row) {
            $counts[(string) $row['status']] = (int) $row['n'];
            $counts['total'] += (int) $row['n'];
        }

        return $counts;
    }

    /** Ganti {variabel} di teks; $html = true → nilai di-escape. */
    public static function fill(string $text, array $certificate, bool $html): string
    {
        $edition = EditionRepo::find((int) $certificate['edition_id']) ?? [];
        $url     = CertificateRepo::downloadUrl((string) $certificate['code']);
        $values  = [
            'name'             => (string) $certificate['recipient_name'],
            'certificate_type' => CertificateRepo::label((string) $certificate['type']),
            'subject_title'    => (string) ($certificate['subject_title'] ?? ''),
            'code'             => (string) $certificate['code'],
            'edition_name'     => (string) ($edition['name'] ?? cfg('app_name')),
            'download_link'    => $url,
        ];

        $map = [];
        foreach ($values as $key => $value) {
            $map['{' . $key . '}'] = $html ? e($value) : $value;
        }
        if ($html) {
            $map['{download_link}']   = '<a href="' . e($url) . '" style="color:#003981">' . e($url) . '</a>';
            $map['{download_button}'] = '<a href="' . e($url) . '" style="background:#003981;color:#ffffff;text-decoration:none;'
                . 'padding:11px 20px;border-radius:6px;display:inline-block;font-weight:bold">Open my certificate</a>';
        } else {
            $map['{download_button}'] = $url;
        }

        return strtr($text, $map);
    }

    /**
     * Kirim email blast ke satu sertifikat (dipakai blast, kirim ulang, dan tes).
     * $toEmail diisi untuk email tes (dikirim ke admin, bukan ke penerima).
     */
    public static function sendOne(array $blast, array $certificate, ?string $toEmail = null): bool
    {
        return Mailer::send(
            $toEmail ?? trim((string) $certificate['recipient_email']),
            (string) $certificate['recipient_name'],
            self::fill((string) $blast['subject'], $certificate, false),
            'certificate_blast',
            ['bodyHtml' => self::fill((string) $blast['body_html'], $certificate, true)]
        );
    }

    /** Kirim ke satu penerima blast dan catat statusnya. */
    public static function sendItem(array $blast, array $item): bool
    {
        $certificate = CertificateRepo::find((int) $item['certificate_id']);
        $ok = false;
        $error = null;

        if ($certificate === null || CertificateRepo::isRevoked($certificate)) {
            $error = 'Certificate deleted or revoked';
        } else {
            $ok = self::sendOne($blast, $certificate);
            $error = $ok ? null : 'Sending failed (see Admin → Logs → mail)';
        }

        Db::update('certificate_blast_items', [
            'status'   => $ok ? 'sent' : 'failed',
            'error'    => $error,
            'attempts' => (int) $item['attempts'] + 1,
            'sent_at'  => $ok ? now() : $item['sent_at'],
        ], 'id = :target_id', ['target_id' => (int) $item['id']]);

        return $ok;
    }

    /**
     * Kirim kelompok berikutnya (yang masih pending). Dipanggil berulang dari
     * browser sampai selesai. Batas jumlah dan waktu per panggilan.
     *
     * @return array{total:int,pending:int,sent:int,failed:int,status:string}
     */
    public static function sendBatch(array $blast, int $limit = 5, int $seconds = 20): array
    {
        $started = time();
        if ((string) $blast['status'] !== 'sending') {
            Db::update('certificate_blasts', ['status' => 'sending', 'started_at' => $blast['started_at'] ?? now(), 'updated_at' => now()],
                'id = :target_id', ['target_id' => (int) $blast['id']]);
        }

        $items = Db::all(
            "SELECT * FROM certificate_blast_items WHERE blast_id = ? AND status = 'pending' ORDER BY id LIMIT ?",
            [(int) $blast['id'], $limit]
        );
        foreach ($items as $item) {
            self::sendItem($blast, $item);
            if (time() - $started >= $seconds) {
                break;
            }
        }

        $counts = self::counts((int) $blast['id']);
        $status = $counts['pending'] === 0 ? 'done' : 'sending';
        Db::update('certificate_blasts', [
            'status'      => $status,
            'finished_at' => $status === 'done' ? now() : null,
            'updated_at'  => now(),
        ], 'id = :target_id', ['target_id' => (int) $blast['id']]);

        if ($status === 'done' && (string) $blast['status'] !== 'done') {
            Audit::log('certificate.blast_done', ['actor_type' => 'admin', 'actor_id' => 'admin', 'target_type' => 'certificate_blast',
                'target_id' => (int) $blast['id'], 'meta' => $counts]);
        }

        return $counts + ['status' => $status];
    }

    /** Kembalikan penerima yang gagal ke antrean (untuk dikirim ulang). */
    public static function retryFailed(int $blastId): int
    {
        $n = Db::update('certificate_blast_items', ['status' => 'pending', 'error' => null],
            "blast_id = :blast_id AND status = 'failed'", ['blast_id' => $blastId]);
        if ($n > 0) {
            Db::update('certificate_blasts', ['status' => 'sending', 'finished_at' => null, 'updated_at' => now()],
                'id = :target_id', ['target_id' => $blastId]);
        }

        return $n;
    }

    /** Blast terakhir untuk satu jenis (template kirim satu sertifikat), atau isi bawaan. */
    public static function templateFor(int $editionId, string $type): array
    {
        return Db::one('SELECT * FROM certificate_blasts WHERE edition_id = ? AND type = ? ORDER BY id DESC LIMIT 1', [$editionId, $type])
            ?? ['id' => 0, 'edition_id' => $editionId, 'type' => $type, 'subject' => self::defaultSubject(), 'body_html' => self::defaultBody()];
    }
}

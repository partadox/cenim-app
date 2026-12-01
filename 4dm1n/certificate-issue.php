<?php
/**
 * Terbitkan sertifikat.
 *   type=<jenis>&scope=all       → massal untuk semua penerima jenis itu
 *   type=award&author_id=..      → penghargaan manual untuk satu orang (id paper_authors)
 *   type=<jenis>&source=manual|database|csv → form "Issue certificate": satu orang
 *                                   (manual / pilih dari database) atau banyak dari CSV
 */

declare(strict_types=1);

require __DIR__ . '/_boot.php';

use Cenim\Core\Audit;
use Cenim\Core\Csrf;
use Cenim\Core\Db;
use Cenim\Core\Response;
use Cenim\Core\Session;
use Cenim\Domain\PaperAuthorRepo;
use Cenim\Domain\CertificateRepo;
use Cenim\Support\Csv;

if (!is_post()) {
    Response::redirect(admin_url('certificates.php'));
}

Csrf::verify();

$editionId = (int) (current_edition()['id'] ?? 0);
$type      = (string) input('type', '');

if (!in_array($type, CertificateRepo::types(), true)) {
    Session::flash('error', 'Unknown certificate type.');
    Response::redirect(admin_url('certificates.php'));
}

// ── Form "Issue certificate": jenis apa pun, penerima manual / database / CSV ──
$source = (string) input('source', '');
if (in_array($source, ['manual', 'database', 'csv'], true)) {
    $rows = [];
    $defaultSubject = trim((string) input('subject', ''));

    if ($source === 'manual') {
        $rows[] = ['name' => trim((string) input('name', '')), 'affiliation' => trim((string) input('affiliation', '')),
            'email' => trim((string) input('email', '')), 'subject' => $defaultSubject, 'ref_type' => 'manual', 'ref_id' => null];
    } elseif ($source === 'database') {
        [$kind, $refId] = array_pad(explode(':', (string) input('person_ref', ''), 2), 2, '0');
        $refId = (int) $refId;
        $person = match ($kind) {
            'pa'    => Db::one('SELECT pa.name, pa.email, pa.affiliation FROM paper_authors pa WHERE pa.id = ? AND pa.edition_id = ?', [$refId, $editionId]),
            'com'   => Db::one('SELECT name, email, affiliation FROM committee WHERE id = ? AND edition_id = ?', [$refId, $editionId]),
            'spk'   => Db::one('SELECT name, NULL AS email, affiliation FROM speakers WHERE id = ? AND edition_id = ?', [$refId, $editionId]),
            default => null,
        };
        if ($person === null) {
            Session::flash('error', 'Choose a person from the search results first.');
            Response::redirect(admin_url('certificates.php'));
        }
        $rows[] = ['name' => (string) $person['name'], 'affiliation' => $person['affiliation'] ?? null, 'email' => $person['email'] ?? null,
            'subject' => $defaultSubject, 'ref_type' => ['pa' => 'paper_author', 'com' => 'committee', 'spk' => 'speaker'][$kind], 'ref_id' => $refId];
    } else {
        $file = $_FILES['csv'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            Session::flash('error', 'Please choose a CSV file.');
            Response::redirect(admin_url('certificates.php'));
        }
        try {
            $csv = Csv::read((string) $file['tmp_name'], 2000);
        } catch (RuntimeException $e) {
            Session::flash('error', 'The CSV file cannot be read: ' . $e->getMessage());
            Response::redirect(admin_url('certificates.php'));
        }
        $map = Csv::guessMapping($csv['headers'], CertificateRepo::CSV_COLUMNS);
        if (($map['name'] ?? null) === null) {
            Session::flash('error', 'The CSV file needs a "name" column. See the column notes in the Issue certificate window.');
            Response::redirect(admin_url('certificates.php'));
        }
        $col = static fn (array $line, string $field): string => ($map[$field] ?? null) !== null ? trim((string) ($line[$map[$field]] ?? '')) : '';
        foreach ($csv['rows'] as $line) {
            $row = ['name' => $col($line, 'name'), 'affiliation' => $col($line, 'affiliation'), 'email' => $col($line, 'email'),
                'subject' => $col($line, 'subject') !== '' ? $col($line, 'subject') : $defaultSubject, 'ref_type' => 'manual', 'ref_id' => null];
            // paper_id: hubungkan ke author paper itu yang namanya sama (judul paper ikut tampil di Award).
            $paperId = $col($line, 'paper_id');
            if ($paperId !== '') {
                $match = Db::one(
                    'SELECT pa.id, a.paper_title FROM paper_authors pa JOIN authors a ON a.id = pa.author_id
                     WHERE a.edition_id = ? AND a.paper_id = ? AND LOWER(TRIM(pa.name)) = LOWER(?) LIMIT 1',
                    [$editionId, $paperId, $row['name']]
                );
                if ($match !== null) {
                    $row['ref_type'] = 'paper_author';
                    $row['ref_id']   = (int) $match['id'];
                } elseif ($row['subject'] === '' && in_array($type, [CertificateRepo::TYPE_AUTHOR, CertificateRepo::TYPE_PRESENTER], true)) {
                    $row['subject'] = (string) (Db::value('SELECT paper_title FROM authors WHERE edition_id = ? AND paper_id = ?', [$editionId, $paperId]) ?? '');
                }
            }
            $rows[] = $row;
        }
    }

    $issued  = 0;
    $skipped = [];
    foreach ($rows as $row) {
        $result = CertificateRepo::issueCustom($editionId, $type, $row);
        if ($result['created']) {
            $issued++;
        } else {
            $skipped[] = ($row['name'] !== '' ? $row['name'] : '(no name)') . ' — ' . $result['error'];
        }
    }

    if ($issued > 0) {
        Audit::log('certificate.issued_manual', ['actor_type' => 'admin', 'actor_id' => 'admin',
            'meta' => ['type' => $type, 'source' => $source, 'issued' => $issued, 'skipped' => count($skipped)]]);
    }

    $note = $skipped !== [] ? ' Skipped ' . count($skipped) . ': ' . implode('; ', array_slice($skipped, 0, 8)) . (count($skipped) > 8 ? '; …' : '') . '.' : '';
    Session::flash($issued > 0 ? 'success' : 'error', ($issued > 0
        ? $issued . ' ' . CertificateRepo::label($type) . ' certificate(s) issued.'
        : 'No certificate issued.') . $note);
    Response::redirect(admin_url('certificates.php'));
}

// ── Penghargaan: satu penerima, judul ditulis admin ─────────────────────────
if ($type === CertificateRepo::TYPE_AWARD) {
    $personId = input_int('author_id');   // id paper_authors (lihat api/author-search.php)
    $title    = trim((string) input('award_title', ''));
    $person   = $personId > 0 ? PaperAuthorRepo::find($personId) : null;

    if ($person === null || (int) $person['edition_id'] !== $editionId) {
        Session::flash('error', 'Choose a valid recipient for the award.');
        Response::redirect(admin_url('certificates.php'));
    }

    if (mb_strlen($title) < 3) {
        Session::flash('error', 'Please write the award title (at least 3 characters).');
        Response::redirect(admin_url('certificates.php'));
    }

    $certificate = CertificateRepo::ensure([
        'edition_id'            => $editionId,
        'type'                  => CertificateRepo::TYPE_AWARD,
        'recipient_name'        => (string) $person['name'],
        'recipient_email'       => $person['email'] ?? null,
        'recipient_affiliation' => $person['affiliation'] ?? null,
        'recipient_ref_type'    => 'paper_author',
        'recipient_ref_id'      => (int) $person['id'],
        'subject_title'         => $title,
    ]);

    Session::flash('success', 'Award certificate ' . ($certificate['code'] ?? '') . ' issued for '
        . $person['name'] . '.');
    Response::redirect(admin_url('certificates.php'));
}

$result = CertificateRepo::issueBulk($editionId, $type);

if ($result['issued'] === 0 && $result['existing'] === 0) {
    Session::flash('info', 'No eligible recipient for ' . CertificateRepo::label($type)
        . ' certificates yet (paid registrations only).');
} else {
    Session::flash('success', sprintf(
        '%d %s certificate(s) issued, %d already existed.',
        $result['issued'],
        CertificateRepo::label($type),
        $result['existing']
    ));
}

Response::redirect(admin_url('certificates.php'));

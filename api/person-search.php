<?php
/**
 * Pencarian orang untuk form "Issue certificate": author (per orang, termasuk
 * co-author), panitia/reviewer (tabel committee), dan keynote speaker.
 * Hasil: ref "pa:ID" | "com:ID" | "spk:ID" + data yang dipakai mengisi form.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Cenim\Core\AdminAuth;
use Cenim\Core\Csrf;
use Cenim\Core\Db;
use Cenim\Core\Response;
use Cenim\Domain\EditionRepo;

panel_boot('admin');
AdminAuth::requireLogin();
AdminAuth::applyEditionView();

if (!is_post()) {
    Response::json(['error' => 'POST required.'], 405);
}

Csrf::verify();

$term = trim((string) input('q', ''));
if (mb_strlen($term) < 2) {
    Response::json(['results' => []]);
}

$editionId = EditionRepo::contextId();
$like      = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
$results   = [];

foreach (Db::all(
    "SELECT pa.id, a.paper_id, a.paper_title, pa.name, pa.email, pa.affiliation
     FROM paper_authors pa JOIN authors a ON a.id = pa.author_id
     WHERE pa.edition_id = ? AND a.paper_status != 'withdrawn'
       AND (a.paper_id LIKE ? ESCAPE '\\' OR pa.name LIKE ? ESCAPE '\\' OR pa.email LIKE ? ESCAPE '\\' OR a.paper_title LIKE ? ESCAPE '\\')
     ORDER BY a.paper_id, pa.position LIMIT 12",
    [$editionId, $like, $like, $like, $like]
) as $row) {
    $isParticipant = str_starts_with((string) $row['paper_id'], 'NP-');
    $results[] = [
        'ref'         => 'pa:' . (int) $row['id'],
        'name'        => (string) $row['name'],
        'email'       => (string) ($row['email'] ?? ''),
        'affiliation' => (string) ($row['affiliation'] ?? ''),
        'subject'     => $isParticipant ? '' : (string) ($row['paper_title'] ?? ''),
        'kind'        => $isParticipant ? 'Participant' : 'Author',
        'info'        => (string) $row['paper_id'] . ($isParticipant ? '' : ' · ' . mb_strimwidth((string) ($row['paper_title'] ?? ''), 0, 60, '…')),
    ];
}

foreach (Db::all(
    "SELECT id, name, email, affiliation, role FROM committee
     WHERE edition_id = ? AND (name LIKE ? ESCAPE '\\' OR email LIKE ? ESCAPE '\\' OR role LIKE ? ESCAPE '\\')
     ORDER BY sort, id LIMIT 8",
    [$editionId, $like, $like, $like]
) as $row) {
    $results[] = [
        'ref'         => 'com:' . (int) $row['id'],
        'name'        => (string) $row['name'],
        'email'       => (string) ($row['email'] ?? ''),
        'affiliation' => (string) ($row['affiliation'] ?? ''),
        'subject'     => (string) ($row['role'] ?? ''),
        'kind'        => 'Committee',
        'info'        => (string) ($row['role'] ?? ''),
    ];
}

foreach (Db::all(
    "SELECT id, name, affiliation FROM speakers
     WHERE edition_id = ? AND (name LIKE ? ESCAPE '\\' OR affiliation LIKE ? ESCAPE '\\')
     ORDER BY sort, id LIMIT 6",
    [$editionId, $like, $like]
) as $row) {
    $results[] = [
        'ref'         => 'spk:' . (int) $row['id'],
        'name'        => (string) $row['name'],
        'email'       => '',
        'affiliation' => (string) ($row['affiliation'] ?? ''),
        'subject'     => '',
        'kind'        => 'Speaker',
        'info'        => (string) ($row['affiliation'] ?? ''),
    ];
}

Response::json(['results' => $results]);

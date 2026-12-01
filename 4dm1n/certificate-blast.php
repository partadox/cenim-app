<?php
/**
 * Satu email blast sertifikat: tulis subject + isi (editor, variabel), kirim tes,
 * mulai/lanjutkan pengiriman (berjalan per kelompok dari browser lewat
 * api/certificate-blast-send.php), lihat status tiap penerima, kirim ulang satu.
 */

declare(strict_types=1);

require __DIR__ . '/_boot.php';

use Cenim\Core\Csrf;
use Cenim\Core\Response;
use Cenim\Core\Session;
use Cenim\Core\View;
use Cenim\Domain\CertificateBlastRepo;
use Cenim\Domain\CertificateRepo;

$edition   = current_edition();
$editionId = (int) ($edition['id'] ?? 0);
$id        = input_int('id');
$blast     = $id > 0 ? CertificateBlastRepo::find($id) : null;

if ($id > 0 && ($blast === null || (int) $blast['edition_id'] !== $editionId)) {
    Response::abort(404, 'Email blast not found in the active edition.');
}

$self = static fn (?int $blastId = null, string $query = ''): string
    => admin_url('certificate-blast.php' . ($blastId ? '?id=' . $blastId . $query : ''));

if (is_post()) {
    Csrf::verify();
    $action = (string) input('action', 'save');

    if ($action === 'save') {
        $type    = (string) input('type', '');
        $subject = trim((string) input('subject', ''));
        $body    = trim((string) input('body', ''));
        if (!in_array($type, CertificateRepo::types(), true) || $subject === '' || $body === '') {
            Session::flash('error', 'Please choose the certificate type and fill in the subject and the email text.');
            Response::redirect($self($id ?: null));
        }
        if ($blast !== null && $blast['status'] !== 'draft' && $type !== $blast['type']) {
            Session::flash('error', 'The certificate type cannot be changed after sending has started.');
            Response::redirect($self($id));
        }
        if ($blast === null) {
            $id = CertificateBlastRepo::create($editionId, $type, $subject, $body);
        } else {
            CertificateBlastRepo::update($id, $type, $subject, $body);
        }
        Session::flash('success', 'Email blast saved.');
        Response::redirect($self($id));
    }

    if ($blast === null) {
        Response::redirect($self());
    }

    if ($action === 'test') {
        $to = trim((string) input('test_email', ''));
        $candidates = CertificateBlastRepo::candidates($editionId, (string) $blast['type']);
        $sample = $candidates[0] ?? CertificateRepo::byType($editionId, (string) $blast['type'])[0] ?? null;
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || $sample === null) {
            Session::flash('error', $sample === null
                ? 'There is no ' . CertificateRepo::label((string) $blast['type']) . ' certificate yet to use as an example.'
                : 'Please enter a valid email address for the test.');
        } else {
            $ok = CertificateBlastRepo::sendOne($blast, $sample, $to);
            Session::flash($ok ? 'success' : 'error', $ok
                ? 'Test email sent to ' . $to . ' (with the data of ' . $sample['recipient_name'] . ').'
                : 'The test email could not be sent. See Admin → Logs.');
        }
        Response::redirect($self($id));
    }

    if ($action === 'start') {
        if (!CertificateRepo::isReleased($edition)) {
            Session::flash('error', 'Certificates are not released yet, so the download links would not open. Set the release date in Settings first.');
            Response::redirect($self($id));
        }
        $added = CertificateBlastRepo::syncItems($blast);
        $counts = CertificateBlastRepo::counts($id);
        if ($counts['pending'] === 0) {
            Session::flash('info', $counts['total'] === 0 ? 'There is no recipient with an email address for this certificate type.' : 'Everyone has been sent already.');
            Response::redirect($self($id));
        }
        Session::flash('info', 'Sending started' . ($added > 0 ? ' (' . $added . ' recipient(s) added)' : '') . '. Keep this page open until it is finished.');
        Response::redirect($self($id, '&run=1'));
    }

    if ($action === 'retry_failed') {
        $n = CertificateBlastRepo::retryFailed($id);
        Session::flash('info', $n . ' failed recipient(s) put back in the queue.');
        Response::redirect($self($id, $n > 0 ? '&run=1' : ''));
    }

    if ($action === 'send_item') {
        $item = \Cenim\Core\Db::one('SELECT * FROM certificate_blast_items WHERE id = ? AND blast_id = ?', [input_int('item_id'), $id]);
        if ($item !== null) {
            $ok = CertificateBlastRepo::sendItem($blast, $item);
            Session::flash($ok ? 'success' : 'error', ($ok ? 'Sent to ' : 'Could not send to ') . $item['name'] . ' (' . $item['email'] . ').');
        }
        Response::redirect($self($id));
    }

    if ($action === 'delete') {
        CertificateBlastRepo::delete($id);
        Session::flash('success', 'Email blast deleted.');
        Response::redirect(admin_url('certificate-blasts.php'));
    }

    Response::redirect($self($id));
}

$type = (string) ($blast['type'] ?? input('type', CertificateRepo::TYPE_PRESENTER));

View::render('admin/certificate_blast', [
    'title'       => $blast === null ? 'New email blast' : 'Email blast — ' . CertificateRepo::label((string) $blast['type']),
    'subtitle'    => ($edition['name'] ?? '') . ' — each recipient gets a link to their own certificate',
    'active'      => 'certificates',
    'edition'     => $edition,
    'blast'       => $blast,
    'values'      => [
        'type'    => $type,
        'subject' => (string) ($blast['subject'] ?? CertificateBlastRepo::defaultSubject()),
        'body'    => (string) ($blast['body_html'] ?? CertificateBlastRepo::defaultBody()),
    ],
    'released'    => CertificateRepo::isReleased($edition),
    'perType'     => array_combine(CertificateRepo::types(), array_map(
        static fn (string $t): array => ['with' => count(CertificateBlastRepo::candidates($editionId, $t)), 'without' => CertificateBlastRepo::withoutEmail($editionId, $t)],
        CertificateRepo::types()
    )),
    'counts'      => $blast !== null ? CertificateBlastRepo::counts((int) $blast['id']) : null,
    'items'       => $blast !== null ? CertificateBlastRepo::items((int) $blast['id']) : [],
    'autoRun'     => input('run') === '1',
    'assets'      => ['datatables'],
], 'admin');

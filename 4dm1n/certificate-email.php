<?php
/**
 * Kirim satu sertifikat lewat email ke penerimanya (tombol amplop di daftar
 * sertifikat). Teks memakai email blast terakhir jenis itu, atau teks bawaan.
 */

declare(strict_types=1);

require __DIR__ . '/_boot.php';

use Cenim\Core\Csrf;
use Cenim\Core\Response;
use Cenim\Core\Session;
use Cenim\Domain\CertificateBlastRepo;
use Cenim\Domain\CertificateRepo;

if (!is_post()) {
    Response::redirect(admin_url('certificates.php'));
}

Csrf::verify();

$edition     = current_edition();
$editionId   = (int) ($edition['id'] ?? 0);
$certificate = CertificateRepo::find(input_int('id'));

if ($certificate === null || (int) $certificate['edition_id'] !== $editionId) {
    Session::flash('error', 'Certificate not found in the active edition.');
} elseif (filter_var(trim((string) $certificate['recipient_email']), FILTER_VALIDATE_EMAIL) === false) {
    Session::flash('error', $certificate['recipient_name'] . ' has no email address on this certificate.');
} elseif (CertificateRepo::isRevoked($certificate)) {
    Session::flash('error', 'This certificate is revoked.');
} elseif (!CertificateRepo::isReleased($edition)) {
    Session::flash('error', 'Certificates are not released yet, so the link would not open. Set the release date in Settings first.');
} else {
    $template = CertificateBlastRepo::templateFor($editionId, (string) $certificate['type']);
    $ok = CertificateBlastRepo::sendOne($template, $certificate);
    Session::flash($ok ? 'success' : 'error', $ok
        ? 'Certificate sent to ' . $certificate['recipient_name'] . ' (' . $certificate['recipient_email'] . ')'
            . ((int) $template['id'] > 0 ? ', using the text of the latest email blast.' : ', using the default text.')
        : 'The email could not be sent. See Admin → Logs.');
}

Response::redirect(admin_url('certificates.php'));

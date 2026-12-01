<?php
/**
 * Edit data penerima (nama, instansi, email) dan subjek satu sertifikat.
 */

declare(strict_types=1);

require __DIR__ . '/_boot.php';

use Cenim\Core\Csrf;
use Cenim\Core\Response;
use Cenim\Core\Session;
use Cenim\Domain\CertificateRepo;

if (!is_post()) {
    Response::redirect(admin_url('certificates.php'));
}

Csrf::verify();

$editionId   = (int) (current_edition()['id'] ?? 0);
$certificate = CertificateRepo::find(input_int('id'));
$name        = trim((string) input('name', ''));
$email       = trim((string) input('email', ''));

if ($certificate === null || (int) $certificate['edition_id'] !== $editionId) {
    Session::flash('error', 'Certificate not found in the active edition.');
} elseif (mb_strlen($name) < 2) {
    Session::flash('error', 'Please write the recipient name.');
} elseif ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    Session::flash('error', 'The email address is not valid.');
} else {
    CertificateRepo::updateDetails((int) $certificate['id'], $name, (string) input('affiliation', ''), $email, (string) input('subject', ''));
    Session::flash('success', 'Certificate ' . $certificate['code'] . ' updated.');
}

Response::redirect(admin_url('certificates.php'));

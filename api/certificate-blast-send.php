<?php
/**
 * Kirim kelompok berikutnya dari satu email blast sertifikat. Dipanggil berulang
 * oleh halaman Admin → Certificates → Email blast sampai semua terkirim.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Cenim\Core\AdminAuth;
use Cenim\Core\Csrf;
use Cenim\Core\Response;
use Cenim\Domain\CertificateBlastRepo;
use Cenim\Domain\CertificateRepo;
use Cenim\Domain\EditionRepo;

panel_boot('admin');
AdminAuth::requireLogin();
AdminAuth::applyEditionView();

if (!is_post()) {
    Response::json(['error' => 'POST required.'], 405);
}

Csrf::verify();

$blast = CertificateBlastRepo::find(input_int('id'));
if ($blast === null || (int) $blast['edition_id'] !== EditionRepo::contextId()) {
    Response::json(['error' => 'Email blast not found.'], 404);
}
if (!CertificateRepo::isReleased(EditionRepo::find((int) $blast['edition_id']))) {
    Response::json(['error' => 'Certificates are not released yet.'], 409);
}

@set_time_limit(60);
Response::json(CertificateBlastRepo::sendBatch($blast));

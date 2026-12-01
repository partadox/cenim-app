<?php
/**
 * Daftar email blast sertifikat + buat blast baru.
 */

declare(strict_types=1);

require __DIR__ . '/_boot.php';

use Cenim\Core\View;
use Cenim\Domain\CertificateBlastRepo;

$edition   = current_edition();
$editionId = (int) ($edition['id'] ?? 0);

View::render('admin/certificate_blasts', [
    'title'    => 'Certificate email blast',
    'subtitle' => ($edition['name'] ?? '') . ' — send each recipient a link to their own certificate',
    'active'   => 'certificates',
    'edition'  => $edition,
    'blasts'   => CertificateBlastRepo::all($editionId),
], 'admin');

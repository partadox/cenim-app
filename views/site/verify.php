<?php
/**
 * Halaman verifikasi sertifikat — berdiri sendiri (tanpa layout panel),
 * memakai tema warna CENIM agar selaras dengan situs.
 *
 * @var string     $tab        download|verify
 * @var string     $email
 * @var array|null $downloads  null = belum mencari
 * @var string|null $emailError
 * @var string     $code
 * @var array|null $certificate
 * @var string     $status  empty|not_found|valid|revoked|locked
 * @var int        $locked
 */

use Cenim\Core\RateLimit;
use Cenim\Core\Turnstile;
use Cenim\Domain\CertificateRepo;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certificate &middot; <?= e(cfg('app_name')) ?></title>
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="<?= e(Cenim\Domain\BrandingRepo::logoUrl()) ?>">
    <link rel="stylesheet" href="<?= e(cfg('cdn.bootstrap_css')) ?>">
    <link rel="stylesheet" href="<?= e(cfg('cdn.fontawesome_css')) ?>">
    <style>
        body { background: #f4f6fa; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1d2433; }
        .vf-wrap { max-width: 640px; margin: 0 auto; padding: 40px 16px 60px; }
        .vf-card { background: #fff; border: 1px solid #e3e8f0; border-radius: 12px; overflow: hidden; }
        .vf-head { background: #003981; color: #fff; padding: 18px 22px; }
        .vf-head small { color: #febd06; text-transform: uppercase; letter-spacing: 1px; font-size: 11px; }
        .vf-body { padding: 22px; }
        .vf-state { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 10px; font-size: 14px; }
        .vf-valid { background: #e6f6ed; border: 1px solid #cbeada; color: #12704a; }
        .vf-bad { background: #fdeaea; border: 1px solid #f7cfcf; color: #a3231f; }
        .vf-warn { background: #fff5e0; border: 1px solid #f6e3b8; color: #8a5a06; }
        .vf-state i { font-size: 22px; }
        dt { color: #6b7893; font-weight: 400; font-size: 13px; }
        dd { font-size: 14px; }
        code { color: #003981; background: rgba(0,57,129,.06); padding: 1px 5px; border-radius: 4px; }
        .vf-tabs { display: flex; gap: 6px; margin: -4px 0 18px; border-bottom: 1px solid #e3e8f0; }
        .vf-tabs a { padding: 8px 14px; font-size: 14px; color: #6b7893; text-decoration: none; border-bottom: 2px solid transparent; margin-bottom: -1px; }
        .vf-tabs a.active { color: #003981; font-weight: 600; border-bottom-color: #febd06; }
        .vf-item { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid #e3e8f0; border-radius: 10px; margin-bottom: 8px; }
        .vf-item i.fa-certificate { color: #003981; font-size: 20px; }
        .vf-item .vf-meta { font-size: 12px; color: #6b7893; }
    </style>
</head>
<body>
<div class="vf-wrap">
    <div class="vf-card">
        <div class="vf-head">
            <small>Certificate</small>
            <div style="font-size:17px;font-weight:600"><?= e(cfg('app_long_name')) ?></div>
        </div>
        <div class="vf-body">
            <nav class="vf-tabs">
                <a href="<?= e(base_url('verify.php?tab=download')) ?>" class="<?= $tab === 'download' ? 'active' : '' ?>"><i class="fa-solid fa-download me-1"></i>Download</a>
                <a href="<?= e(base_url('verify.php?tab=verify')) ?>" class="<?= $tab === 'verify' ? 'active' : '' ?>"><i class="fa-solid fa-shield-halved me-1"></i>Verification</a>
            </nav>

            <?php if ($tab === 'download'): ?>
            <form method="post" action="<?= e(base_url('verify.php?tab=download')) ?>" class="mb-4">
                <input type="hidden" name="lookup" value="email">
                <label class="form-label" for="email" style="font-size:13px">Email address</label>
                <input type="email" class="form-control mb-2" id="email" name="email" value="<?= e($email) ?>"
                       placeholder="The email you used for CENIM (EDAS, registration or committee)" required>
                <?php if (Turnstile::enabled()): ?>
                    <div class="cf-turnstile mb-2" data-sitekey="<?= e(Turnstile::siteKey()) ?>" data-theme="light"></div>
                <?php endif; ?>
                <button class="btn text-white" style="background:#003981" type="submit">
                    <i class="fa-solid fa-magnifying-glass me-1"></i>Show my certificates
                </button>
                <div class="form-text" style="font-size:12px">
                    Authors, presenters, participants, committee members, reviewers and speakers can download their certificates here.
                </div>
            </form>

            <?php if ($emailError !== null): ?>
                <div class="vf-state vf-warn"><i class="fa-solid fa-triangle-exclamation"></i><div><?= e($emailError) ?></div></div>
            <?php elseif ($downloads === []): ?>
                <div class="vf-state vf-bad">
                    <i class="fa-solid fa-circle-info"></i>
                    <div>
                        <b>No certificate found for this email.</b><br>
                        Use the same email as in EDAS or the registration form. Certificates appear after the payment is confirmed and the certificates are released.
                        If you think this is a mistake, please contact the secretariat at info.cenim@its.ac.id.
                    </div>
                </div>
            <?php elseif (is_array($downloads)): ?>
                <p style="font-size:13px" class="mb-2"><b><?= count($downloads) ?></b> certificate(s) found. Open one, then use <b>Download PDF</b>.</p>
                <?php foreach ($downloads as $item): ?>
                    <div class="vf-item">
                        <i class="fa-solid fa-certificate"></i>
                        <div class="flex-grow-1" style="min-width:0">
                            <div style="font-size:14px"><b><?= e(CertificateRepo::label((string) $item['type'])) ?></b> &middot; <?= e((string) $item['recipient_name']) ?></div>
                            <?php if (($item['subject_title'] ?? '') !== ''): ?>
                                <div class="vf-meta text-truncate" title="<?= e((string) $item['subject_title']) ?>"><?= e((string) $item['subject_title']) ?></div>
                            <?php endif; ?>
                            <div class="vf-meta"><?= e((string) $item['edition_name']) ?> &middot; <code><?= e((string) $item['code']) ?></code></div>
                        </div>
                        <a class="btn btn-sm text-white flex-shrink-0" style="background:#003981" target="_blank" rel="noopener"
                           href="<?= e(CertificateRepo::downloadUrl((string) $item['code'])) ?>"><i class="fa-solid fa-file-arrow-down me-1"></i>Open</a>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="vf-state vf-warn">
                    <i class="fa-solid fa-envelope"></i>
                    <div>Enter your email address to see the certificates you can download.</div>
                </div>
            <?php endif; ?>
            <?php else: ?>
            <form method="get" class="mb-4">
                <input type="hidden" name="tab" value="verify">
                <label class="form-label" for="code" style="font-size:13px">Verification code</label>
                <div class="input-group">
                    <input type="text" class="form-control" id="code" name="code" value="<?= e($code) ?>"
                           placeholder="CENIM<?= e((string) (Cenim\Domain\EditionRepo::active()['year'] ?? date('Y'))) ?>-AUT-0001" required>
                    <button class="btn text-white" style="background:#003981" type="submit">
                        <i class="fa-solid fa-magnifying-glass me-1"></i>Verify
                    </button>
                </div>
                <div class="form-text" style="font-size:12px">
                    The code is printed at the bottom of the certificate, next to the QR code.
                </div>
            </form>

            <?php if ($status === 'valid' && $certificate !== null): ?>
                <div class="vf-state vf-valid mb-3">
                    <i class="fa-solid fa-circle-check"></i>
                    <div>
                        <b>This certificate is valid.</b><br>
                        Issued by the conference secretariat.
                    </div>
                </div>

                <dl class="row mb-0">
                    <dt class="col-sm-5">Certificate type</dt>
                    <dd class="col-sm-7"><?= e(CertificateRepo::label((string) $certificate['type'])) ?></dd>

                    <dt class="col-sm-5">Issued to</dt>
                    <dd class="col-sm-7"><b><?= e((string) $certificate['recipient_name']) ?></b></dd>

                    <?php if (($certificate['recipient_affiliation'] ?? '') !== ''): ?>
                        <dt class="col-sm-5">Affiliation</dt>
                        <dd class="col-sm-7"><?= e((string) $certificate['recipient_affiliation']) ?></dd>
                    <?php endif; ?>

                    <?php if (($certificate['number'] ?? '') !== ''): ?>
                        <dt class="col-sm-5">Certificate number</dt>
                        <dd class="col-sm-7"><?= e((string) $certificate['number']) ?></dd>
                    <?php endif; ?>

                    <?php if (($certificate['subject_title'] ?? '') !== ''): ?>
                        <dt class="col-sm-5">For</dt>
                        <dd class="col-sm-7"><?= e((string) $certificate['subject_title']) ?></dd>
                    <?php endif; ?>

                    <dt class="col-sm-5">Edition</dt>
                    <dd class="col-sm-7"><?= e((string) ($certificate['edition_name'] ?? '')) ?></dd>

                    <dt class="col-sm-5">Issued on</dt>
                    <dd class="col-sm-7"><?= e(fmt_date((string) $certificate['issued_at'])) ?></dd>

                    <dt class="col-sm-5">Code</dt>
                    <dd class="col-sm-7 mb-0"><code><?= e((string) $certificate['code']) ?></code></dd>
                </dl>

            <?php elseif ($status === 'revoked' && $certificate !== null): ?>
                <div class="vf-state vf-bad mb-3">
                    <i class="fa-solid fa-circle-xmark"></i>
                    <div>
                        <b>This certificate is no longer valid.</b><br>
                        It was revoked by the secretariat<?= ($certificate['revoked_at'] ?? '') !== ''
                            ? ' on ' . e(fmt_date((string) $certificate['revoked_at'])) : '' ?>.
                    </div>
                </div>
                <dl class="row mb-0">
                    <dt class="col-sm-5">Code</dt>
                    <dd class="col-sm-7"><code><?= e((string) $certificate['code']) ?></code></dd>
                    <dt class="col-sm-5">Certificate type</dt>
                    <dd class="col-sm-7 mb-0"><?= e(CertificateRepo::label((string) $certificate['type'])) ?></dd>
                </dl>

            <?php elseif ($status === 'not_found'): ?>
                <div class="vf-state vf-bad">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <div>
                        <b>No certificate found with that code.</b><br>
                        Check the code carefully, or contact the secretariat if you believe it should be valid.
                    </div>
                </div>

            <?php elseif ($status === 'locked'): ?>
                <div class="vf-state vf-warn">
                    <i class="fa-solid fa-lock"></i>
                    <div>
                        <b>Too many lookups.</b><br>
                        Please wait <?= e(RateLimit::humanRetryAfter($locked)) ?> and try again.
                    </div>
                </div>

            <?php else: ?>
                <div class="vf-state vf-warn">
                    <i class="fa-solid fa-qrcode"></i>
                    <div>
                        Enter a code above, or scan the QR code printed on the certificate.
                    </div>
                </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <p class="text-center mt-3" style="font-size:12px;color:#6b7893">
        <?= e(cfg('app_long_name')) ?><br>
        Institut Teknologi Sepuluh Nopember (ITS), Surabaya, Indonesia
    </p>
</div>
<?php if ($tab === 'download' && Turnstile::enabled()): ?>
    <script src="<?= e(cfg('cdn.turnstile_js')) ?>" async defer></script>
<?php endif; ?>
</body>
</html>

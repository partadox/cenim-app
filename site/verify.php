<?php
/**
 * Halaman sertifikat publik (tanpa login), dua tab:
 *   Download     → masukkan email, tampil sertifikat yang bisa diunduh (dilindungi
 *                  Turnstile + pembatas percobaan); link unduh bertanda HMAC
 *                  (?view=KODE&t=TOKEN) membuka sertifikat HTML → PDF di browser.
 *   Verification → cek keaslian dari kode verifikasi.
 *
 * Dipanggil oleh index.php di web root untuk URL /verify.php — lihat deploy/index.php.
 * Hanya menampilkan data yang perlu untuk memastikan keaslian: jenis, nama
 * penerima, subjek, edisi, tanggal terbit, dan statusnya.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Cenim\Core\Logger;
use Cenim\Core\RateLimit;
use Cenim\Core\Response;
use Cenim\Core\Turnstile;
use Cenim\Core\View;
use Cenim\Domain\CertificateRepo;
use Cenim\Domain\EditionRepo;
use Cenim\Support\CertificateHtml;

/** Render halaman verifikasi. Dipanggil dari stub root. */
function cenim_render_verify(): void
{
    // ── Buka / unduh satu sertifikat dari link tab Download ─────────────────
    $view = trim((string) (input('view', '') ?? ''));
    if ($view !== '') {
        $certificate = CertificateRepo::findByCode($view);
        $token       = (string) (input('t', '') ?? '');
        if ($certificate === null || !hash_equals(CertificateRepo::linkToken((string) $certificate['code']), $token)
            || CertificateRepo::isRevoked($certificate)
            || !CertificateRepo::isReleased(EditionRepo::find((int) $certificate['edition_id']))) {
            Response::abort(404, 'This certificate link is not valid. Please search again with your email address.');
        }
        EditionRepo::setContext(EditionRepo::find((int) $certificate['edition_id']));
        CertificateRepo::markDownloaded((int) $certificate['id']);
        $sheet = CertificateHtml::preparePublic($certificate);
        View::render('certificate/document', [
            'sheets'   => [$sheet],
            'title'    => $sheet['title'],
            'backUrl'  => base_url('verify.php?tab=download'),
            'filename' => $sheet['filename'],
        ]);
        return;
    }

    // ── Tab Download: cari sertifikat dari email ─────────────────────────────
    $email        = '';
    $downloads    = null;
    $emailError   = null;
    $emailLocked  = 0;
    if (is_post() && input('lookup') === 'email') {
        $email = mb_strtolower(trim((string) input('email', '')));
        // Setiap pencarian dihitung, supaya halaman ini tidak dipakai menebak email.
        $emailLocked = RateLimit::retryAfter('cert_email', 'cert_email');
        if ($emailLocked > 0) {
            $emailError = 'Too many searches. Please wait ' . RateLimit::humanRetryAfter($emailLocked) . ' and try again.';
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $emailError = 'Please enter a valid email address.';
        } elseif (Turnstile::enabled() && ($turnstileError = Turnstile::check())) {
            $emailError = $turnstileError;
        } else {
            RateLimit::record('cert_email', 'cert_email', false);
            $downloads = CertificateRepo::downloadableForEmail($email);
            Logger::info('Pencarian sertifikat dari email', ['found' => count($downloads)]);
        }
    }

    $code = trim((string) (input('code', '') ?? ''));

    $certificate = null;
    $status      = 'empty';
    $locked      = 0;

    if ($code !== '') {
        // Pembatas agar halaman ini tidak dipakai menebak-nebak kode.
        $locked = RateLimit::retryAfter('verify', 'verify');

        if ($locked > 0) {
            $status = 'locked';
        } else {
            $certificate = CertificateRepo::findByCode($code);

            if ($certificate === null) {
                RateLimit::record('verify', 'verify', false);
                Logger::info('Verifikasi sertifikat: kode tidak ditemukan', ['code' => mb_substr($code, 0, 40)]);
                $status = 'not_found';
            } else {
                RateLimit::record('verify', 'verify', true);
                $status = CertificateRepo::isRevoked($certificate) ? 'revoked' : 'valid';
            }
        }
    }

    View::render('site/verify', [
        'tab'         => $code !== '' || input('tab') === 'verify' ? 'verify' : 'download',
        'email'       => $email,
        'downloads'   => $downloads,
        'emailError'  => $emailError,
        'code'        => $code,
        'certificate' => $certificate,
        'status'      => $status,
        'locked'      => $locked,
    ]);
}

// Bila diakses langsung (bukan lewat stub), tetap bisa dipakai.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    cenim_render_verify();
}

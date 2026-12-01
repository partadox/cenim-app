<?php
/**
 * @var array<int,array<string,mixed>> $blasts
 */

use Cenim\Domain\CertificateRepo;
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a href="<?= e(admin_url('certificates.php')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Certificates</a>
    <a href="<?= e(admin_url('certificate-blast.php')) ?>" class="btn btn-sm btn-navy ms-auto"><i class="fa-solid fa-plus me-1"></i>New blast</a>
</div>

<div class="cn-card">
    <div class="cn-card-head">
        <i class="fa-solid fa-paper-plane text-muted"></i>
        <h2>Email blasts</h2>
    </div>
    <div class="cn-card-body p-0">
        <table class="table table-sm align-middle mb-0" style="font-size:13px">
            <thead class="table-light">
                <tr><th>Certificate</th><th>Subject</th><th class="text-center">Recipients</th><th class="text-center">Sent</th><th class="text-center">Failed</th><th>Status</th><th>Created</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($blasts as $blast): ?>
                    <?php $pending = (int) $blast['total'] - (int) $blast['sent'] - (int) $blast['failed']; ?>
                    <tr>
                        <td><span class="cn-badge cn-badge-submitted"><?= e(CertificateRepo::label((string) $blast['type'])) ?></span></td>
                        <td><?= e((string) $blast['subject']) ?></td>
                        <td class="text-center"><?= (int) $blast['total'] ?></td>
                        <td class="text-center text-success"><?= (int) $blast['sent'] ?></td>
                        <td class="text-center <?= (int) $blast['failed'] > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= (int) $blast['failed'] ?></td>
                        <td>
                            <?php if ($blast['status'] === 'done'): ?>
                                <span class="cn-badge cn-badge-verified"><i class="fa-solid fa-check me-1"></i>finished</span>
                            <?php elseif ($blast['status'] === 'sending'): ?>
                                <span class="cn-badge cn-badge-unpaid">in progress · <?= $pending ?> left</span>
                            <?php else: ?>
                                <span class="cn-badge cn-badge-draft">draft</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size:12px"><?= e(fmt_dt((string) $blast['created_at'])) ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(admin_url('certificate-blast.php?id=' . (int) $blast['id'])) ?>"><i class="fa-solid fa-eye me-1"></i>Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($blasts === []): ?>
                    <tr><td colspan="8" class="text-muted p-3">No email blast yet. Use <b>New blast</b> to write one.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

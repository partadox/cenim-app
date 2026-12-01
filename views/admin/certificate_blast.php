<?php
/**
 * @var array|null $blast
 * @var array      $values   type, subject, body
 * @var bool       $released
 * @var array<string,array{with:int,without:int}> $perType
 * @var array|null $counts   total|pending|sent|failed
 * @var array<int,array<string,mixed>> $items
 * @var bool       $autoRun
 */

use Cenim\Core\Csrf;
use Cenim\Domain\CertificateBlastRepo;
use Cenim\Domain\CertificateRepo;

$locked = $blast !== null && $blast['status'] !== 'draft';
$pct    = $counts !== null && $counts['total'] > 0 ? (int) round(($counts['sent'] + $counts['failed']) / $counts['total'] * 100) : 0;
?>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a href="<?= e(admin_url('certificate-blasts.php')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>All blasts</a>
    <?php if ($blast !== null): ?>
        <?php if ($blast['status'] === 'done'): ?>
            <span class="cn-badge cn-badge-verified"><i class="fa-solid fa-check me-1"></i>Finished<?= $blast['finished_at'] ? ' · ' . e(fmt_dt((string) $blast['finished_at'])) : '' ?></span>
        <?php elseif ($blast['status'] === 'sending'): ?>
            <span class="cn-badge cn-badge-unpaid">In progress</span>
        <?php else: ?>
            <span class="cn-badge cn-badge-draft">Draft</span>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if (!$released): ?>
    <div class="alert alert-warning py-2" style="font-size:13px">
        <i class="fa-solid fa-clock me-1"></i>Certificates are not released yet, so the links in the email would not open.
        You can write and test the email, but sending starts only after the release date in Settings.
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-xl-8">
        <form method="post" id="blastForm" class="cn-card mb-3">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <div class="cn-card-head">
                <i class="fa-solid fa-pen-nib text-muted"></i>
                <h2>Email</h2>
            </div>
            <div class="cn-card-body">
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <label class="form-label" for="type">Certificate type</label>
                        <select class="form-select form-select-sm" id="type" name="type" <?= $locked ? 'disabled' : '' ?>>
                            <?php foreach (CertificateRepo::types() as $type): ?>
                                <option value="<?= e($type) ?>" <?= $type === $values['type'] ? 'selected' : '' ?>><?= e(CertificateRepo::label($type)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($locked): ?><input type="hidden" name="type" value="<?= e($values['type']) ?>"><?php endif; ?>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="subject">Subject</label>
                        <input type="text" class="form-control form-control-sm" id="subject" name="subject" maxlength="255" value="<?= e($values['subject']) ?>" required>
                    </div>
                </div>
                <div class="text-muted mb-2" id="typeInfo" style="font-size:12px"></div>
                <label class="form-label" for="body">Email text</label>
                <textarea id="body" name="body" rows="14" class="form-control"><?= e($values['body']) ?></textarea>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button type="submit" class="btn btn-sm btn-navy"><i class="fa-solid fa-floppy-disk me-1"></i>Save</button>
                    <?php if ($blast !== null && $locked): ?>
                        <span class="text-muted align-self-center" style="font-size:12px">Changes apply to recipients who have not been sent yet.</span>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <div class="col-xl-4">
        <div class="cn-card mb-3">
            <div class="cn-card-head"><i class="fa-solid fa-code text-muted"></i><h2>Variables</h2></div>
            <div class="cn-card-body" style="font-size:12.5px">
                <p class="text-muted mb-2">Click to insert at the cursor. They are replaced with the data of each recipient.</p>
                <div class="d-flex flex-column gap-1">
                    <?php foreach (CertificateBlastRepo::VARIABLES as $key => $label): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary text-start cn-var" data-var="<?= e($key) ?>">
                            <code>{<?= e($key) ?>}</code> <span class="text-muted ms-1"><?= e($label) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if ($blast !== null): ?>
            <div class="cn-card mb-3">
                <div class="cn-card-head"><i class="fa-solid fa-flask text-muted"></i><h2>Send a test</h2></div>
                <div class="cn-card-body">
                    <form method="post" class="d-flex gap-1">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="test">
                        <input type="email" class="form-control form-control-sm" name="test_email" placeholder="your@email" required>
                        <button class="btn btn-sm btn-outline-secondary text-nowrap" type="submit"><i class="fa-solid fa-paper-plane me-1"></i>Test</button>
                    </form>
                    <div class="text-muted mt-1" style="font-size:11.5px">Uses the data of the first recipient. Save the email first.</div>
                </div>
            </div>

            <div class="cn-card mb-3">
                <div class="cn-card-head"><i class="fa-solid fa-paper-plane text-muted"></i><h2>Sending</h2></div>
                <div class="cn-card-body" style="font-size:13px">
                    <div class="progress mb-2" style="height:10px">
                        <div class="progress-bar bg-success" id="barSent" style="width:<?= $counts['total'] > 0 ? round($counts['sent'] / $counts['total'] * 100) : 0 ?>%"></div>
                        <div class="progress-bar bg-danger" id="barFailed" style="width:<?= $counts['total'] > 0 ? round($counts['failed'] / $counts['total'] * 100) : 0 ?>%"></div>
                    </div>
                    <div class="d-flex justify-content-between mb-2" id="blastCounts">
                        <span><b data-count="sent"><?= $counts['sent'] ?></b> sent</span>
                        <span><b data-count="failed"><?= $counts['failed'] ?></b> failed</span>
                        <span><b data-count="pending"><?= $counts['pending'] ?></b> waiting</span>
                        <span><b data-count="total"><?= $counts['total'] ?></b> total</span>
                    </div>
                    <div id="blastState" class="mb-2" style="font-size:12.5px">
                        <?php if ($blast['status'] === 'done'): ?>
                            <span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>Finished — every recipient has been processed (<?= $pct ?>%).</span>
                        <?php elseif ($blast['status'] === 'sending'): ?>
                            <span class="text-warning"><i class="fa-solid fa-pause me-1"></i>Not finished — <?= $counts['pending'] ?> waiting. Click Continue sending.</span>
                        <?php else: ?>
                            <span class="text-muted">Not started.</span>
                        <?php endif; ?>
                    </div>
                    <form method="post" class="d-flex flex-wrap gap-1" id="startForm">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="start">
                        <button class="btn btn-sm btn-navy" type="submit" <?= $released ? '' : 'disabled' ?>>
                            <i class="fa-solid fa-play me-1"></i><?= $blast['status'] === 'draft' ? 'Start sending' : ($blast['status'] === 'sending' ? 'Continue sending' : 'Send to new recipients') ?>
                        </button>
                    </form>
                    <?php if ($counts['failed'] > 0): ?>
                        <form method="post" class="mt-1">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="retry_failed">
                            <button class="btn btn-sm btn-outline-danger" type="submit" <?= $released ? '' : 'disabled' ?>><i class="fa-solid fa-rotate-right me-1"></i>Retry failed (<?= $counts['failed'] ?>)</button>
                        </form>
                    <?php endif; ?>
                    <div class="text-muted mt-2" style="font-size:11.5px">
                        Emails are sent in small groups while this page is open. If you close it, click Continue sending later.
                        "Send to new recipients" adds certificates issued after the last sending.
                    </div>
                </div>
            </div>

            <form method="post" onsubmit="return confirm('Delete this email blast and its sending status?')">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="delete">
                <button class="btn btn-sm btn-link text-danger p-0" type="submit"><i class="fa-solid fa-trash me-1"></i>Delete this blast</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($blast !== null): ?>
    <div class="cn-card mt-3">
        <div class="cn-card-head">
            <i class="fa-solid fa-users text-muted"></i>
            <h2>Recipients (<?= count($items) ?>)</h2>
        </div>
        <div class="cn-card-body">
            <table id="itemsTable" class="table table-sm align-middle mb-0" style="width:100%;font-size:12.5px">
                <thead class="table-light">
                    <tr><th>Name</th><th>Email</th><th>Code</th><th>Status</th><th>Sent at</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr data-item="<?= (int) $item['id'] ?>">
                            <td><?= e((string) $item['name']) ?></td>
                            <td><?= e((string) $item['email']) ?></td>
                            <td><code><?= e((string) ($item['code'] ?? '')) ?></code></td>
                            <td>
                                <?php if ($item['status'] === 'sent'): ?>
                                    <span class="cn-badge cn-badge-verified">sent</span>
                                <?php elseif ($item['status'] === 'failed'): ?>
                                    <span class="cn-badge cn-badge-rejected" title="<?= e((string) ($item['error'] ?? '')) ?>">failed</span>
                                <?php else: ?>
                                    <span class="cn-badge cn-badge-draft">waiting</span>
                                <?php endif; ?>
                                <?php if ((int) $item['attempts'] > 1): ?><span class="text-muted ms-1" style="font-size:11px"><?= (int) $item['attempts'] ?>×</span><?php endif; ?>
                            </td>
                            <td style="font-size:12px"><?= $item['sent_at'] ? e(fmt_dt((string) $item['sent_at'])) : '<span class="text-muted">&mdash;</span>' ?></td>
                            <td class="text-end">
                                <form method="post" class="m-0">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="send_item">
                                    <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                    <button class="btn btn-sm btn-outline-secondary" type="submit" title="Send this one now" <?= $released ? '' : 'disabled' ?>>
                                        <i class="fa-solid fa-paper-plane me-1"></i><?= $item['status'] === 'sent' ? 'Resend' : 'Send' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($items === []): ?>
                <p class="text-muted mb-0 mt-2" style="font-size:12.5px">The recipient list is created when you start sending: every valid certificate of this type that has an email address.</p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<script src="<?= e(cfg('cdn.tinymce_js')) ?>"></script>
<script>
// Tunggu layout selesai memuat (window.CENIM, DataTables).
document.addEventListener('DOMContentLoaded', function () {
    var perType = <?= json_encode($perType) ?>;
    var typeSelect = document.getElementById('type');
    function info() {
        var c = perType[typeSelect.value] || { with: 0, without: 0 };
        document.getElementById('typeInfo').innerHTML = '<i class="fa-solid fa-users me-1"></i><b>' + c.with + '</b> certificate(s) with an email address'
            + (c.without > 0 ? ' · <span class="text-warning">' + c.without + ' without email (not sent)</span>' : '')
            + '. Issue the certificates first so that everyone is included.';
    }
    typeSelect.addEventListener('change', info);
    info();

    document.querySelectorAll('.cn-var').forEach(function (button) {
        button.addEventListener('click', function () {
            var token = '{' + button.dataset.var + '}';
            var editor = typeof tinymce !== 'undefined' ? tinymce.get('body') : null;
            if (editor) { editor.insertContent(token); editor.focus(); return; }
            var t = document.getElementById('body');
            var start = t.selectionStart || 0;
            t.value = t.value.slice(0, start) + token + t.value.slice(t.selectionEnd || start);
        });
    });

    if (typeof tinymce !== 'undefined') {
        tinymce.init({
            selector: '#body', promotion: false, branding: false, menubar: false,
            plugins: 'code lists link autoresize', convert_urls: false, entity_encoding: 'raw',
            toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link | removeformat | code',
            block_formats: 'Paragraph=p; Heading 3=h3', min_height: 320, max_height: 700,
            content_style: 'body{font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;padding:10px}'
        });
    }
    document.getElementById('blastForm').addEventListener('submit', function () {
        if (typeof tinymce !== 'undefined') { tinymce.triggerSave(); }
    });

    <?php if ($blast !== null): ?>
    // ── Kirim per kelompok sampai selesai ──────────────────────────────────
    var running = false;
    function setCounts(c) {
        ['sent', 'failed', 'pending', 'total'].forEach(function (k) {
            var el = document.querySelector('[data-count="' + k + '"]');
            if (el) { el.textContent = c[k]; }
        });
        var total = Math.max(1, c.total);
        document.getElementById('barSent').style.width = (c.sent / total * 100) + '%';
        document.getElementById('barFailed').style.width = (c.failed / total * 100) + '%';
    }
    function step() {
        var body = new FormData();
        body.append('csrf_token', window.CENIM.csrf);
        body.append('id', '<?= (int) $blast['id'] ?>');
        fetch(window.CENIM.apiUrl + 'certificate-blast-send.php', { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (c) {
                if (c.error) { throw new Error(c.error); }
                setCounts(c);
                if (c.status === 'done') {
                    running = false;
                    document.getElementById('blastState').innerHTML = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>Finished — every recipient has been processed. Reloading…</span>';
                    setTimeout(function () { window.location.href = window.location.pathname + '?id=<?= (int) $blast['id'] ?>'; }, 1200);
                    return;
                }
                document.getElementById('blastState').innerHTML = '<span class="text-primary"><i class="fa-solid fa-spinner fa-spin me-1"></i>Sending… ' + c.pending + ' waiting. Keep this page open.</span>';
                setTimeout(step, 400);
            })
            .catch(function (err) {
                running = false;
                document.getElementById('blastState').innerHTML = '<span class="text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i>Stopped: ' + (err.message || 'network error') + '. Click Continue sending.</span>';
            });
    }
    window.addEventListener('beforeunload', function (e) { if (running) { e.preventDefault(); e.returnValue = ''; } });
    <?php if ($autoRun && $released): ?>
    running = true;
    step();
    <?php endif; ?>
    <?php endif; ?>

    if (typeof DataTable !== 'undefined' && document.getElementById('itemsTable')) {
        new DataTable('#itemsTable', { pageLength: 50, order: [[3, 'asc']] });
    }
});
</script>

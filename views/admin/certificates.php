<?php
/**
 * @var array<string,int>   $counts
 * @var array<string,int>   $pending
 * @var array<string,array> $templates
 * @var bool                $released
 * @var int                 $committee
 * @var array|null          $edition
 */

use Cenim\Core\Csrf;
use Cenim\Domain\CertificateRepo;
?>

<?php if (!$released): ?>
    <div class="alert alert-warning" style="font-size:13px">
        <i class="fa-solid fa-clock me-1"></i>
        <b>Certificates are not released to authors yet.</b>
        They become downloadable in the author area after
        <code><?= e((string) ($edition['certificate_release_at'] ?? 'not set')) ?></code> (UTC).
        You can still issue and download them here.
        <div class="mt-1 text-muted">
            Change it with <code>php cenim-app/db/setting.php</code> … or the Settings page (Phase 7).
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <?php foreach (CertificateRepo::types() as $type): ?>
        <?php
        $template = $templates[$type] ?? [];
        $active   = (int) ($template['is_active'] ?? 0) === 1;
        ?>
        <div class="col-md-6 col-xl-4">
            <div class="cn-card h-100">
                <div class="cn-card-head">
                    <i class="fa-solid fa-certificate text-muted"></i>
                    <h2><?= e(CertificateRepo::label($type)) ?></h2>
                    <span class="cn-badge <?= $active ? 'cn-badge-verified' : 'cn-badge-draft' ?> ms-auto">
                        <?= $active ? 'active' : 'off' ?>
                    </span>
                </div>
                <div class="cn-card-body">
                    <div class="d-flex align-items-baseline gap-3 mb-2">
                        <span>
                            <span class="cn-stat-value"><?= e((string) ($counts[$type] ?? 0)) ?></span>
                            <span class="cn-stat-label">issued</span>
                        </span>
                        <?php if (($pending[$type] ?? 0) > 0): ?>
                            <span class="cn-badge cn-badge-unpaid">
                                <?= e((string) $pending[$type]) ?> waiting
                            </span>
                        <?php endif; ?>
                    </div>

                    <p class="text-muted" style="font-size:12px">
                        <?php if ($type === CertificateRepo::TYPE_COMMITTEE): ?>
                            From the committee list (<?= e((string) $committee) ?> member(s)) — no payment required.
                        <?php elseif ($type === CertificateRepo::TYPE_AWARD): ?>
                            Issued manually with the Issue certificate button (one person or a CSV).
                        <?php elseif ($type === CertificateRepo::TYPE_REVIEWER): ?>
                            Issued manually with the Issue certificate button (one person or a CSV).
                        <?php elseif ($type === CertificateRepo::TYPE_KEYNOTE): ?>
                            Issued manually with the Issue certificate button; the subject is the title of the speech.
                        <?php elseif ($type === CertificateRepo::TYPE_MODERATOR): ?>
                            Issued manually with the Issue certificate button; the subject is the keynote speech or parallel session moderated.
                        <?php elseif ($type === CertificateRepo::TYPE_INVITED): ?>
                            Issued manually with the Issue certificate button; the subject is the workshop or session name.
                        <?php elseif ($type === CertificateRepo::TYPE_PARTICIPANT): ?>
                            Author marked as presenter of a paid non-presenter registration.
                        <?php elseif ($type === CertificateRepo::TYPE_WORKSHOP): ?>
                            Everyone registered for a workshop (Admin → Workshops), one certificate per workshop.
                        <?php elseif ($type === CertificateRepo::TYPE_PRESENTER): ?>
                            Authors marked as presenter of a paid registration.
                        <?php else: ?>
                            Every author (first &amp; co-authors) of a paid presenter registration.
                        <?php endif; ?>
                    </p>

                    <form method="post" action="<?= e(admin_url('certificate-template.php?type=' . $type)) ?>" class="mb-2">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="number_base">
                        <label class="form-label mb-1" style="font-size:11.5px;font-weight:600">Certificate number base</label>
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" name="number_base" maxlength="120"
                                   value="<?= e((string) ($template['number_base'] ?? '')) ?>"
                                   placeholder="e.g. 1234/IT2.VII/HK.01.00/2026">
                            <button class="btn btn-outline-secondary" type="submit" title="Save — XXXX is replaced by the running number (0001, 0002, …); without XXXX the number is added at the end (-001)">
                                <i class="fa-solid fa-floppy-disk"></i>
                            </button>
                            <?php if (($template['number_base'] ?? '') !== '' && ($counts[$type] ?? 0) > 0): ?>
                                <button class="btn btn-outline-secondary" type="submit" name="action" value="renumber"
                                        title="Renumber all <?= e(CertificateRepo::label($type)) ?> certificates in issue order, starting from 1"
                                        onclick="return confirm('Renumber all <?= e(CertificateRepo::label($type)) ?> certificates in issue order, starting from 1?')">
                                    <i class="fa-solid fa-arrow-down-1-9"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                        <?php if (($template['number_base'] ?? '') !== ''): ?>
                            <div class="text-muted mt-1" style="font-size:11px">e.g. <?= e(CertificateRepo::formatNumber((string) $template['number_base'], 1)) ?></div>
                        <?php endif; ?>
                    </form>

                    <div class="d-flex flex-wrap gap-1">
                        <?php if (!CertificateRepo::isManual($type)): ?>
                            <form method="post" action="<?= e(admin_url('certificate-issue.php')) ?>" class="m-0">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="type" value="<?= e($type) ?>">
                                <input type="hidden" name="scope" value="all">
                                <button type="submit" class="btn btn-sm btn-navy">
                                    <i class="fa-solid fa-bolt me-1"></i>Issue all
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php if (($counts[$type] ?? 0) > 0): ?>
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener"
                               href="<?= e(admin_url('certificates-print.php?type=' . $type)) ?>"
                               title="All valid certificates of this type on one page — print or save as one PDF">
                                <i class="fa-solid fa-print me-1"></i>Print all
                            </a>
                        <?php endif; ?>

                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= e(admin_url('certificate-template.php?type=' . $type)) ?>">
                            <i class="fa-solid fa-pen-ruler me-1"></i>Template
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="cn-card">
    <div class="cn-card-head flex-wrap">
        <i class="fa-solid fa-list text-muted"></i>
        <h2>Issued certificates</h2>
        <button type="button" class="btn btn-sm btn-navy ms-2" data-bs-toggle="modal" data-bs-target="#issueModal">
            <i class="fa-solid fa-plus me-1"></i>Issue certificate
        </button>
        <a href="<?= e(admin_url('certificate-blasts.php')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-paper-plane me-1"></i>Email blast
        </a>
        <div class="ms-auto d-flex flex-wrap gap-2">
            <select id="fType" class="form-select form-select-sm" style="width:auto">
                <option value="">All types</option>
                <?php foreach (CertificateRepo::types() as $type): ?>
                    <option value="<?= e($type) ?>"><?= e(CertificateRepo::label($type)) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="fState" class="form-select form-select-sm" style="width:auto">
                <option value="">Valid &amp; revoked</option>
                <option value="valid">Valid only</option>
                <option value="revoked">Revoked only</option>
            </select>
        </div>
    </div>
    <div class="cn-card-body">
        <div class="table-responsive">
            <table id="certificatesTable" class="table table-sm table-hover align-middle" style="width:100%">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Type</th>
                        <th>Recipient</th>
                        <th>Subject</th>
                        <th>Issued</th>
                        <th class="text-center">Downloads</th>
                        <th>State</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>

<!-- Modal: terbitkan sertifikat (jenis apa pun) -->
<div class="modal fade" id="issueModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="post" action="<?= e(admin_url('certificate-issue.php')) ?>" enctype="multipart/form-data" id="issueForm">
            <?= Csrf::field() ?>
            <input type="hidden" name="source" id="issueSource" value="database">
            <div class="modal-header">
                <h5 class="modal-title" style="font-size:15px"><i class="fa-solid fa-certificate me-1"></i>Issue certificate</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="font-size:13px">
                <label class="form-label fw-semibold" for="issueType">1. Certificate type</label>
                <select class="form-select form-select-sm mb-1" id="issueType" name="type">
                    <?php foreach (CertificateRepo::types() as $type): ?>
                        <option value="<?= e($type) ?>" <?= $type === CertificateRepo::TYPE_AWARD ? 'selected' : '' ?>><?= e(CertificateRepo::label($type)) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="text-muted mb-3" id="issueTypeHint" style="font-size:12px"></div>

                <div class="fw-semibold mb-1">2. Recipient</div>
                <div class="btn-group btn-group-sm mb-2" role="group">
                    <button type="button" class="btn btn-navy" data-source="database"><i class="fa-solid fa-magnifying-glass me-1"></i>From the database</button>
                    <button type="button" class="btn btn-outline-secondary" data-source="manual"><i class="fa-solid fa-keyboard me-1"></i>Manual</button>
                    <button type="button" class="btn btn-outline-secondary" data-source="csv"><i class="fa-solid fa-file-csv me-1"></i>Import CSV</button>
                </div>

                <div data-pane="database">
                    <div class="position-relative">
                        <input type="text" class="form-control form-control-sm" id="personQuery" placeholder="Paper ID, name, email, paper title, committee role or speaker (at least 2 characters)…" autocomplete="off">
                        <div id="personResults" class="list-group position-absolute w-100 shadow-sm" style="z-index:1060;max-height:260px;overflow:auto"></div>
                    </div>
                    <input type="hidden" name="person_ref" id="personRef">
                    <div id="personChosen" class="border rounded px-2 py-1 mt-2" style="display:none;background:#f7f9fc"></div>
                    <div class="text-muted mt-1" style="font-size:11.5px">Searches all authors and co-authors, non-presenter participants, committee members and keynote speakers in this edition.</div>
                </div>

                <div data-pane="manual" style="display:none">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label" for="manualName">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="manualName" name="name" maxlength="190" placeholder="Full name without academic titles">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="manualEmail">Email <span class="text-muted">(optional)</span></label>
                            <input type="email" class="form-control form-control-sm" id="manualEmail" name="email" maxlength="190">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="manualAffiliation">Affiliation</label>
                            <input type="text" class="form-control form-control-sm" id="manualAffiliation" name="affiliation" maxlength="255">
                        </div>
                    </div>
                </div>

                <div data-pane="csv" style="display:none">
                    <input type="file" class="form-control form-control-sm" name="csv" accept=".csv,text/csv,text/plain">
                    <div class="border rounded p-2 mt-2" style="background:#f7f9fc;font-size:12px">
                        <b>CSV columns</b> (first row is the header; comma, semicolon or tab separated; UTF-8):
                        <table class="table table-sm mb-1 mt-1" style="font-size:11.5px">
                            <tr><td><code>name</code></td><td><b>required</b> — full name as it should appear on the certificate</td></tr>
                            <tr><td><code>affiliation</code></td><td>optional — shown as "From …"</td></tr>
                            <tr><td><code>email</code></td><td>optional — for your records</td></tr>
                            <tr><td><code>subject</code></td><td>depends on the type: <span id="csvSubjectNote"></span>. If empty, the "Subject" field below is used.</td></tr>
                            <tr><td><code>paper_id</code></td><td>optional — EDAS paper ID. When the name matches an author of that paper, the certificate is linked to the author (the paper title appears on Award certificates; Author / Presenter take the paper title as subject).</td></tr>
                        </table>
                        Header names in Indonesian also work (nama, afiliasi, judul). Rows that already have the same certificate are skipped.
                        <a href="#" id="csvTemplate" class="ms-1"><i class="fa-solid fa-download me-1"></i>Download a CSV template</a>
                    </div>
                </div>

                <div class="mt-3" id="subjectWrap">
                    <label class="form-label fw-semibold" for="issueSubject"><span id="subjectLabel">Subject</span> <span class="text-danger" id="subjectStar">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="issueSubject" name="subject" maxlength="500">
                    <div class="text-muted mt-1" id="subjectHelp" style="font-size:11.5px"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-navy btn-sm"><i class="fa-solid fa-plus me-1"></i>Issue</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal edit -->
<div class="modal fade" id="editCertModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="<?= e(admin_url('certificate-edit.php')) ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" id="editCertId">
            <div class="modal-header">
                <h5 class="modal-title" style="font-size:15px">Edit certificate <span id="editCertCode"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="font-size:13px">
                <div class="text-muted mb-2" id="editCertType" style="font-size:12px"></div>
                <label class="form-label" for="editCertName">Recipient name <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm mb-2" id="editCertName" name="name" maxlength="190" required>
                <label class="form-label" for="editCertAffiliation">Affiliation</label>
                <input type="text" class="form-control form-control-sm mb-2" id="editCertAffiliation" name="affiliation" maxlength="255">
                <label class="form-label" for="editCertEmail">Email</label>
                <input type="email" class="form-control form-control-sm mb-2" id="editCertEmail" name="email" maxlength="190">
                <label class="form-label" for="editCertSubject">Subject <span class="text-muted">(paper title, award, role, workshop or speech title)</span></label>
                <textarea class="form-control form-control-sm" id="editCertSubject" name="subject" rows="3" maxlength="500"></textarea>
                <div class="text-muted mt-2" style="font-size:11.5px">
                    Only this certificate changes; the code and number stay the same. The author or committee data it came from is not changed.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-navy btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal hapus -->
<div class="modal fade" id="deleteCertModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="<?= e(admin_url('certificate-delete.php')) ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" id="deleteCertId">
            <div class="modal-header">
                <h5 class="modal-title" style="font-size:15px">Delete certificate <span id="deleteCertCode"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="font-size:13px">
                <p class="mb-2">Delete the certificate of <b id="deleteCertName"></b>?</p>
                <p class="text-muted mb-0" style="font-size:12.5px">
                    The verification link stops working and the recipient can no longer download it.
                    Automatic certificates (author, presenter, participant, committee, workshop) can be issued again with the Issue button.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm">
                    <i class="fa-solid fa-trash me-1"></i>Delete
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var filters = {
        f_type:  document.getElementById('fType'),
        f_state: document.getElementById('fState')
    };

    var table = new DataTable('#certificatesTable', {
        processing: true,
        serverSide: true,
        ajax: {
            url: window.CENIM.apiUrl + 'datatable.php',
            type: 'POST',
            data: function (d) {
                d.table = 'certificates';
                d.csrf_token = window.CENIM.csrf;
                Object.keys(filters).forEach(function (key) {
                    d[key] = filters[key] ? filters[key].value : '';
                });
            },
            error: function (xhr) {
                var message = 'Failed to load data.';
                try { message = JSON.parse(xhr.responseText).error || message; } catch (e) {}
                cnToast(message, 'error');
                if (xhr.status === 401) { window.location.href = window.CENIM.adminUrl + 'login.php'; }
            }
        },
        columns: [
            { data: 'code' },
            { data: 'type' },
            { data: 'recipient_name' },
            { data: 'subject_title' },
            { data: 'issued_at' },
            { data: 'download_count', className: 'text-center' },
            { data: 'state' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-end' }
        ],
        order: [[4, 'desc']],
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        searchDelay: 400,
        language: {
            search: '',
            searchPlaceholder: 'Search code, recipient, subject…',
            emptyTable: 'No certificate issued yet — use “Issue all” above.',
            zeroRecords: 'No certificate matches your search.',
            info: 'Showing _START_ to _END_ of _TOTAL_ certificates',
            infoEmpty: 'No certificates',
            infoFiltered: '(filtered from _MAX_ total)',
            processing: 'Loading…'
        }
    });

    Object.values(filters).forEach(function (select) {
        if (select) { select.addEventListener('change', function () { table.ajax.reload(); }); }
    });

    document.querySelector('#certificatesTable tbody')?.addEventListener('click', function (event) {
        var edit = event.target.closest('.cn-edit-cert');
        if (edit) {
            document.getElementById('editCertId').value = edit.dataset.id;
            document.getElementById('editCertCode').textContent = edit.dataset.code;
            document.getElementById('editCertType').textContent = edit.dataset.type;
            document.getElementById('editCertName').value = edit.dataset.name || '';
            document.getElementById('editCertAffiliation').value = edit.dataset.affiliation || '';
            document.getElementById('editCertEmail').value = edit.dataset.email || '';
            document.getElementById('editCertSubject').value = edit.dataset.subject || '';
            new bootstrap.Modal(document.getElementById('editCertModal')).show();
            return;
        }
        var button = event.target.closest('.cn-delete-cert');
        if (!button) { return; }
        document.getElementById('deleteCertId').value = button.dataset.id;
        document.getElementById('deleteCertCode').textContent = button.dataset.code;
        document.getElementById('deleteCertName').textContent = button.dataset.name;
        new bootstrap.Modal(document.getElementById('deleteCertModal')).show();
    });

    // ── Modal "Issue certificate" ───────────────────────────────────────────
    var TYPES = {
        author:      { subject: 'Paper title', help: 'Filled automatically with the paper title when you pick an author from the database.', required: true, csv: 'the paper title (or give paper_id)' },
        presenter:   { subject: 'Paper title', help: 'Filled automatically with the paper title when you pick an author from the database.', required: true, csv: 'the paper title (or give paper_id)' },
        participant: { subject: null, csv: 'not used' },
        committee:   { subject: 'Role in the committee', help: 'e.g. Publication Chair. Filled automatically when you pick a committee member.', required: true, csv: 'the committee role' },
        workshop:    { subject: 'Workshop name', help: 'e.g. Computer Vision Workshop.', required: true, csv: 'the workshop name' },
        award:       { subject: 'Award title', help: 'e.g. Best Paper Award or Best Presenter (Online). Pick the person from the database (or give paper_id in the CSV) so the paper title appears.', required: true, csv: 'the award title' },
        reviewer:    { subject: null, csv: 'not used' },
        keynote:     { subject: 'Title of the speech', help: 'The title of the keynote speech.', required: true, csv: 'the title of the speech' },
        invited:     { subject: 'Workshop or session name', help: 'e.g. Computer Vision Workshop or Parallel Session 1 (Physical Room 1).', required: true, csv: 'the workshop or session name' },
        moderator:   { subject: 'Session moderated', help: 'e.g. Keynote Speech 1 or Parallel Session 1, Physical Room 1 (Day 1).', required: true, csv: 'the keynote speech or session moderated' }
    };
    var HINTS = {
        author: 'Author of a paper.', presenter: 'Presenter of a paper.', participant: 'Non-presenter participant.',
        committee: 'Committee member.', workshop: 'Workshop participant.', award: 'Award, e.g. Best Paper or Best Presenter.',
        reviewer: 'Reviewer of CENIM 2026 papers.', keynote: 'Keynote speaker.', invited: 'Invited speaker of a workshop or a session.', moderator: 'Moderator of a keynote speech or a parallel session.'
    };

    var typeSelect = document.getElementById('issueType');
    var sourceInput = document.getElementById('issueSource');
    var subjectInput = document.getElementById('issueSubject');
    var personQuery = document.getElementById('personQuery');
    var personRef = document.getElementById('personRef');
    var personResults = document.getElementById('personResults');
    var personChosen = document.getElementById('personChosen');
    var lastPick = null;
    var timer = null;

    function applyType() {
        var t = TYPES[typeSelect.value] || TYPES.author;
        document.getElementById('issueTypeHint').textContent = HINTS[typeSelect.value] || '';
        document.getElementById('subjectWrap').style.display = t.subject ? '' : 'none';
        if (t.subject) {
            document.getElementById('subjectLabel').textContent = t.subject;
            document.getElementById('subjectHelp').textContent = t.help
                + (sourceInput.value === 'csv' ? ' For CSV import this is the default for rows with an empty subject.' : '');
            var optional = sourceInput.value !== 'manual' && (typeSelect.value === 'author' || typeSelect.value === 'presenter' || typeSelect.value === 'committee');
            document.getElementById('subjectStar').style.display = optional || sourceInput.value === 'csv' ? 'none' : '';
        }
        document.getElementById('csvSubjectNote').textContent = t.csv;
        if (lastPick) { fillSubject(lastPick); }
    }

    function fillSubject(row) {
        var type = typeSelect.value;
        var auto = (row.kind === 'Author' && (type === 'author' || type === 'presenter'))
            || (row.kind === 'Committee' && type === 'committee');
        if (auto) { subjectInput.value = row.subject; }
    }

    function setSource(source) {
        sourceInput.value = source;
        document.querySelectorAll('#issueModal [data-source]').forEach(function (b) {
            b.className = 'btn ' + (b.dataset.source === source ? 'btn-navy' : 'btn-outline-secondary');
        });
        document.querySelectorAll('#issueModal [data-pane]').forEach(function (pane) {
            pane.style.display = pane.dataset.pane === source ? '' : 'none';
        });
        applyType();
    }

    document.querySelectorAll('#issueModal [data-source]').forEach(function (b) {
        b.addEventListener('click', function () { setSource(b.dataset.source); });
    });
    typeSelect?.addEventListener('change', applyType);

    function clearResults() { personResults.innerHTML = ''; }

    personQuery?.addEventListener('input', function () {
        clearTimeout(timer);
        var term = personQuery.value.trim();
        if (term.length < 2) { clearResults(); return; }
        timer = setTimeout(function () {
            var body = new FormData();
            body.append('csrf_token', window.CENIM.csrf);
            body.append('q', term);
            fetch(window.CENIM.apiUrl + 'person-search.php', { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    clearResults();
                    var rows = json.results || [];
                    if (!rows.length) {
                        personResults.innerHTML = '<div class="list-group-item text-muted py-1" style="font-size:12px">No match. Use the Manual tab instead.</div>';
                        return;
                    }
                    rows.forEach(function (row) {
                        var item = document.createElement('button');
                        item.type = 'button';
                        item.className = 'list-group-item list-group-item-action py-1';
                        item.style.fontSize = '12.5px';
                        var badge = document.createElement('span');
                        badge.className = 'cn-badge cn-badge-draft me-1';
                        badge.textContent = row.kind;
                        var name = document.createElement('b');
                        name.textContent = row.name;
                        var info = document.createElement('div');
                        info.className = 'text-muted';
                        info.style.fontSize = '11.5px';
                        info.textContent = [row.info, row.affiliation].filter(Boolean).join(' · ');
                        item.append(badge, name, info);
                        item.addEventListener('click', function () {
                            lastPick = row;
                            personRef.value = row.ref;
                            personQuery.value = '';
                            personChosen.style.display = '';
                            personChosen.textContent = '';
                            var chosen = document.createElement('div');
                            chosen.innerHTML = '<i class="fa-solid fa-user-check me-1 text-success"></i>';
                            var n = document.createElement('b'); n.textContent = row.name;
                            var m = document.createElement('span'); m.className = 'text-muted ms-1';
                            m.textContent = '(' + row.kind + (row.info ? ' · ' + row.info : '') + ')';
                            chosen.append(n, m);
                            personChosen.append(chosen);
                            clearResults();
                            fillSubject(row);
                        });
                        personResults.appendChild(item);
                    });
                })
                .catch(clearResults);
        }, 250);
    });

    document.addEventListener('click', function (event) {
        if (personResults && !personResults.contains(event.target) && event.target !== personQuery) { clearResults(); }
    });

    document.getElementById('csvTemplate')?.addEventListener('click', function (event) {
        event.preventDefault();
        var csv = 'name,affiliation,email,subject,paper_id\r\n'
            + 'Tri Rahajoeningroem,Institut Teknologi Sepuluh Nopember,,Best Paper Award,1571353845\r\n'
            + 'Laras Sucimingtyas,Institut Teknologi Sepuluh Nopember,laras@example.com,,\r\n';
        var link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        link.download = 'certificate-recipients-template.csv';
        link.click();
    });

    document.getElementById('issueForm')?.addEventListener('submit', function (event) {
        var t = TYPES[typeSelect.value] || {};
        var source = sourceInput.value;
        var msg = '';
        if (source === 'database' && !personRef.value) { msg = 'Choose a person from the search results.'; }
        if (source === 'manual' && document.getElementById('manualName').value.trim().length < 2) { msg = 'Please write the name.'; }
        if (source === 'csv' && !document.querySelector('#issueModal input[name="csv"]').files.length) { msg = 'Please choose a CSV file.'; }
        if (!msg && t.subject && t.required && source !== 'csv' && subjectInput.value.trim() === ''
            && !(source === 'database' && lastPick && ((lastPick.kind === 'Author' && (typeSelect.value === 'author' || typeSelect.value === 'presenter')) || (lastPick.kind === 'Committee' && typeSelect.value === 'committee')))) {
            msg = 'Please fill in: ' + t.subject + '.';
        }
        if (msg) { event.preventDefault(); cnToast(msg, 'error'); }
    });

    setSource('database');
})();
</script>

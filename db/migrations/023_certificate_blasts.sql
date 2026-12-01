-- Email blast sertifikat: satu blast = satu jenis sertifikat + subject + isi email
-- (HTML dari editor, dengan variabel). Penerima = sertifikat valid jenis itu yang
-- punya email; status per penerima dicatat supaya blast bisa dilanjutkan.

CREATE TABLE IF NOT EXISTS certificate_blasts (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    edition_id   INTEGER NOT NULL REFERENCES editions(id) ON DELETE CASCADE,
    type         TEXT    NOT NULL,
    subject      TEXT    NOT NULL,
    body_html    TEXT    NOT NULL,
    status       TEXT    NOT NULL DEFAULT 'draft',   -- draft | sending | done
    created_at   TEXT    NOT NULL,
    started_at   TEXT,
    finished_at  TEXT,
    updated_at   TEXT
);
CREATE INDEX IF NOT EXISTS idx_certificate_blasts_edition ON certificate_blasts (edition_id, id);

CREATE TABLE IF NOT EXISTS certificate_blast_items (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    blast_id       INTEGER NOT NULL REFERENCES certificate_blasts(id) ON DELETE CASCADE,
    certificate_id INTEGER NOT NULL REFERENCES certificates(id) ON DELETE CASCADE,
    email          TEXT    NOT NULL,
    name           TEXT    NOT NULL,
    status         TEXT    NOT NULL DEFAULT 'pending', -- pending | sent | failed
    error          TEXT,
    attempts       INTEGER NOT NULL DEFAULT 0,
    sent_at        TEXT,
    created_at     TEXT    NOT NULL,
    UNIQUE (blast_id, certificate_id)
);
CREATE INDEX IF NOT EXISTS idx_certificate_blast_items_status ON certificate_blast_items (blast_id, status);

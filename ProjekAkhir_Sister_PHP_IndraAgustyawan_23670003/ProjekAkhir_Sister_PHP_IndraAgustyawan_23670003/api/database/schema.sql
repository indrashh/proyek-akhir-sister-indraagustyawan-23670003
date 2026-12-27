-- Skema SQLite layanan API Curata Pedia.
-- Tabel artikels mengikuti migrasi Laravel asal, ditambah CHECK sebagai lapis validasi terakhir.
CREATE TABLE IF NOT EXISTS artikels (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    judul            TEXT NOT NULL CHECK (length(judul) BETWEEN 1 AND 255),
    slug             TEXT NOT NULL UNIQUE,
    konten           TEXT NOT NULL CHECK (length(konten) > 0),
    gambar_thumbnail TEXT,
    kategori         TEXT NOT NULL CHECK (kategori IN ('Review Anime','Lore & Teori','Rekomendasi','Info Karakter')),
    status           TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','publish')),
    created_at       TEXT NOT NULL,
    updated_at       TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS audit_log (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    waktu       TEXT NOT NULL,           -- UTC, ISO 8601
    request_id  TEXT NOT NULL,           -- sama dengan header respons X-Request-Id
    aksi        TEXT NOT NULL,           -- CREATE | UPDATE | DELETE
    resource    TEXT NOT NULL,
    resource_id INTEGER,                 -- NULL bila resource belum/tidak terbentuk
    aktor       TEXT NOT NULL,           -- nama klien, tidak pernah kunci aslinya
    status      TEXT NOT NULL,           -- SUKSES | GAGAL | DIULANG
    http_status INTEGER NOT NULL,
    ringkasan   TEXT NOT NULL            -- JSON: nilai lama/baru atau alasan gagal
);
CREATE INDEX IF NOT EXISTS idx_audit_resource ON audit_log (resource, resource_id);

-- Menyimpan respons POST agar pengiriman ulang tidak membuat data ganda.
CREATE TABLE IF NOT EXISTS idempotency_keys (
    aktor       TEXT NOT NULL,
    kunci       TEXT NOT NULL,
    hash_body   TEXT NOT NULL,
    artikel_id  INTEGER NOT NULL,
    respons     TEXT NOT NULL,
    created_at  TEXT NOT NULL,
    PRIMARY KEY (aktor, kunci)
);

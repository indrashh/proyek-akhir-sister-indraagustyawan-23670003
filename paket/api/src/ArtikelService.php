<?php
declare(strict_types=1);

/**
 * Logika bisnis artikel. Tidak mengenal $_SESSION, HTML, maupun redirect:
 * masukannya nilai biasa, keluarannya array atau ApiError.
 */
final class ArtikelService
{
    public function __construct(private string $requestId, private array $klien)
    {
    }

    public function daftar(int $halaman, int $perHalaman, ?string $status, ?string $kategori, ?string $cari): array
    {
        if ($status !== null && !in_array($status, ValidatorArtikel::STATUS, true)) {
            throw new ApiError(400, 'VALIDASI_GAGAL', 'Parameter query tidak valid.', ['status' => 'Harus draft atau publish.']);
        }
        if ($this->klien['peran'] !== 'admin') {
            if ($status === 'draft') {
                throw new ApiError(403, 'AKSES_DITOLAK', 'Hanya admin yang boleh melihat draft.');
            }
            $status = 'publish'; // aturan FrontController: pengunjung hanya melihat artikel terbit
        }
        $syarat = [];
        $nilai = [];
        foreach (['status' => $status, 'kategori' => $kategori] as $kolom => $isi) {
            if ($isi !== null) {
                $syarat[] = "$kolom = ?";
                $nilai[] = $isi;
            }
        }
        if ($cari !== null) {
            $syarat[] = 'instr(lower(judul), lower(?)) > 0';
            $nilai[] = $cari;
        }
        $where = $syarat ? ' WHERE ' . implode(' AND ', $syarat) : '';
        $db = Database::koneksi();

        $hitung = $db->prepare("SELECT COUNT(*) FROM artikels$where");
        $hitung->execute($nilai);
        $total = (int) $hitung->fetchColumn();

        $offset = ($halaman - 1) * $perHalaman;
        $q = $db->prepare("SELECT * FROM artikels$where ORDER BY created_at DESC, id DESC LIMIT $perHalaman OFFSET $offset");
        $q->execute($nilai);
        return ['data' => $q->fetchAll(), 'meta' => ['halaman' => $halaman, 'per_halaman' => $perHalaman, 'total' => $total]];
    }

    public function ambil(int $id): array
    {
        $q = Database::koneksi()->prepare('SELECT * FROM artikels WHERE id = ?');
        $q->execute([$id]);
        $artikel = $q->fetch();
        // Draft disamarkan sebagai 404 bagi pembaca agar keberadaannya tidak bocor.
        if (!$artikel || ($this->klien['peran'] !== 'admin' && $artikel['status'] !== 'publish')) {
            throw new ApiError(404, 'TIDAK_DITEMUKAN', "Artikel dengan ID $id tidak ditemukan.");
        }
        return $artikel;
    }

    /** @return array{json: string, id: int, diulang: bool} */
    public function buat(array $data, ?string $kunciIdempotensi): array
    {
        $data += ['status' => 'draft'];
        ksort($data);
        $hash = hash('sha256', Http::encode($data));

        return Database::transaksi(function (PDO $db) use ($data, $kunciIdempotensi, $hash): array {
            $aktor = $this->klien['aktor'];
            if ($kunciIdempotensi !== null) {
                $q = $db->prepare('SELECT * FROM idempotency_keys WHERE aktor = ? AND kunci = ?');
                $q->execute([$aktor, $kunciIdempotensi]);
                if ($lama = $q->fetch()) {
                    if ($lama['hash_body'] !== $hash) {
                        throw new ApiError(409, 'KUNCI_IDEMPOTENSI_BENTROK', 'Idempotency-Key sudah dipakai untuk isi yang berbeda.');
                    }
                    $id = (int) $lama['artikel_id'];
                    AuditLog::catat($this->requestId, 'CREATE', $id, $aktor, 'DIULANG', 201, ['alasan' => 'Idempotency-Key sama, tidak ada data baru']);
                    return ['json' => $lama['respons'], 'id' => $id, 'diulang' => true];
                }
            }
            $kini = gmdate('Y-m-d\TH:i:s\Z');
            $db->prepare('INSERT INTO artikels (judul, slug, konten, kategori, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$data['judul'], $this->slugUnik($data['judul']), $data['konten'], $data['kategori'], $data['status'], $kini, $kini]);
            $id = (int) $db->lastInsertId();
            $json = Http::encode(['data' => $this->ambil($id)]);

            if ($kunciIdempotensi !== null) {
                $db->prepare('INSERT INTO idempotency_keys (aktor, kunci, hash_body, artikel_id, respons, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$aktor, $kunciIdempotensi, $hash, $id, $json, $kini]);
            }
            AuditLog::catat($this->requestId, 'CREATE', $id, $aktor, 'SUKSES', 201, $this->selisih([], $data));
            return ['json' => $json, 'id' => $id, 'diulang' => false];
        });
    }

    /** Dipakai PUT (semua field) dan PATCH (sebagian field). Slug sengaja tetap, sama seperti aplikasi asal. */
    public function ubah(int $id, array $data): array
    {
        return Database::transaksi(function (PDO $db) use ($id, $data): array {
            $lama = $this->ambil($id);
            $baru = array_merge($lama, $data);
            $db->prepare('UPDATE artikels SET judul = ?, konten = ?, kategori = ?, status = ?, updated_at = ? WHERE id = ?')
                ->execute([$baru['judul'], $baru['konten'], $baru['kategori'], $baru['status'], gmdate('Y-m-d\TH:i:s\Z'), $id]);
            AuditLog::catat($this->requestId, 'UPDATE', $id, $this->klien['aktor'], 'SUKSES', 200, $this->selisih($lama, $data));
            return $this->ambil($id);
        });
    }

    public function hapus(int $id): void
    {
        Database::transaksi(function (PDO $db) use ($id): void {
            $lama = $this->ambil($id);
            $db->prepare('DELETE FROM artikels WHERE id = ?')->execute([$id]);
            AuditLog::catat($this->requestId, 'DELETE', $id, $this->klien['aktor'], 'SUKSES', 200, ['judul' => $lama['judul'], 'slug' => $lama['slug'], 'status' => $lama['status']]);
        });
    }

    /** Ringkasan perubahan per field; konten cukup dicatat panjangnya. */
    private function selisih(array $lama, array $baru): array
    {
        $hasil = [];
        foreach ($baru as $field => $nilai) {
            $sebelum = $lama[$field] ?? null;
            if ($sebelum === $nilai) {
                continue;
            }
            $hasil[$field] = $field === 'konten'
                ? ['dari' => $sebelum === null ? null : mb_strlen($sebelum) . ' karakter', 'ke' => mb_strlen($nilai) . ' karakter']
                : ['dari' => $sebelum, 'ke' => $nilai];
        }
        return ['perubahan' => $hasil ?: new stdClass()];
    }

    /** Pola slug aplikasi asal (judul + 4 angka acak), ditambah pengecekan agar benar-benar unik. */
    private function slugUnik(string $judul): string
    {
        $dasar = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($judul)), '-') ?: 'artikel';
        $cek = Database::koneksi()->prepare('SELECT 1 FROM artikels WHERE slug = ?');
        do {
            $slug = $dasar . '-' . random_int(1000, 9999);
            $cek->execute([$slug]);
        } while ($cek->fetchColumn());
        return $slug;
    }
}

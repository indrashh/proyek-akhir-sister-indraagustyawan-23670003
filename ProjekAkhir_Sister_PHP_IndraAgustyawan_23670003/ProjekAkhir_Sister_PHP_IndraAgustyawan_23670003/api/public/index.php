<?php
// Pintu masuk tunggal. Jalankan: php -S 127.0.0.1:8000 -t api/public api/public/index.php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$requestId = bin2hex(random_bytes(8));
$metode = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/');
$aktor = 'anonim';
$id = null;
$diArtikel = false;
$header = ['X-Request-Id' => $requestId];

try {
    // 1. Routing: path tak dikenal -> 404, metode salah -> 405
    if ($path === '/api/v1/health') {
        $rute = 'health';
        $boleh = ['GET'];
    } elseif ($path === '/api/v1/audit-log') {
        $rute = 'audit';
        $boleh = ['GET'];
    } elseif ($path === '/api/v1/artikel') {
        $rute = 'koleksi';
        $boleh = ['GET', 'POST'];
    } elseif (preg_match('#^/api/v1/artikel/([1-9]\d{0,17})$#', $path, $cocok)) {
        $rute = 'item';
        $id = (int) $cocok[1];
        $boleh = ['GET', 'PUT', 'PATCH', 'DELETE'];
    } else {
        throw new ApiError(404, 'TIDAK_DITEMUKAN', 'Endpoint tidak ditemukan.');
    }
    $diArtikel = in_array($rute, ['koleksi', 'item'], true);
    if (!in_array($metode, $boleh, true)) {
        throw new ApiError(405, 'METODE_TIDAK_DIIZINKAN', "Metode $metode tidak didukung di endpoint ini.", [], ['Allow' => implode(', ', $boleh)]);
    }

    if ($rute === 'health') {
        Database::koneksi()->query('SELECT 1 FROM artikels LIMIT 1');
        [$status, $json] = [200, Http::encode(['data' => ['status' => 'ok']])];
    } else {
        // 2. Autentikasi, lalu otorisasi
        $klien = Autentikasi::kenali();
        $aktor = $klien['aktor'];
        if ($metode !== 'GET' || $rute === 'audit') {
            Autentikasi::wajibAdmin($klien);
        }
        $layanan = new ArtikelService($requestId, $klien);
        $semua = ['judul', 'konten', 'kategori', 'status'];

        // 3. Validasi input, lalu logika bisnis
        switch ("$metode $rute") {
            case 'GET audit':
                $target = Http::queryInt('resource_id', 0, 1, PHP_INT_MAX) ?: null;
                $hasil = ['data' => AuditLog::daftar($target, Http::queryInt('limit', 20, 1, 100))];
                break;
            case 'GET koleksi':
                $hasil = $layanan->daftar(
                    Http::queryInt('halaman', 1, 1, 100000),
                    Http::queryInt('per_halaman', 10, 1, 50),
                    Http::queryTeks('status'),
                    Http::queryTeks('kategori'),
                    Http::queryTeks('cari'),
                );
                break;
            case 'GET item':
                $hasil = ['data' => $layanan->ambil($id)];
                break;
            case 'POST koleksi':
                $data = ValidatorArtikel::periksa(Http::bacaJson(), ['judul', 'konten', 'kategori']);
                $kunci = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null;
                if ($kunci !== null && !preg_match('/^[A-Za-z0-9_-]{8,64}$/', $kunci)) {
                    throw new ApiError(400, 'VALIDASI_GAGAL', 'Idempotency-Key harus 8-64 karakter huruf, angka, _ atau -.');
                }
                $baru = $layanan->buat($data, $kunci);
                $id = $baru['id'];
                $header['Location'] = "/api/v1/artikel/$id";
                if ($baru['diulang']) {
                    $header['Idempotency-Replayed'] = 'true';
                }
                break;
            case 'PUT item':
            case 'PATCH item':
                $data = ValidatorArtikel::periksa(Http::bacaJson(), $metode === 'PUT' ? $semua : []);
                $hasil = ['data' => $layanan->ubah($id, $data)];
                break;
            case 'DELETE item':
                $layanan->hapus($id);
                $hasil = ['data' => ['id' => $id, 'dihapus' => true]];
                break;
        }
        $status = isset($baru) ? 201 : 200;
        $json = $baru['json'] ?? Http::encode($hasil);
    }

    // Alat simulasi gangguan: menunda respons SETELAH data tersimpan. Mati di luar development.
    $tunda = (int) ($_SERVER['HTTP_X_SIMULASI_TUNDA'] ?? 0);
    if ($tunda > 0 && Config::get('APP_ENV', 'production') === 'development') {
        sleep(min($tunda, 10));
    }
} catch (Throwable $e) {
    if ($e instanceof ApiError) {
        $status = $e->status;
        $header += $e->header;
        $error = ['kode' => $e->kode, 'pesan' => $e->getMessage()] + ($e->detail ? ['detail' => $e->detail] : []);
    } else {
        // Detail asli hanya ke log server; klien mendapat pesan umum dan request_id untuk pelaporan.
        error_log("[$requestId] $metode $path :: " . get_class($e) . ': ' . $e->getMessage() . " di {$e->getFile()}:{$e->getLine()}");
        $status = 500;
        $error = ['kode' => 'KESALAHAN_INTERNAL', 'pesan' => 'Terjadi kesalahan di server.'];
    }
    $json = Http::encode(['error' => $error + ['request_id' => $requestId]]);

    // Percobaan tulis yang gagal ikut diaudit. Bila database-nya yang rusak, cukup di log server.
    $aksi = ['POST' => 'CREATE', 'PUT' => 'UPDATE', 'PATCH' => 'UPDATE', 'DELETE' => 'DELETE'][$metode] ?? null;
    if ($diArtikel && $aksi !== null) {
        try {
            AuditLog::catat($requestId, $aksi, $id, $aktor, 'GAGAL', $status, ['kode' => $error['kode']] + ($e instanceof ApiError && $e->detail ? ['detail' => $e->detail] : []));
        } catch (Throwable $gagalAudit) {
            error_log("[$requestId] audit_log tidak tertulis :: " . $gagalAudit->getMessage());
        }
    }
}

Http::kirim($status, $json, $header);

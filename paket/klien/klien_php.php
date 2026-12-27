<?php
// Klien eksternal PHP cURL: CRUD lengkap + retry yang aman.
// Pakai: php klien/klien_php.php   (server API harus sudah menyala)
declare(strict_types=1);

/** Ambil dari environment; bila kosong, baca api/.env di komputer yang sama. */
function konfigurasi(string $nama, string $bawaan = ''): string
{
    if (getenv($nama)) {
        return getenv($nama);
    }
    $env = __DIR__ . '/../api/.env';
    return is_file($env) && preg_match("/^$nama=(.+)$/m", file_get_contents($env), $m) ? trim($m[1]) : $bawaan;
}

$alamat = konfigurasi('API_URL', 'http://127.0.0.1:8000');
$kunci = konfigurasi('API_KEY_ADMIN');

/** @return array{status: int, isi: ?array, galat: ?string} status 0 berarti tidak ada respons HTTP sama sekali */
function kirim(string $metode, string $path, ?array $body = null, array $header = [], float $timeout = 2.0): array
{
    global $alamat, $kunci;
    $kepala = array_merge(["X-API-Key: $kunci", 'Accept: application/json'], $header);
    $ch = curl_init($alamat . $path);
    $opsi = [
        CURLOPT_CUSTOMREQUEST => $metode,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 2000,
        CURLOPT_TIMEOUT_MS => (int) ($timeout * 1000),
    ];
    if ($body !== null) {
        $kepala[] = 'Content-Type: application/json';
        $opsi[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
    }
    curl_setopt_array($ch, $opsi + [CURLOPT_HTTPHEADER => $kepala]);
    $mentah = curl_exec($ch);
    $galat = $mentah === false ? sprintf('cURL %d: %s', curl_errno($ch), curl_error($ch)) : null;
    $status = $galat ? 0 : curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    echo "\n> $metode $alamat$path", $header ? '  [' . implode('; ', $header) . ']' : '', "\n";
    echo $body !== null ? '  body   : ' . json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n" : '';
    echo $galat ? "  GAGAL  : $galat\n" : "  status : $status\n  respons: $mentah\n";

    return ['status' => $status, 'isi' => $galat ? null : json_decode($mentah, true, 32, JSON_THROW_ON_ERROR), 'galat' => $galat];
}

echo "=== KLIEN PHP cURL ", PHP_VERSION, " ===\n";
$awal = kirim('GET', '/api/v1/artikel?per_halaman=1');
if ($awal['status'] !== 200) {
    fwrite(STDERR, "Server belum menyala atau kunci salah.\n");
    exit(1);
}

echo "\n--- CRUD ---\n";
$id = kirim('POST', '/api/v1/artikel', ['judul' => 'Artikel dari Klien PHP', 'konten' => 'Dikirim lewat cURL.', 'kategori' => 'Rekomendasi'])['isi']['data']['id'];
kirim('PATCH', "/api/v1/artikel/$id", ['status' => 'publish']);
kirim('GET', "/api/v1/artikel/$id");
kirim('DELETE', "/api/v1/artikel/$id");
kirim('GET', "/api/v1/artikel/$id");

echo "\n--- POST timeout, lalu retry dengan Idempotency-Key yang sama ---\n";
$body = ['judul' => 'Retry Aman dari PHP', 'konten' => 'Hanya boleh tersimpan satu kali.', 'kategori' => 'Review Anime'];
$idem = 'Idempotency-Key: ' . bin2hex(random_bytes(12));
for ($coba = 1; $coba <= 3; $coba++) {
    echo "\nPercobaan $coba";
    // Percobaan pertama sengaja dibuat lambat oleh server (4 detik > timeout 2 detik).
    $hasil = kirim('POST', '/api/v1/artikel', $body, $coba === 1 ? [$idem, 'X-Simulasi-Tunda: 4'] : [$idem]);
    if ($hasil['status'] !== 0 && $hasil['status'] < 500) {
        break;
    }
    sleep(2 ** ($coba - 1)); // jeda 1, 2, 4 detik
}
$jumlah = kirim('GET', '/api/v1/artikel?cari=' . rawurlencode('Retry Aman dari PHP'))['isi']['meta']['total'];
echo "\nJumlah artikel yang tersimpan: $jumlah\n";

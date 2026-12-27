<?php
declare(strict_types=1);

/** Autentikasi (siapa kliennya) dan otorisasi (boleh apa), tanpa session. */
final class Autentikasi
{
    /** @return array{aktor: string, peran: string} */
    public static function kenali(): array
    {
        $kunci = $_SERVER['HTTP_X_API_KEY'] ?? '';
        foreach (['admin' => 'API_KEY_ADMIN', 'pembaca' => 'API_KEY_PEMBACA'] as $peran => $variabel) {
            $rahasia = Config::get($variabel, '');
            // hash_equals: waktu perbandingan tidak membocorkan isi kunci.
            if ($rahasia !== '' && hash_equals($rahasia, $kunci)) {
                return ['aktor' => "klien-$peran", 'peran' => $peran];
            }
        }
        throw new ApiError(401, 'TIDAK_TERAUTENTIKASI', 'Header X-API-Key tidak ada atau salah.', [], ['WWW-Authenticate' => 'ApiKey']);
    }

    public static function wajibAdmin(array $klien): void
    {
        if ($klien['peran'] !== 'admin') {
            throw new ApiError(403, 'AKSES_DITOLAK', 'Kunci ini tidak berhak melakukan operasi tersebut.');
        }
    }
}

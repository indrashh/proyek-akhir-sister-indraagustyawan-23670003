<?php
declare(strict_types=1);

/** Membaca konfigurasi dari environment variable, lalu berkas .env sebagai cadangan. */
final class Config
{
    private static ?array $berkas = null;

    public static function get(string $nama, ?string $bawaan = null): ?string
    {
        $nilai = getenv($nama);
        if ($nilai !== false && $nilai !== '') {
            return $nilai;
        }
        return self::berkas()[$nama] ?? $bawaan;
    }

    /** Path relatif dihitung dari folder api/. */
    public static function path(string $path): string
    {
        return preg_match('#^([A-Za-z]:|/|\\\\)#', $path) ? $path : dirname(__DIR__) . '/' . $path;
    }

    private static function berkas(): array
    {
        if (self::$berkas === null) {
            self::$berkas = [];
            $lokasi = dirname(__DIR__) . '/.env';
            foreach (is_file($lokasi) ? file($lokasi, FILE_IGNORE_NEW_LINES) : [] as $baris) {
                $baris = trim($baris);
                if ($baris !== '' && $baris[0] !== '#' && str_contains($baris, '=')) {
                    [$kunci, $nilai] = explode('=', $baris, 2);
                    self::$berkas[trim($kunci)] = trim($nilai);
                }
            }
        }
        return self::$berkas;
    }
}

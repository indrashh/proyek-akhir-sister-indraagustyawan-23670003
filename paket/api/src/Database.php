<?php
declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;

    public static function koneksi(): PDO
    {
        if (self::$pdo === null) {
            $pdo = new PDO('sqlite:' . Config::path(Config::get('DB_PATH', 'storage/curata.sqlite')), null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA busy_timeout = 3000');
            self::$pdo = $pdo;
        }
        return self::$pdo;
    }

    /** Menjalankan $kerja secara atomik: semua tersimpan atau tidak sama sekali. */
    public static function transaksi(callable $kerja): mixed
    {
        $pdo = self::koneksi();
        // IMMEDIATE mengunci sejak awal, sehingga dua POST berkunci sama tidak bisa lolos bersamaan.
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $hasil = $kerja($pdo);
            $pdo->exec('COMMIT');
            return $hasil;
        } catch (Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }
}

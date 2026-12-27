<?php
declare(strict_types=1);

// Error PHP tidak pernah dicetak ke respons; semuanya ke log server.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('UTC');

require __DIR__ . '/Config.php';
require __DIR__ . '/Database.php';
require __DIR__ . '/Http.php';
require __DIR__ . '/Autentikasi.php';
require __DIR__ . '/ValidatorArtikel.php';
require __DIR__ . '/AuditLog.php';
require __DIR__ . '/ArtikelService.php';

ini_set('error_log', Config::path(Config::get('LOG_PATH', 'storage/api.log')));

// Ubah warning/notice menjadi exception supaya tidak ada kegagalan yang diam-diam lolos.
set_error_handler(function (int $level, string $pesan, string $berkas, int $baris): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($pesan, 0, $level, $berkas, $baris);
});

<?php
// Membuat .env (bila belum ada), tabel, dan data awal.
// Pakai: php api/database/init.php          -> aman diulang, data lama tetap
//        php api/database/init.php --reset  -> hapus isi database lalu isi ulang
declare(strict_types=1);

$berkasEnv = __DIR__ . '/../.env';
if (getenv('API_KEY_ADMIN') === false && !is_file($berkasEnv)) {
    file_put_contents($berkasEnv, implode("\n", [
        'APP_ENV=development',
        'DB_PATH=storage/curata.sqlite',
        'API_KEY_ADMIN=' . bin2hex(random_bytes(24)),
        'API_KEY_PEMBACA=' . bin2hex(random_bytes(24)),
    ]) . "\n");
    echo "Berkas api/.env dibuat dengan kunci acak.\n";
}

require __DIR__ . '/../src/bootstrap.php';

$db = Database::koneksi();
if (in_array('--reset', $argv, true)) {
    $db->exec('DROP TABLE IF EXISTS artikels; DROP TABLE IF EXISTS audit_log; DROP TABLE IF EXISTS idempotency_keys;');
}
$db->exec(file_get_contents(__DIR__ . '/schema.sql'));
if ((int) $db->query('SELECT COUNT(*) FROM artikels')->fetchColumn() === 0) {
    $db->exec(file_get_contents(__DIR__ . '/seed.sql'));
}
echo 'Database siap. Jumlah artikel: ' . $db->query('SELECT COUNT(*) FROM artikels')->fetchColumn() . "\n";

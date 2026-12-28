<?php
/**
 * Koneksi database (mysqli). Nilai diambil dari config/env.php.
 * Selain DB_*, nama variabel bawaan layanan MySQL di hosting (MYSQLHOST dan seterusnya) juga dikenali.
 * $conn tersedia global; pakai getDbConnection() di dalam kelas.
 */

$dbHost = (string) appEnv('DB_HOST', appEnv('MYSQLHOST', '127.0.0.1'));
$dbUser = (string) appEnv('DB_USER', appEnv('MYSQLUSER', 'root'));
$dbPass = (string) appEnv('DB_PASS', appEnv('MYSQLPASSWORD', ''));
$dbName = (string) appEnv('DB_NAME', appEnv('MYSQLDATABASE', 'veloce_pos_gudang'));
$dbPort = (int) appEnv('DB_PORT', appEnv('MYSQLPORT', 3306));

// Query yang gagal harus melempar mysqli_sql_exception agar blok transaksi bisa rollback,
// bukan diam-diam commit data setengah jadi.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // Di hosting gratis server MySQL bisa sedang tidur dan butuh beberapa detik untuk bangun. Hanya kegagalan
    // menghubungi server (2002, 2003, 2006, 2013) yang dicoba ulang; salah password atau nama database langsung gagal.
    for ($percobaan = 1; ; $percobaan++) {
        try {
            $conn = new mysqli($dbHost, $dbUser, $dbPass, $dbName, $dbPort);
            break;
        } catch (mysqli_sql_exception $e) {
            if ($percobaan >= 8 || !in_array($e->getCode(), [2002, 2003, 2006, 2013], true)) throw $e;
            sleep(2);
        }
    }
    $conn->set_charset('utf8mb4');
    // Server MySQL di hosting umumnya memakai UTC. NOW() dan CURDATE() disamakan dengan jam PHP (WIB), dan mode SQL
    // disamakan di semua server supaya query berperilaku sama di XAMPP, MariaDB, dan MySQL 8.
    $conn->query("SET time_zone = '+07:00', sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
} catch (mysqli_sql_exception $e) {
    // Rincian koneksi (host, nama user) hanya masuk log, tidak ditampilkan di halaman.
    error_log('Koneksi basis data gagal: ' . $e->getMessage());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Koneksi basis data gagal: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Retry-After: 30');
    exit('<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Layanan belum siap - Veloce POS</title><body style="font:16px/1.6 system-ui,sans-serif;max-width:34rem;margin:15vh auto;padding:0 1.25rem">'
        . '<h1 style="font-size:1.4rem">Layanan belum siap</h1><p>Aplikasi belum dapat terhubung ke basis data. Coba muat ulang beberapa saat lagi.</p>'
        . '<p>Untuk pengelola: periksa pengaturan DB_HOST, DB_USER, DB_PASS, dan DB_NAME serta pastikan layanan MySQL berjalan.</p></body></html>');
}

if (!function_exists('getDbConnection')) {
    function getDbConnection() {
        global $conn;
        return $conn;
    }
}

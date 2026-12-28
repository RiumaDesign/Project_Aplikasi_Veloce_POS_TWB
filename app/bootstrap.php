<?php
/**
 * Titik awal aplikasi Veloce POS. Dipanggil sekali oleh setiap entry point di akar proyek
 * (admin.php, gudang.php, cashier.php, login.php, logout.php, index.php).
 *
 * Urutan: konstanta path, zona waktu, konfigurasi, helper, sesi, koneksi database, migrasi skema, autoloader.
 */

if (defined('APP_ROOT')) {
    return;
}

define('APP_ROOT', dirname(__DIR__));
define('APP_PATH', APP_ROOT . '/app');
define('VIEW_PATH', APP_PATH . '/Views');
define('STORAGE_PATH', APP_ROOT . '/storage');
define('PUBLIC_PATH', APP_ROOT);   // assets/ dan uploads/ dilayani langsung dari akar proyek

// Samakan jam PHP dengan MySQL (WIB). Tanpa ini PHP memakai UTC dan date() tertinggal 7 jam,
// sehingga "hari ini", tanggal default form, dan nomor dokumen bisa jatuh ke hari sebelumnya.
date_default_timezone_set('Asia/Jakarta');

require_once APP_ROOT . '/config/env.php';
require_once APP_PATH . '/Helpers/format.php';
require_once APP_PATH . '/Helpers/icons.php';
require_once APP_PATH . '/Support/errors.php';
require_once APP_PATH . '/Support/session.php';
require_once APP_PATH . '/Support/portal.php';
require_once APP_PATH . '/Support/csrf.php';
require_once APP_PATH . '/Support/approval.php';
require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/database/migrations/schema.php';

runSchemaMigrationsOnce($conn);

// Autoloader PSR-4: namespace App\ dipetakan ke folder app/
spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $file = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

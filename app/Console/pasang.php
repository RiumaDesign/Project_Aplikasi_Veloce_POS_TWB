<?php
/**
 * Pemasangan basis data. Dijalankan dari terminal, atau otomatis saat kontainer menyala (docker/mulai.sh).
 *
 *   php app/Console/pasang.php              mengisi database kosong dengan struktur dan data contoh, lalu mengatur password
 *   php app/Console/pasang.php --kosong     sama, tetapi tanpa transaksi contoh (hanya data induk)
 *   php app/Console/pasang.php --password   hanya mengatur ulang password akun contoh
 *   php app/Console/pasang.php --otomatis   dipakai kontainer: password hanya diatur dari variabel lingkungan, tidak pernah dicetak
 *   php app/Console/pasang.php --cetak-sql  mencetak perintah SQL pengatur password (untuk hosting tanpa terminal)
 *
 * Password diambil dari variabel lingkungan VELOCE_ADMIN_PASSWORD (akun admin) dan VELOCE_DEMO_PASSWORD (akun lain).
 * Bila tidak diisi, password acak dibuat dan ditampilkan satu kali di layar. Pada mode --otomatis akun tetap terkunci
 * sampai variabelnya diisi; mengganti nilai variabel lalu menyalakan ulang aplikasi mengganti password akunnya.
 * Database yang sudah berisi tabel tidak pernah ditimpa.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
require_once $root . '/config/env.php';
$args = array_slice($argv, 1);

function ambilPassword(string $env): array {
    $p = (string) appEnv($env, '');
    if ($p === '') return [bin2hex(random_bytes(6)), true];
    if (strlen($p) < 8) {
        fwrite(STDERR, "$env minimal 8 karakter.\n");
        exit(1);
    }
    return [$p, false];
}

function pernyataanPassword(): array {
    $sql = [];
    foreach (['VELOCE_ADMIN_PASSWORD' => ["username = 'admin'", 'admin'],
              'VELOCE_DEMO_PASSWORD'  => ["username IN ('supervisor','gudang1','gudang2','kasir1','kasir2')", 'supervisor, gudang1, gudang2, kasir1, kasir2']] as $env => [$where, $label]) {
        [$pass, $acak] = ambilPassword($env);
        $sql[] = "UPDATE users SET password_hash = '" . password_hash($pass, PASSWORD_DEFAULT) . "', status = 'active', login_attempts = 0 WHERE $where";
        fwrite(STDERR, $acak ? "Password acak untuk $label: $pass\n" : "Password $label diambil dari $env.\n");
    }
    return $sql;
}

if (in_array('--cetak-sql', $args, true)) {
    echo implode(";\n", pernyataanPassword()) . ";\n";
    exit;
}

// Saat kontainer baru menyala, server MySQL bisa belum siap: dicoba ulang sampai 60 detik.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$host = (string) appEnv('DB_HOST', appEnv('MYSQLHOST', '127.0.0.1'));
$user = (string) appEnv('DB_USER', appEnv('MYSQLUSER', 'root'));
$pass = (string) appEnv('DB_PASS', appEnv('MYSQLPASSWORD', ''));
$name = (string) appEnv('DB_NAME', appEnv('MYSQLDATABASE', 'veloce_pos_gudang'));
$port = (int) appEnv('DB_PORT', appEnv('MYSQLPORT', 3306));
for ($i = 1; ; $i++) {
    try {
        $db = new mysqli($host, $user, $pass, $name, $port);
        break;
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1049 && preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            // Server siap, tetapi database dengan nama ini belum ada. Database lain di server yang sama tidak disentuh.
            $db = new mysqli($host, $user, $pass, null, $port);
            $db->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $db->select_db($name);
            break;
        }
        if ($i >= 30) {
            fwrite(STDERR, 'Tidak dapat terhubung ke basis data: ' . $e->getMessage() . "\n");
            exit(1);
        }
        sleep(2);
    }
}
$db->set_charset('utf8mb4');

// Dua kontainer yang menyala bersamaan tidak boleh memasang bersamaan.
$db->query("SELECT GET_LOCK('veloce_pasang', 120)");
$adaTabel = $db->query('SHOW TABLES')->num_rows > 0;

if (!$adaTabel) {
    $file = $root . '/database/veloce_pos.sql';
    if (!is_file($file)) {
        fwrite(STDERR, "Berkas database/veloce_pos.sql tidak ditemukan.\n");
        exit(1);
    }
    $db->multi_query((string) file_get_contents($file));
    while (true) {
        if ($r = $db->store_result()) $r->free();
        if (!$db->more_results()) break;
        $db->next_result();
    }
    if (in_array('--kosong', $args, true)) {
        $db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['activity_logs', 'approval_requests', 'audit_logs', 'cashier_audit_logs', 'cashier_sales', 'cashier_sessions', 'cashier_shift_closures',
                  'delivery_order_items', 'delivery_orders', 'drop_in_details', 'drop_ins', 'penjualan', 'return_items', 'returns', 'rumah_tangga',
                  'stock_mutations', 'stock_opname', 'stock_opname_items', 'stok_batches', 'stok_lokasi', 'vm_sale_items', 'vm_sales'] as $t) {
            $db->query("TRUNCATE TABLE `$t`");
        }
        $db->query('UPDATE produk SET stok_gudang = 0, stok_gudang_cash = 0, stok_gudang_qris = 0');
        $db->query('SET FOREIGN_KEY_CHECKS = 1');
    }
    echo "Struktur dan data contoh terpasang.\n";
} else {
    echo "Database sudah berisi tabel, tidak ada yang ditimpa.\n";
}

if (in_array('--otomatis', $args, true)) {
    foreach (['VELOCE_ADMIN_PASSWORD' => ['admin'], 'VELOCE_DEMO_PASSWORD' => ['supervisor', 'gudang1', 'gudang2', 'kasir1', 'kasir2']] as $env => $akun) {
        $nilai = (string) appEnv($env, '');
        if (strlen($nilai) < 8) {
            echo "$env belum diisi (minimal 8 karakter): password akun " . implode(', ', $akun) . " tidak diubah.\n";
            continue;
        }
        // Sidik nilai terakhir disimpan, supaya password yang diganti dari dalam aplikasi tidak ditimpa setiap kali menyala.
        $kunci = 'sidik_' . strtolower($env);
        $stmt = $db->prepare('SELECT value FROM settings WHERE key_name = ?');
        $stmt->bind_param('s', $kunci);
        $stmt->execute();
        $sidik = (string) ($stmt->get_result()->fetch_row()[0] ?? '');
        $stmt->close();
        if ($sidik !== '' && password_verify($nilai, $sidik)) continue;

        $hash = password_hash($nilai, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE users SET password_hash = ?, status = 'active', login_attempts = 0 WHERE username = ?");
        foreach ($akun as $nama) {
            $stmt->bind_param('ss', $hash, $nama);
            $stmt->execute();
        }
        $stmt->close();
        $sidik = password_hash($nilai, PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO settings (key_name, value, category, type, description) VALUES (?, ?, 'system', 'string', 'Sidik password awal (diisi oleh pasang.php)')
                              ON DUPLICATE KEY UPDATE value = VALUES(value)");
        $stmt->bind_param('ss', $kunci, $sidik);
        $stmt->execute();
        $stmt->close();
        echo "Password akun " . implode(', ', $akun) . " diatur dari $env.\n";
    }
} elseif (!$adaTabel || in_array('--password', $args, true)) {
    foreach (pernyataanPassword() as $sql) $db->query($sql);
}
$db->query("SELECT RELEASE_LOCK('veloce_pasang')");

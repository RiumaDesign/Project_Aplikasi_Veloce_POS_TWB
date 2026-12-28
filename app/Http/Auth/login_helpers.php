<?php
/**
 * Login: fungsi bantu (catatan aktivitas, batas percobaan, pemeriksaan jam operasional, mulai sesi portal).
 */

// ----------------------------------------------------------------
// HELPER: Catat log aktivitas
// ----------------------------------------------------------------
function logActivity($conn, $user_id, $username, $role, $module, $action, $description, $status = 'success') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 499);
    // Gagal mencatat log tidak boleh menggagalkan proses login
    try {
        $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, username, role, module, action, description, ip_address, user_agent, status) VALUES (?,?,?,?,?,?,?,?,?)");
        if ($stmt) {
            $stmt->bind_param('issssssss', $user_id, $username, $role, $module, $action, $description, $ip, $ua, $status);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        error_log('activity_logs gagal dicatat: ' . $e->getMessage());
    }
}

// ----------------------------------------------------------------
// HELPER: Batas percobaan login (sama dengan logika login admin)
// ----------------------------------------------------------------
function getMaxLoginAttempts($conn): int {
    $res = $conn->query("SELECT value FROM settings WHERE key_name='max_login_attempts'");
    $row = $res ? $res->fetch_row() : null;
    $max = (int)($row[0] ?? 5);
    return $max > 0 ? $max : 5;
}

// Satu pesan untuk username tidak dikenal dan password salah, agar halaman login
// tidak bisa dipakai untuk menebak username yang terdaftar.
const LOGIN_GENERIC_ERROR = 'Username atau password salah.';

/**
 * Username tidak ditemukan: jalankan password_verify terhadap hash tiruan agar waktu respons
 * mirip dengan username yang ada, lalu catat log dan kembalikan pesan umum.
 */
function rejectUnknownUser($conn, string $username, string $password, string $portal): string {
    static $dummyHash = null;
    if ($dummyHash === null) {
        $dummyHash = password_hash('veloce-dummy-password', PASSWORD_DEFAULT);
    }
    password_verify($password, $dummyHash);
    logActivity($conn, 0, $username, '', 'auth', 'login_failed', "Login gagal ($portal): username tidak ditemukan atau bukan akun portal ini", 'failed');
    return LOGIN_GENERIC_ERROR;
}

/**
 * Catat password salah: naikkan login_attempts, kunci akun bila mencapai batas.
 * Mengembalikan pesan error untuk ditampilkan: pesan umum, kecuali saat akun baru saja dikunci.
 */
function registerFailedLogin($conn, array $user, string $contact = 'Administrator'): string {
    $userId   = (int)$user['id'];
    $attempts = (int)$user['login_attempts'] + 1;
    $max      = getMaxLoginAttempts($conn);

    if ($attempts >= $max) {
        $stmt = $conn->prepare("UPDATE users SET login_attempts = ?, status = 'locked' WHERE id = ?");
        $stmt->bind_param('ii', $attempts, $userId);
        $stmt->execute();
        $stmt->close();
        $message = "Akun dikunci setelah $max percobaan gagal. Hubungi $contact.";
    } else {
        $stmt = $conn->prepare("UPDATE users SET login_attempts = ? WHERE id = ?");
        $stmt->bind_param('ii', $attempts, $userId);
        $stmt->execute();
        $stmt->close();
        $message = LOGIN_GENERIC_ERROR;
    }

    logActivity($conn, $userId, $user['username'], $user['role_name'], 'auth', 'login_failed', "Login gagal: password salah (percobaan {$attempts})", 'failed');
    return $message;
}

/**
 * Validasi status akun + password untuk portal Gudang/Kasir.
 * Mengembalikan string error, atau '' bila lolos.
 */
function checkOperationalLogin($conn, array $user, string $password): string {
    if ($user['status'] === 'locked') {
        logActivity($conn, (int)$user['id'], $user['username'], $user['role_name'], 'auth', 'login_blocked', "Akun dikunci", 'failed');
        return 'Akun dikunci. Hubungi Administrator.';
    }
    if ($user['status'] !== 'active') {
        // Status "tidak aktif" hanya diberitahukan kepada pemilik password yang benar.
        if (!password_verify($password, $user['password_hash'])) {
            logActivity($conn, (int)$user['id'], $user['username'], $user['role_name'], 'auth', 'login_failed', "Login gagal: password salah (akun tidak aktif)", 'failed');
            return LOGIN_GENERIC_ERROR;
        }
        logActivity($conn, (int)$user['id'], $user['username'], $user['role_name'], 'auth', 'login_blocked', "Akun tidak aktif", 'failed');
        return 'Akun tidak aktif. Hubungi Administrator.';
    }
    if (!password_verify($password, $user['password_hash'])) {
        return registerFailedLogin($conn, $user);
    }
    return '';
}

/**
 * Siapkan sesi untuk login baru di satu portal: id sesi diganti (anti session fixation) dan kunci lama
 * portal itu dibuang. Portal lain yang sedang login tetap utuh. Token CSRF hanya diganti bila belum ada
 * portal lain yang login, supaya form di tab portal lain yang masih terbuka tetap bisa dikirim.
 */
function startPortalLogin(string $portal): void {
    $others = portal_active_list();
    unset($others[$portal]);
    session_regenerate_id(true);
    portal_clear($portal);
    if (!$others) {
        unset($_SESSION['csrf_token']); // token baru dibuat di halaman tujuan
    }
}

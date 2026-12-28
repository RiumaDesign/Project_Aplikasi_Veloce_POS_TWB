<?php
/**
 * Login: pesan halaman dan proses form login per portal (admin, gudang, kasir).
 */

$error_admin  = '';
$error_gudang = '';
$error_cashier = '';
$info_message = '';

if (isset($_GET['logout']) && $_GET['logout'] === 'success') {
    $info_message = $requestedPanel !== null
        ? 'Anda telah keluar dari ' . PORTAL_LABELS[$requestedPanel] . ' secara aman.'
        : 'Anda telah berhasil keluar dari sistem secara aman.';
} elseif (isset($_GET['reason'])) {
    if ($_GET['reason'] === 'timeout') {
        $info_message = 'Sesi Anda telah berakhir (timeout). Silakan masuk kembali.';
    } elseif ($_GET['reason'] === 'not_logged_in') {
        $info_message = 'Silakan masuk terlebih dahulu untuk mengakses sistem.';
    }
}

// Panel aktif hanya boleh salah satu dari tiga portal; nilai lain kembali ke admin.
$active_panel = (isset($_GET['panel']) && is_string($_GET['panel']) && in_array($_GET['panel'], ['admin', 'gudang', 'cashier'], true))
    ? $_GET['panel']
    : 'admin';

// Token CSRF untuk ketiga form login. Token dibuat sebelum HTML dirender.
$loginCsrfToken  = csrf_token();
$csrfLoginFailed = false;
$postedPanel     = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['panel']) && is_string($_POST['panel'])) ? $_POST['panel'] : '';
if (in_array($postedPanel, ['admin', 'gudang', 'cashier'], true)) {
    $postedToken = $_POST['csrf_token'] ?? null;
    if (!validate_csrf_token(is_string($postedToken) ? $postedToken : null)) {
        // Bukan percobaan password: login_attempts tidak dinaikkan.
        $csrfLoginFailed = true;
        $active_panel    = $postedPanel;
        $csrfMessage     = 'Halaman login sudah terlalu lama terbuka atau sesi berganti. Silakan masukkan username dan password sekali lagi.';
        if ($postedPanel === 'admin') {
            $error_admin = $csrfMessage;
        } elseif ($postedPanel === 'gudang') {
            $error_gudang = $csrfMessage;
        } else {
            $error_cashier = $csrfMessage;
        }
    }
}

// ----------------------------------------------------------------
// PROSES LOGIN ADMIN
// ----------------------------------------------------------------
if (!$csrfLoginFailed && $postedPanel === 'admin') {
    $active_panel = 'admin';
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $error_admin = 'Username dan password wajib diisi.';
    } else {
        $stmt = $conn->prepare("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = ?");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $error_admin = rejectUnknownUser($conn, $username, $password, 'Administrator');
        } elseif ($user['status'] === 'locked') {
            $error_admin = 'Akun dikunci. Hubungi Super Administrator.';
            logActivity($conn, $user['id'], $username, $user['role_name'], 'auth', 'login_blocked', "Akun dikunci", 'failed');
        } elseif ($user['status'] === 'inactive') {
            // Status "tidak aktif" hanya diberitahukan kepada pemilik password yang benar.
            if (password_verify($password, $user['password_hash'])) {
                $error_admin = 'Akun tidak aktif.';
                logActivity($conn, $user['id'], $username, $user['role_name'], 'auth', 'login_blocked', "Akun tidak aktif", 'failed');
            } else {
                $error_admin = LOGIN_GENERIC_ERROR;
                logActivity($conn, $user['id'], $username, $user['role_name'], 'auth', 'login_failed', "Login gagal: password salah (akun tidak aktif)", 'failed');
            }
        } elseif (!password_verify($password, $user['password_hash'])) {
            $error_admin = registerFailedLogin($conn, $user, 'Super Administrator');
        } else {
            // Login sukses: staf_gudang / kasir memakai portal operasional masing-masing
            if ($user['role_name'] === 'staf_gudang' || $user['role_name'] === 'kasir') {
                $error_admin = 'Akun ini tidak memiliki hak akses Administrator. Silakan masuk melalui tab Staf Gudang.';
                logActivity($conn, $user['id'], $username, $user['role_name'], 'auth', 'login_denied', "Login ditolak: role tidak punya akses admin", 'failed');
            } else {
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                $conn->query("UPDATE users SET login_attempts=0, last_login=NOW(), last_login_ip='$ip' WHERE id={$user['id']}");

                startPortalLogin('admin');
                $_SESSION['admin_id']       = $user['id'];
                $_SESSION['admin_username'] = $user['username'];
                $_SESSION['admin_nama']     = $user['nama'];
                $_SESSION['admin_role']     = $user['role_name'];
                $_SESSION['admin_role_id']  = $user['role_id'];
                $_SESSION['admin_login_at'] = time();

                // Ambil semua permissions
                $perm_res = $conn->query("SELECT p.code FROM permissions p 
                    JOIN role_permissions rp ON rp.permission_id = p.id 
                    WHERE rp.role_id = {$user['role_id']}");
                $perms = [];
                while ($p = $perm_res->fetch_row()) $perms[] = $p[0];
                $_SESSION['admin_permissions'] = $perms;

                logActivity($conn, $user['id'], $user['username'], $user['role_name'], 'auth', 'login', "Login Administrator berhasil dari IP $ip", 'success');
                header('Location: admin.php');
                exit;
            }
        }
    }
}

// ----------------------------------------------------------------
// PROSES LOGIN GUDANG
// ----------------------------------------------------------------
if (!$csrfLoginFailed && $postedPanel === 'gudang') {
    $active_panel = 'gudang';
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $error_gudang = 'Username dan password wajib diisi.';
    } else {
        try {
            $stmt = $conn->prepare("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = ? AND u.role_id IN (SELECT id FROM roles WHERE name IN ('staf_gudang','kasir'))");
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $loginError = $user ? checkOperationalLogin($conn, $user, $password) : '';

            if (!$user) {
                $error_gudang = rejectUnknownUser($conn, $username, $password, 'Gudang');
            } elseif ($loginError !== '') {
                $error_gudang = $loginError;
            } else {
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                $conn->query("UPDATE users SET login_attempts=0, last_login=NOW(), last_login_ip='$ip' WHERE id={$user['id']}");
                if ($user['role_name'] === 'kasir') {
                    // Akun kasir lewat tab Staf Gudang hanya masuk ke Portal Kasir (kunci cashier_*),
                    // tidak pernah mendapat sesi Portal Gudang.
                    startPortalLogin('cashier');
                    $_SESSION['cashier_logged_in'] = true;
                    $_SESSION['cashier_user_id']   = $user['id'];
                    $_SESSION['cashier_username']  = $user['username'];
                    $_SESSION['cashier_nama']      = $user['nama'];
                    $_SESSION['cashier_role']      = $user['role_name'];
                    logActivity($conn, $user['id'], $user['username'], $user['role_name'], 'auth', 'login', "Login Kasir berhasil dari IP $ip", 'success');
                } else {
                    startPortalLogin('gudang');
                    $_SESSION['gudang_logged_in'] = true;
                    $_SESSION['gudang_user_id']   = $user['id'];
                    $_SESSION['gudang_username']  = $user['username'];
                    $_SESSION['gudang_nama']      = $user['nama'];
                    $_SESSION['gudang_role']      = $user['role_name'];
                    logActivity($conn, $user['id'], $user['username'], $user['role_name'], 'auth', 'login', "Login Gudang berhasil dari IP $ip", 'success');
                }
                $target = $user['role_name'] === 'kasir' ? 'cashier.php' : 'gudang.php';
                header('Location: ' . $target);
                exit;
            }
        } catch (Throwable $e) {
            error_log('Login gudang gagal diproses: ' . $e->getMessage());
            $error_gudang = 'Login gagal diproses karena gangguan sistem. Coba lagi atau hubungi Administrator.';
        }
    }
}

if (!$csrfLoginFailed && $postedPanel === 'cashier') {
    $active_panel = 'cashier';
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $error_cashier = 'Username dan password wajib diisi.';
    } else {
        try {
            $stmt = $conn->prepare("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = ? AND u.role_id = (SELECT id FROM roles WHERE name = 'kasir')");
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $loginError = $user ? checkOperationalLogin($conn, $user, $password) : '';

            if (!$user) {
                $error_cashier = rejectUnknownUser($conn, $username, $password, 'Kasir');
            } elseif ($loginError !== '') {
                $error_cashier = $loginError;
            } else {
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                $conn->query("UPDATE users SET login_attempts=0, last_login=NOW(), last_login_ip='$ip' WHERE id={$user['id']}");
                startPortalLogin('cashier');
                $_SESSION['cashier_logged_in'] = true;
                $_SESSION['cashier_user_id']   = $user['id'];
                $_SESSION['cashier_username']  = $user['username'];
                $_SESSION['cashier_nama']      = $user['nama'];
                $_SESSION['cashier_role']      = $user['role_name'];
                logActivity($conn, $user['id'], $user['username'], $user['role_name'], 'auth', 'login', "Login Kasir Outlet berhasil dari IP $ip", 'success');
                header('Location: cashier.php');
                exit;
            }
        } catch (Throwable $e) {
            error_log('Login kasir gagal diproses: ' . $e->getMessage());
            $error_cashier = 'Login gagal diproses karena gangguan sistem. Coba lagi atau hubungi Administrator.';
        }
    }
}


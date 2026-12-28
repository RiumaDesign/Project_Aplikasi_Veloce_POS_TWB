<?php
/**
 * Logout: akhiri satu portal lewat POST; GET hanya menyiapkan data halaman konfirmasi.
 */

function logoutSanitizePanel($value): ?string {
    return (is_string($value) && in_array($value, ['admin', 'gudang', 'cashier'], true)) ? $value : null;
}

// Logout hanya mengakhiri SATU portal (panel). Portal lain yang login di browser yang sama tetap aktif;
// sesi PHP baru dihancurkan bila tidak ada portal yang tersisa.
$activePortals = portal_active_list();

// Panel bawaan bila tidak dikirim: portal aktif pertama dengan urutan lama (Admin, Kasir, Gudang)
$sessionPanel = 'admin';
foreach (['admin', 'cashier', 'gudang'] as $candidate) {
    if (isset($activePortals[$candidate])) {
        $sessionPanel = $candidate;
        break;
    }
}

$loginCss = 'assets/css/login_warehouse.css?v=' . filemtime(APP_ROOT . '/assets/css/login_warehouse.css');

// ----------------------------------------------------------------
// POST: proses logout
// ----------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? null;
    if (!validate_csrf_token(is_string($postedToken) ? $postedToken : null)) {
        http_response_code(403);
        require VIEW_PATH . '/auth/logout_invalid.php';
        exit;
    }

    $panel = logoutSanitizePanel($_POST['panel'] ?? null) ?? $sessionPanel;

    $conn = getDbConnection();
    $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ua   = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 499);

    // Pencatatan log tidak boleh menghalangi logout
    $leaving = $activePortals[$panel] ?? null;
    try {
        if ($leaving) {
            $logDescriptions = [
                'admin'   => 'User berhasil keluar dari Portal Administrator',
                'gudang'  => 'User berhasil keluar dari Portal Logistik Gudang',
                'cashier' => 'User berhasil keluar dari Portal Kasir Outlet',
            ];
            $uid   = $leaving['id'];
            $uname = $leaving['username'];
            $role  = $leaving['role'];
            $desc  = $logDescriptions[$panel];

            $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, username, role, module, action, description, ip_address, user_agent, status) VALUES (?,?,?,?,?,?,?,?,?)");
            if ($stmt) {
                $module = 'auth';
                $action = 'logout';
                $status = 'success';
                $stmt->bind_param('issssssss', $uid, $uname, $role, $module, $action, $desc, $ip, $ua, $status);
                $stmt->execute();
                $stmt->close();
            }
        }
    } catch (Throwable $e) {
        error_log('activity_logs logout gagal dicatat: ' . $e->getMessage());
    }

    // Hanya kunci portal yang keluar yang dihapus
    portal_clear($panel);

    if (portal_active_list()) {
        // Portal lain masih login: id sesi diganti, token CSRF dipertahankan agar tab portal lain tetap jalan
        session_regenerate_id(true);
    } else {
        // Tidak ada portal tersisa: akhiri sesi PHP sepenuhnya
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_unset();
        session_destroy();
    }

    header("Location: login.php?panel={$panel}&logout=success");
    exit;
}

// ----------------------------------------------------------------
// GET: halaman konfirmasi (tidak mengubah sesi)
// ----------------------------------------------------------------
$panel = logoutSanitizePanel($_GET['panel'] ?? null) ?? $sessionPanel;

if (!isset($activePortals[$panel])) {
    // Portal yang diminta tidak sedang login: tidak ada yang perlu diakhiri
    header("Location: login.php?panel={$panel}");
    exit;
}

$csrfToken = csrf_token();
$portalNames = ['admin' => 'Portal Administrator', 'gudang' => 'Portal Staf Gudang', 'cashier' => 'Portal Kasir Outlet'];
$displayName = $activePortals[$panel]['nama'] !== '' ? $activePortals[$panel]['nama'] : $activePortals[$panel]['username'];
$sessionPanel = $panel;

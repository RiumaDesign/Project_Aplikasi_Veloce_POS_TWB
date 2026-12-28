<?php
/**
 * Portal Gudang: siapa yang login dan apa haknya.
 * Menentukan pelaku (staf gudang atau Admin Portal), hak lihat/ubah/backup, dan menolak akses tanpa login.
 */

// ── Logout lama via GET ──
// Logout hanya lewat POST + csrf_token ke logout.php. Tautan lama diarahkan ke halaman konfirmasi logout.php.
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    header('Location: logout.php?panel=gudang');
    exit;
}


// ── Sesi Admin Portal: izin dibaca ulang dari database (sama dengan admin.php) ──
// Akun admin yang dihapus/nonaktif/dikunci kehilangan kunci sesi admin_*, sehingga hanya login Gudang/Kasir yang tersisa.
if (!empty($_SESSION['admin_id'])) {
    (new \App\Controllers\AdminController())->syncAdminSession();
}
// Ketiga portal boleh login bersamaan di satu browser; keputusan di halaman ini hanya memakai kunci sesi
// gudang_* (staf gudang) dan admin_* (Admin Portal). Login Kasir (cashier_*) tidak memberi hak Gudang apa pun.
// Urutan pelaku bila staf gudang DAN admin sama-sama login: staf gudang bertindak sebagai dirinya sendiri
// (hak staf gudang, tercatat atas namanya); sesi admin hanya dipakai bila tidak ada login staf gudang.
$gudangStaffIdentity = portal_identity('gudang');
$adminIdentity       = portal_identity('admin');
$cashierIdentity     = portal_identity('cashier');
$isWarehouseStaff = $gudangStaffIdentity !== null;
$isAdminSession   = !$isWarehouseStaff && $adminIdentity !== null;
$gudangAdminCan   = static fn(string $perm): bool => $isAdminSession && in_array($perm, $_SESSION['admin_permissions'] ?? [], true);
portal_actor_portal($isWarehouseStaff ? 'gudang' : ($isAdminSession ? 'admin' : null));
// Hak akses portal Gudang:
//  - lihat halaman: staf gudang, atau sesi admin dengan izin master.view
//  - ubah data master & transaksi gudang: staf gudang, atau admin dengan master.manage
//  - backup/restore: admin dengan backup.manage (staf gudang tetap tidak boleh, sama seperti sebelumnya)
$gudangCanView   = $isWarehouseStaff || $gudangAdminCan('master.view');
$gudangCanWrite  = $isWarehouseStaff || $gudangAdminCan('master.manage');
$gudangCanBackup = $gudangAdminCan('backup.manage');
$gudangReadOnly  = !$gudangCanWrite;

// ── Autentikasi: wajib login via login.php ──
// Aksi kasir lama yang masih ditangani di file ini (dipakai bila hanya login Kasir).
$cashierActions = ['handle_cashier_sale', 'handle_open_cashier_shift', 'handle_close_cashier_shift', 'handle_edit_cashier_sale_after_close'];
$requestedAction = (string)($_GET['action'] ?? $_POST['action'] ?? '');

if (!$isWarehouseStaff && !$isAdminSession && $cashierIdentity === null) {
    header('Location: login.php?panel=gudang&reason=not_logged_in'); exit;
}

// Tanpa hak lihat Gudang, sesi Kasir hanya boleh menjalankan aksi kasir (POST); selain itu kembali ke POS.
if (!$gudangCanView && $cashierIdentity !== null
    && !($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($requestedAction, $cashierActions, true))) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || str_starts_with($requestedAction, 'ajax_')) {
        http_response_code(403);
        exit('Akses staf gudang diperlukan untuk aksi ini.');
    }
    header('Location: cashier.php');
    exit;
}

// Sesi Admin Portal tanpa izin master.view (dan tanpa login Gudang/Kasir) tidak boleh membuka portal Gudang
if (!$gudangCanView && $cashierIdentity === null) {
    http_response_code(403);
    $gudangAction = (string)($_GET['action'] ?? $_POST['action'] ?? '');
    if (str_starts_with($gudangAction, 'ajax_')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => false, 'message' => 'Role Anda tidak memiliki izin melihat data master untuk membuka portal Gudang.']);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Akses Ditolak | Taman Wisata Borobudur</title></head>'
        . '<body style="font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;margin:0;padding:48px 16px;">'
        . '<div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:32px 24px;">'
        . '<h1 style="font-size:18px;margin:0 0 8px;color:#991b1b;">403: Akses Ditolak</h1>'
        . '<p style="font-size:14px;line-height:1.5;margin:0 0 16px;">Role Anda di Admin Portal belum memiliki izin <strong>Lihat data master</strong> untuk membuka portal Gudang. Hubungi Super Admin bila akses ini diperlukan.</p>'
        . '<a href="admin.php" style="color:#1d4ed8;font-weight:600;">Kembali ke Admin Portal</a>'
        . '</div></body></html>';
    exit;
}

$gudangCtrl = new \App\Controllers\GudangController();
$db = getDbConnection();
$csrfToken = csrf_token();
if (function_exists('ensureLocationSchemaCompatibility')) {
    ensureLocationSchemaCompatibility($db);
}

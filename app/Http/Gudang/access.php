<?php
/**
 * Portal Gudang: aturan umum sebelum aksi dijalankan.
 * Penanganan error, cek CSRF, aksi yang wajib POST, dan hak akses per kelompok aksi.
 */

header('Content-Type: text/html; charset=utf-8');

// Query yang gagal kini melempar mysqli_sql_exception (config/database.php). Exception yang lolos dari handler
// dibatalkan (rollback) dan dilaporkan ke user, bukan berhenti sebagai halaman error kosong.
set_exception_handler(function (Throwable $e) use ($db, $action, $cashierActions) {
    try {
        $db->rollback();
    } catch (Throwable $ignored) {
    }
    error_log('gudang.php aksi ' . $action . ' gagal: ' . $e->getMessage());
    if (str_starts_with($action, 'ajax_')) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['status' => false, 'message' => 'Terjadi kesalahan server: ' . pesan_galat($e)]);
        exit;
    }
    // Pesan aksi kasir tampil di cashier.php (kunci cashier_flash_*), aksi gudang di gudang.php (flash_*)
    $flashPrefix = in_array($action, $cashierActions, true) ? 'cashier_flash_' : 'flash_';
    $_SESSION[$flashPrefix . 'type'] = 'error';
    $_SESSION[$flashPrefix . 'msg']  = 'Aksi gagal diproses: ' . pesan_galat($e);
    if (!headers_sent()) {
        header('Location: ' . (in_array($action, $cashierActions, true) ? 'cashier.php' : 'gudang.php'));
    }
    exit;
});

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !validate_csrf_token($_POST['csrf_token'] ?? null)) {
    // 403, bukan 419: Apache mengubah kode non-standar 419 menjadi 500
    http_response_code(403);
    exit('Token keamanan tidak valid atau sudah kedaluwarsa.');
}

// Semua aksi yang mengubah data wajib POST (dan karenanya lolos cek CSRF di atas). GET ditolak dengan 405.
$postOnlyActions = [
    'handle_dropin', 'handle_dropout_do', 'handle_refill_vm_slot', 'handle_rumahtangga', 'handle_retur',
    'handle_stock_opname', 'handle_edit_batch_exp', 'handle_add_product', 'handle_edit_product', 'handle_add_vendor', 'handle_edit_vendor',
    'handle_cashier_sale', 'handle_open_cashier_shift', 'handle_close_cashier_shift', 'handle_edit_cashier_sale_after_close',
    'handle_delete_product', 'handle_delete_vendor', 'handle_delete_dropin', 'handle_delete_do',
    'handle_add_lokasi', 'handle_edit_lokasi', 'handle_toggle_lokasi', 'handle_delete_lokasi',
    'handle_delete_rumahtangga', 'handle_delete_retur', 'handle_delete_opname',
    'handle_vm_sales', 'handle_void_vm_sale', 'approval_cancel',
    'create_backup_snapshot', 'handle_restore_sql', 'delete_backup_file'
];
if (in_array($action, $postOnlyActions, true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode tidak diizinkan: aksi ini hanya bisa dijalankan lewat tombol di aplikasi (POST).');
}

// Pelaku aksi kasir: login Kasir (cashier_*) lebih dulu, lalu staf gudang. Sesi Admin Portal tidak pernah
// menjadi pelaku aksi kasir dan tidak membebaskan kasir dari batas outlet yang ditugaskan.
$posActor = $cashierIdentity ?? $gudangStaffIdentity;
$posActorIsKasir = ($posActor['role'] ?? '') === 'kasir';
if (in_array($action, $cashierActions, true) && $posActor) {
    portal_actor_portal($posActor['portal']);
}
$cashierAssignedOutletIds = [];
if ($posActorIsKasir) {
    $cashierUserId = (int)$posActor['id'];
    $assignment = $db->query("SELECT cuo.outlet_id FROM cashier_user_outlets cuo JOIN locations l ON l.id=cuo.outlet_id WHERE cuo.user_id=$cashierUserId AND l.type IN ('outlet','vm') AND COALESCE(l.status,'active')='active' ORDER BY l.type, l.code");
    if ($assignment) {
        while ($assigned = $assignment->fetch_assoc()) $cashierAssignedOutletIds[] = (int)$assigned['outlet_id'];
    }
}
$warehouseActions = [
    'handle_dropin', 'handle_dropout_do', 'handle_refill_vm_slot', 'handle_rumahtangga',
    'handle_retur', 'handle_stock_opname', 'handle_edit_batch_exp', 'handle_add_product', 'handle_edit_product',
    'handle_add_vendor', 'handle_edit_vendor', 'handle_delete_product', 'handle_delete_vendor',
    'handle_delete_dropin', 'handle_delete_do', 'handle_add_lokasi', 'handle_edit_lokasi',
    'handle_toggle_lokasi', 'handle_delete_lokasi', 'handle_delete_rumahtangga', 'handle_delete_retur', 'handle_delete_opname',
    'handle_vm_sales', 'handle_void_vm_sale'
];
$adminOnlyActions = ['download_sql_backup', 'create_backup_snapshot', 'handle_restore_sql', 'delete_backup_file'];
// Sesi admin tidak lagi otomatis boleh mengubah data: perlu izin master.manage (transaksi & master)
// atau backup.manage (backup/restore). Staf gudang tetap seperti sebelumnya.
if (in_array($action, $warehouseActions, true) && !$gudangCanWrite) {
    http_response_code(403);
    exit($isAdminSession
        ? 'Role Anda hanya dapat melihat data Gudang. Aksi ini memerlukan izin Kelola data master (master.manage).'
        : 'Akses staf gudang diperlukan untuk aksi ini.');
}
if (in_array($action, $adminOnlyActions, true) && !$gudangCanBackup) {
    http_response_code(403);
    exit($isAdminSession
        ? 'Aksi backup dan restore memerlukan izin Kelola backup & restore (backup.manage).'
        : 'Akses administrator diperlukan untuk aksi ini.');
}

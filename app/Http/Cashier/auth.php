<?php
/**
 * Portal Kasir: pemeriksaan sesi dan peran, koneksi, controller.
 */

// ═══════════════════════════════════════════════════════
// AUTHENTICATION & ROLE VALIDATION
// ═══════════════════════════════════════════════════════
// Ketiga portal boleh login bersamaan di satu browser (kunci sesi per portal, lihat config/database.php).
// Pelaku POS dipilih utuh dari SATU portal, dengan urutan: login Kasir (cashier_*), lalu staf gudang
// (gudang_*), lalu super_admin Admin Portal (admin_*). Role yang boleh membuka POS: kasir, staf_gudang, dan
// super_admin (sama dengan pengecualian super_admin di CashierController::voidInvoice).
$posIdentity = portal_identity('cashier') ?? portal_identity('gudang');
if ($posIdentity === null && ($adminPosIdentity = portal_identity('admin')) && $adminPosIdentity['role'] === 'super_admin') {
    // Status/role admin dibaca ulang dari database (sama dengan admin.php dan gudang.php)
    if ((new \App\Controllers\AdminController())->syncAdminSession()) {
        $posIdentity = portal_identity('admin');
    }
}
if ($posIdentity !== null) {
    portal_actor_portal($posIdentity['portal']);
}

$userRole = $posIdentity['role'] ?? '';
$userId   = (int)($posIdentity['id'] ?? 0);
$userName = ($posIdentity['nama'] ?? '') !== '' ? $posIdentity['nama'] : 'Kasir';

if (!$userId || (!in_array($userRole, ['kasir', 'staf_gudang', 'super_admin'], true))) {
    header('Location: login.php?panel=cashier&reason=not_logged_in');
    exit;
}


$db          = getDbConnection();
$cashierCtrl = new \App\Controllers\CashierController($db);
$csrfToken   = csrf_token();

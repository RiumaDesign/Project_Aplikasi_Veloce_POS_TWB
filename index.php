<?php
/**
 * Entry Index Redirector
 * Veloce POS - PT Taman Wisata Borobudur
 */
require_once __DIR__ . '/app/bootstrap.php';
initializeSecureSession();
// Portal yang sudah login, urutan: Admin Portal, Portal Gudang, Portal Kasir
foreach (portal_active_list() as $portal => $identity) {
    header('Location: ' . PORTAL_HOME[$portal]); exit;
}
// Belum login → ke halaman login terpadu
header('Location: login.php');
exit;

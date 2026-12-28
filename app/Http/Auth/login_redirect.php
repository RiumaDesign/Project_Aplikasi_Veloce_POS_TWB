<?php
/**
 * Login: alihkan ke portal bila portal yang diminta sudah login.
 */

// Ketiga portal boleh login bersamaan di satu browser (kunci sesi per portal, lihat config/database.php).
// Halaman ini hanya mengalihkan bila portal yang DIMINTA sudah login; portal lain yang aktif
// tidak menghalangi form login portal yang diminta.
$activePortals = portal_active_list();
$requestedPanel = (isset($_GET['panel']) && is_string($_GET['panel']) && isset(PORTAL_HOME[$_GET['panel']])) ? $_GET['panel'] : null;
$isLogoutOrTimeout = (isset($_GET['logout']) && $_GET['logout'] === 'success') || (isset($_GET['reason']) && $_GET['reason'] === 'timeout');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !$isLogoutOrTimeout) {
    if ($requestedPanel !== null) {
        if (isset($activePortals[$requestedPanel])) {
            header('Location: ' . PORTAL_HOME[$requestedPanel]);
            exit;
        }
    } else {
        // Tanpa ?panel=: urutan lama (Admin, Kasir, Gudang) ke portal pertama yang aktif
        foreach (['admin', 'cashier', 'gudang'] as $portal) {
            if (isset($activePortals[$portal])) {
                header('Location: ' . PORTAL_HOME[$portal]);
                exit;
            }
        }
    }
}

<?php
/**
 * Logout satu portal.
 *
 * POST (csrf_token wajib, panel opsional) mengakhiri sesi portal itu saja lalu kembali ke login.
 * GET tidak pernah mengakhiri sesi: hanya menampilkan halaman konfirmasi.
 */

require_once __DIR__ . '/app/bootstrap.php';
initializeSecureSession();

require APP_PATH . '/Http/Auth/logout.php';
require VIEW_PATH . '/auth/logout_confirm.php';

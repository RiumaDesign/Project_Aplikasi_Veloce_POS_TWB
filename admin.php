<?php
/**
 * Portal Administrator.
 *
 * Entry point tipis: urutan di bawah ini adalah alur satu permintaan.
 */

require_once __DIR__ . '/app/bootstrap.php';
initializeSecureSession();

require APP_PATH . '/Http/Admin/auth.php';
require APP_PATH . '/Http/Admin/actions.php';
require APP_PATH . '/Http/Admin/page.php';
require VIEW_PATH . '/admin/layout.php';

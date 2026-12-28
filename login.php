<?php
/**
 * Login terpadu untuk ketiga portal (Admin, Gudang, Kasir).
 *
 * Entry point tipis: urutan di bawah ini adalah alur satu permintaan.
 */

require_once __DIR__ . '/app/bootstrap.php';
initializeSecureSession();

require APP_PATH . '/Http/Auth/login_redirect.php';
require APP_PATH . '/Http/Auth/login_helpers.php';
require APP_PATH . '/Http/Auth/login_submit.php';
require VIEW_PATH . '/auth/login.php';

<?php
/**
 * Portal Kasir.
 *
 * Entry point tipis: urutan di bawah ini adalah alur satu permintaan.
 */

require_once __DIR__ . '/app/bootstrap.php';
initializeSecureSession();

require APP_PATH . '/Http/Cashier/auth.php';
require APP_PATH . '/Http/Cashier/actions.php';
require APP_PATH . '/Http/Cashier/page.php';

include VIEW_PATH . '/cashier/header.php';
include VIEW_PATH . '/cashier/catalog.php';
include VIEW_PATH . '/cashier/cart.php';
include VIEW_PATH . '/cashier/modals.php';

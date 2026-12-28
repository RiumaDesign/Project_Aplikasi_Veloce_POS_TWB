<?php
/**
 * Portal Gudang.
 *
 * Entry point tipis: urutan di bawah ini adalah alur satu permintaan.
 */

require_once __DIR__ . '/app/bootstrap.php';
initializeSecureSession();

// 1. Siapa yang login dan apa haknya
require APP_PATH . '/Http/Gudang/auth.php';

// 2. Aksi (form POST, endpoint JSON, ekspor). Form lama mengirim aksi lewat query string (?action=...),
//    form POST boleh juga mengirim field "action". Setiap aksi berakhir dengan redirect atau exit.
$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

if ($action) {
    require APP_PATH . '/Http/Gudang/access.php';
    require APP_PATH . '/Http/Gudang/actions/approval.php';
    require APP_PATH . '/Http/Gudang/actions/transaksi.php';
    require APP_PATH . '/Http/Gudang/actions/kasir_legacy.php';
    require APP_PATH . '/Http/Gudang/actions/hapus_lokasi.php';
    require APP_PATH . '/Http/Gudang/actions/backup.php';
    require APP_PATH . '/Http/Gudang/api/detail.php';
    require APP_PATH . '/Http/Gudang/api/laporan_cetak.php';
    require APP_PATH . '/Http/Gudang/api/export.php';
    require APP_PATH . '/Http/Gudang/api/posisi_audit.php';
}

// 3. Halaman: data tab aktif, lalu kerangka HTML
require APP_PATH . '/Http/Gudang/page.php';
require VIEW_PATH . '/gudang/layout.php';

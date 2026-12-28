<?php
/**
 * Portal Gudang: persiapan halaman (tab aktif, angka ringkasan, judul dan subjudul tab).
 */

// ====================================================================================
// VIEW PREPARATION & DASHBOARD DATA
// ====================================================================================
$activeTab = $_GET['tab'] ?? 'dashboard';
$validTabs = ['dashboard', 'stok', 'monitoring', 'penjualanvm', 'produk', 'vendor', 'dropin', 'dropout', 'rumahtangga', 'retur', 'opname', 'mutasi', 'backup', 'lokasi'];
if (!in_array($activeTab, $validTabs)) {
    $activeTab = 'dashboard';
}
// Tab Backup untuk sesi admin memerlukan backup.manage; staf gudang tetap bisa melihatnya seperti sebelumnya
$gudangTabForbidden = ($activeTab === 'backup' && !$gudangCanBackup && !$isWarehouseStaff);
if ($gudangTabForbidden) {
    http_response_code(403);
}

$kpis = $gudangCtrl->getExecutiveKpis();
// Satu ambang stok menipis untuk banner di sini dan kartu "Stok Menipis" di app/Views/gudang/tab_dashboard.php.
if (!defined('GUDANG_LOW_STOCK_THRESHOLD')) {
    define('GUDANG_LOW_STOCK_THRESHOLD', 50);
}
$criticalProducts = $gudangCtrl->getCriticalStockProducts(GUDANG_LOW_STOCK_THRESHOLD);

// Identitas di header = pelaku request ini (staf gudang, atau sesi Admin Portal)
$warehouseUsername = portal_actor_name('-');
$warehouseRole = $isWarehouseStaff ? 'Staf Gudang' : 'Administrator';
// Tombol Keluar di portal ini mengakhiri sesi pelakunya saja: staf gudang (gudang_*) atau Admin Portal (admin_*)
$gudangLogoutPanel = $isWarehouseStaff ? 'gudang' : 'admin';

// Nama Human-Readable Tab
$tabNames = [
    'dashboard'   => 'Dashboard Utama',
    'stok'        => 'Stok Fisik Gudang',
    'monitoring'  => 'Monitoring Multi-Titik',
    'penjualanvm' => 'Penjualan VM',
    'produk'      => 'Master Produk',
    'vendor'      => 'Master Vendor',
    'dropin'      => 'Drop-In Pasokan Masuk',
    'dropout'     => 'Kirim DO',
    'rumahtangga' => 'Rumah Tangga Direksi',
    'retur'       => 'Retur',
    'opname'      => 'Stock Opname Fisik',
    'mutasi'      => 'Buku Besar Mutasi',
    'backup'      => 'Backup & Restore Data',
    'lokasi'      => 'Kelola Outlet & VM',
];

$tabTitles = [
    'dashboard'   => 'Dashboard Gudang',
    'stok'        => 'Stok Gudang Sentral',
    'monitoring'  => 'Monitoring Multi-Titik & VM',
    'penjualanvm' => 'Penjualan VM',
    'produk'      => 'Master Produk',
    'vendor'      => 'Master Vendor',
    'dropin'      => 'Barang Masuk & Drop-in',
    'dropout'     => 'Pengiriman DO (Delivery Order)',
    'rumahtangga' => 'Rumah Tangga & Rapat Direksi',
    'retur'       => 'Retur',
    'opname'      => 'Stock Opname Fisik',
    'mutasi'      => 'Laporan',
    'backup'      => 'Backup & Restore Database',
    'lokasi'      => 'Pengaturan Outlet & Mesin',
];

$tabSubtitles = [
    'dashboard'   => 'Kelola stok, barang masuk, DO, dan pengiriman barang dengan mudah.',
    'stok'        => 'Monitoring persediaan fisik gudang sentral per vendor di Gudang Reguler dan Gudang QRIS.',
    'monitoring'  => 'Pemantauan persediaan real-time di seluruh outlet kasir candi dan vending machine.',
    'penjualanvm' => 'Catat penjualan vending machine dari hitung sisa barang di mesin.',
    'produk'      => 'Kelola data produk minuman, harga jual, dan stok gudang per vendor.',
    'vendor'      => 'Kelola data vendor dan distributor penyuplai Gudang Sentral.',
    'dropin'      => 'Pencatatan pasokan masuk dari vendor ke Gudang Reguler atau Gudang QRIS di Gudang Sentral.',
    'dropout'     => 'Kirim Delivery Order (DO) ke outlet dan vending machine.',
    'rumahtangga' => 'Pencatatan konsumsi rapat pimpinan dengan penanggung jawab dan pemotongan dari Gudang Reguler.',
    'retur'       => 'Catat barang rusak atau kedaluwarsa ke ruang karantina Gudang Sentral.',
    'opname'      => 'Pencatatan audit fisik persediaan dan rekonsiliasi selisih stok gudang.',
    'mutasi'      => 'Posisi stok, buku mutasi keluar-masuk barang, dan jejak audit.',
    'backup'      => 'Pencadangan berkala data operasional logistik dan keamanan sistem database.',
    'lokasi'      => 'Konfigurasi titik distribusi, outlet candi, vending machine, dan kasir pos.',
];

<?php
/**
 * Aksi transaksi gudang dan data master: barang masuk, DO, refill VM, rumah tangga, retur,
 * penjualan VM, stock opname, tambah/ubah produk dan vendor.
 */

// 1. Drop-In Pasokan Masuk
if ($action === 'handle_dropin' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleDropIn($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=dropin');
    exit;
}

// 2. Kirim Delivery Order (DO): satu kiriman bisa ke beberapa tujuan (satu DO per tujuan)
if ($action === 'handle_dropout_do' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleDropOutDOMulti($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=dropout');
    exit;
}

// 3. Refill Slot VM
if ($action === 'handle_refill_vm_slot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleRefillVmSlot($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=dropout&vm_planogram_id=' . (int)($_POST['vm_id'] ?? 6));
    exit;
}

// 4. Rumah Tangga Rapat Pimpinan
if ($action === 'handle_rumahtangga' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleRumahTanggaMeeting($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=rumahtangga');
    exit;
}

// 5. Retur & Karantina Barang
if ($action === 'handle_retur' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleRetur($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=retur');
    exit;
}

// Penjualan VM (hitung sisa): simpan satu batch, atau batalkan satu dokumen
if ($action === 'handle_vm_sales' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleVmSales($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=penjualanvm&tanggal=' . rawurlencode((string)($_POST['tanggal'] ?? '')) . ($result['status'] ? '#riwayatPvm' : ''));
    exit;
}
if ($action === 'handle_void_vm_sale' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleVoidVmSale($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=penjualanvm#riwayatPvm');
    exit;
}

// 6. Stock Opname & Koreksi
if ($action === 'handle_stock_opname' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleStockOpname($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=opname&audit_location_id=' . (int)($_POST['location_id'] ?? 1));
    exit;
}

// 6b. Koreksi tanggal kedaluwarsa lot
if ($action === 'handle_edit_batch_exp' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleEditBatchExp($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=stok&view=batch');
    exit;
}

// 7. Tambah Produk Baru
if ($action === 'handle_add_product' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleAddProduct($_POST, $_FILES);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=produk');
    exit;
}

// 8. Edit Produk
if ($action === 'handle_edit_product' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleEditProduct($_POST, $_FILES);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=produk');
    exit;
}

// 9. Tambah Vendor
if ($action === 'handle_add_vendor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleAddVendor($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=vendor');
    exit;
}

// 10. Edit Vendor
if ($action === 'handle_edit_vendor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $gudangCtrl->handleEditVendor($_POST);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=vendor');
    exit;
}

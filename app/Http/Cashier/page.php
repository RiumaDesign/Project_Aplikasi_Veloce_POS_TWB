<?php
/**
 * Portal Kasir: data halaman (outlet aktif, shift, produk, ringkasan hari ini, riwayat).
 */

// ═══════════════════════════════════════════════════════
// PREPARE VIEW DATA
// ═══════════════════════════════════════════════════════

// Daftar Outlet yang Ditugaskan
$assignedOutlets = $cashierCtrl->getAssignedOutlets($userId, $userRole);
$outletIds       = array_map('intval', array_column($assignedOutlets, 'id'));

// Shift aktif milik user (di outlet mana pun). Halaman GET tidak pernah mengubah data shift.
$activeShift  = $cashierCtrl->getActiveShift($userId, 0);
$isShiftOpen  = !empty($activeShift);
$outletNotice = '';

// Tanpa outlet yang ditugaskan dan tanpa shift terbuka: kasir tidak bisa bekerja di halaman ini.
if (empty($outletIds) && !$isShiftOpen) {
    http_response_code(403);
    require VIEW_PATH . '/cashier/no_outlet.php';
    exit;
}

// Pilih Outlet Aktif
$reqOutletId = isset($_GET['outlet_id']) ? (int)$_GET['outlet_id'] : (int)($_SESSION['cashier_outlet_id'] ?? 0);
if ($isShiftOpen) {
    // Selama shift terbuka, outlet aktif selalu outlet shift tersebut.
    $selectedOutletId = (int)$activeShift['outlet_id'];
    if ($reqOutletId > 0 && $reqOutletId !== $selectedOutletId && isset($_GET['outlet_id'])) {
        $outletNotice = 'Shift ' . $activeShift['session_code'] . ' masih terbuka di ' . ($activeShift['outlet_name'] ?? 'outlet lain')
            . '. Tutup shift ini terlebih dahulu sebelum pindah outlet.';
    }
    if (!in_array($selectedOutletId, $outletIds, true)) {
        $outletNotice = 'Outlet shift ' . $activeShift['session_code'] . ' (' . ($activeShift['outlet_name'] ?? '-')
            . ') tidak lagi ditugaskan ke akun Anda. Penjualan dinonaktifkan. Tutup shift ini lalu pilih outlet yang ditugaskan.';
    }
} elseif ($reqOutletId > 0 && in_array($reqOutletId, $outletIds, true)) {
    $selectedOutletId = $reqOutletId;
} else {
    $selectedOutletId = $outletIds[0];
    if (isset($_GET['outlet_id']) && $reqOutletId > 0) {
        $outletNotice = 'Outlet yang diminta tidak ditugaskan ke akun Anda. Menampilkan outlet yang ditugaskan.';
    }
}
$_SESSION['cashier_outlet_id'] = $selectedOutletId;

// Metadata Outlet Aktif
$currentOutlet = null;
foreach ($assignedOutlets as $o) {
    if ((int)$o['id'] === $selectedOutletId) {
        $currentOutlet = $o;
        break;
    }
}
if (!$currentOutlet) {
    $locFetch = $db->query("SELECT id, code, name, type, payment_method FROM locations WHERE id = $selectedOutletId LIMIT 1");
    if ($locFetch && $lRow = $locFetch->fetch_assoc()) {
        $lRow['id']    = (int)$lRow['id'];
        $currentOutlet = $lRow;
    }
}


// Produk & Stok Outlet
$prodResult    = $cashierCtrl->getOutletProducts($selectedOutletId);
$products      = $prodResult['products'] ?? [];
$isTerasAdem   = $prodResult['is_teras_adem'] ?? false;

// Kategori Vendor
$vendorCategories = ['Semua'];
$vRes = $db->query("SELECT DISTINCT vendor FROM produk WHERE status = 'active' AND vendor IS NOT NULL AND vendor != '' ORDER BY vendor ASC");
if ($vRes) {
    while ($vRow = $vRes->fetch_assoc()) {
        $vendorCategories[] = $vRow['vendor'];
    }
}

// Statistik Penjualan Hari Ini
$todayTrxRes = $db->query("
    SELECT COUNT(DISTINCT invoice_no) AS total_trx,
           COALESCE(SUM(total_harga), 0) AS total_omzet
    FROM penjualan
    WHERE location_id = $selectedOutletId
      AND DATE(created_at) = CURDATE()
");
$todayTrxRow   = $todayTrxRes ? $todayTrxRes->fetch_assoc() : null;
$totalTrxToday = (int)($todayTrxRow['total_trx'] ?? 0);
$omzetToday    = (float)($todayTrxRow['total_omzet'] ?? 0);

// Stok Menipis (1..min_stock) dan Stok Habis (0) dihitung terpisah, lalu dijumlah untuk kartu ringkasan
$lowStockCount = 0;
$outOfStockCount = 0;
foreach ($products as $p) {
    $stockOutlet = (int)$p['stock_outlet'];
    if ($stockOutlet <= 0) {
        $outOfStockCount++;
    } elseif ($stockOutlet <= (int)$p['min_stock']) {
        $lowStockCount++;
    }
}
$stockAlertCount = $lowStockCount + $outOfStockCount;

// Riwayat Transaksi Terkini
$recentInvoices = $cashierCtrl->getRecentInvoices($selectedOutletId, 0, 30);

// Riwayat Shift (modal Laporan Shift)
$shiftHistoryError = '';
try {
    $shiftHistory = $cashierCtrl->getShiftHistory($userId, 10);
} catch (Throwable $e) {
    $shiftHistory      = [];
    $shiftHistoryError = 'Riwayat shift gagal dimuat. Muat ulang halaman atau hubungi admin.';
}

// Flash Messages
$flashType = $_SESSION['cashier_flash_type'] ?? null;
$flashMsg  = $_SESSION['cashier_flash_msg'] ?? null;
unset($_SESSION['cashier_flash_type'], $_SESSION['cashier_flash_msg']);

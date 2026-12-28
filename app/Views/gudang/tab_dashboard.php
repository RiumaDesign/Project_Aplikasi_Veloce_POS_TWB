<?php
/**
 * Tab Dashboard Gudang - PT Taman Wisata Borobudur | Veloce POS
 * Data 100% Mengikuti Database Real-time (Hanya Minuman, Tanpa Makanan)
 * Route: gudang.php?tab=dashboard
 */

$db = getDbConnection();

// ====================================================================================
// 0. FILTER PERIODE (hari ini / minggu ini / bulan ini / rentang tanggal)
// Berlaku untuk transaksi: KPI barang masuk/DO/retur, tabel terbaru, grafik, aktivitas.
// Komposisi stok, stok per vendor, dan stok menipis selalu posisi terkini.
// ====================================================================================
$dashValidDate = function ($v) {
    if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return null;
    [$y, $m, $d] = array_map('intval', explode('-', $v));
    return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
};
$dashToday   = date('Y-m-d');
$dashPeriode = $_GET['periode'] ?? 'hari';
if (!in_array($dashPeriode, ['hari', 'minggu', 'bulan', 'rentang'], true)) $dashPeriode = 'hari';
$dashError = '';

if ($dashPeriode === 'minggu') {
    $dFrom = date('Y-m-d', strtotime('monday this week'));
    $dTo   = $dashToday;
} elseif ($dashPeriode === 'bulan') {
    $dFrom = date('Y-m-01');
    $dTo   = $dashToday;
} elseif ($dashPeriode === 'rentang') {
    $dFrom = $dashValidDate($_GET['dari'] ?? '');
    $dTo   = $dashValidDate($_GET['sampai'] ?? '');
    if (!$dFrom || !$dTo) {
        $dashError = 'Isi tanggal dari dan sampai.';
    } elseif ($dFrom > $dTo) {
        $dashError = 'Tanggal "dari" harus sebelum atau sama dengan tanggal "sampai".';
    } elseif ((strtotime($dTo) - strtotime($dFrom)) / 86400 > 366) {
        $dashError = 'Rentang maksimal 1 tahun.';
    }
    if ($dashError) {
        $dashPeriode = 'hari';
        $dFrom = $dTo = $dashToday;
    }
} else {
    $dFrom = $dTo = $dashToday;
}

$dashFmt = function ($ymd, $fmt = 'j M Y') { return tanggal_id($fmt, (int)strtotime($ymd)); };
if ($dashPeriode === 'hari') {
    $periodLabel = 'Hari Ini';
} elseif ($dashPeriode === 'minggu') {
    $periodLabel = 'Minggu Ini';
} elseif ($dashPeriode === 'bulan') {
    $periodLabel = 'Bulan Ini';
} else {
    $periodLabel = $dFrom === $dTo ? $dashFmt($dFrom) : $dashFmt($dFrom, 'j M') . ' – ' . $dashFmt($dTo);
}
$periodRangeText = $dFrom === $dTo ? $dashFmt($dFrom, 'l, j F Y') : $dashFmt($dFrom, 'j F Y') . ' s.d. ' . $dashFmt($dTo, 'j F Y');
$periodRangeText = strtr($periodRangeText, ['Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu']);

// ====================================================================================
// 1. KPI STOK GUDANG SENTRAL (DATABASE REAL-TIME)
// ====================================================================================
$qStock = $db->query("
    SELECT 
        COALESCE(SUM(stok_gudang), 0) AS total, 
        COALESCE(SUM(stok_gudang_cash), 0) AS cash, 
        COALESCE(SUM(stok_gudang_qris), 0) AS qris 
    FROM produk 
    WHERE status = 'active'
");
$stockSummary = $qStock ? $qStock->fetch_assoc() : ['total' => 0, 'cash' => 0, 'qris' => 0];

$totalStokAll = (int)$stockSummary['total'];
$stokCashVal  = (int)$stockSummary['cash'];
$stokQrisVal  = (int)$stockSummary['qris'];
$stokNonTunaiVal = max(0, $totalStokAll - ($stokCashVal + $stokQrisVal));

$pctTunai = $totalStokAll > 0 ? round(($stokCashVal / $totalStokAll) * 100, 1) : 0;
$pctQris  = $totalStokAll > 0 ? round(($stokQrisVal / $totalStokAll) * 100, 1) : 0;
$pctNonTunai = $totalStokAll > 0 ? max(0, round(100 - $pctTunai - $pctQris, 1)) : 0;

// ====================================================================================
// 2. METRIK TRANSAKSI HARI INI (INBOUND, DO, RETUR)
// ====================================================================================
$dRange = "BETWEEN '" . $db->real_escape_string($dFrom) . "' AND '" . $db->real_escape_string($dTo) . "'";

// Inbound (Drop-in dalam periode)
$qInboundToday = $db->query("SELECT COUNT(*) AS total_trx, COALESCE(SUM(total_qty), 0) AS total_qty FROM drop_ins WHERE tanggal_dropin $dRange");
$inboundToday = $qInboundToday ? $qInboundToday->fetch_assoc() : ['total_trx' => 0, 'total_qty' => 0];
$inboundCount = (int)$inboundToday['total_trx'];

// DO (Delivery Order dalam periode)
$qDOToday = $db->query("SELECT COUNT(*) AS total_do FROM delivery_orders WHERE do_date $dRange");
$doCount = $qDOToday ? (int)$qDOToday->fetch_assoc()['total_do'] : 0;

// Retur dalam periode
$qRetToday = $db->query("SELECT COUNT(*) AS total_ret FROM returns WHERE return_date $dRange");
$retCount = $qRetToday ? (int)$qRetToday->fetch_assoc()['total_ret'] : 0;

// ====================================================================================
// 3. STOK PER VENDOR (4 VENDOR RESMI MINUMAN DARI DATABASE)
// ====================================================================================
$qVendors = $db->query("
    SELECT v.id, v.nama_vendor, v.kode_vendor,
           COALESCE(SUM(p.stok_gudang), 0) AS total_stok,
           COALESCE(SUM(p.stok_gudang_cash), 0) AS total_cash,
           COALESCE(SUM(p.stok_gudang_qris), 0) AS total_qris,
           COUNT(p.id) AS total_produk
    FROM vendors v
    LEFT JOIN produk p ON p.vendor_id = v.id AND p.status = 'active'
    GROUP BY v.id, v.nama_vendor, v.kode_vendor
    ORDER BY total_stok DESC, v.id ASC
");
$vendorsTop = [];
if ($qVendors) {
    while ($vt = $qVendors->fetch_assoc()) {
        $stokV = (int)$vt['total_stok'];
        $pctV  = $totalStokAll > 0 ? round(($stokV / $totalStokAll) * 100, 1) : 0;
        // Inisial dari nama vendor (tanpa awalan badan usaha), bukan daftar merek yang ditulis di kode
        $namaTanpaPt = preg_replace('/^(PT|CV|UD)\.?\s+/i', '', (string)$vt['nama_vendor']);
        $inisial     = mb_strtoupper(mb_substr($namaTanpaPt !== '' ? $namaTanpaPt : (string)$vt['nama_vendor'], 0, 1));
        $vendorsTop[] = [
            'id'       => $vt['id'],
            'nama'     => $vt['nama_vendor'],
            'kode'     => $vt['kode_vendor'],
            'stok'     => $stokV,
            'pct'      => $pctV,
            'items'    => (int)$vt['total_produk'],
            'inisial'  => $inisial
        ];
    }
}

// ====================================================================================
// 4. PRODUK STOK MENIPIS (HANYA MINUMAN AKTIF DARI DATABASE)
// ====================================================================================
// Tabel produk tidak punya kolom stok minimum; ambang disamakan dengan banner stok kritis di gudang.php (getCriticalStockProducts(50)).
if (!defined('GUDANG_LOW_STOCK_THRESHOLD')) {
    define('GUDANG_LOW_STOCK_THRESHOLD', 50);
}
$lowThreshold = (int)GUDANG_LOW_STOCK_THRESHOLD;
$qLow = $db->query("
    SELECT p.id, p.nama, p.sub_kategori, p.stok_gudang, p.stok_gudang_cash, p.stok_gudang_qris, p.gambar, v.nama_vendor
    FROM produk p
    LEFT JOIN vendors v ON v.id = p.vendor_id
    WHERE p.status = 'active' AND p.stok_gudang < {$lowThreshold}
    ORDER BY p.stok_gudang ASC, p.id ASC
    LIMIT 5
");
$lowStockItems = [];
if ($qLow) {
    while ($lp = $qLow->fetch_assoc()) {
        $stokNum = (int)$lp['stok_gudang'];
        $subCat  = $lp['sub_kategori'] ?? '-';
        $threshold = '< ' . $lowThreshold;

        $lowStockItems[] = [
            'id'        => $lp['id'],
            'nama'      => $lp['nama'],
            'vendor'    => $lp['nama_vendor'] ?? '-',
            'sub'       => $subCat,
            'stok'      => $stokNum,
            'threshold' => $threshold
        ];
    }
}

// ====================================================================================
// 5. BARANG MASUK TERBARU (DROP-INS DARI DATABASE)
// ====================================================================================
$qBM = $db->query("
    SELECT di.nomor_dropin, di.tanggal_dropin, v.nama_vendor, 
           COALESCE(di.stock_type, 'TUNAI') as metode,
           di.total_qty,
           GROUP_CONCAT(DISTINCT p.nama SEPARATOR ', ') as produk_names,
           MIN(sb.tanggal_exp) as tanggal_exp
    FROM drop_ins di
    LEFT JOIN vendors v ON v.id = di.vendor_id
    LEFT JOIN drop_in_details did ON did.dropin_id = di.id
    LEFT JOIN produk p ON p.id = did.produk_id
    LEFT JOIN stok_batches sb ON sb.id = did.batch_id
    WHERE di.tanggal_dropin $dRange
    GROUP BY di.id
    ORDER BY di.id DESC
    LIMIT 5
");
$inboundRows = [];
if ($qBM) {
    while ($bm = $qBM->fetch_assoc()) {
        $inboundRows[] = [
            'no_trx'  => $bm['nomor_dropin'],
            'tanggal' => tanggal_id('d M Y', (int)strtotime($bm['tanggal_dropin'])),
            'vendor'  => $bm['nama_vendor'] ?: '-',
            'produk'  => $bm['produk_names'] ?: '-',
            'metode'  => strtoupper($bm['metode']),
            'jumlah'  => (int)$bm['total_qty'],
            'expired' => !empty($bm['tanggal_exp']) ? tanggal_id('d M Y', (int)strtotime($bm['tanggal_exp'])) : '-',
            'status'  => 'Tercatat'
        ];
    }
}

// ====================================================================================
// 6. PENGIRIMAN DO TERBARU (DELIVERY ORDERS DARI DATABASE)
// ====================================================================================
$qDOList = $db->query("
    SELECT do.do_number, do.do_date, do.status, l.name as destination_name, l.code as destination_code
    FROM delivery_orders do
    LEFT JOIN locations l ON l.id = do.destination_location_id
    WHERE do.do_date $dRange
    ORDER BY do.id DESC
    LIMIT 5
");
$doRows = [];
if ($qDOList) {
    while ($dr = $qDOList->fetch_assoc()) {
        $locLabel = $dr['destination_name'] ?: '-';
        if (!empty($dr['destination_code'])) {
            $locLabel = "[{$dr['destination_code']}] {$locLabel}";
        }
        $doRows[] = [
            'no_do'   => $dr['do_number'],
            'tanggal' => tanggal_id('d M Y', (int)strtotime($dr['do_date'])),
            'tujuan'  => $locLabel,
            'status'  => $dr['status'] ? ucfirst($dr['status']) : '-'
        ];
    }
}

// ====================================================================================
// 7. PERGERAKAN STOK DALAM PERIODE (DARI STOCK_MUTATIONS)
// Masuk : 'inbound' (supplier + Drop-In) dan 'return' dari outlet/VM ke gudang.
//         Retur dengan sumber gudang sendiri (lokasi 1 ke 1) hanya pindah ke karantina, bukan barang masuk.
// Keluar: 'transfer_do' (DO ke outlet/VM) dan 'rumah_tangga' (pemakaian internal), keduanya bersumber lokasi 1.
//         'sale' tidak dihitung karena dipotong dari stok outlet yang sudah keluar lewat DO.
//         'adjustment' (opname/rekonsiliasi/void) adalah koreksi, bukan pergerakan barang.
// ====================================================================================
// Rentang grafik = periode terpilih, minimal 7 hari agar garis tetap terbaca.
// Sampai 31 hari: per hari. Lebih dari itu: per minggu (Senin sebagai awal minggu).
$chartTo   = $dTo;
$chartFrom = min($dFrom, date('Y-m-d', strtotime($dTo . ' -6 days')));
$chartDays = (int)round((strtotime($chartTo) - strtotime($chartFrom)) / 86400) + 1;
$chartWeekly = $chartDays > 31;
$chartRange = "BETWEEN '" . $db->real_escape_string($chartFrom) . "' AND '" . $db->real_escape_string($chartTo) . "'";

$qMov = $db->query("
    SELECT sm.mutation_date AS mut_date,
        COALESCE(SUM(CASE WHEN sm.mutation_type = 'inbound' OR (sm.mutation_type = 'return' AND COALESCE(sm.source_location_id, 0) <> 1) THEN sm.quantity ELSE 0 END), 0) AS masuk,
        COALESCE(SUM(CASE WHEN sm.mutation_type IN ('transfer_do', 'rumah_tangga') THEN sm.quantity ELSE 0 END), 0) AS keluar
    FROM stock_mutations sm
    WHERE sm.mutation_date $chartRange
    GROUP BY sm.mutation_date
");
$movByDate = [];
if ($qMov) {
    while ($m = $qMov->fetch_assoc()) {
        $movByDate[$m['mut_date']] = ['masuk' => (int)$m['masuk'], 'keluar' => (int)$m['keluar']];
    }
}

$movementDays = [];
$maxMovVal = 50;
$cursor = strtotime($chartFrom);
$endTs  = strtotime($chartTo);
while ($cursor <= $endTs) {
    $bucketEnd = $chartWeekly ? min($endTs, strtotime('sunday this week', $cursor)) : $cursor;
    $inVal = 0; $outVal = 0;
    for ($t = $cursor; $t <= $bucketEnd; $t = strtotime('+1 day', $t)) {
        $key = date('Y-m-d', $t);
        $inVal  += $movByDate[$key]['masuk'] ?? 0;
        $outVal += $movByDate[$key]['keluar'] ?? 0;
    }
    $maxMovVal = max($maxMovVal, $inVal, $outVal);
    $movementDays[] = [
        'date'   => tanggal_id('d M', $cursor),
        'masuk'  => $inVal,
        'keluar' => $outVal
    ];
    $cursor = strtotime('+1 day', $bucketEnd);
}
$chartTitle = $chartWeekly ? 'Pergerakan Stok per Minggu' : 'Pergerakan Stok per Hari';
$chartSub   = $dashFmt($chartFrom, 'j M Y') . ' s.d. ' . $dashFmt($chartTo, 'j M Y');

// Data grafik area interaktif: per hari, 90 hari terakhir sampai akhir periode terpilih.
// Pilihan 7 hari / 30 hari / 3 bulan diolah di browser; pilihan awal mengikuti panjang periode filter.
$areaTo   = $dTo;
$areaFrom = date('Y-m-d', strtotime($areaTo . ' -89 days'));
$stmtArea = $db->prepare("
    SELECT sm.mutation_date AS d,
        COALESCE(SUM(CASE WHEN sm.mutation_type = 'inbound' OR (sm.mutation_type = 'return' AND COALESCE(sm.source_location_id, 0) <> 1) THEN sm.quantity ELSE 0 END), 0) AS masuk,
        COALESCE(SUM(CASE WHEN sm.mutation_type IN ('transfer_do', 'rumah_tangga') THEN sm.quantity ELSE 0 END), 0) AS keluar
    FROM stock_mutations sm
    WHERE sm.mutation_date BETWEEN ? AND ?
    GROUP BY sm.mutation_date
");
$stmtArea->bind_param('ss', $areaFrom, $areaTo);
$stmtArea->execute();
$areaByDate = [];
$resArea = $stmtArea->get_result();
while ($r = $resArea->fetch_assoc()) {
    $areaByDate[$r['d']] = ['masuk' => (int)$r['masuk'], 'keluar' => (int)$r['keluar']];
}
$stmtArea->close();
$areaSeries = [];
for ($t = strtotime($areaFrom); $t <= strtotime($areaTo); $t = strtotime('+1 day', $t)) {
    $k = date('Y-m-d', $t);
    $areaSeries[] = [
        'date'   => $k,
        'label'  => tanggal_id('j M', $t),
        'full'   => tanggal_id('j F Y', $t),
        'masuk'  => $areaByDate[$k]['masuk'] ?? 0,
        'keluar' => $areaByDate[$k]['keluar'] ?? 0,
    ];
}
$periodDays   = (int)round((strtotime($dTo) - strtotime($dFrom)) / 86400) + 1;
$areaDefault  = $periodDays <= 7 ? 7 : ($periodDays <= 30 ? 30 : 90);

// ====================================================================================
// 8. AKTIVITAS TERBARU (DARI STOCK_MUTATIONS REAL-TIME)
// ====================================================================================
$qAct = $db->query("
    SELECT sm.id, sm.mutation_type, sm.quantity, sm.notes, sm.created_at, p.nama as nama_produk, sm.stock_type
    FROM stock_mutations sm
    LEFT JOIN produk p ON p.id = sm.product_id
    WHERE sm.mutation_date $dRange
    ORDER BY sm.id DESC
    LIMIT 5
");
$activityList = [];
if ($qAct) {
    while ($a = $qAct->fetch_assoc()) {
        $type  = $a['mutation_type'];
        $prod  = $a['nama_produk'] ?: '-';
        $qty   = (int)$a['quantity'];
        
        $icon  = 'package';
        $bg    = '#eff6ff';
        $color = '#2563eb';
        $title = $a['notes'];
        
        if ($type === 'inbound' || $type === 'dropin') {
            $icon  = 'dropin';
            $bg    = '#ecfdf5';
            $color = '#059669';
            $title = "Barang masuk: {$prod} ({$qty} pcs)";
        } elseif ($type === 'transfer_do' || $type === 'outbound') {
            $icon  = 'truck';
            $bg    = '#eff6ff';
            $color = '#2563eb';
            $title = "DO dikirim: {$prod} ({$qty} pcs)";
        } elseif ($type === 'return') {
            $icon  = 'retur';
            $bg    = '#fef2f2';
            $color = '#dc2626';
            $title = "Retur barang: {$prod} ({$qty} pcs)";
        } elseif ($type === 'rumah_tangga') {
            $icon  = 'coffee';
            $bg    = '#fffbeb';
            $color = '#d97706';
            $title = "Rumah Tangga: {$prod} ({$qty} pcs)";
        } elseif ($type === 'sale') {
            $icon  = 'cart';
            $bg    = '#f0fdf4';
            $color = '#16a34a';
            $title = "Penjualan kasir: {$prod} ({$qty} pcs)";
        }
        
        $activityList[] = [
            'icon'  => $icon,
            'title' => $title,
            'time'  => tanggal_id('d M Y H:i', (int)strtotime($a['created_at'])),
            'bg'    => $bg,
            'color' => $color
        ];
    }
}
?>

<div class="gd-dashboard-wrapper">
    <!-- ================= FILTER PERIODE ================= -->
    <form class="gd-period-bar" method="get" action="gudang.php" id="gdPeriodForm">
        <input type="hidden" name="tab" value="dashboard">
        <div class="lap-field lap-field-seg">
        <span id="gdPeriodLabel">Periode</span>
        <div class="gd-period-seg" role="group" aria-labelledby="gdPeriodLabel">
            <?php foreach (['hari' => 'Hari Ini', 'minggu' => 'Minggu Ini', 'bulan' => 'Bulan Ini', 'rentang' => 'Pilih Tanggal'] as $pKey => $pText): ?>
                <?php if ($pKey === 'rentang'): ?>
                    <button type="button" class="gd-period-btn<?= $dashPeriode === 'rentang' ? ' is-active' : '' ?>" id="gdPeriodCustomBtn" aria-pressed="<?= $dashPeriode === 'rentang' ? 'true' : 'false' ?>" aria-controls="gdPeriodRange">
                        <?= render_icon('clock', '', 14) ?> <?= $pText ?>
                    </button>
                <?php else: ?>
                    <a class="gd-period-btn<?= $dashPeriode === $pKey ? ' is-active' : '' ?>" href="gudang.php?tab=dashboard&amp;periode=<?= $pKey ?>"<?= $dashPeriode === $pKey ? ' aria-current="true"' : '' ?>><?= $pText ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        </div>

        <div class="gd-period-range" id="gdPeriodRange"<?= $dashPeriode === 'rentang' ? '' : ' hidden' ?>>
            <input type="hidden" name="periode" value="rentang">
            <label class="lap-field">
                <span>Dari</span>
                <input type="date" name="dari" class="form-control" max="<?= $dashToday ?>" value="<?= htmlspecialchars($dashPeriode === 'rentang' ? $dFrom : date('Y-m-01'), ENT_QUOTES, 'UTF-8') ?>" required>
            </label>
            <label class="lap-field">
                <span>Sampai</span>
                <input type="date" name="sampai" class="form-control" max="<?= $dashToday ?>" value="<?= htmlspecialchars($dashPeriode === 'rentang' ? $dTo : $dashToday, ENT_QUOTES, 'UTF-8') ?>" required>
            </label>
            <button type="submit" class="btn btn-primary btn-sm lap-filter-go"><?= render_icon('search', '', 14) ?> Tampilkan</button>
        </div>

        <div class="gd-period-info">
            <strong><?= htmlspecialchars($periodRangeText, ENT_QUOTES, 'UTF-8') ?></strong>
            <span>Angka stok selalu posisi saat ini</span>
        </div>
        <?php if ($dashError): ?>
            <div class="gd-period-error" role="alert"><?= render_icon('warning', '', 14) ?> <?= htmlspecialchars($dashError, ENT_QUOTES, 'UTF-8') ?> Ditampilkan data hari ini.</div>
        <?php endif; ?>
    </form>

    <!-- ================= ROW 1: 4 KARTU KPI UTAMA ================= -->
    <div class="gd-kpi-grid">
        <!-- KPI 1: Total Stok Gudang -->
        <div class="gd-kpi-card">
            <div class="gd-kpi-left">
                <div class="gd-kpi-icon-box" style="background:#2563eb; color:#ffffff;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                </div>
                <div class="gd-kpi-text-block">
                    <span class="label">Total Stok Gudang</span>
                    <div class="number-row">
                        <span class="value"><?= number_format($totalStokAll, 0, ',', '.') ?></span>
                        <span class="unit">unit</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- KPI 2: Barang Masuk (periode terpilih) -->
        <div class="gd-kpi-card">
            <div class="gd-kpi-left">
                <div class="gd-kpi-icon-box" style="background:#059669; color:#ffffff;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="1" y="3" width="15" height="13"></rect>
                        <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                        <circle cx="5.5" cy="18.5" r="2.5"></circle>
                        <circle cx="18.5" cy="18.5" r="2.5"></circle>
                    </svg>
                </div>
                <div class="gd-kpi-text-block">
                    <span class="label">Barang Masuk (<?= htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') ?>)</span>
                    <div class="number-row">
                        <span class="value"><?= number_format($inboundCount, 0, ',', '.') ?></span>
                        <span class="unit">Transaksi</span>
                    </div>
                </div>
            </div>
            <div class="gd-kpi-right">
                <div class="trend up">
                    <span class="trend-pct">+<?= number_format((int)$inboundToday['total_qty'], 0, ',', '.') ?></span>
                    <span class="vs">unit pasokan</span>
                </div>
            </div>
        </div>

        <!-- KPI 3: DO (periode terpilih) -->
        <div class="gd-kpi-card">
            <div class="gd-kpi-left">
                <div class="gd-kpi-icon-box" style="background:#7c3aed; color:#ffffff;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M10 17h4V5H2v12h3"></path>
                        <path d="M20 17h2v-3.34a4 4 0 0 0-1.17-2.83L19 9h-5v8h1"></path>
                        <circle cx="7.5" cy="17.5" r="2.5"></circle>
                        <circle cx="17.5" cy="17.5" r="2.5"></circle>
                    </svg>
                </div>
                <div class="gd-kpi-text-block">
                    <span class="label">DO (<?= htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') ?>)</span>
                    <div class="number-row">
                        <span class="value"><?= number_format($doCount, 0, ',', '.') ?></span>
                        <span class="unit">Pengiriman</span>
                    </div>
                </div>
            </div>
            <div class="gd-kpi-right">
                <div class="trend up">
                    <span class="trend-pct">Outlet & VM</span>
                    <span class="vs">distribusi</span>
                </div>
            </div>
        </div>

        <!-- KPI 4: Retur (periode terpilih) -->
        <div class="gd-kpi-card">
            <div class="gd-kpi-left">
                <div class="gd-kpi-icon-box" style="background:#ea580c; color:#ffffff;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="1 4 1 10 7 10"></polyline>
                        <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                    </svg>
                </div>
                <div class="gd-kpi-text-block">
                    <span class="label">Retur (<?= htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') ?>)</span>
                    <div class="number-row">
                        <span class="value"><?= number_format($retCount, 0, ',', '.') ?></span>
                        <span class="unit">Transaksi</span>
                    </div>
                </div>
            </div>
            <div class="gd-kpi-right">
                <div class="trend up">
                    <span class="trend-pct">Karantina</span>
                    <span class="vs">tercatat</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= ROW 2: DONUT CHART, TOP 4 VENDOR, STOK MENIPIS ================= -->
    <div class="gd-row-2-grid">
        <!-- Card 1: Komposisi stok Gudang Reguler dan Gudang QRIS (donut, sektor terbesar menonjol) -->
        <?php
            $pieSegments = [];
            if ($stokCashVal > 0)     $pieSegments[] = ['key' => 'tunai', 'label' => 'Gudang Reguler', 'value' => $stokCashVal];
            if ($stokQrisVal > 0)     $pieSegments[] = ['key' => 'qris',  'label' => 'Gudang QRIS',  'value' => $stokQrisVal];
            if ($stokNonTunaiVal > 0) $pieSegments[] = ['key' => 'lain',  'label' => 'Belum dipilah', 'value' => $stokNonTunaiVal];

            // Geometri: pusat 110, jari-jari luar 84, sektor aktif +10, jari-jari dalam 56.
            $pieCx = 110; $pieR = 84; $pieRActive = 94; $pieRInner = 56;
            $pieArc = function ($startDeg, $endDeg, $rOut) use ($pieCx, $pieRInner) {
                // Lingkaran penuh tidak bisa digambar dengan satu busur, jadi dibagi dua.
                if ($endDeg - $startDeg >= 359.99) {
                    $endDeg = $startDeg + 359.99;
                }
                $pt = function ($deg, $r) use ($pieCx) {
                    $rad = deg2rad($deg - 90);
                    return round($pieCx + $r * cos($rad), 2) . ' ' . round($pieCx + $r * sin($rad), 2);
                };
                $large = ($endDeg - $startDeg) > 180 ? 1 : 0;
                return 'M ' . $pt($startDeg, $rOut)
                     . ' A ' . $rOut . ' ' . $rOut . ' 0 ' . $large . ' 1 ' . $pt($endDeg, $rOut)
                     . ' L ' . $pt($endDeg, $pieRInner)
                     . ' A ' . $pieRInner . ' ' . $pieRInner . ' 0 ' . $large . ' 0 ' . $pt($startDeg, $pieRInner)
                     . ' Z';
            };

            $pieActiveIdx = 0;
            foreach ($pieSegments as $i => $seg) {
                if ($seg['value'] > $pieSegments[$pieActiveIdx]['value']) $pieActiveIdx = $i;
            }
            $pieCursor = 0;
            foreach ($pieSegments as $i => &$seg) {
                $sweep = $totalStokAll > 0 ? ($seg['value'] / $totalStokAll) * 360 : 0;
                $seg['pct'] = $totalStokAll > 0 ? round($seg['value'] / $totalStokAll * 100, 1) : 0;
                $seg['d'] = $pieArc($pieCursor, $pieCursor + $sweep, $pieR);
                $seg['dActive'] = $pieArc($pieCursor, $pieCursor + $sweep, $pieRActive);
                $pieCursor += $sweep;
            }
            unset($seg);
            $pieLead = $pieSegments[$pieActiveIdx] ?? null;
            $fmtPct = function ($v) { return number_format($v, 1, ',', '.'); };
        ?>
        <div class="gd-card gd-pie-card">
            <div class="gd-pie-head">
                <h3>Stok Gudang Reguler dan Gudang QRIS</h3>
                <p>Stok layak jual di Gudang Sentral, per <?= htmlspecialchars(tanggal_id('j F Y'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>

            <?php if ($totalStokAll > 0 && $pieSegments): ?>
            <div class="gd-pie-chart" id="gdPie" data-active="<?= (int)$pieActiveIdx ?>">
                <svg viewBox="0 0 220 220" role="img" aria-label="Komposisi stok: <?= htmlspecialchars(implode(', ', array_map(function ($s) use ($fmtPct) { return $s['label'] . ' ' . number_format($s['value'], 0, ',', '.') . ' unit (' . $fmtPct($s['pct']) . '%)'; }, $pieSegments)), ENT_QUOTES, 'UTF-8') ?>">
                    <?php foreach ($pieSegments as $i => $seg): ?>
                        <path class="gd-pie-sector is-<?= $seg['key'] ?><?= $i === $pieActiveIdx ? ' is-active' : '' ?>"
                              d="<?= $i === $pieActiveIdx ? $seg['dActive'] : $seg['d'] ?>"
                              data-d="<?= $seg['d'] ?>" data-d-active="<?= $seg['dActive'] ?>"
                              data-label="<?= htmlspecialchars($seg['label'], ENT_QUOTES, 'UTF-8') ?>"
                              data-value="<?= number_format($seg['value'], 0, ',', '.') ?>"
                              data-pct="<?= $fmtPct($seg['pct']) ?>"
                              data-key="<?= $seg['key'] ?>"
                              tabindex="0"
                              aria-label="<?= htmlspecialchars($seg['label'] . ': ' . number_format($seg['value'], 0, ',', '.') . ' unit, ' . $fmtPct($seg['pct']) . '%', ENT_QUOTES, 'UTF-8') ?>"></path>
                    <?php endforeach; ?>
                </svg>
                <div class="gd-pie-center" aria-hidden="true">
                    <strong><?= number_format($totalStokAll, 0, ',', '.') ?></strong>
                    <span>unit</span>
                </div>
                <div class="gd-pie-tip" id="gdPieTip" role="status" aria-live="polite" hidden>
                    <span class="gd-pie-tip-dot"></span>
                    <span class="gd-pie-tip-label"></span>
                    <span class="gd-pie-tip-value"></span>
                </div>
            </div>

            <ul class="gd-pie-legend">
                <?php foreach ($pieSegments as $seg): ?>
                    <li>
                        <span class="gd-pie-swatch is-<?= $seg['key'] ?>"></span>
                        <span class="gd-pie-legend-name"><?= htmlspecialchars($seg['label'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="gd-pie-legend-val"><?= number_format($seg['value'], 0, ',', '.') ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="gd-pie-foot">
                <div class="gd-pie-foot-main">
                    <?= htmlspecialchars($pieLead['label'], ENT_QUOTES, 'UTF-8') ?> menyimpan <?= $fmtPct($pieLead['pct']) ?>% stok
                    <?= render_icon('warehouse', '', 15) ?>
                </div>
                <div class="gd-pie-foot-sub">Arahkan kursor ke grafik untuk melihat rinciannya</div>
            </div>
            <?php else: ?>
            <div class="gd-pie-empty">
                <?= render_icon('box', '', 22) ?>
                <span>Gudang Sentral belum punya stok. Catat Barang Masuk untuk mulai mengisi.</span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Card 2: Stok per Vendor (dari tabel vendors) -->
        <div class="gd-card">
            <div class="gd-card-header">
                <h3>Stok per Vendor</h3>
                <a href="gudang.php?tab=vendor" class="link-more">Lihat Semua</a>
            </div>
            <div class="table-responsive">
                <table class="gd-table">
                    <thead>
                        <tr>
                            <th>Vendor</th>
                            <th style="text-align: right;">Total stok</th>
                            <th style="width: 140px;">Persentase</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($vendorsTop)): ?>
                            <?php foreach ($vendorsTop as $vt): ?>
                                <tr>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <div aria-hidden="true" style="width:26px; height:26px; border-radius:50%; background:var(--bg-main); color:var(--text-primary); display:flex; align-items:center; justify-content:center; font-size:12px; font-weight:700; border:1px solid var(--border-color); flex-shrink:0;">
                                                <?= htmlspecialchars($vt['inisial']) ?>
                                            </div>
                                            <div>
                                                <span style="font-weight:700; color:var(--text-primary); font-size:12.5px; display:block;">
                                                    <?= htmlspecialchars($vt['nama']) ?>
                                                </span>
                                                <span style="font-size:10.5px; color:var(--text-muted);"><?= $vt['items'] ?> jenis produk</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="text-align: right; font-family: var(--font-mono); font-weight: 700; font-size: 13px;">
                                        <?= number_format($vt['stok'], 0, ',', '.') ?>
                                    </td>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <div style="flex:1; height:6px; background:#e2e8f0; border-radius:3px; overflow:hidden;">
                                                <div style="width:<?= min(100, $vt['pct']) ?>%; height:100%; background:var(--primary); border-radius:3px;"></div>
                                            </div>
                                            <span style="font-size:11px; font-weight:600; color:var(--text-muted); width:36px; text-align:right;"><?= $vt['pct'] ?>%</span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" style="text-align:center; color: var(--text-muted); padding:20px;">Belum ada data vendor di database.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Card 3: Stok Menipis (Hanya Minuman dari Database) -->
        <div class="gd-card">
            <div class="gd-card-header">
                <h3>Stok Menipis (di bawah <?= $lowThreshold ?> unit)</h3>
                <a href="gudang.php?tab=stok" class="link-more">Lihat Semua</a>
            </div>
            <div class="gd-lowstock-list">
                <?php if (!empty($lowStockItems)): ?>
                    <?php foreach ($lowStockItems as $li): ?>
                        <div class="gd-lowstock-item">
                            <div class="gd-lowstock-img">
                                <?= render_icon('package', '', 20) ?>
                            </div>
                            <div class="gd-lowstock-details">
                                <div class="title" title="<?= htmlspecialchars($li['nama']) ?>">
                                    <?= htmlspecialchars($li['nama']) ?>
                                </div>
                                <div class="sub">
                                    Stok: <strong class="<?= $li['stok'] <= 10 ? 'is-critical' : '' ?>"><?= $li['stok'] ?></strong> · <?= htmlspecialchars($li['vendor']) ?>
                                </div>
                            </div>
                            <div class="gd-lowstock-limit">
                                <?= $li['threshold'] ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="gd-lowstock-none">
                        Tidak ada produk aktif dengan stok gudang di bawah <?= $lowThreshold ?> unit.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ================= ROW 3: BARANG MASUK TERBARU & PENGIRIMAN DO TERBARU ================= -->
    <div class="gd-row-3-grid">
        <!-- Table 1: Barang Masuk Terbaru -->
        <div class="gd-card">
            <div class="gd-card-header" style="flex-wrap: wrap; gap: 8px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <h3>Barang Masuk Terbaru</h3>
                    <div style="display: flex; gap: 4px;" id="inboundFilterButtons">
                        <button type="button" class="btn btn-sm btn-primary" style="padding: 2px 8px; font-size: 11px; min-height: 26px;" onclick="filterInboundTable('semua', this)">Semua</button>
                        <button type="button" class="btn btn-sm btn-outline" style="padding: 2px 8px; font-size: 11px; min-height: 26px;" onclick="filterInboundTable('tunai', this)">Gudang Reguler</button>
                        <button type="button" class="btn btn-sm btn-outline" style="padding: 2px 8px; font-size: 11px; min-height: 26px;" onclick="filterInboundTable('qris', this)">Gudang QRIS</button>
                    </div>
                </div>
                <a href="gudang.php?tab=dropin" class="link-more">Lihat Semua</a>
            </div>

            <div class="table-responsive">
                <table class="gd-table" id="inboundLatestTable">
                    <thead>
                        <tr>
                            <th>No. transaksi</th>
                            <th>Tanggal</th>
                            <th>Vendor</th>
                            <th>Produk</th>
                            <th>Gudang</th>
                            <th style="text-align: right;">Qty</th>
                            <th>Expired</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($inboundRows)): ?>
                            <?php foreach ($inboundRows as $ib): ?>
                                <tr data-metode="<?= htmlspecialchars(strtolower($ib['metode'])) ?>">
                                    <td style="font-family: var(--font-mono); font-size: 11.5px; font-weight: 700;">
                                        <?= htmlspecialchars($ib['no_trx']) ?>
                                    </td>
                                    <td style="font-size: 11.5px; color: var(--text-muted);">
                                        <?= $ib['tanggal'] ?>
                                    </td>
                                    <td style="font-weight: 700; color: var(--text-primary); font-size: 12px;">
                                        <?= htmlspecialchars($ib['vendor']) ?>
                                    </td>
                                    <td style="font-size: 12px; color: var(--text-secondary);">
                                        <?= htmlspecialchars($ib['produk']) ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= ($ib['metode'] === 'QRIS') ? 'badge-purple' : 'badge-blue' ?>" style="font-size: 10.5px;">
                                            <?= htmlspecialchars($ib['metode']) ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right; font-weight: 800; font-family: var(--font-mono); font-size: 12.5px;">
                                        <?= number_format($ib['jumlah'], 0, ',', '.') ?>
                                    </td>
                                    <td style="font-size: 11px; color: var(--text-muted);">
                                        <?= $ib['expired'] ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-green" style="font-size: 10.5px;">
                                            <?= $ib['status'] ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align:center; color: var(--text-muted); padding:20px;">
                                    Tidak ada barang masuk pada periode ini.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Table 2: Pengiriman DO Terbaru -->
        <div class="gd-card">
            <div class="gd-card-header">
                <h3>Pengiriman DO Terbaru</h3>
                <a href="gudang.php?tab=dropout" class="link-more">Lihat Semua</a>
            </div>

            <div class="table-responsive">
                <table class="gd-table">
                    <thead>
                        <tr>
                            <th>No. DO</th>
                            <th>Tanggal</th>
                            <th>Tujuan</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($doRows)): ?>
                            <?php foreach ($doRows as $do): ?>
                                <tr>
                                    <td style="font-family: var(--font-mono); font-size: 11.5px; font-weight: 700;">
                                        <?= htmlspecialchars($do['no_do']) ?>
                                    </td>
                                    <td style="font-size: 11.5px; color: var(--text-muted);">
                                        <?= $do['tanggal'] ?>
                                    </td>
                                    <td style="font-size: 12px; font-weight: 600; color: var(--text-primary);">
                                        <?= htmlspecialchars($do['tujuan']) ?>
                                    </td>
                                    <td>
                                        <?php 
                                            $st = strtolower($do['status']);
                                            $badgeClass = 'badge-blue';
                                            if (in_array($st, ['received', 'selesai', 'completed'], true)) $badgeClass = 'badge-green';
                                            if (in_array($st, ['pending', 'diproses'], true)) $badgeClass = 'badge-amber';
                                        ?>
                                        <span class="badge <?= $badgeClass ?>" style="font-size: 10.5px;">
                                            <?= htmlspecialchars($do['status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align:center; color: var(--text-muted); padding:20px;">
                                    Tidak ada pengiriman DO pada periode ini.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ================= ROW 4: DUAL-LINE CHART, AKTIVITAS TERBARU, MOTIVATIONAL CARD ================= -->
    <div class="gd-row-4-grid">
        <!-- Left: Pergerakan stok (grafik area interaktif, pilihan rentang di kepala kartu) -->
        <div class="gd-card gd-area-card">
            <div class="gd-area-head">
                <div class="gd-area-titles">
                    <h3>Pergerakan Stok</h3>
                    <p id="gdAreaDesc">Barang masuk dan keluar Gudang Sentral per hari</p>
                </div>
                <label class="gd-area-select">
                    <span class="sr-only">Rentang grafik</span>
                    <select id="gdAreaRange" aria-label="Rentang grafik pergerakan stok">
                        <option value="7"<?= $areaDefault === 7 ? ' selected' : '' ?>>7 hari terakhir</option>
                        <option value="30"<?= $areaDefault === 30 ? ' selected' : '' ?>>30 hari terakhir</option>
                        <option value="90"<?= $areaDefault === 90 ? ' selected' : '' ?>>3 bulan terakhir</option>
                    </select>
                </label>
            </div>
            <div class="gd-area-body">
                <div class="gd-area-chart" id="gdAreaChart" tabindex="0" role="img" aria-label="Grafik pergerakan stok. Gunakan panah kiri dan kanan untuk melihat angka per hari."></div>
                <div class="gd-area-tip" id="gdAreaTip" hidden></div>
                <div class="gd-area-legend" aria-hidden="true">
                    <span><i style="background:#059669"></i>Barang Masuk</span>
                    <span><i style="background:#2563eb"></i>Barang Keluar</span>
                </div>
            </div>
            <script type="application/json" id="gdAreaData"><?= json_encode($areaSeries, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
        </div>

        <!-- Center: Aktivitas Terbaru -->
        <div class="gd-card">
            <div class="gd-card-header">
                <h3>Aktivitas Terbaru</h3>
                <a href="gudang.php?tab=mutasi" class="link-more">Lihat Semua</a>
            </div>
            <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 6px;">
                <?php if (empty($activityList)): ?>
                    <div style="text-align:center; color:var(--text-muted); padding:20px; font-size:12px;">
                        Tidak ada aktivitas stok pada periode ini.
                    </div>
                <?php endif; ?>
                <?php foreach ($activityList as $act): ?>
                    <div style="display: flex; align-items: flex-start; gap: 10px;">
                        <div class="gd-act-icon is-<?= ['#059669' => 'success', '#16a34a' => 'success', '#dc2626' => 'critical', '#d97706' => 'warning'][$act['color']] ?? 'primary' ?>">
                            <?= render_icon($act['icon'], '', 15) ?>
                        </div>
                        <div style="flex: 1; min-width: 0;">
                            <div style="font-size: 12px; font-weight: 700; color: var(--text-primary); line-height: 1.3; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= htmlspecialchars($act['title']) ?>">
                                <?= htmlspecialchars($act['title']) ?>
                            </div>
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">
                                <?= $act['time'] ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
function filterInboundTable(method, btn) {
    const container = document.getElementById('inboundFilterButtons');
    if (container) {
        container.querySelectorAll('button').forEach(b => {
            b.className = 'btn btn-sm btn-outline';
        });
        btn.className = 'btn btn-sm btn-primary';
    }

    const rows = document.querySelectorAll('#inboundLatestTable tbody tr');
    rows.forEach(r => {
        const m = (r.getAttribute('data-metode') || '').toLowerCase();
        if (method === 'semua' || m.includes(method)) {
            r.style.display = '';
        } else {
            r.style.display = 'none';
        }
    });
}

// Filter periode: tombol "Pilih Tanggal" membuka input rentang; cek dari <= sampai sebelum kirim.
(function () {
    const form = document.getElementById('gdPeriodForm');
    const btn = document.getElementById('gdPeriodCustomBtn');
    const range = document.getElementById('gdPeriodRange');
    if (!form || !btn || !range) return;
    btn.addEventListener('click', () => {
        const open = range.hidden;
        range.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) range.querySelector('input[name="dari"]').focus();
    });
    form.addEventListener('submit', e => {
        const dari = form.elements.dari, sampai = form.elements.sampai;
        sampai.setCustomValidity(dari.value && sampai.value && dari.value > sampai.value
            ? 'Tanggal "sampai" tidak boleh sebelum tanggal "dari".' : '');
        if (!form.reportValidity()) e.preventDefault();
    });
    form.elements.sampai.addEventListener('input', e => e.target.setCustomValidity(''));
    form.elements.dari.addEventListener('input', () => form.elements.sampai.setCustomValidity(''));
})();

// Grafik area pergerakan stok: kurva halus, isian gradasi, tooltip mengikuti kursor, rentang 7/30/90 hari.
(function () {
    const box = document.getElementById('gdAreaChart');
    const dataEl = document.getElementById('gdAreaData');
    if (!box || !dataEl) return;
    const all = JSON.parse(dataEl.textContent || '[]');
    const sel = document.getElementById('gdAreaRange');
    const tip = document.getElementById('gdAreaTip');
    const desc = document.getElementById('gdAreaDesc');
    const SERIES = [
        { key: 'masuk',  label: 'Barang Masuk',  color: '#059669', grad: 'gdAreaGradIn' },
        { key: 'keluar', label: 'Barang Keluar', color: '#2563eb', grad: 'gdAreaGradOut' },
    ];
    const H = 250, PAD = { t: 12, r: 12, b: 30, l: 12 };
    const fmt = n => Number(n).toLocaleString('id-ID');
    let rows = [], pts = [], active = -1, W = 0;

    // Kurva monoton (tidak melewati nol/menyimpang di antara titik) dari titik-titik [x,y]
    function monotonePath(p) {
        const n = p.length;
        if (n === 0) return '';
        if (n === 1) return `M${p[0][0]},${p[0][1]}`;
        const dx = [], m = [], t = [];
        for (let i = 0; i < n - 1; i++) { dx[i] = p[i + 1][0] - p[i][0]; m[i] = (p[i + 1][1] - p[i][1]) / dx[i]; }
        t[0] = m[0]; t[n - 1] = m[n - 2];
        for (let i = 1; i < n - 1; i++) t[i] = (m[i - 1] * m[i] <= 0) ? 0 : 3 * (dx[i - 1] + dx[i]) / ((2 * dx[i] + dx[i - 1]) / m[i - 1] + (dx[i] + 2 * dx[i - 1]) / m[i]);
        let d = `M${p[0][0]},${p[0][1]}`;
        for (let i = 0; i < n - 1; i++) {
            const h = dx[i] / 3;
            d += ` C${p[i][0] + h},${p[i][1] + t[i] * h} ${p[i + 1][0] - h},${p[i + 1][1] - t[i + 1] * h} ${p[i + 1][0]},${p[i + 1][1]}`;
        }
        return d;
    }

    function render() {
        const days = parseInt(sel.value, 10) || 30;
        rows = all.slice(-days);
        W = Math.max(280, box.clientWidth);
        const iw = W - PAD.l - PAD.r, ih = H - PAD.t - PAD.b;
        const maxV = Math.max(1, ...rows.map(r => Math.max(r.masuk, r.keluar)));
        const yMax = maxV * 1.15;
        const x = i => PAD.l + (rows.length > 1 ? (i * iw) / (rows.length - 1) : iw / 2);
        const y = v => PAD.t + ih - (v / yMax) * ih;
        pts = rows.map((r, i) => ({ x: x(i), y: { masuk: y(r.masuk), keluar: y(r.keluar) } }));

        let svg = `<svg width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" aria-hidden="true"><defs>`;
        SERIES.forEach(s => {
            svg += `<linearGradient id="${s.grad}" x1="0" y1="0" x2="0" y2="1"><stop offset="5%" stop-color="${s.color}" stop-opacity="0.8"/><stop offset="95%" stop-color="${s.color}" stop-opacity="0.1"/></linearGradient>`;
        });
        svg += '</defs>';
        for (let g = 0; g <= 4; g++) {
            const gy = PAD.t + (ih * g) / 4;
            svg += `<line class="gd-area-grid" x1="${PAD.l}" x2="${W - PAD.r}" y1="${gy}" y2="${gy}"/>`;
        }
        const base = PAD.t + ih;
        // Area yang nilainya lebih besar digambar dulu agar yang kecil tetap terlihat di depan
        const order = SERIES.slice().sort((a, b) => rows.reduce((t, r) => t + r[b.key], 0) - rows.reduce((t, r) => t + r[a.key], 0));
        order.forEach(s => {
            const line = monotonePath(pts.map(p => [p.x, p.y[s.key]]));
            const first = pts[0], last = pts[pts.length - 1];
            svg += `<path d="${line} L${last.x},${base} L${first.x},${base} Z" fill="url(#${s.grad})"/>`;
            svg += `<path d="${line}" fill="none" stroke="${s.color}" stroke-width="2"/>`;
        });
        // Label tanggal: jarak minimal ±56px agar tidak bertumpuk
        const every = Math.max(1, Math.ceil(56 / (iw / Math.max(1, rows.length - 1))));
        rows.forEach((r, i) => {
            if (i % every !== 0 && i !== rows.length - 1) return;
            if (i === rows.length - 1 && i % every !== 0 && (i % every) < every / 2) return;
            const anchor = i === 0 ? 'start' : (i === rows.length - 1 ? 'end' : 'middle');
            svg += `<text class="gd-area-xlabel" x="${pts[i].x}" y="${H - 8}" text-anchor="${anchor}">${r.label}</text>`;
        });
        svg += `<g id="gdAreaDots"></g></svg>`;
        box.innerHTML = svg;

        const totIn = rows.reduce((t, r) => t + r.masuk, 0), totOut = rows.reduce((t, r) => t + r.keluar, 0);
        if (desc && rows.length) desc.textContent = `${rows[0].full} s.d. ${rows[rows.length - 1].full} · masuk ${fmt(totIn)} pcs, keluar ${fmt(totOut)} pcs`;
        if (active >= rows.length) active = -1;
        if (active >= 0) show(active); else hide();
    }

    function show(i) {
        active = i;
        const r = rows[i], p = pts[i];
        const g = box.querySelector('#gdAreaDots');
        if (g) g.innerHTML = SERIES.map(s => `<circle cx="${p.x}" cy="${p.y[s.key]}" r="4" fill="${s.color}" class="gd-area-dot"/>`).join('');
        tip.innerHTML = `<div class="gd-area-tip-date">${r.full}</div>` + SERIES.map(s =>
            `<div class="gd-area-tip-row"><i style="background:${s.color}"></i><span>${s.label}</span><strong>${fmt(r[s.key])} pcs</strong></div>`).join('');
        tip.hidden = false;
        const tw = tip.offsetWidth, th = tip.offsetHeight;
        let left = p.x + 14;
        if (left + tw > W) left = p.x - tw - 14;
        const top = Math.max(0, Math.min(p.y.masuk, p.y.keluar) - th / 2);
        tip.style.left = Math.max(0, left) + 'px';
        tip.style.top = top + 'px';
    }
    function hide() {
        active = -1;
        tip.hidden = true;
        const g = box.querySelector('#gdAreaDots');
        if (g) g.innerHTML = '';
    }
    function nearest(clientX) {
        const rect = box.getBoundingClientRect();
        const mx = clientX - rect.left;
        let best = 0, bd = Infinity;
        pts.forEach((p, i) => { const d = Math.abs(p.x - mx); if (d < bd) { bd = d; best = i; } });
        return best;
    }

    box.addEventListener('pointermove', e => show(nearest(e.clientX)));
    box.addEventListener('pointerleave', hide);
    box.addEventListener('blur', hide);
    box.addEventListener('keydown', e => {
        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
        e.preventDefault();
        const next = active < 0 ? rows.length - 1 : active + (e.key === 'ArrowRight' ? 1 : -1);
        show(Math.max(0, Math.min(rows.length - 1, next)));
    });
    sel.addEventListener('change', () => { active = -1; render(); });
    if (window.ResizeObserver) new ResizeObserver(() => render()).observe(box);
    else window.addEventListener('resize', render);
    render();
})();

// Donut stok: sektor yang disorot/fokus menonjol keluar dan memunculkan tooltip.
(function () {
    const pie = document.getElementById('gdPie');
    if (!pie) return;
    const sectors = Array.from(pie.querySelectorAll('.gd-pie-sector'));
    const tip = document.getElementById('gdPieTip');
    const defaultIdx = parseInt(pie.dataset.active, 10) || 0;

    function activate(idx) {
        sectors.forEach((s, i) => {
            const on = i === idx;
            s.classList.toggle('is-active', on);
            s.setAttribute('d', on ? s.dataset.dActive : s.dataset.d);
        });
    }
    function showTip(s, evt) {
        tip.querySelector('.gd-pie-tip-dot').className = 'gd-pie-tip-dot is-' + s.dataset.key;
        tip.querySelector('.gd-pie-tip-label').textContent = s.dataset.label;
        tip.querySelector('.gd-pie-tip-value').textContent = s.dataset.value + ' unit · ' + s.dataset.pct + '%';
        tip.hidden = false;
        const box = pie.getBoundingClientRect();
        let x, y;
        if (evt && evt.clientX) {
            x = evt.clientX - box.left; y = evt.clientY - box.top;
        } else {
            const b = s.getBoundingClientRect();
            x = b.left + b.width / 2 - box.left; y = b.top + b.height / 2 - box.top;
        }
        const w = tip.offsetWidth;
        tip.style.left = Math.max(0, Math.min(x + 12, box.width - w)) + 'px';
        tip.style.top = Math.max(0, y - tip.offsetHeight - 10) + 'px';
    }
    function reset() {
        tip.hidden = true;
        activate(defaultIdx);
    }

    sectors.forEach((s, i) => {
        s.addEventListener('pointerenter', e => { activate(i); showTip(s, e); });
        s.addEventListener('pointermove', e => showTip(s, e));
        s.addEventListener('focus', () => { activate(i); showTip(s); });
        s.addEventListener('blur', reset);
    });
    pie.addEventListener('pointerleave', reset);
})();
</script>

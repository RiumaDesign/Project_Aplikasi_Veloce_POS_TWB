<?php
/**
 * DASHBOARD EKSEKUTIF — VELOCE POS ENTERPRISE
 * PT Taman Wisata Borobudur
 * Clean, Modern, Professional Corporate Management Interface
 */
$k = $kpi;

// Helper to preserve active query parameters when changing filters
$makeUrl = function(array $newParams) {
    $merged = array_merge($_GET, $newParams);
    return 'admin.php?' . http_build_query($merged);
};

// Sales monitoring statistics data
$s_filt    = $sales_stats['filters'] ?? [];
$s_sum     = $sales_stats['summary'] ?? [];
$s_locs    = $sales_stats['by_location'] ?? [];
$s_trend   = $sales_stats['daily_trend'] ?? [];
$s_pay     = $sales_stats['payment_split'] ?? [];
$s_top_sku = $sales_stats['top_products'] ?? [];
$s_all_loc = $sales_stats['all_locations'] ?? [];

$active_preset = $s_filt['preset'] ?? '';
$total_omzet   = (float)($s_sum['total_omzet'] ?? 0);
$total_qty     = (int)($s_sum['total_qty'] ?? 0);
$total_trx     = (int)($s_sum['total_trx'] ?? 0);
$aov           = (float)($s_sum['aov'] ?? 0);

// Payment split shares
$pay_tunai_omzet = (float)($s_pay['tunai']['omzet'] ?? 0);
$pay_qris_omzet  = (float)($s_pay['qris']['omzet'] ?? 0);
$pay_sum_omzet   = $pay_tunai_omzet + $pay_qris_omzet;
$tunai_pct = $pay_sum_omzet > 0 ? round(($pay_tunai_omzet / $pay_sum_omzet) * 100, 1) : 0;
$qris_pct  = $pay_sum_omzet > 0 ? round(($pay_qris_omzet / $pay_sum_omzet) * 100, 1) : 0;

// Maximum daily omzet for graph scaling
$maxDailyOmzet = 1;
if (!empty($s_trend)) {
    foreach ($s_trend as $t) {
        if ($t['omzet'] > $maxDailyOmzet) $maxDailyOmzet = $t['omzet'];
    }
}

// Expired Stock & FEFO data
$exp_kpi     = $expired_stock['kpi'] ?? ['expired'=>0,'critical'=>0,'warning'=>0,'safe'=>0,'total_qty_at_risk'=>0];
$exp_batches = $expired_stock['batches'] ?? [];
$exp_active_filter = $_GET['exp_status'] ?? 'all';

// VM & Outlet Stock with Batch & Expiry data
$vmo_summary   = $vm_outlet_stock['summary'] ?? ['total_records'=>0,'total_qty'=>0,'total_urgent'=>0,'total_locations'=>0,'total_val_rugi'=>0];
$vmo_locations = $vm_outlet_stock['locations'] ?? [];
$vmo_items     = $vm_outlet_stock['items'] ?? [];
$vmo_loc_type  = $_GET['vmo_loc_type'] ?? 'all';
$vmo_loc_id    = (int)($_GET['vmo_loc_id'] ?? 0);
$vmo_date_from = $_GET['vmo_date_from'] ?? '';
$vmo_date_to   = $_GET['vmo_date_to'] ?? '';
$vmo_exp_status= $_GET['vmo_exp_status'] ?? 'all';
$vmo_search    = $_GET['vmo_search'] ?? '';

// Retur & Karantina Monitoring (Read-Only)
$retur_summary   = $retur_monitoring['summary'] ?? ['total_docs'=>0,'total_qty'=>0,'total_loss'=>0,'total_damaged'=>0,'total_expired'=>0,'karantina_damaged'=>0,'karantina_expired'=>0,'karantina_loss'=>0,'karantina_skus'=>0];
$retur_records   = $retur_monitoring['records'] ?? [];
$retur_karantina = $retur_monitoring['karantina_items'] ?? [];
$retur_type_filt = $_GET['retur_type'] ?? 'all';
$retur_loc_filt  = (int)($_GET['retur_loc_id'] ?? 0);
$retur_date_from = $_GET['retur_date_from'] ?? '';
$retur_date_to   = $_GET['retur_date_to'] ?? '';
$retur_search    = $_GET['retur_search'] ?? '';

// Account management overview
$acc_summary = $account_overview['summary'] ?? ['total'=>0,'active'=>0,'roles'=>[]];
$acc_users   = $account_overview['users'] ?? [];
$acc_locked  = count(array_filter($acc_users, fn($u) => ($u['status'] ?? '') === 'locked'));

// Jumlah titik aktif dari tabel locations
$lc_outlet    = (int)($location_counts['outlet'] ?? 0);
$lc_vm        = (int)($location_counts['vm'] ?? 0);
$lc_warehouse = (int)($location_counts['warehouse'] ?? 0);
$lc_titik     = $lc_outlet + $lc_vm;

// Kartu ringkasan tampil hanya bila role boleh membuka tab asalnya (sama dengan gating data di admin.php)
$show_stock   = can('stock.view');
$show_retur   = can('report.audit');
$show_account = can('account.manage');
$show_sales   = can('sales.view'); // angka & grafik penjualan hanya untuk pemegang izin monitoring penjualan
$module_count = ($show_stock ? 2 : 0) + ($show_retur ? 1 : 0) + ($show_account ? 1 : 0);
?>

<?php
// Jumlah kartu per baris ringkas (mengikuti kartu yang boleh tampil untuk role ini)
$mini_count = 1 + ($show_sales ? 1 : 0) + ($show_stock ? 1 : 0) + ($show_account ? 1 : 0);

// Donut komposisi pembayaran (gaya sama dengan donut stok di dashboard gudang)
$pieSegments = [];
if ($pay_tunai_omzet > 0) $pieSegments[] = ['key' => 'tunai', 'label' => 'Tunai', 'value' => $pay_tunai_omzet, 'pct' => $tunai_pct, 'trx' => (int)($s_pay['tunai']['trx'] ?? 0)];
if ($pay_qris_omzet > 0)  $pieSegments[] = ['key' => 'qris',  'label' => 'QRIS',  'value' => $pay_qris_omzet,  'pct' => $qris_pct,  'trx' => (int)($s_pay['qris']['trx'] ?? 0)];

// Geometri: pusat 110, jari-jari luar 84, sektor aktif +10, jari-jari dalam 56.
$pieCx = 110; $pieR = 84; $pieRActive = 94; $pieRInner = 56;
$pieArc = function ($startDeg, $endDeg, $rOut) use ($pieCx, $pieRInner) {
    // Lingkaran penuh tidak bisa digambar dengan satu busur.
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
    $sweep = $pay_sum_omzet > 0 ? ($seg['value'] / $pay_sum_omzet) * 360 : 0;
    $seg['d'] = $pieArc($pieCursor, $pieCursor + $sweep, $pieR);
    $seg['dActive'] = $pieArc($pieCursor, $pieCursor + $sweep, $pieRActive);
    $pieCursor += $sweep;
}
unset($seg);
$pieLead = $pieSegments[$pieActiveIdx] ?? null;
$fmtRp  = function ($v) { return 'Rp ' . number_format($v, 0, ',', '.'); };
$fmtPct = function ($v) { return number_format((float)$v, 1, ',', '.'); };
// Angka di tengah donut diringkas agar muat; nilai penuh ada di legenda dan tooltip.
$fmtShortRp = function ($v) {
    if ($v >= 1000000000) return 'Rp ' . number_format($v / 1000000000, 1, ',', '.') . ' M';
    if ($v >= 1000000)    return 'Rp ' . number_format($v / 1000000, 1, ',', '.') . ' jt';
    if ($v >= 1000)       return 'Rp ' . number_format($v / 1000, 0, ',', '.') . ' rb';
    return 'Rp ' . number_format($v, 0, ',', '.');
};
?>

<div class="adm-dash">

<!-- ─── Page Header Section ─── -->
<div class="page-header">
    <div class="page-header-left">
        <h1>Dashboard Eksekutif</h1>
        <p>Pusat pengawasan operasional penjualan ritel, jaringan vending machine, kepatuhan FEFO, dan administrasi personil.</p>
    </div>
    <div class="page-header-right">
        <button type="button" class="btn btn-outline btn-sm" onclick="location.reload()" title="Muat ulang data terkini" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('refresh', '', 14) ?>
            <span>Refresh</span>
        </button>
    </div>
</div>

<!-- ─── KPI Utama (4 kartu, gaya dashboard gudang) ─── -->
<section aria-label="Executive Key Performance Indicators">
    <div class="adm-kpi-grid"<?= $show_sales ? '' : ' style="grid-template-columns: repeat(3, minmax(0, 1fr));"' ?>>

        <div class="adm-kpi-card">
            <div class="adm-kpi-icon" style="background:#2563eb;"><?= render_icon('package', '', 22) ?></div>
            <div class="adm-kpi-text">
                <span class="label">Katalog Produk Aktif</span>
                <div class="number-row">
                    <span class="value"><?= number_format($k['total_produk'] ?? 0, 0, ',', '.') ?></span>
                    <span class="unit">SKU</span>
                </div>
                <div class="adm-kpi-sub">Terdaftar &amp; siap distribusikan</div>
            </div>
        </div>

        <?php if ($show_sales): ?>
        <div class="adm-kpi-card">
            <div class="adm-kpi-icon" style="background:#059669;"><?= render_icon('chart', '', 22) ?></div>
            <div class="adm-kpi-text">
                <span class="label">Total Omzet Penjualan</span>
                <div class="number-row">
                    <span class="unit">Rp</span>
                    <span class="value"><?= number_format($total_omzet, 0, ',', '.') ?></span>
                </div>
                <div class="adm-kpi-sub"><strong class="is-up"><?= number_format($total_qty, 0, ',', '.') ?> item</strong> · <?= number_format($total_trx) ?> struk</div>
            </div>
        </div>
        <?php endif; ?>

        <div class="adm-kpi-card">
            <div class="adm-kpi-icon" style="background:#7c3aed;"><?= render_icon('warehouse', '', 22) ?></div>
            <div class="adm-kpi-text">
                <span class="label">Valuasi Persediaan Enterprise</span>
                <div class="number-row">
                    <span class="unit">Rp</span>
                    <span class="value"><?= number_format($k['nilai_stok'] ?? 0, 0, ',', '.') ?></span>
                </div>
                <div class="adm-kpi-sub">Nilai buku aset barang ready</div>
            </div>
        </div>

        <div class="adm-kpi-card">
            <div class="adm-kpi-icon" style="background:#ea580c;"><?= render_icon('monitoring', '', 22) ?></div>
            <div class="adm-kpi-text">
                <span class="label">Jaringan Titik Distribusi</span>
                <div class="number-row">
                    <span class="value"><?= $lc_titik ?></span>
                    <span class="unit">Titik Kawasan</span>
                </div>
                <div class="adm-kpi-sub"><?= $lc_outlet ?> Outlet Kasir · <?= $lc_vm ?> Vending Machine</div>
            </div>
        </div>

    </div>

    <!-- ─── Metrik operasional ringkas ─── -->
    <div class="adm-stat-grid" style="--adm-cols: <?= $mini_count ?>;">
        <?php if ($show_sales): ?>
        <div class="adm-stat-card">
            <div class="adm-stat-icon is-green"><?= render_icon('cash', '', 18) ?></div>
            <div class="adm-stat-text">
                <span class="adm-stat-label">Penjualan Hari Ini</span>
                <span class="adm-stat-val">Rp <?= number_format($k['omzet_hari'] ?? 0, 0, ',', '.') ?></span>
                <span class="badge badge-neutral"><?= (int)($k['qty_terjual_hari'] ?? 0) ?> item terjual</span>
            </div>
        </div>
        <?php endif; ?>

        <div class="adm-stat-card">
            <div class="adm-stat-icon is-blue"><?= render_icon('truck', '', 18) ?></div>
            <div class="adm-stat-text">
                <span class="adm-stat-label">Logistik Hari Ini</span>
                <span class="adm-stat-val"><?= (int)($k['dropin_hari'] ?? 0) + (int)($k['do_hari'] ?? 0) ?> Transaksi</span>
                <span class="badge badge-neutral">In: <?= (int)($k['dropin_hari'] ?? 0) ?> · Out: <?= (int)($k['do_hari'] ?? 0) ?></span>
            </div>
        </div>

        <?php if ($show_stock): ?>
        <div class="adm-stat-card">
            <div class="adm-stat-icon is-red"><?= render_icon('warning', '', 18) ?></div>
            <div class="adm-stat-text">
                <span class="adm-stat-label">Pengawasan FEFO (30 Hari)</span>
                <span class="adm-stat-val"><?= (int)$exp_kpi['critical'] ?> Batch Kritis</span>
                <span class="badge <?= $exp_kpi['critical'] > 0 ? 'badge-danger' : 'badge-success' ?>">
                    <?= $exp_kpi['critical'] > 0 ? 'Perlu Prioritas' : 'Aman' ?>
                </span>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($show_account): ?>
        <div class="adm-stat-card">
            <div class="adm-stat-icon is-purple"><?= render_icon('users', '', 18) ?></div>
            <div class="adm-stat-text">
                <span class="adm-stat-label">Personil Sistem Terdaftar</span>
                <span class="adm-stat-val"><?= (int)$acc_summary['total'] ?> Pengguna</span>
                <span class="badge badge-success"><?= (int)$acc_summary['active'] ?> Akun Aktif</span>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($show_sales): ?>
<!-- ═══════════════════════════════════════════════════════════════════
     SECTION 1: MONITORING MELALUI GRAFIK (VISUAL SALES & DISTRIBUTION)
     ═══════════════════════════════════════════════════════════════════ -->
<section aria-label="Monitoring Melalui Grafik">

    <!-- Filter -->
    <div class="adm-card adm-filter-card">
        <div class="adm-card-header">
            <div>
                <h3>Monitoring Melalui Grafik: Tren Penjualan &amp; Sebaran Titik</h3>
                <div class="adm-card-sub">Visualisasi grafis performa omzet harian, distribusi kasir outlet ritel, dan mesin otomatis vending.</div>
            </div>
            <!-- Rentang cepat (parameter filter lain tetap dibawa) -->
            <nav class="adm-period-seg" aria-label="Pilih rentang cepat">
                <?php
                $presetLinks = ['today' => 'Hari Ini', '7d' => '7 Hari', '14d' => '14 Hari', '30d' => '30 Hari', 'month' => 'Bulan Ini'];
                foreach ($presetLinks as $pKey => $pText):
                    $isActive = $active_preset === $pKey
                        || ($pKey === '14d' && empty($active_preset) && empty($_GET['date_from']));
                ?>
                <a href="<?= $makeUrl(['preset' => $pKey, 'date_from' => '', 'date_to' => '']) ?>" class="adm-period-btn<?= $isActive ? ' is-active' : '' ?>"<?= $isActive ? ' aria-current="true"' : '' ?>><?= $pText ?></a>
                <?php endforeach; ?>
            </nav>
        </div>

        <!-- Custom Parameter Filter Form (Preserves other section filters) -->
        <form method="GET" action="admin.php" class="adm-filter-form">
            <input type="hidden" name="tab" value="dashboard">
            <input type="hidden" name="exp_status" value="<?= htmlspecialchars($exp_active_filter) ?>">
            <input type="hidden" name="vmo_loc_type" value="<?= htmlspecialchars($vmo_loc_type) ?>">
            <input type="hidden" name="vmo_loc_id" value="<?= htmlspecialchars((string)$vmo_loc_id) ?>">

            <div class="adm-filter-group">
                <label for="filter_date_from">Dari</label>
                <input type="date" id="filter_date_from" name="date_from" class="adm-filter-input"
                       value="<?= htmlspecialchars($s_filt['date_from'] ?? '') ?>">
            </div>

            <div class="adm-filter-group">
                <label for="filter_date_to">Sampai</label>
                <input type="date" id="filter_date_to" name="date_to" class="adm-filter-input"
                       value="<?= htmlspecialchars($s_filt['date_to'] ?? '') ?>">
            </div>

            <div class="adm-filter-group">
                <label for="filter_loc_type">Jenis titik</label>
                <select id="filter_loc_type" name="location_type" class="adm-filter-input">
                    <option value="all" <?= ($s_filt['location_type'] ?? 'all') === 'all' ? 'selected' : '' ?>>Semua Titik (Outlet & VM)</option>
                    <option value="outlet" <?= ($s_filt['location_type'] ?? '') === 'outlet' ? 'selected' : '' ?>>Khusus Kasir Outlet (<?= $lc_outlet ?> Titik)</option>
                    <option value="vm" <?= ($s_filt['location_type'] ?? '') === 'vm' ? 'selected' : '' ?>>Khusus Vending Machine (<?= $lc_vm ?> Titik)</option>
                </select>
            </div>

            <div class="adm-filter-group">
                <label for="filter_loc_id">Titik</label>
                <select id="filter_loc_id" name="location_id" class="adm-filter-input">
                    <option value="0">Semua titik</option>
                    <optgroup label="Outlet Ritel Kasir">
                        <?php foreach ($s_all_loc as $loc): if ($loc['type'] === 'outlet'): ?>
                            <option value="<?= (int)$loc['id'] ?>" <?= ((int)($s_filt['location_id'] ?? 0) === (int)$loc['id']) ? 'selected' : '' ?>>
                                [<?= htmlspecialchars($loc['code']) ?>] <?= htmlspecialchars($loc['name']) ?>
                            </option>
                        <?php endif; endforeach; ?>
                    </optgroup>
                    <optgroup label="Vending Machine (VM)">
                        <?php foreach ($s_all_loc as $loc): if ($loc['type'] === 'vm'): ?>
                            <option value="<?= (int)$loc['id'] ?>" <?= ((int)($s_filt['location_id'] ?? 0) === (int)$loc['id']) ? 'selected' : '' ?>>
                                [<?= htmlspecialchars($loc['code']) ?>] <?= htmlspecialchars($loc['name']) ?>
                            </option>
                        <?php endif; endforeach; ?>
                    </optgroup>
                </select>
            </div>

            <div class="adm-filter-group">
                <label for="filter_pay_method">Pembayaran</label>
                <select id="filter_pay_method" name="payment_method" class="adm-filter-input">
                    <option value="all" <?= ($s_filt['payment_method'] ?? 'all') === 'all' ? 'selected' : '' ?>>Semua (Tunai & QRIS)</option>
                    <option value="qris" <?= ($s_filt['payment_method'] ?? '') === 'qris' ? 'selected' : '' ?>>QRIS (Non-Tunai)</option>
                    <option value="tunai" <?= ($s_filt['payment_method'] ?? '') === 'tunai' ? 'selected' : '' ?>>Tunai (Cash Fisik)</option>
                </select>
            </div>

            <div class="adm-filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">
                    <?= render_icon('search', '', 14) ?>
                    <span>Tampilkan</span>
                </button>
                <a href="admin.php?tab=dashboard" class="btn btn-outline btn-sm" title="Kembalikan ke filter default">
                    <?= render_icon('refresh', '', 14) ?>
                    <span>Reset</span>
                </a>
            </div>
        </form>
    </div>

    <!-- KPI penjualan sesuai filter -->
    <div class="adm-stat-grid" style="--adm-cols: 4;">
        <div class="adm-stat-card">
            <div class="adm-stat-icon is-blue"><?= render_icon('chart', '', 18) ?></div>
            <div class="adm-stat-text">
                <span class="adm-stat-label">Total Omzet Terfilter</span>
                <span class="adm-stat-val">Rp <?= number_format($total_omzet, 0, ',', '.') ?></span>
                <span class="adm-stat-sub">Outlet Rp <?= number_format((float)($s_sum['omzet_outlet'] ?? $total_omzet), 0, ',', '.') ?> · VM Rp <?= number_format((float)($s_sum['omzet_vm'] ?? 0), 0, ',', '.') ?></span>
                <span class="adm-stat-sub">Periode: <?= !empty($s_filt['date_from']) ? tanggal_id('d M', (int)strtotime($s_filt['date_from'])) : 'Awal' ?> – <?= !empty($s_filt['date_to']) ? tanggal_id('d M Y', (int)strtotime($s_filt['date_to'])) : 'Hari Ini' ?></span>
            </div>
        </div>

        <div class="adm-stat-card">
            <div class="adm-stat-icon is-green"><?= render_icon('package', '', 18) ?></div>
            <div class="adm-stat-text">
                <span class="adm-stat-label">Volume Terjual</span>
                <span class="adm-stat-val"><?= number_format($total_qty, 0, ',', '.') ?> <small>unit</small></span>
                <span class="adm-stat-sub">Rata-rata <?= $total_trx > 0 ? round($total_qty / $total_trx, 1) : 0 ?> item/transaksi</span>
            </div>
        </div>

        <div class="adm-stat-card">
            <div class="adm-stat-icon is-purple"><?= render_icon('cart', '', 18) ?></div>
            <div class="adm-stat-text">
                <span class="adm-stat-label">Total Checkout / Struk</span>
                <span class="adm-stat-val"><?= number_format($total_trx, 0, ',', '.') ?> <small>checkout</small></span>
                <span class="adm-stat-sub"><?= (int)($s_pay['qris']['trx'] ?? 0) ?> QRIS · <?= (int)($s_pay['tunai']['trx'] ?? 0) ?> Tunai</span>
            </div>
        </div>

        <div class="adm-stat-card">
            <div class="adm-stat-icon is-orange"><?= render_icon('tag', '', 18) ?></div>
            <div class="adm-stat-text">
                <span class="adm-stat-label">Average Order Value (AOV)</span>
                <span class="adm-stat-val">Rp <?= number_format($aov, 0, ',', '.') ?></span>
                <span class="adm-stat-sub adm-ellipsis" title="<?= htmlspecialchars($s_sum['top_location'] ?? '-') ?>">Top: <strong><?= htmlspecialchars($s_sum['top_location'] ?? '-') ?></strong></span>
            </div>
        </div>
    </div>

    <!-- ─── Grafik tren omzet & volume (gaya grafik garis gudang) ─── -->
    <div class="adm-card adm-row-gap">
        <div class="adm-card-header">
            <div>
                <h3>Grafik Tren Omzet Harian &amp; Fluktuasi Volume</h3>
                <div class="adm-card-sub">Lintasan kurva penjualan agregat dalam rentang tanggal terpilih. Hover titik grafik untuk rincian data.</div>
            </div>
            <div class="adm-chart-legend">
                <span><i style="background:#2563eb;"></i>Omzet (Rp)</span>
                <span><i style="background:#059669;"></i>Volume (Pcs)</span>
            </div>
        </div>

        <?php if (empty($s_trend)): ?>
            <div class="adm-empty">Tidak ada data penjualan pada rentang filter ini untuk digambarkan pada grafik.</div>
        <?php else:
            // Compute SVG Coordinates
            $chartWidth  = 900;
            $chartHeight = 240;
            $paddingLeft = 70;
            $paddingRight = 30;
            $paddingTop = 20;
            $paddingBottom = 40;
            $plotW = $chartWidth - $paddingLeft - $paddingRight;
            $plotH = $chartHeight - $paddingTop - $paddingBottom;
            $pointCount = count($s_trend);
            $stepX = $pointCount > 1 ? ($plotW / ($pointCount - 1)) : $plotW / 2;

            $ptsOmzet = [];
            $ptsQty   = [];
            $maxQtyChart = 1;
            foreach ($s_trend as $t) {
                if ($t['qty'] > $maxQtyChart) $maxQtyChart = $t['qty'];
            }

            foreach ($s_trend as $idx => $t) {
                $cx = $paddingLeft + ($idx * $stepX);
                // Omzet Y
                $omzetRatio = $maxDailyOmzet > 0 ? ($t['omzet'] / $maxDailyOmzet) : 0;
                $cyOmzet = $paddingTop + $plotH - ($omzetRatio * $plotH);
                $ptsOmzet[] = ['x' => $cx, 'y' => $cyOmzet, 'data' => $t];

                // Qty Y
                $qtyRatio = $maxQtyChart > 0 ? ($t['qty'] / $maxQtyChart) : 0;
                $cyQty = $paddingTop + $plotH - ($qtyRatio * $plotH);
                $ptsQty[] = ['x' => $cx, 'y' => $cyQty, 'data' => $t];
            }

            // Path Strings
            $pathOmzet = "";
            $pathQty   = "";
            foreach ($ptsOmzet as $i => $pt) {
                $cmd = ($i === 0) ? "M" : "L";
                $pathOmzet .= "$cmd {$pt['x']} {$pt['y']} ";
            }
            foreach ($ptsQty as $i => $pt) {
                $cmd = ($i === 0) ? "M" : "L";
                $pathQty .= "$cmd {$pt['x']} {$pt['y']} ";
            }
            $baseY  = $paddingTop + $plotH;
            $firstX = $ptsOmzet[0]['x'];
            $lastX  = end($ptsOmzet)['x'];
            $areaOmzet = $pathOmzet . " L $lastX $baseY L $firstX $baseY Z";
            $areaQty   = $pathQty . " L $lastX $baseY L $firstX $baseY Z";

            // Label sumbu X dijarangkan agar tidak bertumpuk (maks ±10 label); titik mengecil bila data rapat.
            $labelEvery = max(1, (int)ceil($pointCount / 10));
            $lastIdx    = $pointCount - 1;
            $dotR       = $pointCount > 16 ? 2.5 : 3.5;
        ?>
        <div class="adm-chart-wrap">
            <svg viewBox="0 0 <?= $chartWidth ?> <?= $chartHeight ?>" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Grafik tren omzet harian dan volume terjual">
                <defs>
                    <linearGradient id="admOmzetGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#2563eb" stop-opacity="0.18" />
                        <stop offset="100%" stop-color="#2563eb" stop-opacity="0" />
                    </linearGradient>
                    <linearGradient id="admQtyGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#059669" stop-opacity="0.18" />
                        <stop offset="100%" stop-color="#059669" stop-opacity="0" />
                    </linearGradient>
                </defs>

                <!-- Gridlines and Y-Scale -->
                <?php for ($g = 0; $g <= 4; $g++):
                    $gy = $paddingTop + ($g * ($plotH / 4));
                    $valY = $maxDailyOmzet * (1 - ($g / 4));
                ?>
                    <line class="adm-chart-grid" x1="<?= $paddingLeft ?>" y1="<?= $gy ?>" x2="<?= $chartWidth - $paddingRight ?>" y2="<?= $gy ?>" />
                    <text class="adm-chart-axis" x="<?= $paddingLeft - 10 ?>" y="<?= $gy + 4 ?>" text-anchor="end">
                        Rp <?= $valY >= 1000000 ? round($valY / 1000000, 1) . 'jt' : number_format($valY, 0, ',', '.') ?>
                    </text>
                <?php endfor; ?>

                <!-- Area fills -->
                <path d="<?= $areaQty ?>" fill="url(#admQtyGrad)" />
                <path d="<?= $areaOmzet ?>" fill="url(#admOmzetGrad)" />

                <!-- Lines -->
                <path d="<?= $pathQty ?>" fill="none" stroke="#059669" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                <path d="<?= $pathOmzet ?>" fill="none" stroke="#2563eb" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />

                <!-- Data Points & X-Labels -->
                <?php foreach ($ptsOmzet as $i => $pt):
                    $t = $pt['data'];
                ?>
                    <?php if ($i % $labelEvery === 0 || ($i === $lastIdx && $i % $labelEvery >= $labelEvery / 2)): ?>
                    <text class="adm-chart-axis" x="<?= $pt['x'] ?>" y="<?= $chartHeight - 12 ?>" text-anchor="middle">
                        <?= htmlspecialchars($t['tgl_label']) ?>
                    </text>
                    <?php endif; ?>

                    <g class="adm-chart-pt">
                        <title><?= htmlspecialchars($t['tgl_label']) ?>: Volume <?= (int)$t['qty'] ?> unit</title>
                        <circle class="adm-chart-hit" cx="<?= $ptsQty[$i]['x'] ?>" cy="<?= $ptsQty[$i]['y'] ?>" r="9" />
                        <circle cx="<?= $ptsQty[$i]['x'] ?>" cy="<?= $ptsQty[$i]['y'] ?>" r="<?= $dotR ?>" fill="#059669" />
                    </g>
                    <g class="adm-chart-pt">
                        <title><?= htmlspecialchars($t['tgl_label']) ?>: Rp <?= number_format($t['omzet'], 0, ',', '.') ?> (<?= (int)$t['qty'] ?> unit, <?= (int)$t['trx'] ?> trx)</title>
                        <circle class="adm-chart-hit" cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="9" />
                        <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="<?= $dotR ?>" fill="#2563eb" />
                    </g>
                <?php endforeach; ?>
            </svg>
        </div>
        <?php endif; ?>
    </div>

    <!-- ─── Baris: komparasi titik + komposisi pembayaran ─── -->
    <div class="adm-row-2">

        <!-- Komparasi performa per titik -->
        <div class="adm-card">
            <div class="adm-card-header">
                <h3>Komparasi Performa Titik Distribusi (Outlet &amp; VM)</h3>
                <span class="badge badge-neutral"><?= count($s_locs) ?> Titik Terpantau</span>
            </div>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Titik</th>
                            <th>Tipe</th>
                            <th class="num">Qty</th>
                            <th class="num">Omzet</th>
                            <th style="min-width: 130px;">Kontribusi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($s_locs)): ?>
                            <tr>
                                <td colspan="5" class="adm-table-empty">Tidak ada data transaksi penjualan pada kriteria filter ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($s_locs as $loc):
                                $isVm = ($loc['type'] === 'vm');
                                $share = (float)$loc['share'];
                                $hasSales = ($loc['qty'] > 0);
                            ?>
                            <tr>
                                <td>
                                    <div class="adm-loc-name">
                                        <span class="adm-dot<?= $hasSales ? ' is-on' : '' ?>" title="<?= $hasSales ? 'Status: Aktif Berjualan' : 'Status: Nir-Transaksi' ?>"></span>
                                        <span><?= htmlspecialchars($loc['name']) ?></span>
                                    </div>
                                    <div class="adm-loc-code"><?= htmlspecialchars($loc['code']) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $isVm ? 'badge-info' : 'badge-navy' ?>" style="font-size: 10.5px;">
                                        <?= $isVm ? 'Vending Machine' : 'Kasir Outlet' ?>
                                    </span>
                                </td>
                                <td class="num mono"><?= number_format($loc['qty'], 0, ',', '.') ?></td>
                                <td class="num mono strong">Rp <?= number_format($loc['omzet'], 0, ',', '.') ?></td>
                                <td>
                                    <div class="adm-share-head">
                                        <span class="mono strong"><?= $share ?>%</span>
                                        <span class="muted"><?= (int)$loc['trx'] ?> trx</span>
                                    </div>
                                    <div class="adm-bar" title="Pangsa Omzet: <?= $share ?>%">
                                        <div class="adm-bar-fill<?= $isVm ? ' is-vm' : '' ?>" style="width: <?= min(100, $share) ?>%;"></div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($s_locs)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="2">TOTAL KESELURUHAN</td>
                            <td class="num mono"><?= number_format($total_qty, 0, ',', '.') ?></td>
                            <td class="num mono is-brand">Rp <?= number_format($total_omzet, 0, ',', '.') ?></td>
                            <td>
                                <span class="mono">100.0%</span>
                                <span class="muted">(<?= number_format($total_trx) ?> Transaksi)</span>
                            </td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>

        <!-- Komposisi pembayaran Tunai / QRIS (donut, sektor terbesar menonjol) -->
        <div class="adm-card adm-pie-card">
            <div class="adm-pie-head">
                <h3>Komposisi Pembayaran</h3>
                <p>Tunai vs QRIS · omzet sesuai filter</p>
            </div>

            <?php if ($pay_sum_omzet > 0 && $pieSegments): ?>
            <div class="adm-pie-chart" id="admPie" data-active="<?= (int)$pieActiveIdx ?>">
                <svg viewBox="0 0 220 220" role="img" aria-label="Komposisi pembayaran: <?= htmlspecialchars(implode(', ', array_map(function ($s) use ($fmtRp, $fmtPct) { return $s['label'] . ' ' . $fmtRp($s['value']) . ' (' . $fmtPct($s['pct']) . '%)'; }, $pieSegments)), ENT_QUOTES, 'UTF-8') ?>">
                    <?php foreach ($pieSegments as $i => $seg): ?>
                        <path class="adm-pie-sector is-<?= $seg['key'] ?><?= $i === $pieActiveIdx ? ' is-active' : '' ?>"
                              d="<?= $i === $pieActiveIdx ? $seg['dActive'] : $seg['d'] ?>"
                              data-d="<?= $seg['d'] ?>" data-d-active="<?= $seg['dActive'] ?>"
                              data-label="<?= htmlspecialchars($seg['label'], ENT_QUOTES, 'UTF-8') ?>"
                              data-value="<?= htmlspecialchars($fmtRp($seg['value']), ENT_QUOTES, 'UTF-8') ?>"
                              data-pct="<?= $fmtPct($seg['pct']) ?>"
                              data-trx="<?= (int)$seg['trx'] ?>"
                              data-key="<?= $seg['key'] ?>"
                              tabindex="0"
                              aria-label="<?= htmlspecialchars($seg['label'] . ': ' . $fmtRp($seg['value']) . ', ' . $fmtPct($seg['pct']) . '%, ' . (int)$seg['trx'] . ' struk', ENT_QUOTES, 'UTF-8') ?>"></path>
                    <?php endforeach; ?>
                </svg>
                <div class="adm-pie-center" aria-hidden="true">
                    <strong><?= htmlspecialchars($fmtShortRp($pay_sum_omzet), ENT_QUOTES, 'UTF-8') ?></strong>
                    <span>total omzet</span>
                </div>
                <div class="adm-pie-tip" id="admPieTip" role="status" aria-live="polite" hidden>
                    <span class="adm-pie-tip-dot"></span>
                    <span class="adm-pie-tip-label"></span>
                    <span class="adm-pie-tip-value"></span>
                </div>
            </div>
            <?php else: ?>
            <div class="adm-pie-empty">
                <?= render_icon('cash', '', 22) ?>
                <span>Belum ada omzet Tunai atau QRIS pada filter ini.</span>
            </div>
            <?php endif; ?>

            <ul class="adm-pie-legend">
                <li>
                    <span class="adm-pie-swatch is-tunai"></span>
                    <span class="adm-pie-legend-name">Kasir Fisik / Tunai</span>
                    <span class="adm-pie-legend-val"><?= $fmtRp($pay_tunai_omzet) ?></span>
                    <span class="adm-pie-legend-meta"><?= $fmtPct($tunai_pct) ?>% · <?= (int)($s_pay['tunai']['trx'] ?? 0) ?> Struk</span>
                </li>
                <li>
                    <span class="adm-pie-swatch is-qris"></span>
                    <span class="adm-pie-legend-name">QRIS Dinamis</span>
                    <span class="adm-pie-legend-val"><?= $fmtRp($pay_qris_omzet) ?></span>
                    <span class="adm-pie-legend-meta"><?= $fmtPct($qris_pct) ?>% · <?= (int)($s_pay['qris']['trx'] ?? 0) ?> Struk</span>
                </li>
            </ul>

            <?php if ($pieLead): ?>
            <div class="adm-pie-foot">
                <div class="adm-pie-foot-main">
                    <?= htmlspecialchars($pieLead['label'], ENT_QUOTES, 'UTF-8') ?> menyumbang <?= $fmtPct($pieLead['pct']) ?>% omzet
                    <?= render_icon($pieLead['key'] === 'qris' ? 'qrcode' : 'cash', '', 15) ?>
                </div>
                <div class="adm-pie-foot-sub">Arahkan kursor ke grafik untuk melihat rinciannya</div>
            </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- ─── Baris: distribusi harian + top 5 SKU ─── -->
    <div class="adm-row-2 is-even">

        <div class="adm-card">
            <div class="adm-card-header">
                <h3>Distribusi Harian Per Titik</h3>
                <span class="badge badge-neutral"><?= count($s_trend) ?> Hari Rekam</span>
            </div>
            <?php if (empty($s_trend)): ?>
                <div class="adm-empty">Tidak ada riwayat penjualan pada rentang tanggal ini.</div>
            <?php else: ?>
                <div class="adm-trend-list">
                    <?php foreach ($s_trend as $t):
                        $pct = $maxDailyOmzet > 0 ? round(($t['omzet'] / $maxDailyOmzet) * 100) : 0;
                    ?>
                    <div class="adm-trend-item">
                        <div class="adm-trend-tgl"><?= htmlspecialchars($t['tgl_label']) ?></div>
                        <div class="adm-bar">
                            <div class="adm-bar-fill" style="width: <?= min(100, max(4, $pct)) ?>%;"></div>
                        </div>
                        <div class="adm-trend-stat">
                            <div>Rp <?= number_format($t['omzet'], 0, ',', '.') ?></div>
                            <div class="muted"><?= (int)$t['qty'] ?> item · <?= (int)$t['trx'] ?> trx</div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="adm-card">
            <div class="adm-card-header">
                <div>
                    <h3>Top 5 Produk Terlaris</h3>
                    <div class="adm-card-sub">Berdasarkan kuantitas terjual</div>
                </div>
            </div>
            <?php if (empty($s_top_sku)): ?>
                <div class="adm-empty">Belum ada data produk terjual.</div>
            <?php else: ?>
                <ol class="adm-sku-list">
                    <?php $rank = 1; foreach ($s_top_sku as $sku): ?>
                    <li>
                        <span class="adm-rank top-<?= $rank ?>"><?= $rank ?></span>
                        <span class="adm-sku-name" title="<?= htmlspecialchars($sku['nama_produk']) ?>"><?= htmlspecialchars($sku['nama_produk']) ?></span>
                        <span class="adm-sku-val">
                            <strong><?= number_format($sku['total_qty']) ?> unit</strong>
                            <small>Rp <?= number_format($sku['total_omzet'], 0, ',', '.') ?></small>
                        </span>
                    </li>
                    <?php $rank++; endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>

    </div>

</section>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════════════
     SECTION 2: MODUL OPERASIONAL & AKSES CEPAT (RINGKASAN EKSEKUTIF)
     Dipindahkan ke Sidebar: Monitoring Multi-Titik, FEFO, Retur, Akun
     ═══════════════════════════════════════════════════════════════════ -->
<?php if ($module_count > 0): ?>
<section class="adm-module-section" aria-label="Modul Operasional & Navigasi Cepat">
    <div class="adm-section-head">
        <div>
            <h3>Ringkasan Modul Operasional</h3>
            <div class="adm-card-sub">Rincian data operasional lengkap telah dipindahkan ke menu sidebar untuk menjaga dashboard tetap ringkas dan terfokus.</div>
        </div>
        <span class="badge badge-info"><?= $module_count ?> Modul Terintegrasi</span>
    </div>

    <div class="adm-module-grid" style="--adm-cols: <?= $module_count ?>;">

        <?php if ($show_stock): ?>
        <!-- CARD 1: Stok Multi-Titik (VM & Outlet) -->
        <div class="adm-card adm-module-card">
            <div class="adm-module-top">
                <div class="adm-module-icon" style="background:#2563eb;"><?= render_icon('monitoring', '', 18) ?></div>
                <div class="adm-module-title">
                    <strong>Stok Multi-Titik</strong>
                    <span><?= $lc_titik ?> Titik Lokasi Terintegrasi</span>
                </div>
                <span class="badge badge-primary">VM & Outlet</span>
            </div>
            <div class="adm-module-stats">
                <div><span>Total Qty Stok</span><strong><?= number_format($vmo_summary['total_qty'] ?? 0) ?></strong></div>
                <div><span>Total Titik</span><strong class="c-blue"><?= $lc_titik ?> Titik</strong></div>
            </div>
            <ul class="adm-module-list">
                <li><span>Kasir Outlet</span><strong><?= $lc_outlet ?> Titik</strong></li>
                <li><span>Vending Machine</span><strong><?= $lc_vm ?> Unit</strong></li>
                <li><span>Gudang Sentral</span><strong><?= $lc_warehouse ?> Pusat Distribusi</strong></li>
            </ul>
            <a href="admin.php?tab=monitoring" class="btn btn-outline btn-sm adm-module-cta">
                Buka Stok Multi-Titik <?= render_icon('chevron-right', '', 12) ?>
            </a>
        </div>

        <!-- CARD 2: Monitoring Kedaluwarsa & FEFO -->
        <div class="adm-card adm-module-card">
            <div class="adm-module-top">
                <div class="adm-module-icon" style="background:#dc2626;"><?= render_icon('warning', '', 18) ?></div>
                <div class="adm-module-title">
                    <strong>Kedaluwarsa &amp; FEFO</strong>
                    <span>First Expired, First Out</span>
                </div>
                <?php if ((int)$exp_kpi['expired'] > 0): ?>
                    <span class="badge badge-danger"><?= (int)$exp_kpi['expired'] ?> Expired</span>
                <?php elseif ((int)$exp_kpi['critical'] > 0): ?>
                    <span class="badge badge-warning"><?= (int)$exp_kpi['critical'] ?> Kritis</span>
                <?php else: ?>
                    <span class="badge badge-success">Stok Terkendali</span>
                <?php endif; ?>
            </div>
            <div class="adm-module-stats">
                <div><span>Batch Berisiko</span><strong class="c-red"><?= (int)$exp_kpi['expired'] + (int)$exp_kpi['critical'] ?> Batch</strong></div>
                <div><span>Batch Aman</span><strong class="c-green"><?= (int)$exp_kpi['safe'] ?> Batch</strong></div>
            </div>
            <ul class="adm-module-list">
                <li><span>Kritis (&lt; 30 Hari)</span><strong class="c-orange"><?= (int)$exp_kpi['critical'] ?> Lot Batch</strong></li>
                <li><span>Waspada (30–60 Hari)</span><strong class="c-amber"><?= (int)$exp_kpi['warning'] ?> Lot Batch</strong></li>
                <li><span>Qty Terindikasi</span><strong><?= number_format($exp_kpi['total_qty_at_risk']) ?> unit</strong></li>
            </ul>
            <a href="admin.php?tab=fefo" class="btn btn-outline btn-sm adm-module-cta">
                Buka Pengawasan FEFO <?= render_icon('chevron-right', '', 12) ?>
            </a>
        </div>
        <?php endif; ?>

        <?php if ($show_retur): ?>
        <!-- CARD 3: Monitoring Retur & Karantina (Read-Only) -->
        <div class="adm-card adm-module-card">
            <div class="adm-module-top">
                <div class="adm-module-icon" style="background:#ea580c;"><?= render_icon('retur', '', 18) ?></div>
                <div class="adm-module-title">
                    <strong>Retur</strong>
                    <span>Monitoring Khusus Admin</span>
                </div>
                <span class="badge badge-warning">Read-Only</span>
            </div>
            <div class="adm-module-stats">
                <div><span>BAST Retur</span><strong><?= (int)$retur_summary['total_docs'] ?> Dok</strong></div>
                <div><span>Total Unit</span><strong class="c-amber"><?= number_format($retur_summary['total_qty']) ?> Unit</strong></div>
            </div>
            <ul class="adm-module-list">
                <li><span>Karantina Rusak</span><strong><?= (int)$retur_summary['karantina_damaged'] ?> unit</strong></li>
                <li><span>Karantina Expired</span><strong><?= (int)$retur_summary['karantina_expired'] ?> unit</strong></li>
                <li><span>Potensi Kerugian</span><strong class="c-red">Rp <?= number_format($retur_summary['total_loss'], 0, ',', '.') ?></strong></li>
            </ul>
            <a href="admin.php?tab=retur" class="btn btn-outline btn-sm adm-module-cta">
                Buka Monitoring Retur <?= render_icon('chevron-right', '', 12) ?>
            </a>
        </div>
        <?php endif; ?>

        <?php if ($show_account): ?>
        <!-- CARD 4: Manajemen Pengguna & Hak Akses -->
        <div class="adm-card adm-module-card">
            <div class="adm-module-top">
                <div class="adm-module-icon" style="background:#7c3aed;"><?= render_icon('users', '', 18) ?></div>
                <div class="adm-module-title">
                    <strong>Manajemen Akun</strong>
                    <span>Kontrol Hak Akses RBAC</span>
                </div>
                <span class="badge badge-success"><?= (int)$acc_summary['active'] ?> Aktif</span>
            </div>
            <div class="adm-module-stats">
                <div><span>Total Akun</span><strong><?= (int)$acc_summary['total'] ?> User</strong></div>
                <div><span>Super Admin</span><strong class="c-purple"><?= (int)($acc_summary['roles']['super_admin'] ?? 0) ?> Akun</strong></div>
            </div>
            <ul class="adm-module-list">
                <li><span>Staf Gudang</span><strong><?= (int)($acc_summary['roles']['staf_gudang'] ?? 0) ?> Akun</strong></li>
                <li><span>Kasir Outlet</span><strong><?= (int)($acc_summary['roles']['kasir'] ?? 0) ?> Akun</strong></li>
                <li><span>Manajer, Auditor, Direksi &amp; role lain</span><strong><?= (int)array_sum(array_diff_key($acc_summary['roles'], array_flip(['super_admin', 'staf_gudang', 'kasir']))) ?> Akun</strong></li>
                <li><span>Akun Terkunci</span><strong class="<?= $acc_locked > 0 ? 'c-red' : '' ?>"><?= $acc_locked ?> Akun</strong></li>
            </ul>
            <a href="admin.php?tab=users" class="btn btn-outline btn-sm adm-module-cta">
                Kelola Pengguna <?= render_icon('chevron-right', '', 12) ?>
            </a>
        </div>
        <?php endif; ?>

    </div>
</section>
<?php endif; ?>

</div><!-- /.adm-dash -->

<script>
// Donut pembayaran: sektor yang disorot/fokus menonjol keluar dan memunculkan tooltip.
(function () {
    const pie = document.getElementById('admPie');
    if (!pie) return;
    const sectors = Array.from(pie.querySelectorAll('.adm-pie-sector'));
    const tip = document.getElementById('admPieTip');
    const defaultIdx = parseInt(pie.dataset.active, 10) || 0;

    function activate(idx) {
        sectors.forEach((s, i) => {
            const on = i === idx;
            s.classList.toggle('is-active', on);
            s.setAttribute('d', on ? s.dataset.dActive : s.dataset.d);
        });
    }
    function showTip(s, evt) {
        tip.querySelector('.adm-pie-tip-dot').className = 'adm-pie-tip-dot is-' + s.dataset.key;
        tip.querySelector('.adm-pie-tip-label').textContent = s.dataset.label + ' · ' + s.dataset.trx + ' struk';
        tip.querySelector('.adm-pie-tip-value').textContent = s.dataset.value + ' · ' + s.dataset.pct + '%';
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

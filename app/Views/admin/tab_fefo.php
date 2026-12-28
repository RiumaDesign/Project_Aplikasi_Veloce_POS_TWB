<?php
/**
 * TAB MONITORING KEDALUWARSA & FEFO TRACKING — VELOCE POS ENTERPRISE
 * PT Taman Wisata Borobudur
 * Pengawasan Siklus Masa Simpan Lot Persediaan Minuman
 */
$exp_kpi     = $expired_stock['kpi'] ?? ['expired'=>0,'critical'=>0,'warning'=>0,'safe'=>0,'total_qty_at_risk'=>0];
$exp_batches = $expired_stock['batches'] ?? [];
$exp_active_filter = $_GET['exp_status'] ?? 'all';
$search_fefo = htmlspecialchars($_GET['search'] ?? '');

$makeUrl = function(array $newParams) {
    $merged = array_merge($_GET, $newParams);
    return 'admin.php?' . http_build_query($merged);
};
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Monitoring Kedaluwarsa &amp; FEFO Tracking</h1>
        <p>Pengawasan rotasi siklus masa simpan persediaan minuman berbasis First-Expired, First-Out.</p>
    </div>
    <div class="page-header-right">
        <button type="button" class="btn btn-outline btn-sm" onclick="exportPDF('tbl-fefo-full', 'monitoring_fefo_batches', 'Monitoring Kedaluwarsa & FEFO Tracking')" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('laporan', '', 14) ?>
            <span>Ekspor FEFO PDF</span>
        </button>
        <button type="button" class="btn btn-outline btn-sm" onclick="exportCSV('tbl-fefo-full', 'monitoring_fefo_batches')" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('laporan', '', 14) ?>
            <span>Ekspor FEFO CSV</span>
        </button>
        <button type="button" class="btn btn-outline btn-sm" onclick="location.reload()" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('refresh', '', 14) ?>
            <span>Refresh</span>
        </button>
    </div>
</div>

<!-- 5 FEFO Metric Summary Cards -->
<div class="fefo-summary-cards" style="margin-bottom: var(--space-3);">
    <div class="fefo-card" style="border-left: 3px solid #dc2626;">
        <span class="fefo-card-title">Sudah Kedaluwarsa</span>
        <span class="fefo-card-num" style="color: #dc2626;"><?= (int)$exp_kpi['expired'] ?> Batch</span>
    </div>
    <div class="fefo-card" style="border-left: 3px solid #ea580c;">
        <span class="fefo-card-title">Masa Kritis (&lt; 30 Hari)</span>
        <span class="fefo-card-num" style="color: #c2410c;"><?= (int)$exp_kpi['critical'] ?> Batch</span>
    </div>
    <div class="fefo-card" style="border-left: 3px solid #ca8a04;">
        <span class="fefo-card-title">Waspada (30–60 Hari)</span>
        <span class="fefo-card-num" style="color: #a16207;"><?= (int)$exp_kpi['warning'] ?> Batch</span>
    </div>
    <div class="fefo-card" style="border-left: 3px solid #16a34a;">
        <span class="fefo-card-title">Kondisi Aman (&gt; 60 Hari)</span>
        <span class="fefo-card-num" style="color: #15803d;"><?= (int)$exp_kpi['safe'] ?> Batch</span>
    </div>
    <div class="fefo-card" style="border-left: 3px solid #6366f1;">
        <span class="fefo-card-title">Qty Berisiko (&le; 30 Hari)</span>
        <span class="fefo-card-num" style="color: #4f46e5;"><?= number_format($exp_kpi['total_qty_at_risk']) ?> Pcs</span>
    </div>
</div>

<!-- Main FEFO Table Card -->
<div class="card">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px; justify-content: space-between;">
        <div style="display: flex; align-items: center; gap: 8px;">
            <span class="nav-icon" style="color: #dc2626;"><?= render_icon('warning', '', 18) ?></span>
            <div>
                <h3 style="margin: 0; font-size: 14px; font-weight: 600;">Daftar Lot Batch Persediaan (FEFO Tracking)</h3>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 1px;">
                    Rincian sisa hari simpan, status resiko kedaluwarsa, dan tindakan operasional yang dianjurkan.
                </div>
            </div>
        </div>

    </div>

    <!-- Filter FEFO: satu baris, label di atas, tinggi 38px (pola sama dengan filter Laporan) -->
    <form method="GET" action="admin.php" class="lap-filter-body adm-filter-inline">
        <input type="hidden" name="tab" value="fefo">
        <input type="hidden" name="exp_status" value="<?= htmlspecialchars($exp_active_filter) ?>">
        <div class="lap-filter-field">
            <span class="lap-filter-label" id="fefo-status-label">Status kedaluwarsa</span>
            <div class="lap-filter-seg" role="group" aria-labelledby="fefo-status-label">
                <?php foreach (['all' => 'Semua', 'expired' => 'Expired (' . (int)$exp_kpi['expired'] . ')', 'critical' => '< 30 hari (' . (int)$exp_kpi['critical'] . ')', 'warning' => '30–60 hari (' . (int)$exp_kpi['warning'] . ')', 'safe' => 'Aman (' . (int)$exp_kpi['safe'] . ')'] as $stKey => $stLabel): ?>
                <a href="<?= htmlspecialchars($makeUrl(['exp_status' => $stKey])) ?>" class="lap-filter-seg-btn<?= $exp_active_filter === $stKey ? ' active' : '' ?>"<?= $exp_active_filter === $stKey ? ' aria-current="true"' : '' ?>><?= htmlspecialchars($stLabel) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="lap-filter-field">
            <label class="lap-filter-label" for="fefo-search">Cari</label>
            <input type="search" name="search" id="fefo-search" value="<?= $search_fefo ?>" placeholder="Produk, kode lot, atau vendor" class="filter-input lap-filter-wide">
        </div>
        <button type="submit" class="btn btn-primary btn-sm lap-filter-submit"><?= render_icon('search', '', 14) ?><span>Tampilkan</span></button>
        <?php if (!empty($search_fefo)): ?>
            <a href="admin.php?tab=fefo&amp;exp_status=<?= urlencode($exp_active_filter) ?>" class="btn btn-outline btn-sm lap-filter-submit">Reset</a>
        <?php endif; ?>
        <span class="lap-filter-count"><?= count($exp_batches) ?> batch ditemukan</span>
    </form>

    <!-- Table of Expired Batches -->
    <div class="table-wrap">
        <table class="data-table m-cards" id="tbl-fefo-full" data-m-title="2">
            <thead>
                <tr>
                    <th>Kode lot</th>
                    <th>Produk</th>
                    <th>Sumber gudang</th>
                    <th>Vendor</th>
                    <th>Tanggal expired</th>
                    <th>Sisa hari</th>
                    <th class="numeric">Stok</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exp_batches)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; padding: 32px; color: var(--text-muted);">
                            Tidak ada lot persediaan yang cocok dengan kriteria filter masa kedaluwarsa.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($exp_batches as $b):
                        // Pencarian (produk, kode lot, vendor) sudah difilter di SQL getExpiredStockMonitoring
                        $dl = (int)$b['days_left'];
                        $badgeClass = ($dl < 0) ? 'badge-expired' : (($dl <= 30) ? 'badge-fefo-crit' : (($dl <= 60) ? 'badge-fefo-warn' : 'badge-fefo-safe'));
                        $countdownText = ($dl < 0) ? abs($dl) . ' hari LALU (EXPIRED)' : (($dl === 0) ? 'HARI INI (0 Hari)' : $dl . ' hari lagi');
                        $fefoTgl = fn($d) => !empty($d) && strtotime((string)$d) ? date('d/m/Y', strtotime((string)$d)) : '-';
                        $fefoDoc = [
                            'title' => 'Lot ' . ($b['batch_code'] ?? '-'),
                            'meta'  => [
                                ['Produk', $b['nama_produk']],
                                ['ID produk', $b['kode_produk']],
                                ['Vendor', $b['nama_vendor'] ?: '-'],
                                ['Sumber gudang', $b['sumber_stok'] === 'TUNAI' ? 'Gudang Reguler' : 'Gudang QRIS'],
                                ['Tanggal masuk', $fefoTgl($b['tanggal_masuk'] ?? null)],
                                ['Tanggal expired', $fefoTgl($b['tanggal_exp'] ?? null)],
                                ['Sisa hari', $countdownText],
                                ['Qty awal', number_format((float)($b['qty_awal'] ?? 0), 0, ',', '.') . ' pcs'],
                                ['Stok tersisa', number_format((float)$b['qty_tersedia'], 0, ',', '.') . ' pcs'],
                                ['Sudah keluar', number_format(max(0, (float)($b['qty_awal'] ?? 0) - (float)$b['qty_tersedia']), 0, ',', '.') . ' pcs'],
                            ],
                            'blocks' => [['Tindakan', $b['action_text'] ?? '']],
                        ];
                    ?>
                    <tr<?= adm_doc_attr($fefoDoc) ?>>
                        <td style="white-space: nowrap;">
                            <button type="button" class="lap-struk-open mono" aria-haspopup="dialog" title="Lihat rincian lot"><?= htmlspecialchars($b['batch_code'] ?? '') ?></button>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--text-primary);"><?= htmlspecialchars($b['nama_produk']) ?></div>
                            <div class="muted mono" style="font-size: 11px;"><?= htmlspecialchars($b['kode_produk']) ?></div>
                        </td>
                        <td>
                            <span class="badge <?= $b['sumber_stok'] === 'TUNAI' ? 'badge-navy' : 'badge-info' ?>" style="font-size: 10.5px; white-space: nowrap;">
                                <?= $b['sumber_stok'] === 'TUNAI' ? 'Gudang Reguler' : 'Gudang QRIS' ?>
                            </span>
                        </td>
                        <td style="font-size: 12px; color: var(--text-secondary);">
                            <?= htmlspecialchars($b['nama_vendor'] ?: '-') ?>
                        </td>
                        <td class="mono" style="font-weight: 600; font-size: 12px; white-space: nowrap;">
                            <?= htmlspecialchars($b['tanggal_exp'] ?? '-') ?>
                        </td>
                        <td>
                            <span class="badge <?= $badgeClass ?>" style="font-size: 11px; white-space: nowrap;">
                                <?= $countdownText ?>
                            </span>
                        </td>
                        <td class="numeric mono" style="font-weight: 700; font-size: 13px;">
                            <?= number_format($b['qty_tersedia']) ?> <span class="muted" style="font-weight:400; font-size:11px;">pcs</span>
                        </td>
                        <td>
                            <span style="font-size: 11.5px; font-weight: 500; color: <?= $dl < 0 ? '#dc2626' : ($dl <= 30 ? '#c2410c' : 'var(--text-secondary)') ?>;">
                                <?= htmlspecialchars($b['action_text']) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

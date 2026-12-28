<?php
/**
 * TAB MONITORING BARANG RETUR & KARANTINA — VELOCE POS ENTERPRISE
 * PT Taman Wisata Borobudur
 * Hak Akses: Read-Only Executive Audit (Eksekusi Fisik Berada di Staf Gudang)
 */
$retur_summary   = $retur_monitoring['summary'] ?? ['total_docs'=>0,'total_qty'=>0,'total_loss'=>0,'total_damaged'=>0,'total_expired'=>0,'karantina_damaged'=>0,'karantina_expired'=>0,'karantina_loss'=>0,'karantina_skus'=>0];
$retur_records   = $retur_monitoring['records'] ?? [];
$retur_karantina = $retur_monitoring['karantina_items'] ?? [];
$vmo_locations   = $vm_outlet_stock['locations'] ?? [];

$retur_type_filt = $_GET['retur_type'] ?? 'all';
$retur_loc_filt  = (int)($_GET['retur_loc_id'] ?? 0);
$retur_date_from = $_GET['retur_date_from'] ?? '';
$retur_date_to   = $_GET['retur_date_to'] ?? '';
$retur_search    = $_GET['retur_search'] ?? '';

// Status dokumen diambil dari kolom returns.status
$retur_status_map = [
    'pending'   => ['badge-warn',    'Menunggu'],
    'approved'  => ['badge-info',    'Disetujui'],
    'completed' => ['badge-success', 'Selesai'],
    'rejected'  => ['badge-danger',  'Ditolak'],
];

$makeUrl = function(array $newParams) {
    $merged = array_merge($_GET, $newParams);
    return 'admin.php?' . http_build_query($merged);
};
?>

<div class="page-header">
    <div class="page-header-left">
        <div style="display: flex; align-items: center; gap: 8px;">
            <h1>Monitoring retur</h1>
            <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; font-weight: 600; font-size: 11px;">
                Hanya lihat
            </span>
        </div>
        <p>Dokumen BAST retur barang rusak dan expired dari semua outlet dan VM.</p>
    </div>
    <div class="page-header-right">
        <button type="button" class="btn btn-outline btn-sm" onclick="exportPDF('tbl-retur-full', 'audit_retur_karantina', 'Monitoring retur')" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('laporan', '', 14) ?>
            <span>PDF</span>
        </button>
        <button type="button" class="btn btn-outline btn-sm" onclick="exportCSV('tbl-retur-full', 'audit_retur_karantina')" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('laporan', '', 14) ?>
            <span>CSV</span>
        </button>
        <button type="button" class="btn btn-outline btn-sm" onclick="location.reload()" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('refresh', '', 14) ?>
            <span>Refresh</span>
        </button>
    </div>
</div>

<!-- 5 KPI Summary Cards -->
<div class="sales-kpi-grid" style="margin-bottom: var(--space-3); grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Dokumen BAST</span>
        <div class="sales-kpi-val" style="color:var(--brand-primary);">
            <?= (int)$retur_summary['total_docs'] ?> <span class="kpi-unit" style="font-size:13px;">dokumen</span>
        </div>
        <div class="sales-kpi-sub">
            <span>Arsip berita acara resmi</span>
        </div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Total retur</span>
        <div class="sales-kpi-val" style="color:var(--status-critical);">
            <?= number_format((float)($retur_summary['total_qty']), 0, ',', '.') ?> <span class="kpi-unit" style="font-size:13px;">pcs</span>
        </div>
        <div class="sales-kpi-sub">
            <span>Ditarik dari outlet dan VM</span>
        </div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Rusak</span>
        <div class="sales-kpi-val" style="color:var(--status-warning);">
            <?= number_format((float)($retur_summary['total_damaged']), 0, ',', '.') ?> <span class="kpi-unit" style="font-size:13px;">pcs</span>
        </div>
        <div class="sales-kpi-sub">
            <span>Penyok, sobek, cacat spiral</span>
        </div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Expired</span>
        <div class="sales-kpi-val" style="color:var(--status-critical);">
            <?= number_format((float)($retur_summary['total_expired']), 0, ',', '.') ?> <span class="kpi-unit" style="font-size:13px;">pcs</span>
        </div>
        <div class="sales-kpi-sub">
            <span>Melewati tanggal expired</span>
        </div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Nilai kerugian</span>
        <div class="sales-kpi-val" style="color:var(--text-primary);">
            Rp <?= number_format((float)($retur_summary['total_loss']), 0, ',', '.') ?>
        </div>
        <div class="sales-kpi-sub">
            <span>Potensi klaim ke vendor</span>
        </div>
    </div>
</div>

<!-- Notice Banner RBAC Policy -->
<div class="card" style="margin-bottom: var(--space-3); background-color: #f8fafc; border-left: 4px solid var(--brand-primary); padding: 12px 16px;">
    <div style="display: flex; align-items: flex-start; gap: 10px; font-size: 12.5px; color: var(--text-secondary);">
        <span style="color: var(--brand-primary); display: inline-flex; align-items: center; flex-shrink: 0; margin-top: 1px;">
            <?= render_icon('info', '', 18) ?>
        </span>
        <div>
            <strong style="color: var(--text-primary);">Hanya untuk dipantau.</strong> Penarikan barang, pengisian BAST, dan penyesuaian stok dilakukan oleh <strong>Staf Gudang</strong> di Portal Gudang.
        </div>
    </div>
</div>

<!-- Main Table Card: Riwayat Dokumen Retur BAST -->
<div class="card" style="margin-bottom: var(--space-4);">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px; justify-content: space-between;">
        <div style="display: flex; align-items: center; gap: 8px;">
            <span class="nav-icon" style="color: var(--status-warning);"><?= render_icon('retur', '', 18) ?></span>
            <div>
                <h3 style="margin: 0; font-size: 14px; font-weight: 600;">Riwayat BAST retur</h3>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 1px;">
                    Penarikan barang rusak dan expired dari outlet dan VM, terbaru di atas.
                </div>
            </div>
        </div>
        <span class="badge badge-neutral"><?= count($retur_records) ?> dokumen</span>
    </div>

    <!-- Filter retur: satu baris, label di atas, tinggi 38px (pola sama dengan filter Laporan) -->
    <form method="GET" action="admin.php" class="lap-filter-body adm-filter-inline">
        <input type="hidden" name="tab" value="retur">
        <div class="lap-filter-field">
            <label class="lap-filter-label" for="retur-type">Jenis retur</label>
            <select name="retur_type" id="retur-type" class="filter-select lap-filter-narrow">
                <option value="all" <?= $retur_type_filt==='all'?'selected':'' ?>>Semua jenis</option>
                <option value="rusak" <?= $retur_type_filt==='rusak'?'selected':'' ?>>Barang rusak</option>
                <option value="expired" <?= $retur_type_filt==='expired'?'selected':'' ?>>Kedaluwarsa</option>
                <option value="cacat_kemasan" <?= $retur_type_filt==='cacat_kemasan'?'selected':'' ?>>Cacat kemasan</option>
            </select>
        </div>
        <div class="lap-filter-field">
            <label class="lap-filter-label" for="retur-loc">Titik asal</label>
            <select name="retur_loc_id" id="retur-loc" class="filter-select">
                <option value="0">Semua titik</option>
                <?php foreach ($vmo_locations as $l): ?>
                    <option value="<?= (int)$l['id'] ?>" <?= $retur_loc_filt===(int)$l['id']?'selected':'' ?>><?= htmlspecialchars($l['code'] . ' · ' . $l['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="lap-filter-field">
            <label class="lap-filter-label" for="retur-from">Dari</label>
            <input type="date" name="retur_date_from" id="retur-from" value="<?= htmlspecialchars($retur_date_from) ?>" class="filter-input">
        </div>
        <div class="lap-filter-field">
            <label class="lap-filter-label" for="retur-to">Sampai</label>
            <input type="date" name="retur_date_to" id="retur-to" value="<?= htmlspecialchars($retur_date_to) ?>" class="filter-input">
        </div>
        <div class="lap-filter-field">
            <label class="lap-filter-label" for="retur-search">Cari</label>
            <input type="search" name="retur_search" id="retur-search" value="<?= htmlspecialchars($retur_search) ?>" placeholder="No. BAST, produk, alasan" class="filter-input">
        </div>
        <button type="submit" class="btn btn-primary btn-sm lap-filter-submit"><?= render_icon('search', '', 14) ?><span>Tampilkan</span></button>
        <?php if ($retur_type_filt !== 'all' || $retur_loc_filt > 0 || !empty($retur_date_from) || !empty($retur_date_to) || !empty($retur_search)): ?>
            <a href="admin.php?tab=retur" class="btn btn-outline btn-sm lap-filter-submit">Reset</a>
        <?php endif; ?>
    </form>

    <!-- Daftar BAST retur ringkas (tanpa geser ke samping). Tabel lengkap di bawahnya disembunyikan dan dipakai tombol Ekspor PDF/CSV. -->
    <?php $rtNum = fn($n) => number_format((float)$n, 0, ',', '.'); ?>
    <div class="rt-list">
        <?php if (empty($retur_records)): ?>
            <div class="vmo-empty">Belum ada catatan berita acara retur barang yang memenuhi kriteria filter.</div>
        <?php else: ?>
            <div class="rt-row rt-row-head" aria-hidden="true">
                <span>Dokumen</span><span>Produk</span><span>Asal titik</span><span>Alasan</span><span class="r">Qty</span>
            </div>
            <?php foreach ($retur_records as $ret):
                $retType = (string)($ret['return_type'] ?? '');
                $typeCls = $retType === 'cacat_kemasan' ? 'is-warn' : 'is-bad';
                [$retStatusBadge, $retStatusLabel] = $retur_status_map[$ret['status'] ?? ''] ?? ['badge-neutral', ($ret['status'] ?? '') !== '' ? ucfirst($ret['status']) : '-'];
                $retExp = !empty($ret['expired_date']) && $ret['expired_date'] !== '-' ? date('d/m/Y', strtotime($ret['expired_date'])) : '-';
                $retDoc = [
                    'title' => 'Retur ' . $ret['return_number'],
                    'meta'  => [
                        ['Tanggal retur', date('d/m/Y', strtotime($ret['return_date']))],
                        ['Titik asal', $ret['source_code'] . ' · ' . $ret['source_name']],
                        ['Jenis titik', ($ret['source_type'] ?? '') === 'vm' ? 'Vending machine' : 'Outlet'],
                        ['Produk', $ret['product_name']],
                        ['ID produk', $ret['product_code']],
                        ['Vendor', $ret['vendor'] ?: '-'],
                        ['Gudang', strtoupper((string)($ret['stock_type'] ?? '')) === 'QRIS' ? 'Gudang QRIS' : 'Gudang Reguler'],
                        ['Tanggal expired', $retExp],
                        ['Qty', $rtNum($ret['qty']) . ' pcs'],
                        ['Nilai kerugian', 'Rp ' . $rtNum($ret['subtotal_rugi'])],
                        ['Jenis retur', ucfirst(str_replace('_', ' ', $retType))],
                        ['Status dokumen', $retStatusLabel],
                        ['Petugas', $ret['created_by'] ?: '-'],
                    ],
                    'blocks' => [['Alasan', $ret['reason'] ?: '-']],
                ];
            ?>
            <div class="rt-row"<?= adm_doc_attr($retDoc) ?>>
                <div class="rt-doc">
                    <button type="button" class="lap-struk-open mono rt-no" aria-haspopup="dialog" title="Lihat rincian retur"><?= htmlspecialchars($ret['return_number']) ?></button>
                    <span class="vmo-muted"><?= date('d/m/Y', strtotime($ret['return_date'])) ?> · <?= htmlspecialchars($ret['created_by'] ?: '-') ?></span>
                </div>
                <div class="rt-prod">
                    <span class="vmo-strong"><?= htmlspecialchars($ret['product_name']) ?></span>
                    <span class="vmo-muted"><?= htmlspecialchars($ret['product_code']) ?> · exp <?= !empty($ret['expired_date']) && $ret['expired_date'] !== '-' ? date('d/m/Y', strtotime($ret['expired_date'])) : '-' ?></span>
                </div>
                <div class="rt-src">
                    <span><?= htmlspecialchars($ret['source_name']) ?></span>
                    <span class="vmo-muted"><?= htmlspecialchars($ret['source_code']) ?> · <?= ($ret['source_type'] ?? '') === 'vm' ? 'VM' : 'Outlet' ?></span>
                </div>
                <div class="rt-reason" title="<?= htmlspecialchars($ret['reason'] ?: '-') ?>"><?= htmlspecialchars($ret['reason'] ?: '-') ?></div>
                <div class="rt-amt">
                    <span class="rt-qty"><?= $rtNum($ret['qty']) ?> <span class="vmo-muted">pcs</span></span>
                    <span class="vmo-muted">Rp <?= $rtNum($ret['subtotal_rugi']) ?></span>
                    <span class="rt-tags">
                        <span class="rt-type <?= $typeCls ?>"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $retType))) ?></span>
                        <span class="badge <?= $retStatusBadge ?>" style="font-size: 10.5px;"><?= htmlspecialchars($retStatusLabel) ?></span>
                    </span>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Table of Retur Documents (Read-Only) -->
    <div class="table-wrap" hidden>
        <table class="data-table" id="tbl-retur-full">
            <thead>
                <tr>
                    <th>No. BAST</th>
                    <th>Tanggal retur</th>
                    <th>Titik asal</th>
                    <th>Produk</th>
                    <th>Tanggal expired</th>
                    <th class="numeric">Qty</th>
                    <th class="numeric">Nilai kerugian</th>
                    <th>Jenis retur</th>
                    <th>Alasan</th>
                    <th>Petugas</th>
                    <th style="text-align: center;">Status dokumen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($retur_records)): ?>
                    <tr>
                        <td colspan="11" style="text-align: center; padding: 36px; color: var(--text-muted);">
                            Belum ada catatan berita acara retur barang yang memenuhi kriteria filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($retur_records as $ret): 
                        $badgeRetType = 'badge-neutral';
                        if ($ret['return_type'] === 'rusak') $badgeRetType = 'badge-danger';
                        elseif ($ret['return_type'] === 'expired') $badgeRetType = 'badge-danger';
                        elseif ($ret['return_type'] === 'cacat_kemasan') $badgeRetType = 'badge-warn';
                    ?>
                    <tr>
                        <td class="mono" style="font-weight: 700; color: var(--brand-primary); font-size: 12px; white-space: nowrap;">
                            <?= htmlspecialchars($ret['return_number']) ?>
                        </td>
                        <td class="mono" style="font-size: 12px; white-space: nowrap;">
                            <?= date('d/m/Y', strtotime($ret['return_date'])) ?>
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 6px;">
                                <span class="location-type-pill <?= $ret['source_type'] === 'vm' ? 'vm' : 'outlet' ?>">
                                    <?= htmlspecialchars(strtoupper($ret['source_type'] ?? '')) ?>
                                </span>
                                <span style="font-weight: 600; color: var(--text-primary);"><?= htmlspecialchars($ret['source_name']) ?></span>
                            </div>
                            <div class="muted mono" style="font-size: 11px; padding-left: 36px;">
                                <?= htmlspecialchars($ret['source_code']) ?>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--text-primary);"><?= htmlspecialchars($ret['product_name']) ?></div>
                            <div class="muted" style="font-size: 11px;"><?= htmlspecialchars($ret['product_code']) ?> • <?= htmlspecialchars($ret['vendor'] ?: '-') ?></div>
                        </td>
                        <td class="mono" style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">
                            <?= htmlspecialchars($ret['expired_date'] ?? '-') ?>
                        </td>
                        <td class="numeric mono" style="font-weight: 700; font-size: 13px; color: var(--status-critical);">
                            <?= number_format((float)($ret['qty']), 0, ',', '.') ?> <span class="muted" style="font-size: 11px; font-weight: 400;">pcs</span>
                        </td>
                        <td class="numeric mono" style="font-size: 12px; font-weight: 600; color: var(--text-primary);">
                            Rp <?= number_format((float)($ret['subtotal_rugi']), 0, ',', '.') ?>
                        </td>
                        <td>
                            <span class="badge <?= $badgeRetType ?>" style="font-size: 10.5px; text-transform: capitalize; white-space: nowrap;">
                                <?= htmlspecialchars(str_replace('_', ' ', $ret['return_type'])) ?>
                            </span>
                        </td>
                        <td style="font-size: 11.5px; color: var(--text-secondary); max-width: 250px;">
                            <?= htmlspecialchars($ret['reason'] ?: '-') ?>
                        </td>
                        <td style="font-size: 11.5px; color: var(--text-primary); font-weight: 500;">
                            <?= htmlspecialchars($ret['created_by'] ?: '-') ?>
                        </td>
                        <td style="text-align: center;">
                            <?php [$retStatusBadge, $retStatusLabel] = $retur_status_map[$ret['status'] ?? ''] ?? ['badge-neutral', ($ret['status'] ?? '') !== '' ? ucfirst($ret['status']) : '-']; ?>
                            <span class="badge <?= $retStatusBadge ?>" style="font-size: 10.5px; white-space: nowrap;">
                                <?= htmlspecialchars($retStatusLabel) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Secondary Table Card: Inventaris Fisik Terkarantina di Gudang Sentral -->
<div class="card">
    <div class="card-header" style="justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 8px;">
            <span class="nav-icon" style="color: var(--brand-primary);"><?= render_icon('warehouse', '', 18) ?></span>
            <div>
                <h3 style="margin: 0; font-size: 14px; font-weight: 600;">Stok retur di Gudang Sentral</h3>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 1px;">
                    Barang rusak dan expired yang disimpan terpisah di Gudang Sentral dan tidak dijual lagi.
                </div>
            </div>
        </div>
        <div style="font-size: 12px; color: var(--text-muted);">
            Nilai kerugian: <strong style="color:var(--text-primary);">Rp <?= number_format((float)($retur_summary['karantina_loss']), 0, ',', '.') ?></strong>
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table m-cards" data-m-title="2">
            <thead>
                <tr>
                    <th>ID produk</th>
                    <th>Produk</th>
                    <th>Vendor</th>
                    <th class="numeric">Rusak</th>
                    <th class="numeric">Expired</th>
                    <th class="numeric">Retur</th>
                    <th class="numeric">Nilai kerugian</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($retur_karantina)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 28px; color: var(--text-muted);">
                            Tidak ada stok retur di Gudang Sentral.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($retur_karantina as $k): ?>
                    <tr>
                        <td class="mono muted">PRD-<?= str_pad((string)(int)$k['id'], 4, '0', STR_PAD_LEFT) ?></td>
                        <td style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($k['nama']) ?></td>
                        <td><?= htmlspecialchars($k['vendor'] ?: '-') ?></td>
                        <td class="numeric mono" style="color:var(--status-warning); font-weight:600;"><?= number_format((float)($k['stock_damaged']), 0, ',', '.') ?> pcs</td>
                        <td class="numeric mono" style="color:var(--status-critical); font-weight:600;"><?= number_format((float)($k['stock_expired']), 0, ',', '.') ?> pcs</td>
                        <td class="numeric mono" style="font-weight:700;"><?= number_format((float)($k['stock_damaged'] + $k['stock_expired']), 0, ',', '.') ?> pcs</td>
                        <td class="numeric mono" style="font-weight:600;">Rp <?= number_format((float)($k['total_val_rugi']), 0, ',', '.') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

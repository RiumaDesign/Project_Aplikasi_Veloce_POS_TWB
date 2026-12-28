<?php
/**
 * LAPORAN TAB — VELOCE POS ENTERPRISE
 * PT Taman Wisata Borobudur
 */
// Sub-tab sudah divalidasi terhadap izin di admin.php ($laporan_subtab_permissions); hanya data sub-tab aktif yang diambil.
$subtab  = $lap_subtab;
$dropins = $laporan_mutasi['dropin'] ?? [];
$dos     = $laporan_mutasi['do_list'] ?? [];
// Label & ikon sama dengan sub-menu Laporan di sidebar (admin.php $laporan_subtab_labels)
$lapTabs = $laporan_subtab_labels;
$lapRp  = static fn($v): string => 'Rp ' . number_format((float)$v, 0, ',', '.');
$lapNum = static fn($v): string => number_format((float)$v, 0, ',', '.');
$lapPct = static fn($v): string => number_format((float)$v, 1, ',', '.') . '%';
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Laporan</h1>
        <p>Rekapitulasi stok, mutasi logistik, penjualan, shift kasir, dan kinerja titik, lengkap dengan ekspor PDF dan CSV.</p>
    </div>
    <?php if ($subtab === 'eksekutif'): ?>
    <div class="page-header-right">
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('print', '', 14) ?>
            <span>Cetak Ringkasan</span>
        </button>
    </div>
    <?php endif; ?>
</div>

<nav class="sub-tabs" id="laporan-tabs" aria-label="Jenis laporan" style="margin-bottom: var(--space-3);">
    <?php foreach ($lap_allowed as $key): [$label, $icon] = $lapTabs[$key]; ?>
    <a href="admin.php?tab=laporan&amp;subtab=<?= $key ?>" class="sub-tab <?= $subtab === $key ? 'active' : '' ?>" <?= $subtab === $key ? 'aria-current="page"' : '' ?> style="display:inline-flex;align-items:center;gap:6px;">
        <?= render_icon($icon, '', 14) ?>
        <span><?= htmlspecialchars($label) ?></span>
    </a>
    <?php endforeach; ?>
</nav>

<?php if ($subtab === 'stok'): ?>
<!-- ═══════════════════════════════════════════════════════════════════
     TAB 1: LAPORAN STOK INVENTARIS
     ═══════════════════════════════════════════════════════════════════ -->
<div id="laporan-stok-section">
    <div class="card">
        <div class="card-header">
            <h3>
                <?= render_icon('box', '', 16) ?>
                <span>Laporan Stok Inventaris Keseluruhan</span>
            </h3>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <button class="btn btn-outline btn-sm" onclick="exportPDF('tbl-laporan-stok','laporan_stok_twb','Laporan Stok Inventaris Keseluruhan')" style="display:inline-flex;align-items:center;gap:6px;">
                    <?= render_icon('laporan', '', 14) ?>
                    <span>Ekspor PDF</span>
                </button>
                <button class="btn btn-outline btn-sm" onclick="exportCSV('tbl-laporan-stok','laporan_stok_twb')" style="display:inline-flex;align-items:center;gap:6px;">
                    <?= render_icon('laporan', '', 14) ?>
                    <span>Ekspor CSV</span>
                </button>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data-table m-cards" id="tbl-laporan-stok" data-m-title="3" data-m-hide="1">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>ID produk</th>
                        <th>Produk</th>
                        <th>Sub kategori</th>
                        <th class="numeric">Stok tunai</th>
                        <th class="numeric">Stok QRIS</th>
                        <th class="numeric">Total stok</th>
                        <th>Harga jual</th>
                        <th class="numeric">Nilai stok</th>
                        <th>Expired terdekat</th>
                        <th style="text-align:center;">Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($laporan_stok)): ?>
                    <tr>
                        <td colspan="11" style="text-align:center;padding:40px;color:var(--text-muted)">
                            Tidak ada data produk aktif dalam katalog.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php 
                    $total_nilai = 0;
                    $total_tunai_all = 0;
                    $total_qris_all  = 0;
                    foreach ($laporan_stok as $i => $row):
                        $total = $row['stok_tunai'] + $row['stok_qris'];
                        $nilai = $row['nilai_stok'];
                        $total_nilai     += $nilai;
                        $total_tunai_all += $row['stok_tunai'];
                        $total_qris_all  += $row['stok_qris'];
                        // Ambang dari Pengaturan Sistem (stok_kritis_threshold / stok_menipis_threshold)
                        if ($total == 0)                                   { $badge='danger';  $status='Habis'; }
                        elseif ($total <= $stock_thresholds['kritis'])     { $badge='danger';  $status='Kritis'; }
                        elseif ($total <= $stock_thresholds['menipis'])    { $badge='warn';    $status='Menipis'; }
                        else                                               { $badge='success'; $status='Aman'; }
                        $exp_str = $row['nearest_exp'] ? date('d/m/Y', strtotime($row['nearest_exp'])) : '-';
                    ?>
                    <tr>
                        <td class="muted"><?= $i+1 ?></td>
                        <td class="mono"><?= htmlspecialchars($row['kode_produk']) ?></td>
                        <td style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($row['nama_produk']) ?></td>
                        <td class="muted"><?= htmlspecialchars($row['kategori'] ?? '-') ?></td>
                        <td class="numeric mono"><?= number_format($row['stok_tunai']) ?></td>
                        <td class="numeric mono"><?= number_format($row['stok_qris']) ?></td>
                        <td class="numeric mono" style="font-weight:700;"><?= number_format($total) ?></td>
                        <td>Rp <?= number_format($row['harga_tunai'], 0, ',', '.') ?></td>
                        <td class="numeric mono" style="font-weight:600;">Rp <?= number_format($nilai, 0, ',', '.') ?></td>
                        <td class="mono" style="font-size:12px;"><?= $exp_str ?></td>
                        <td style="text-align:center;"><span class="badge badge-<?= $badge ?>"><?= $status ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
                <?php if (!empty($laporan_stok)): ?>
                <tfoot>
                    <tr style="background:var(--bg-subtle);font-weight:700;border-top:2px solid var(--border-default);">
                        <td colspan="4" style="text-align:right;padding:12px 14px;">TOTAL KESELURUHAN</td>
                        <td class="numeric mono" style="padding:12px 14px;"><?= number_format($total_tunai_all) ?></td>
                        <td class="numeric mono" style="padding:12px 14px;"><?= number_format($total_qris_all) ?></td>
                        <td class="numeric mono" style="padding:12px 14px; color:var(--brand-primary);"><?= number_format($total_tunai_all + $total_qris_all) ?> pcs</td>
                        <td class="muted" style="text-align:center; padding:12px 14px;">-</td>
                        <td class="numeric mono" style="padding:12px 14px; color:var(--brand-primary);">Rp <?= number_format($total_nilai, 0, ',', '.') ?></td>
                        <td class="muted" style="text-align:center; padding:12px 14px;">-</td>
                        <td class="muted" style="text-align:center; padding:12px 14px;">-</td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
        <div class="card-footer" style="font-size: 11.5px; color: var(--text-muted);">
            Data sinkronisasi per <?= tanggal_id('d F Y, H:i') ?> WIB · <?= htmlspecialchars($company_profile['name']) ?>
            · Status: Kritis &le; <?= (int)$stock_thresholds['kritis'] ?> pcs, Menipis &le; <?= (int)$stock_thresholds['menipis'] ?> pcs
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($subtab === 'mutasi'): ?>
<!-- ═══════════════════════════════════════════════════════════════════
     TAB 2: LAPORAN MUTASI LOGISTIK (INBOUND & OUTBOUND)
     ═══════════════════════════════════════════════════════════════════ -->
<div id="laporan-mutasi-section">
    
    <!-- Filter periode: pola sama dengan filter Laporan lain (laporan_periode.php) -->
    <?php
        $mutFrom = (string)($_GET['date_from'] ?? date('Y-m-01'));
        $mutTo   = (string)($_GET['date_to'] ?? date('Y-m-d'));
        $mutPresets = [
            'Hari ini'   => [date('Y-m-d'), date('Y-m-d')],
            'Minggu ini' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d')],
            'Bulan ini'  => [date('Y-m-01'), date('Y-m-d')],
        ];
    ?>
    <div class="card lap-noprint lap-filter">
        <form method="GET" action="admin.php" class="card-body lap-filter-body">
            <input type="hidden" name="tab" value="laporan">
            <input type="hidden" name="subtab" value="mutasi">
            <div class="lap-filter-field lap-filter-presets">
                <span class="lap-filter-label" id="mut-periode-label">Periode</span>
                <div class="lap-filter-seg" role="group" aria-labelledby="mut-periode-label">
                    <?php foreach ($mutPresets as $pLabel => [$pFrom, $pTo]): $pOn = ($mutFrom === $pFrom && $mutTo === $pTo); ?>
                    <a href="admin.php?tab=laporan&amp;subtab=mutasi&amp;date_from=<?= $pFrom ?>&amp;date_to=<?= $pTo ?>" class="lap-filter-seg-btn<?= $pOn ? ' active' : '' ?>"<?= $pOn ? ' aria-current="true"' : '' ?>><?= $pLabel ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="mut-dari">Dari</label>
                <input type="date" id="mut-dari" name="date_from" class="filter-input" value="<?= htmlspecialchars($mutFrom) ?>" required>
            </div>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="mut-sampai">Sampai</label>
                <input type="date" id="mut-sampai" name="date_to" class="filter-input" value="<?= htmlspecialchars($mutTo) ?>" required>
            </div>
            <button type="submit" class="btn btn-primary btn-sm lap-filter-submit"><?= render_icon('search', '', 14) ?><span>Tampilkan</span></button>
        </form>
    </div>
    </div>

    <?php
        // Satu tampilan per kali (Barang masuk / Delivery order); daftar dibatasi 20 baris terbaru + "Tampilkan semua"
        $MUT_SHOW = 20;
        $mNum = fn($n) => number_format((float)$n, 0, ',', '.');
        $mTgl = fn($d) => !empty($d) ? tanggal_id('j M Y', (int)strtotime($d)) : '-';
        $diQty = array_sum(array_map(fn($r) => (int)$r['total_qty'], $dropins));
        $doQty = array_sum(array_map(fn($r) => (int)$r['qty'], $dos));
        $doStatus = ['received' => ['Diterima', 'badge-success'], 'sent' => ['Dikirim', 'badge-info'], 'pending' => ['Menunggu', 'badge-warn'], 'cancelled' => ['Dibatalkan', 'badge-danger']];
    ?>
    <div class="sales-kpi-grid" style="margin-bottom: var(--space-3);">
        <div class="sales-kpi-card"><span class="sales-kpi-label">Barang masuk</span><div class="sales-kpi-val"><?= $mNum(count($dropins)) ?> <span class="lap-unit">surat jalan</span></div><div class="sales-kpi-sub"><?= $mNum($diQty) ?> pcs masuk Gudang Sentral</div></div>
        <div class="sales-kpi-card"><span class="sales-kpi-label">Delivery order</span><div class="sales-kpi-val"><?= $mNum(count($dos)) ?> <span class="lap-unit">DO</span></div><div class="sales-kpi-sub"><?= $mNum($doQty) ?> pcs dikirim ke outlet & VM</div></div>
        <div class="sales-kpi-card"><span class="sales-kpi-label">Selisih masuk dan keluar</span><div class="sales-kpi-val"><?= ($diQty - $doQty) >= 0 ? '+' : '−' ?><?= $mNum(abs($diQty - $doQty)) ?> <span class="lap-unit">pcs</span></div><div class="sales-kpi-sub">Barang masuk dikurangi barang dikirim</div></div>
    </div>

    <div class="card lap-card lap-rincian" id="lapMutasi">
        <div class="card-header lap-rincian-head">
            <h3><?= render_icon('truck', '', 16) ?><span>Arus mutasi logistik</span></h3>
            <div class="lap-seg" role="tablist" aria-label="Pilih jenis mutasi">
                <button type="button" role="tab" class="lap-seg-btn" data-view="masuk" aria-selected="true">Barang masuk <span class="lap-seg-n"><?= count($dropins) ?></span></button>
                <button type="button" role="tab" class="lap-seg-btn" data-view="do" aria-selected="false">Delivery order <span class="lap-seg-n"><?= count($dos) ?></span></button>
            </div>
        </div>

        <div class="lap-view" data-view="masuk" role="tabpanel">
            <div class="lap-view-bar"><span class="lap-muted">Surat jalan barang masuk dari vendor, terbaru di atas.</span>
                <div class="lap-export">
                    <button class="btn btn-outline btn-sm" onclick="exportPDF('tbl-laporan-dropin','laporan_dropin_inbound','Barang Masuk ke Gudang Sentral')"><?= render_icon('laporan', '', 12) ?><span>PDF</span></button>
                    <button class="btn btn-outline btn-sm" onclick="exportCSV('tbl-laporan-dropin','laporan_dropin_inbound')"><?= render_icon('laporan', '', 12) ?><span>CSV</span></button>
                </div></div>
            <div class="table-wrap">
                <table class="data-table m-cards" id="tbl-laporan-dropin" data-m-title="1">
                    <thead><tr><th>No. surat jalan</th><th>Tanggal</th><th>Vendor</th><th>Gudang</th><th class="numeric">Produk</th><th class="numeric">Qty</th></tr></thead>
                    <tbody>
                    <?php if (empty($dropins)): ?>
                        <tr><td colspan="6" class="lap-empty">Tidak ada barang masuk pada periode ini.</td></tr>
                    <?php else: foreach ($dropins as $i => $di): ?>
                        <tr data-doc-jenis="masuk" data-doc-no="<?= htmlspecialchars($di['no_dokumen']) ?>"<?= $i >= $MUT_SHOW ? ' class="lap-mut-more" hidden' : '' ?>>
                            <td><button type="button" class="lap-struk-open mono" aria-haspopup="dialog" title="Lihat rincian surat jalan"><?= htmlspecialchars($di['no_dokumen']) ?></button></td>
                            <td><?= htmlspecialchars($mTgl($di['tanggal_masuk'])) ?></td>
                            <td><?= htmlspecialchars($di['nama_vendor'] ?: '-') ?></td>
                            <td><span class="vmo-lane <?= strtoupper($di['gudang']) === 'QRIS' ? 'is-qris' : 'is-tunai' ?>" style="margin-left:0"><?= strtoupper($di['gudang']) === 'QRIS' ? 'Gudang QRIS' : 'Gudang Reguler' ?></span></td>
                            <td class="numeric mono"><?= $mNum($di['total_item']) ?></td>
                            <td class="numeric mono" style="font-weight:700;"><?= $mNum($di['total_qty']) ?> pcs</td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                    <?php if ($dropins): ?>
                    <tfoot><tr class="lap-total"><td colspan="5">Total <?= count($dropins) > $MUT_SHOW ? '<button type="button" class="lap-link-btn" data-mut-all>Tampilkan semua (' . count($dropins) . ')</button>' : '' ?></td><td class="numeric mono"><?= $mNum($diQty) ?> pcs</td></tr></tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>

        <div class="lap-view" data-view="do" role="tabpanel" hidden>
            <div class="lap-view-bar"><span class="lap-muted">Surat jalan pengiriman ke outlet dan VM, terbaru di atas.</span>
                <div class="lap-export">
                    <button class="btn btn-outline btn-sm" onclick="exportPDF('tbl-laporan-do','laporan_delivery_order','Pengiriman Delivery Order (DO)')"><?= render_icon('laporan', '', 12) ?><span>PDF</span></button>
                    <button class="btn btn-outline btn-sm" onclick="exportCSV('tbl-laporan-do','laporan_delivery_order')"><?= render_icon('laporan', '', 12) ?><span>CSV</span></button>
                </div></div>
            <div class="table-wrap">
                <table class="data-table m-cards" id="tbl-laporan-do" data-m-title="1">
                    <thead><tr><th>No. DO</th><th>Tanggal</th><th>Tujuan</th><th>Status</th><th class="numeric">Produk</th><th class="numeric">Qty</th></tr></thead>
                    <tbody>
                    <?php if (empty($dos)): ?>
                        <tr><td colspan="6" class="lap-empty">Tidak ada delivery order pada periode ini.</td></tr>
                    <?php else: foreach ($dos as $i => $d): [$stL, $stC] = $doStatus[$d['status'] ?? ''] ?? [ucfirst((string)($d['status'] ?? '-')), 'badge-neutral']; ?>
                        <tr data-doc-jenis="do" data-doc-no="<?= htmlspecialchars($d['no_do']) ?>"<?= $i >= $MUT_SHOW ? ' class="lap-mut-more" hidden' : '' ?>>
                            <td><button type="button" class="lap-struk-open mono" aria-haspopup="dialog" title="Lihat rincian delivery order"><?= htmlspecialchars($d['no_do']) ?></button></td>
                            <td><?= htmlspecialchars($mTgl($d['tanggal_do'])) ?></td>
                            <td><?= htmlspecialchars(($d['tujuan_nama'] ?? '') !== '' ? $d['tujuan_nama'] : '-') ?> <span class="lap-muted mono"><?= htmlspecialchars($d['tujuan_kode'] ?? '') ?></span></td>
                            <td><span class="badge <?= $stC ?>"><?= htmlspecialchars($stL) ?></span></td>
                            <td class="numeric mono"><?= $mNum($d['items_n']) ?></td>
                            <td class="numeric mono" style="font-weight:700;"><?= $mNum($d['qty']) ?> pcs</td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                    <?php if ($dos): ?>
                    <tfoot><tr class="lap-total"><td colspan="5">Total <?= count($dos) > $MUT_SHOW ? '<button type="button" class="lap-link-btn" data-mut-all>Tampilkan semua (' . count($dos) . ')</button>' : '' ?></td><td class="numeric mono"><?= $mNum($doQty) ?> pcs</td></tr></tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
        <div class="card-footer lap-note">Klik baris untuk melihat rincian dokumen. Daftar menampilkan <?= $MUT_SHOW ?> dokumen terbaru per jenis; tekan "Tampilkan semua" untuk sisanya. Ekspor PDF/CSV selalu berisi semua dokumen.</div>
    </div>

    <script>
    (function () {
        const box = document.getElementById('lapMutasi');
        if (!box) return;
        const KEY = 'veloce_lap_mutasi_view';
        const btns = Array.from(box.querySelectorAll('.lap-seg-btn'));
        const views = Array.from(box.querySelectorAll('.lap-view'));
        function show(v) {
            if (!views.some(x => x.dataset.view === v)) v = 'masuk';
            btns.forEach(b => b.setAttribute('aria-selected', b.dataset.view === v ? 'true' : 'false'));
            views.forEach(x => { x.hidden = x.dataset.view !== v; });
            try { localStorage.setItem(KEY, v); } catch (e) { /* storage diblokir */ }
        }
        btns.forEach(b => b.addEventListener('click', () => show(b.dataset.view)));
        let start = 'masuk';
        try { start = localStorage.getItem(KEY) || 'masuk'; } catch (e) { /* storage diblokir */ }
        show(start);
        box.querySelectorAll('[data-mut-all]').forEach(btn => btn.addEventListener('click', function () {
            const rows = this.closest('table').querySelectorAll('.lap-mut-more');
            const open = rows.length && rows[0].hidden;
            rows.forEach(r => { r.hidden = !open; });
            this.textContent = open ? 'Tampilkan 20 terbaru' : 'Tampilkan semua (' + this.closest('table').tBodies[0].rows.length + ')';
        }));
    })();
    </script>

    <?php include __DIR__ . "/laporan_mutasi_detail.php"; ?>

</div>
<?php endif; ?>

<?php
// Laporan berbasis periode: filter bersama + isi per sub-tab
if (in_array($subtab, ['penjualan', 'struk', 'shift', 'kinerja', 'eksekutif'], true)) {
    include __DIR__ . '/laporan_periode.php';
    include __DIR__ . '/laporan_' . $subtab . '.php';
}
?>

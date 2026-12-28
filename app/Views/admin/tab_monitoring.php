<?php
/**
 * MONITORING STOK MULTI-TITIK — VELOCE POS ENTERPRISE
 * PT Taman Wisata Borobudur
 * Pemantauan multi per VM, per outlet, by date, IoT batch & informasi produk lengkap dengan tanggal expired
 */
// Sub-view sudah divalidasi terhadap izin di admin.php ($monitoring_subview_permissions)
$subview  = $mon_subview;
$canStock = can('stock.view');
$search  = htmlspecialchars($_GET['search'] ?? '');

$vmo_summary   = $vmo_data['summary'] ?? ['total_records'=>0,'total_qty'=>0,'total_urgent'=>0,'total_locations'=>0,'total_val_rugi'=>0];
$vmo_locations = $vmo_data['locations'] ?? [];
$vmo_items     = $vmo_data['items'] ?? [];

$vmo_loc_type  = $_GET['vmo_loc_type'] ?? 'all';
$vmo_loc_id    = (int)($_GET['vmo_loc_id'] ?? 0);
$vmo_date_from = $_GET['vmo_date_from'] ?? '';
$vmo_date_to   = $_GET['vmo_date_to'] ?? '';
$vmo_exp_status= $_GET['vmo_exp_status'] ?? 'all';
$vmo_search    = $_GET['vmo_search'] ?? '';

// Jumlah titik aktif dari tabel locations
$lc_outlet = (int)($location_counts['outlet'] ?? 0);
$lc_vm     = (int)($location_counts['vm'] ?? 0);
$lc_titik  = $lc_outlet + $lc_vm;

$vmo_outlets = array_filter($vmo_items, fn($r) => $r['location_type'] === 'outlet');
$vmo_vms     = array_filter($vmo_items, fn($r) => $r['location_type'] === 'vm');

$tot_tunai = 0;
$tot_qris  = 0;
$tot_nilai = 0;
foreach ($stok_data as $r) {
    $tot_tunai += (int)$r['stok_tunai'];
    $tot_qris  += (int)$r['stok_qris'];
    $tot_nilai += ((int)$r['stok_tunai'] + (int)$r['stok_qris']) * (float)$r['harga_tunai'];
}

$makeUrl = function(array $newParams) {
    $merged = array_merge($_GET, $newParams);
    return 'admin.php?' . http_build_query($merged);
};
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Stok multi-titik</h1>
        <p>Stok di Gudang Sentral, outlet kasir, dan vending machine, lengkap dengan lot dan tanggal kedaluwarsa.</p>
    </div>
    <div class="page-header-right">
        <?php if ($canStock): ?>
        <button type="button" class="btn btn-outline btn-sm" onclick="exportPDF('tbl-vmo-full', 'monitoring_stok_multi_titik', 'Monitoring Stok Multi-Titik')" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('laporan', '', 14) ?>
            <span>Ekspor PDF</span>
        </button>
        <button type="button" class="btn btn-outline btn-sm" onclick="exportCSV('tbl-vmo-full', 'monitoring_stok_multi_titik')" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('laporan', '', 14) ?>
            <span>Ekspor CSV</span>
        </button>
        <?php endif; ?>
        <button type="button" class="btn btn-outline btn-sm" onclick="location.reload()" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('refresh', '', 14) ?>
            <span>Refresh</span>
        </button>
    </div>
</div>

<!-- 4 Executive KPI Cards -->
<div class="sales-kpi-grid" style="margin-bottom: var(--space-3);">
    <?php if ($canStock): ?>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Total Persediaan Enterprise</span>
        <div class="sales-kpi-val" style="color:var(--brand-primary);">
            <?= number_format((float)($tot_tunai + $tot_qris), 0, ',', '.') ?> <span class="kpi-unit" style="font-size:13px;">pcs</span>
        </div>
        <div class="sales-kpi-sub">
            <span>Valuasi: Rp <?= number_format($tot_nilai, 0, ',', '.') ?></span>
        </div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Gudang Reguler</span>
        <div class="sales-kpi-val">
            <?= number_format((float)($tot_tunai), 0, ',', '.') ?> <span class="kpi-unit" style="font-size:13px;">pcs</span>
        </div>
        <div class="sales-kpi-sub">
            <span>Stok di Gudang Sentral untuk outlet &amp; VM bayar tunai</span>
        </div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Gudang QRIS</span>
        <div class="sales-kpi-val">
            <?= number_format((float)($tot_qris), 0, ',', '.') ?> <span class="kpi-unit" style="font-size:13px;">pcs</span>
        </div>
        <div class="sales-kpi-sub">
            <span>Stok di Gudang Sentral untuk VM bayar QRIS</span>
        </div>
    </div>
    <?php endif; ?>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Jaringan Titik Distribusi</span>
        <div class="sales-kpi-val">
            <?= $lc_titik ?> <span class="kpi-unit" style="font-size:13px;">titik</span>
        </div>
        <div class="sales-kpi-sub">
            <span><?= $lc_outlet ?> Kasir Outlet · <?= $lc_vm ?> Vending Machine</span>
        </div>
    </div>
</div>

<!-- View Switcher Subtabs -->
<div class="sub-tabs" id="monitoring-subtabs" style="margin-bottom: var(--space-3);">
    <?php if ($canStock): ?>
    <a href="#" class="sub-tab <?= $subview==='multi'?'active':'' ?>" onclick="switchMonitoringView('multi', this); return false;" style="display:inline-flex;align-items:center;gap:6px;">
        <?= render_icon('monitoring', '', 14) ?>
        <span>Monitoring Multi-Titik Terpadu (<?= $lc_titik ?> Titik)</span>
    </a>
    <a href="#" class="sub-tab <?= $subview==='global'?'active':'' ?>" onclick="switchMonitoringView('global', this); return false;" style="display:inline-flex;align-items:center;gap:6px;">
        <?= render_icon('box', '', 14) ?>
        <span>Katalog Persediaan Terpadu (<?= count($stok_data) ?> SKU)</span>
    </a>
    <?php endif; ?>
    <?php if (can('outlet.view')): ?>
    <a href="#" class="sub-tab <?= $subview==='outlet'?'active':'' ?>" onclick="switchMonitoringView('outlet', this); return false;" style="display:inline-flex;align-items:center;gap:6px;">
        <?= render_icon('user', '', 14) ?>
        <span>Stok Kasir Outlet (<?= count($vmo_outlets) ?> Lot)</span>
    </a>
    <?php endif; ?>
    <?php if (can('vm.view')): ?>
    <a href="#" class="sub-tab <?= $subview==='vm'?'active':'' ?>" onclick="switchMonitoringView('vm', this); return false;" style="display:inline-flex;align-items:center;gap:6px;">
        <?= render_icon('chart', '', 14) ?>
        <span>Stok Vending Machine (<?= count($vmo_vms) ?> Lot)</span>
    </a>
    <?php endif; ?>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     VIEW 1: MONITORING MULTI-TITIK TERPADU (BY DATE, PER VM/OUTLET, BATCH & EXP)
     ═══════════════════════════════════════════════════════════════════ -->
<?php if ($canStock): ?>
<div id="view-multi" style="<?= $subview==='multi'?'':'display:none;' ?>">
    <div class="card" style="margin-bottom: var(--space-4);">
        <div class="card-header" style="flex-wrap: wrap; gap: 12px; justify-content: space-between;">
            <div>
                <h3 style="margin: 0; font-size: 14px; font-weight: 600;">Stok per titik</h3>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 1px;">
                    Klik titik untuk melihat lot, tanggal kedaluwarsa, dan nilai stoknya. Titik yang perlu perhatian terbuka otomatis.
                </div>
            </div>

            <!-- Summary Badges -->
            <div style="display: flex; align-items: center; gap: 8px; font-size: 11.5px; flex-wrap: wrap;">
                <span class="badge badge-neutral"><?= (int)$vmo_summary['total_records'] ?> lot</span>
                <span class="badge badge-neutral" style="font-weight:700;"><?= number_format((float)$vmo_summary['total_qty'], 0, ',', '.') ?> pcs tersebar</span>
                <span class="badge badge-navy" style="font-weight:700;">Rp <?= number_format((float)$vmo_summary['total_val_rugi'], 0, ',', '.') ?> nilai stok</span>
                <?php if ($vmo_summary['total_urgent'] > 0): ?>
                    <span class="badge badge-danger" style="font-weight:700;"><?= (int)$vmo_summary['total_urgent'] ?> lot kritis/expired</span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filter stok multi-titik: satu baris, label di atas, tinggi 38px (pola sama dengan filter Laporan) -->
        <form method="GET" action="admin.php" class="lap-filter-body adm-filter-inline">
            <input type="hidden" name="tab" value="monitoring">
            <input type="hidden" name="subview" value="multi">
            <input type="hidden" name="vmo_loc_type" value="<?= htmlspecialchars($vmo_loc_type) ?>">
            <div class="lap-filter-field">
                <span class="lap-filter-label" id="vmo-titik-label">Jenis titik</span>
                <div class="lap-filter-seg" role="group" aria-labelledby="vmo-titik-label">
                    <a href="<?= $makeUrl(['vmo_loc_type' => 'all', 'vmo_loc_id' => 0, 'subview'=>'multi']) ?>" class="lap-filter-seg-btn<?= ($vmo_loc_type === 'all' && $vmo_loc_id === 0) ? ' active" aria-current="true' : '' ?>">Semua (<?= $lc_titik ?>)</a>
                    <a href="<?= $makeUrl(['vmo_loc_type' => 'outlet', 'vmo_loc_id' => 0, 'subview'=>'multi']) ?>" class="lap-filter-seg-btn<?= ($vmo_loc_type === 'outlet' && $vmo_loc_id === 0) ? ' active" aria-current="true' : '' ?>">Outlet (<?= $lc_outlet ?>)</a>
                    <a href="<?= $makeUrl(['vmo_loc_type' => 'vm', 'vmo_loc_id' => 0, 'subview'=>'multi']) ?>" class="lap-filter-seg-btn<?= ($vmo_loc_type === 'vm' && $vmo_loc_id === 0) ? ' active" aria-current="true' : '' ?>">VM (<?= $lc_vm ?>)</a>
                </div>
            </div>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="vmo-loc-id">Titik</label>
                <select name="vmo_loc_id" id="vmo-loc-id" class="filter-select" onchange="this.form.submit()">
                    <option value="0">Semua titik</option>
                    <optgroup label="Outlet kasir">
                        <?php foreach ($vmo_locations as $l): if ($l['type'] === 'outlet'): ?>
                            <option value="<?= (int)$l['id'] ?>" <?= $vmo_loc_id === (int)$l['id'] ? 'selected' : '' ?>><?= htmlspecialchars($l['code'] . ' · ' . $l['name']) ?></option>
                        <?php endif; endforeach; ?>
                    </optgroup>
                    <optgroup label="Vending machine">
                        <?php foreach ($vmo_locations as $l): if ($l['type'] === 'vm'): ?>
                            <option value="<?= (int)$l['id'] ?>" <?= $vmo_loc_id === (int)$l['id'] ? 'selected' : '' ?>><?= htmlspecialchars($l['code'] . ' · ' . $l['name']) ?></option>
                        <?php endif; endforeach; ?>
                    </optgroup>
                </select>
            </div>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="vmo-date-from">Exp dari</label>
                <input type="date" name="vmo_date_from" id="vmo-date-from" value="<?= htmlspecialchars($vmo_date_from) ?>" class="filter-input">
            </div>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="vmo-date-to">Exp sampai</label>
                <input type="date" name="vmo_date_to" id="vmo-date-to" value="<?= htmlspecialchars($vmo_date_to) ?>" class="filter-input">
            </div>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="vmo-exp-status">Kondisi FEFO</label>
                <select name="vmo_exp_status" id="vmo-exp-status" class="filter-select lap-filter-narrow">
                    <option value="all" <?= $vmo_exp_status==='all'?'selected':'' ?>>Semua kondisi</option>
                    <option value="urgent" <?= $vmo_exp_status==='urgent'?'selected':'' ?>>Kritis (&lt;30 hari)</option>
                    <option value="warning" <?= $vmo_exp_status==='warning'?'selected':'' ?>>Waspada (&lt;60 hari)</option>
                    <option value="expired" <?= $vmo_exp_status==='expired'?'selected':'' ?>>Expired saja</option>
                    <option value="safe" <?= $vmo_exp_status==='safe'?'selected':'' ?>>Aman (&gt;60 hari)</option>
                </select>
            </div>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="vmo-search">Cari</label>
                <input type="search" name="vmo_search" id="vmo-search" value="<?= htmlspecialchars($vmo_search) ?>" placeholder="Produk, SKU, atau lot" class="filter-input">
            </div>
            <button type="submit" class="btn btn-primary btn-sm lap-filter-submit"><?= render_icon('search', '', 14) ?><span>Tampilkan</span></button>
            <?php if (!empty($vmo_date_from) || !empty($vmo_date_to) || $vmo_exp_status !== 'all' || !empty($vmo_search) || $vmo_loc_id > 0 || $vmo_loc_type !== 'all'): ?>
                <a href="admin.php?tab=monitoring&amp;subview=multi" class="btn btn-outline btn-sm lap-filter-submit">Reset</a>
            <?php endif; ?>
        </form>


        <!-- Stok per titik: satu baris ringkas per titik yang bisa dibuka; isi berupa tabel padat satu baris per lot -->
        <?php
            $thr = ['kritis' => 3, 'menipis' => 10];
            try { if (isset($adminCtrl)) $thr = $adminCtrl->getStockThresholds(); } catch (Throwable $e) { error_log('[monitoring] ambang stok: ' . $e->getMessage()); }
            $idNum  = fn($n) => number_format((float)$n, 0, ',', '.');
            $idDate = fn($d) => !empty($d) ? date('d/m/Y', strtotime($d)) : '-';
            // Urutan status: makin kecil makin mendesak
            $rank  = ['kritis' => 0, 'menipis' => 1, 'waspada' => 2, 'aman' => 3];
            $label = ['kritis' => 'Kritis', 'menipis' => 'Menipis', 'waspada' => 'Waspada', 'aman' => 'Aman'];
            $vmoGroups = [];
            foreach ($vmo_items as $it) {
                $key = $it['location_code'] ?? $it['location_name'];
                if (!isset($vmoGroups[$key])) {
                    $vmoGroups[$key] = ['name' => $it['location_name'], 'code' => $it['location_code'], 'is_vm' => $it['location_type'] === 'vm',
                                        'qty' => 0, 'value' => 0, 'rows' => [], 'state' => 'aman', 'reasons' => [], 'next_exp' => null, 'lanes' => []];
                }
                $dl  = $it['days_left'] !== null ? (int)$it['days_left'] : null;
                $qty = (int)$it['quantity'];
                // Status lot: kritis = kedaluwarsa maks 30 hari atau stok maks ambang kritis; menipis = stok maks ambang menipis; waspada = kedaluwarsa maks 60 hari
                $st = 'aman';
                if (($dl !== null && $dl <= 30) || $qty <= $thr['kritis']) $st = 'kritis'; // sama dengan Monitoring Gudang: stok maks ambang kritis = kritis
                elseif ($qty <= $thr['menipis']) $st = 'menipis';
                elseif ($dl !== null && $dl <= 60) $st = 'waspada';
                $it['_state'] = $st;
                if ($rank[$st] < $rank[$vmoGroups[$key]['state']]) $vmoGroups[$key]['state'] = $st;
                if ($st !== 'aman') $vmoGroups[$key]['reasons'][$st] = ($vmoGroups[$key]['reasons'][$st] ?? 0) + 1;
                if (!empty($it['expired_date']) && ($vmoGroups[$key]['next_exp'] === null || $it['expired_date'] < $vmoGroups[$key]['next_exp'])) {
                    $vmoGroups[$key]['next_exp'] = $it['expired_date'];
                }
                $vmoGroups[$key]['lanes'][strtolower((string)$it['stock_type']) === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler'] = true;
                $vmoGroups[$key]['qty']   += $qty;
                $vmoGroups[$key]['value'] += (float)($it['subtotal_value'] ?? 0);
                $vmoGroups[$key]['rows'][] = $it;
            }
            uasort($vmoGroups, fn($a, $b) => [$rank[$a['state']], $a['code']] <=> [$rank[$b['state']], $b['code']]);
            $stateCount = array_count_values(array_column($vmoGroups, 'state'));
            $reasonText = function (array $reasons) use ($label) {
                $parts = [];
                foreach ($reasons as $s => $n) $parts[] = $n . ' lot ' . strtolower($label[$s]);
                return $parts ? implode(', ', $parts) : 'Semua lot aman';
            };
        ?>
        <div class="vmo-acc" id="vmo-list">
            <?php if (empty($vmoGroups)): ?>
                <div class="vmo-empty">Tidak ada data persediaan fisik yang memenuhi kriteria filter terpilih.</div>
            <?php else: ?>
            <div class="vmo-acc-bar">
                <span class="vmo-acc-sum"><?= count($vmoGroups) ?> titik · <?= $idNum($vmo_summary['total_records']) ?> lot · <?= $idNum($vmo_summary['total_qty']) ?> pcs · Rp <?= $idNum($vmo_summary['total_val_rugi']) ?></span>
                <?php foreach (['kritis', 'menipis', 'waspada'] as $s): if (!empty($stateCount[$s])): ?>
                    <span class="vmo-pill is-<?= $s ?>"><?= $stateCount[$s] ?> titik <?= strtolower($label[$s]) ?></span>
                <?php endif; endforeach; ?>
                <span class="vmo-acc-actions">
                    <button type="button" class="btn btn-outline btn-sm" data-vmo-all="open">Buka semua</button>
                    <button type="button" class="btn btn-outline btn-sm" data-vmo-all="close">Tutup semua</button>
                </span>
            </div>

            <?php $gi = 0; foreach ($vmoGroups as $g): $gi++; $bodyId = 'vmo-g-' . $gi; $autoOpen = $g['state'] !== 'aman'; ?>
            <section class="vmo-grp is-<?= $g['state'] ?>" data-key="<?= htmlspecialchars($g['code']) ?>" data-auto="<?= $autoOpen ? '1' : '0' ?>">
                <button type="button" class="vmo-grp-head" aria-expanded="<?= $autoOpen ? 'true' : 'false' ?>" aria-controls="<?= $bodyId ?>">
                    <span class="vmo-chev" aria-hidden="true"><?= render_icon('chevron-right', '', 14) ?></span>
                    <span class="vmo-grp-name">
                        <strong><?= htmlspecialchars($g['name']) ?></strong>
                        <span class="vmo-muted"><?= htmlspecialchars($g['code']) ?> · <?= $g['is_vm'] ? 'VM' : 'Outlet' ?> · <?= htmlspecialchars(implode(' & ', array_keys($g['lanes']))) ?></span>
                    </span>
                    <span class="vmo-grp-cell vmo-muted"><?= count($g['rows']) ?> lot</span>
                    <span class="vmo-grp-cell"><strong><?= $idNum($g['qty']) ?></strong> pcs</span>
                    <span class="vmo-grp-cell vmo-muted vmo-hide-sm">Rp <?= $idNum($g['value']) ?></span>
                    <span class="vmo-grp-cell vmo-muted vmo-hide-sm">exp <?= $g['next_exp'] ? tanggal_id('j M Y', (int)strtotime($g['next_exp'])) : '-' ?></span>
                    <span class="vmo-pill is-<?= $g['state'] ?>" title="<?= htmlspecialchars($reasonText($g['reasons'])) ?>"><?= $label[$g['state']] ?></span>
                </button>
                <div class="vmo-grp-body" id="<?= $bodyId ?>"<?= $autoOpen ? '' : ' hidden' ?>>
                    <div class="vmo-tbl-wrap">
                        <table class="vmo-tbl">
                            <thead><tr><th>Produk</th><th>Kode lot</th><th>Expired</th><th class="r">Stok</th><th class="r vmo-hide-sm">Nilai</th></tr></thead>
                            <tbody>
                            <?php foreach ($g['rows'] as $it):
                                $dl = $it['days_left'] !== null ? (int)$it['days_left'] : null;
                                $isQris = strtolower((string)$it['stock_type']) === 'qris';
                                $expCls = $dl === null ? '' : ($dl <= 30 ? 'is-kritis' : ($dl <= 60 ? 'is-waspada' : ''));
                            ?>
                                <tr>
                                    <td><span class="vmo-strong"><?= htmlspecialchars($it['product_name']) ?></span><span class="vmo-muted vmo-sub"><?= htmlspecialchars($it['vendor'] ?: '-') ?></span></td>
                                    <td><span class="mono vmo-lot"><?= htmlspecialchars($it['batch_code'] ?? '-') ?></span><span class="vmo-lane <?= $isQris ? 'is-qris' : 'is-tunai' ?>"><?= $isQris ? 'QRIS' : 'Tunai' ?></span></td>
                                    <td><span class="mono<?= $expCls ? ' vmo-txt ' . $expCls : '' ?>"><?= $idDate($it['expired_date'] ?? null) ?></span><?php if ($dl !== null): ?><span class="vmo-muted vmo-sub"><?= $dl < 0 ? abs($dl) . ' hari lalu' : ($dl === 0 ? 'hari ini' : $dl . ' hari lagi') ?></span><?php endif; ?></td>
                                    <td class="r"><span class="vmo-qty<?= (int)$it['quantity'] <= $thr['kritis'] ? ' is-kritis' : ((int)$it['quantity'] <= $thr['menipis'] ? ' is-menipis' : '') ?>"><?= $idNum($it['quantity']) ?></span></td>
                                    <td class="r vmo-hide-sm mono"><?= $it['subtotal_value'] !== null ? 'Rp ' . $idNum($it['subtotal_value']) : '-' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <script>
        // Buka/tutup titik. Pilihan manual diingat per titik (localStorage); tanpa pilihan, titik yang perlu perhatian terbuka.
        (function () {
            const list = document.getElementById('vmo-list');
            if (!list) return;
            const KEY = 'veloce_admin_vmo_open';
            let saved = {};
            try { saved = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { saved = {}; }
            const save = () => { try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) { /* storage diblokir */ } };
            const groups = Array.from(list.querySelectorAll('.vmo-grp'));
            const setOpen = (grp, open) => {
                const btn = grp.querySelector('.vmo-grp-head');
                const body = grp.querySelector('.vmo-grp-body');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                body.hidden = !open;
                grp.classList.toggle('is-open', open);
            };
            groups.forEach(grp => {
                const k = grp.dataset.key;
                const open = Object.prototype.hasOwnProperty.call(saved, k) ? !!saved[k] : grp.dataset.auto === '1';
                setOpen(grp, open);
                grp.querySelector('.vmo-grp-head').addEventListener('click', () => {
                    const next = grp.querySelector('.vmo-grp-body').hidden;
                    setOpen(grp, next);
                    saved[k] = next;
                    save();
                });
            });
            list.querySelectorAll('[data-vmo-all]').forEach(b => b.addEventListener('click', () => {
                const open = b.dataset.vmoAll === 'open';
                groups.forEach(grp => { setOpen(grp, open); saved[grp.dataset.key] = open; });
                save();
            }));
        })();
        </script>

        <!-- Tabel datar khusus Ekspor PDF/CSV (tidak ditampilkan; tombol ekspor membaca tabel ini) -->
        <table id="tbl-vmo-full" class="vmo-export-table" hidden>
            <thead>
                <tr><th>Titik</th><th>Kode</th><th>Produk</th><th>ID produk</th><th>Vendor</th><th>Sumber gudang</th><th>Kode lot</th><th>Tanggal masuk</th><th>Tanggal expired</th><th>Sisa hari</th><th>Stok</th><th>Nilai stok</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php foreach ($vmo_items as $it): $dl = $it['days_left'] !== null ? (int)$it['days_left'] : null; ?>
                <tr>
                    <td><?= htmlspecialchars($it['location_name']) ?></td>
                    <td><?= htmlspecialchars($it['location_code']) ?></td>
                    <td><?= htmlspecialchars($it['product_name']) ?></td>
                    <td><?= htmlspecialchars($it['product_code']) ?></td>
                    <td><?= htmlspecialchars($it['vendor'] ?: '-') ?></td>
                    <td><?= strtolower((string)$it['stock_type']) === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler' ?></td>
                    <td><?= htmlspecialchars($it['batch_code'] ?? '-') ?></td>
                    <td><?= !empty($it['tanggal_masuk']) ? date('d/m/Y', strtotime($it['tanggal_masuk'])) : '-' ?></td>
                    <td><?= !empty($it['expired_date']) ? date('d/m/Y', strtotime($it['expired_date'])) : '-' ?></td>
                    <td><?= $dl === null ? '-' : $dl ?></td>
                    <td><?= (int)$it['quantity'] ?></td>
                    <td><?= $it['subtotal_value'] !== null ? 'Rp ' . number_format((float)($it['subtotal_value']), 0, ',', '.') : '-' ?></td>
                    <td><?= htmlspecialchars($it['status_exp']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════════════
     VIEW 2: KATALOG PERSEDIAAN TERPADU
     ═══════════════════════════════════════════════════════════════════ -->
<?php if ($canStock): ?>
<div id="view-global" style="<?= $subview==='global'?'':'display:none;' ?>">
    <form method="GET" action="admin.php" class="card lap-filter-body adm-filter-standalone">
        <input type="hidden" name="tab" value="monitoring">
        <input type="hidden" name="subview" value="global">
        <div class="lap-filter-field">
            <label class="lap-filter-label" for="input-search-stok">Cari produk</label>
            <input type="search" name="search" class="filter-input lap-filter-wide" placeholder="Nama produk atau SKU" value="<?= $search ?>" id="input-search-stok">
        </div>
        <button type="submit" class="btn btn-primary btn-sm lap-filter-submit"><?= render_icon('search', '', 14) ?><span>Tampilkan</span></button>
        <?php if ($search): ?>
            <a href="admin.php?tab=monitoring&amp;subview=global" class="btn btn-outline btn-sm lap-filter-submit">Reset</a>
        <?php endif; ?>
        <span class="lap-filter-count"><?= count($stok_data) ?> SKU terdaftar</span>
    </form>

    <div class="card">
        <div class="table-wrap">
            <table class="data-table m-cards" data-m-title="3" data-m-hide="1">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Kode</th>
                        <th>Produk</th>
                        <th>Kategori & vendor</th>
                        <th class="numeric">Gudang</th>
                        <th class="numeric">Outlet (<?= $lc_outlet ?>)</th>
                        <th class="numeric">VM (<?= $lc_vm ?>)</th>
                        <th class="numeric">Total stok</th>
                        <th>Harga jual</th>
                        <th>Lot terdekat</th>
                        <th style="text-align:center;">Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($stok_data)): ?>
                    <tr><td colspan="11" style="text-align:center; padding:32px; color:var(--text-muted);">Tidak ada data persediaan.</td></tr>
                <?php else: ?>
                    <?php foreach ($stok_data as $i => $row):
                        $tot   = (int)$row['total_stok'];
                        $min   = (int)$row['min_stock'];
                        $badge = 'success';
                        $status= 'Normal';
                        if ($tot === 0)         { $badge = 'danger';  $status = 'Habis'; }
                        elseif ($tot <= $min)   { $badge = 'danger';  $status = 'Kritis'; }
                        elseif ($tot <= $min*2) { $badge = 'warn';    $status = 'Menipis'; }

                        $exp_days  = $row['nearest_exp_days'];
                        $exp_badge = 'neutral';
                        $exp_str   = $row['nearest_exp'] ? date('d/m/Y', strtotime($row['nearest_exp'])) : '-';
                        if ($exp_days !== null) {
                            if ($exp_days < 0)       $exp_badge = 'danger';
                            elseif ($exp_days <= 14) $exp_badge = 'danger';
                            elseif ($exp_days <= 30) $exp_badge = 'warn';
                            else                     $exp_badge = 'success';
                        }
                    ?>
                    <tr>
                        <td class="muted"><?= $i+1 ?></td>
                        <td class="mono"><?= htmlspecialchars($row['kode']) ?></td>
                        <td>
                            <div style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($row['nama']) ?></div>
                            <div class="muted" style="font-size:11px;"><?= htmlspecialchars($row['vendor'] ?: '-') ?></div>
                        </td>
                        <td class="muted"><?= htmlspecialchars($row['kategori']) ?></td>
                        <td class="numeric mono"><?= number_format((float)($row['stok_gudang']), 0, ',', '.') ?></td>
                        <td class="numeric mono"><?= number_format((float)($row['stok_outlet']), 0, ',', '.') ?></td>
                        <td class="numeric mono"><?= number_format((float)($row['stok_vm']), 0, ',', '.') ?></td>
                        <td class="numeric mono" style="font-weight:700; color:var(--text-primary);"><?= number_format((float)($tot), 0, ',', '.') ?></td>
                        <td>Rp <?= number_format($row['harga_tunai'], 0, ',', '.') ?></td>
                        <td>
                            <?php if ($row['nearest_exp']): ?>
                                <span class="badge badge-<?= $exp_badge ?>"><?= $exp_str ?> (<?= $exp_days ?>h)</span>
                            <?php else: ?>
                                <span class="muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;"><span class="badge badge-<?= $badge ?>"><?= $status ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer" style="display:flex; justify-content:space-between; font-size:12px; color:var(--text-muted);">
            <div>Total Nilai Buku Persediaan: <strong>Rp <?= number_format($tot_nilai, 0, ',', '.') ?></strong></div>
            <div>Data sinkronisasi: <?= date('d/m/Y H:i:s') ?> WIB</div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════════════
     VIEW 3: STOK KASIR OUTLET
     ═══════════════════════════════════════════════════════════════════ -->
<?php if (can('outlet.view')): ?>
<div id="view-outlet" style="<?= $subview==='outlet'?'':'display:none;' ?>">
    <div class="card">
        <div class="card-header">
            <h3>
                <?= render_icon('user', '', 16) ?>
                <span>Sebaran Persediaan di <?= $lc_outlet ?> Kasir Outlet Ritel</span>
            </h3>
            <span class="badge badge-navy"><?= $lc_outlet ?> Titik Kasir</span>
        </div>
        <div class="table-wrap">
            <table class="data-table m-cards" data-m-title="2">
                <thead>
                    <tr>
                        <th>Titik</th>
                        <th>Produk</th>
                        <th>Sumber gudang</th>
                        <th>Kode lot</th>
                        <th>Tanggal expired</th>
                        <th>Sisa hari</th>
                        <th class="numeric">Stok</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($vmo_outlets)): ?>
                        <tr><td colspan="7" style="text-align:center; padding:28px; color:var(--text-muted);">Belum ada stok fisik di outlet kasir.</td></tr>
                    <?php else: ?>
                        <?php foreach ($vmo_outlets as $o):
                            $dl = $o['days_left'] !== null ? (int)$o['days_left'] : null;
                            $fefoPill = ($dl === null) ? 'badge-neutral' : (($dl < 0) ? 'badge-expired' : (($dl <= 30) ? 'badge-fefo-crit' : (($dl <= 60) ? 'badge-fefo-warn' : 'badge-fefo-safe')));
                        ?>
                        <tr>
                            <td>
                                <div style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($o['location_name']) ?></div>
                                <div class="muted mono" style="font-size:11px;"><?= htmlspecialchars($o['location_code']) ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($o['product_name']) ?></div>
                                <div class="muted mono" style="font-size:11px;"><?= htmlspecialchars($o['product_code']) ?></div>
                            </td>
                            <td><span class="badge <?= strtolower((string)$o['stock_type']) === 'qris' ? 'badge-info' : 'badge-navy' ?>" style="white-space:nowrap;"><?= strtolower((string)$o['stock_type']) === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler' ?></span></td>
                            <td class="mono" style="font-weight:700; color:var(--brand-primary);"><?= htmlspecialchars($o['batch_code'] ?? '-') ?></td>
                            <td class="mono"><?= htmlspecialchars($o['expired_date'] ?? '-') ?></td>
                            <td><span class="badge <?= $fefoPill ?>"><?= $dl === null ? 'Tidak ada data' : ($dl < 0 ? abs($dl).'h Lalu' : $dl.' hari') ?></span></td>
                            <td class="numeric mono" style="font-weight:700;"><?= number_format((float)($o['quantity']), 0, ',', '.') ?> pcs</td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════════════
     VIEW 4: STOK VENDING MACHINE
     ═══════════════════════════════════════════════════════════════════ -->
<?php if (can('vm.view')): ?>
<div id="view-vm" style="<?= $subview==='vm'?'':'display:none;' ?>">
    <div class="card">
        <div class="card-header">
            <h3>
                <?= render_icon('chart', '', 16) ?>
                <span>Sebaran Persediaan di <?= $lc_vm ?> Mesin Otomatis (Vending Machine)</span>
            </h3>
            <span class="badge badge-info"><?= $lc_vm ?> Mesin Tersebar</span>
        </div>
        <div class="table-wrap">
            <table class="data-table m-cards" data-m-title="2">
                <thead>
                    <tr>
                        <th>Titik</th>
                        <th>Produk</th>
                        <th>Sumber gudang</th>
                        <th>Kode lot</th>
                        <th>Tanggal expired</th>
                        <th>Sisa hari</th>
                        <th class="numeric">Stok</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($vmo_vms)): ?>
                        <tr><td colspan="7" style="text-align:center; padding:28px; color:var(--text-muted);">Belum ada stok fisik di vending machine.</td></tr>
                    <?php else: ?>
                        <?php foreach ($vmo_vms as $v):
                            $dl = $v['days_left'] !== null ? (int)$v['days_left'] : null;
                            $fefoPill = ($dl === null) ? 'badge-neutral' : (($dl < 0) ? 'badge-expired' : (($dl <= 30) ? 'badge-fefo-crit' : (($dl <= 60) ? 'badge-fefo-warn' : 'badge-fefo-safe')));
                        ?>
                        <tr>
                            <td>
                                <div style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($v['location_name']) ?></div>
                                <div class="muted mono" style="font-size:11px;"><?= htmlspecialchars($v['location_code']) ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($v['product_name']) ?></div>
                                <div class="muted mono" style="font-size:11px;"><?= htmlspecialchars($v['product_code']) ?></div>
                            </td>
                            <td><span class="badge <?= strtolower((string)$v['stock_type']) === 'qris' ? 'badge-info' : 'badge-navy' ?>" style="white-space:nowrap;"><?= strtolower((string)$v['stock_type']) === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler' ?></span></td>
                            <td class="mono" style="font-weight:700; color:var(--brand-primary);"><?= htmlspecialchars($v['batch_code'] ?? '-') ?></td>
                            <td class="mono"><?= htmlspecialchars($v['expired_date'] ?? '-') ?></td>
                            <td><span class="badge <?= $fefoPill ?>"><?= $dl === null ? 'Tidak ada data' : ($dl < 0 ? abs($dl).'h Lalu' : $dl.' hari') ?></span></td>
                            <td class="numeric mono" style="font-weight:700;"><?= number_format((float)($v['quantity']), 0, ',', '.') ?> pcs</td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
function switchMonitoringView(name, el) {
    document.querySelectorAll('#monitoring-subtabs .sub-tab').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
    // Sub-view tanpa izin tidak dirender, jadi elemennya bisa tidak ada
    ['multi', 'global', 'outlet', 'vm'].forEach(function (v) {
        const box = document.getElementById('view-' + v);
        if (box) box.style.display = (name === v) ? 'block' : 'none';
    });
    return false;
}
</script>

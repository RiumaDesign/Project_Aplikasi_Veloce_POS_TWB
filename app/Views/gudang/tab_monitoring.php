<?php
/**
 * Tab 2: Monitoring Multi-Titik & VM
 * Route: gudang.php?tab=monitoring
 * Data: GudangController::getMonitoringData() (aturan status, estimasi habis, dan saran qty dijelaskan di sana).
 * JS: assets/js/gudang/monitoring.js (filter, drawer detail, tampilan per SKU).
 */
$monThresholds = ['kritis' => 3, 'menipis' => 10];
try {
    $monThresholds = (new \App\Controllers\AdminController())->getStockThresholds();
} catch (Throwable $e) {
    error_log('Monitoring: ambang stok memakai nilai bawaan: ' . $e->getMessage());
}
$mon       = $gudangCtrl->getMonitoringData((int)$monThresholds['kritis'], (int)$monThresholds['menipis']);
$monLocs   = $mon['locations'];
$monSum    = $mon['summary'];
$monThr    = $mon['thresholds'];
$monCanDo  = empty($gudangReadOnly);
$monE = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$monNf = static fn($n) => number_format((int)$n, 0, ',', '.');

$monStateLabel = ['perlu' => 'Perlu diisi', 'menipis' => 'Menipis', 'aman' => 'Aman', 'kosong' => 'Belum diisi'];
$monItemLabel  = ['habis' => 'Habis', 'kritis' => 'Kritis', 'menipis' => 'Menipis', 'aman' => 'Aman'];
$monTypeLabel  = ['outlet' => 'Outlet', 'vm_qris' => 'VM QRIS', 'vm_tunai' => 'VM Tunai'];
$monTypeBadge  = ['outlet' => 'badge-blue', 'vm_qris' => 'badge-purple', 'vm_tunai' => 'badge-green'];
$monTypeIcon   = ['outlet' => 'warehouse', 'vm_qris' => 'qrcode', 'vm_tunai' => 'cash'];

$cntType = ['outlet' => 0, 'vm_qris' => 0, 'vm_tunai' => 0];
foreach ($monLocs as $l) $cntType[$l['type']]++;
$cntTitik = count($monLocs);

// Tautan Kirim DO berisi tujuan + produk yang perlu diisi beserta saran qty (pre_items=PID:QTY,...)
$monDoUrl = static function (array $l): string {
    $url = 'gudang.php?tab=dropout&pre_destination=' . (int)$l['id'];
    if ($l['sugg']) {
        $url .= '&pre_items=' . implode(',', array_map(fn($s) => (int)$s['pid'] . ':' . (int)$s['qty'], $l['sugg']));
    }
    return $url;
};
$monSuggTip = static function (array $l) use ($monThr): string {
    $rule = $l['capacity'] > 0
        ? 'isi tiap produk sampai bagian rata kapasitas titik (' . $l['par_info'] . ' pcs), total tidak melebihi kapasitas ' . $l['capacity'] . ' unit'
        : 'isi tiap produk sampai ' . $monThr['par'] . ' pcs (3 x batas menipis) atau kebutuhan 7 hari penjualan bila lebih besar';
    return 'Saran qty: ' . $rule . '. Qty dibatasi lagi oleh stok gudang dan bisa diubah sebelum Kirim DO.';
};

// Data untuk JS (drawer detail dan tampilan per SKU)
$monJs = [
    'thresholds' => $monThr,
    'canSend'    => $monCanDo,
    'locations'  => array_map(function ($l) use ($monDoUrl, $monSuggTip) {
        $l['do_url']   = ($l['status'] === 'active') ? $monDoUrl($l) : null;
        $l['sugg_tip'] = $monSuggTip($l);
        return $l;
    }, $monLocs),
    'products'   => $mon['products'],
];

// Matriks: hanya produk yang pernah diisi ke minimal satu titik
$matrixLocs = $monLocs;
usort($matrixLocs, fn($a, $b) => strcmp($a['code'], $b['code']));
$matrix = [];
foreach ($monLocs as $l) {
    foreach ($l['items'] as $it) {
        $matrix[$it['pid']]['nama'] = $it['nama'];
        $matrix[$it['pid']]['cells'][$l['id']] = $it;
    }
}
uasort($matrix, fn($a, $b) => strcasecmp($a['nama'], $b['nama']));

$sumTotal = max(1, $cntTitik);
?>

<div class="card-box mon-root">
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('monitor', '', 20) ?> Monitoring Stok Outlet &amp; Vending Machine</h2>
            <p class="mon-sub">
                Stok di <?= $cntTitik ?> titik jual (<?= $cntType['outlet'] ?> Outlet, <?= $cntType['vm_qris'] ?> VM QRIS, <?= $cntType['vm_tunai'] ?> VM Tunai).
                Titik yang perlu diisi tampil paling atas.<?php if ($mon['inactive'] > 0): ?> <?= (int)$mon['inactive'] ?> titik nonaktif tidak ditampilkan.<?php endif; ?>
            </p>
        </div>
        <div class="gd-period-seg mon-seg" role="group" aria-label="Tampilan">
            <button type="button" id="btnSubPanel1" class="gd-period-btn is-active" aria-pressed="true" onclick="switchMonitorSubPanel('location')">
                <?= render_icon('warehouse', '', 14) ?> Per titik
            </button>
            <button type="button" id="btnSubPanel2" class="gd-period-btn" aria-pressed="false" onclick="switchMonitorSubPanel('product')">
                <?= render_icon('package', '', 14) ?> Per produk
            </button>
        </div>
    </div>

    <!-- Ringkasan status titik: klik angka untuk memfilter kartu -->
    <section class="mon-summary" aria-label="Ringkasan status titik">
        <div class="mon-sum-row">
            <?php foreach (['perlu' => 'titik perlu diisi', 'menipis' => 'menipis', 'aman' => 'aman', 'kosong' => 'belum diisi'] as $st => $txt): ?>
                <button type="button" class="mon-sum-item is-<?= $st ?>" data-mon-status="<?= $st ?>" aria-label="Tampilkan <?= $monSum[$st] ?> titik <?= $monE($monStateLabel[$st]) ?>">
                    <span class="mon-dot" aria-hidden="true"></span><strong><?= (int)$monSum[$st] ?></strong> <?= $txt ?>
                </button>
            <?php endforeach; ?>
        </div>
        <div class="mon-sum-bar" aria-hidden="true">
            <?php foreach (['perlu', 'menipis', 'aman', 'kosong'] as $st): if ($monSum[$st] > 0): ?>
                <span class="is-<?= $st ?>" style="width: <?= round($monSum[$st] / $sumTotal * 100, 2) ?>%;"></span>
            <?php endif; endforeach; ?>
        </div>
        <p class="mon-sum-units">
            <?= render_icon('box', '', 14) ?> <strong><?= $monNf($monSum['units']) ?></strong> unit di seluruh titik jual
            <?php if ($monSum['need_items'] > 0): ?> · <span class="mon-txt-crit"><?= (int)$monSum['need_items'] ?> produk habis atau kritis</span><?php endif; ?>
            · Batas kritis <?= (int)$monThr['kritis'] ?> pcs, menipis <?= (int)$monThr['menipis'] ?> pcs
        </p>
    </section>

    <!-- ================= TAMPILAN 1: PER TITIK ================= -->
    <div id="subPanelLocationView">
        <div class="mon-filters">
            <div class="lap-field lap-field-seg">
            <span id="monStatusLabel">Status</span>
            <div class="gd-period-seg mon-seg" role="group" aria-labelledby="monStatusLabel" id="monStatusSeg">
                <?php foreach (['all' => 'Semua', 'perlu' => 'Perlu Diisi', 'menipis' => 'Menipis', 'aman' => 'Aman', 'kosong' => 'Belum Diisi'] as $st => $lbl): ?>
                    <button type="button" class="gd-period-btn<?= $st === 'all' ? ' is-active' : '' ?>" data-filter-status="<?= $st ?>" aria-pressed="<?= $st === 'all' ? 'true' : 'false' ?>">
                        <?php if ($st !== 'all'): ?><span class="mon-dot is-<?= $st ?>" aria-hidden="true"></span><?php endif; ?>
                        <?= $lbl ?> <span class="mon-chip-count" data-count-status="<?= $st ?>"><?= $st === 'all' ? $cntTitik : (int)$monSum[$st] ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            </div>
            <div class="lap-field lap-field-seg">
                <span id="monTypeLabel">Jenis titik</span>
                <div class="gd-period-seg mon-seg" role="group" aria-labelledby="monTypeLabel" id="monTypeSeg">
                    <?php foreach (['all' => 'Semua', 'outlet' => 'Outlet', 'vm_qris' => 'VM QRIS', 'vm_tunai' => 'VM Tunai'] as $tp => $lbl): ?>
                        <button type="button" class="gd-period-btn<?= $tp === 'all' ? ' is-active' : '' ?>" data-filter-type="<?= $tp ?>" aria-pressed="<?= $tp === 'all' ? 'true' : 'false' ?>">
                            <?= $lbl ?> <span class="mon-chip-count"><?= $tp === 'all' ? $cntTitik : $cntType[$tp] ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <label class="lap-field mon-search">
                <span>Cari titik</span>
                <span class="search-input-box">
                    <span class="search-icon-pos"><?= render_icon('search', '', 16) ?></span>
                    <input type="search" id="searchLocationInput" placeholder="Kode atau nama titik" autocomplete="off">
                </span>
            </label>
        </div>
        <p class="mon-result" id="monResult" aria-live="polite">Menampilkan <?= $cntTitik ?> dari <?= $cntTitik ?> titik</p>

        <div class="mon-grid" id="locationCardsGrid">
            <?php foreach ($monLocs as $l):
                $st = $l['state'];
                $needItems = array_slice(array_values(array_filter($l['items'], fn($it) => $it['state'] !== 'aman')), 0, 3);
                $countParts = [];
                foreach (['habis', 'kritis', 'menipis', 'aman'] as $is) {
                    if ($l['counts'][$is] > 0) $countParts[] = '<span class="mon-txt-' . $is . '">' . $l['counts'][$is] . ' ' . strtolower($monItemLabel[$is]) . '</span>';
                }
                $canSendHere = $monCanDo && $l['status'] === 'active';
            ?>
                <article class="mon-card is-<?= $st ?> loc-card" data-loc-id="<?= (int)$l['id'] ?>" data-state="<?= $st ?>" data-type="<?= $monE($l['type']) ?>"
                         data-search="<?= $monE(mb_strtolower($l['code'] . ' ' . $l['name'])) ?>" aria-labelledby="monCardName<?= (int)$l['id'] ?>">
                    <div class="mon-card-head">
                        <div class="mon-card-id">
                            <div class="mon-code"><?= $monE($l['code']) ?></div>
                            <h3 class="mon-name" id="monCardName<?= (int)$l['id'] ?>"><?= $monE($l['name']) ?></h3>
                        </div>
                        <span class="mon-pill is-<?= $st ?>"><?= $monE($monStateLabel[$st]) ?></span>
                    </div>
                    <div class="mon-tags">
                        <span class="badge <?= $monTypeBadge[$l['type']] ?>"><?= render_icon($monTypeIcon[$l['type']], '', 13) ?> <?= $monTypeLabel[$l['type']] ?></span>
                        <?php if ($l['status'] === 'maintenance'): ?><span class="badge badge-gray">Perawatan</span><?php endif; ?>
                    </div>

                    <div class="mon-fill">
                        <div class="mon-fill-text">
                            <span><strong><?= $monNf($l['total']) ?></strong> unit</span>
                            <?php if ($l['capacity'] > 0): ?>
                                <span class="mon-muted">dari kapasitas <?= $monNf($l['capacity']) ?> (<?= (int)$l['fill_pct'] ?>%)</span>
                            <?php else: ?>
                                <span class="mon-muted">kapasitas belum diatur</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($l['capacity'] > 0): ?>
                            <div class="mon-bar" role="progressbar" aria-label="Isi <?= $monE($l['code']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$l['fill_pct'] ?>">
                                <span class="is-fill" style="width: <?= (int)$l['fill_pct'] ?>%;"></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($st === 'kosong'): ?>
                        <p class="mon-line mon-muted">Belum pernah menerima kiriman produk.</p>
                    <?php else: ?>
                        <p class="mon-line"><span><?= count($l['items']) ?> produk: <?= implode(' · ', $countParts) ?></span></p>
                        <p class="mon-line">
                            <?= render_icon('clock', '', 14) ?>
                            <?php if ($l['soonest']): ?>
                                <span>Paling cepat habis: <strong><?= $monE($l['soonest']['nama']) ?></strong>, <?= $l['soonest']['days'] < 1 ? 'kurang dari 1 hari' : '± ' . (int)$l['soonest']['days'] . ' hari' ?></span>
                            <?php else: ?>
                                <span class="mon-muted">Belum ada penjualan 7 hari</span>
                            <?php endif; ?>
                        </p>
                        <?php if ($needItems): ?>
                            <ul class="mon-mini" aria-label="Produk yang perlu diisi">
                                <?php foreach ($needItems as $it): ?>
                                    <li>
                                        <span class="mon-mini-name"><?= $monE($it['nama']) ?></span>
                                        <span class="mon-mini-qty mon-txt-<?= $it['state'] ?>"><?= $monNf($it['qty']) ?> pcs</span>
                                        <span class="mon-ichip is-<?= $it['state'] ?>"><?= $monItemLabel[$it['state']] ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php endif; ?>

                    <div class="mon-card-foot">
                        <span class="mon-muted mon-lastdo">
                            <?= $l['last_do'] ? 'DO terakhir ' . date('d/m/y', strtotime($l['last_do']['date'])) : 'Belum ada DO' ?>
                        </span>
                        <div class="mon-actions">
                            <button type="button" class="btn btn-sm btn-outline mon-detail-btn" data-loc-id="<?= (int)$l['id'] ?>" aria-haspopup="dialog">
                                <?= render_icon('eye', '', 14) ?> Detail
                            </button>
                            <?php if ($canSendHere): ?>
                                <a href="<?= $monE($monDoUrl($l)) ?>" class="btn btn-sm btn-primary" title="<?= $monE($l['sugg'] ? $monSuggTip($l) : 'Buka form Kirim DO dengan tujuan ini') ?>">
                                    <?= render_icon('truck', '', 14) ?> Kirim DO<?= $l['sugg'] ? ' (' . count($l['sugg']) . ' produk)' : '' ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="mon-empty" id="monEmpty" hidden>
            <p><?= $cntTitik ? 'Tidak ada titik yang cocok dengan filter.' : 'Belum ada outlet atau vending machine aktif.' ?></p>
            <?php if ($cntTitik): ?><button type="button" class="btn btn-sm btn-outline" id="monResetFilter">Tampilkan semua titik</button><?php endif; ?>
        </div>

        <!-- Matriks stok: produk x titik (kolom ikut filter jenis titik) -->
        <div class="mon-matrix-block">
            <div class="mon-matrix-head">
                <h3><?= render_icon('globe', '', 18) ?> Matriks Stok per Titik</h3>
                <div class="mon-legend" aria-label="Keterangan warna">
                    <span><span class="mon-dot is-habis"></span>Habis / kritis</span>
                    <span><span class="mon-dot is-menipis"></span>Menipis</span>
                    <span><span class="mon-dot is-aman"></span>Aman</span>
                    <span><span class="mon-dot is-kosong"></span>Belum pernah dikirim</span>
                </div>
            </div>
            <div class="table-responsive" role="region" aria-label="Matriks stok per titik" tabindex="0">
                <table class="data-table mon-matrix">
                    <thead>
                        <tr>
                            <th scope="col" class="mon-matrix-prod">Produk</th>
                            <?php foreach ($matrixLocs as $ml): ?>
                                <th scope="col" data-col-type="<?= $monE($ml['type']) ?>" title="<?= $monE($ml['name']) ?>"><?= $monE($ml['code']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$matrix): ?>
                            <tr><td colspan="<?= count($matrixLocs) + 1 ?>" class="mon-muted" style="text-align:center; padding:24px;">Belum ada produk yang pernah dikirim ke titik jual.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($matrix as $row): ?>
                            <tr>
                                <th scope="row" class="mon-matrix-prod"><?= $monE($row['nama']) ?></th>
                                <?php foreach ($matrixLocs as $ml):
                                    $c = $row['cells'][$ml['id']] ?? null; ?>
                                    <?php if ($c === null): ?>
                                        <td data-col-type="<?= $monE($ml['type']) ?>" class="mon-hm is-none"><span aria-hidden="true">·</span><span class="mon-sr">Belum pernah dikirim</span></td>
                                    <?php else: ?>
                                        <td data-col-type="<?= $monE($ml['type']) ?>" class="mon-hm is-<?= $c['state'] ?>" title="<?= $monE($monItemLabel[$c['state']]) ?>"><?= $monNf($c['qty']) ?></td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ================= TAMPILAN 2: PER PRODUK ================= -->
    <div id="subPanelProductView" hidden>
        <div class="mon-prod-pick">
            <label class="form-label" for="selectProductInspect">Pilih produk</label>
            <select id="selectProductInspect" class="form-control" onchange="renderProductDistribution()">
                <?php foreach ($mon['products'] as $ap): ?>
                    <option value="<?= (int)$ap['id'] ?>"><?= $monE($ap['nama']) ?> (Gudang Reguler <?= $monNf($ap['tunai']) ?>, Gudang QRIS <?= $monNf($ap['qris']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div id="productDistributionContainer"></div>
    </div>
</div>

<!-- Drawer detail titik -->
<div class="mon-drawer-backdrop" id="monDrawerBackdrop" hidden></div>
<div class="mon-drawer" id="monDrawer" role="dialog" aria-modal="true" aria-labelledby="monDrawerTitle" tabindex="-1" hidden>
    <div class="mon-drawer-head">
        <div class="mon-drawer-id">
            <div class="mon-code" id="monDrawerCode"></div>
            <h3 id="monDrawerTitle">Detail titik</h3>
            <div class="mon-tags" id="monDrawerTags"></div>
        </div>
        <button type="button" class="mon-drawer-close" id="monDrawerClose" aria-label="Tutup detail"><?= render_icon('close', '', 18) ?></button>
    </div>
    <div class="mon-drawer-body" id="monDrawerBody"></div>
    <div class="mon-drawer-foot" id="monDrawerFoot"></div>
</div>

<script>
window._monData = <?= json_encode($monJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>

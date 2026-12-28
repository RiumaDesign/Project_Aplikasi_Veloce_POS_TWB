<?php
/**
 * LAPORAN PENJUALAN (izin report.sales)
 * Data: $lap_sales dari AdminController::getSalesReport(). Transaksi = jumlah invoice unik.
 */
$sum       = $lap_sales['summary'];
$byLoc     = $lap_sales['by_location'];
$byProd    = $lap_sales['by_product'];
$byDay     = $lap_sales['by_day'];
$fileSufx  = $lap_period['from'] . '_' . $lap_period['to'];
$titleSufx = ' (' . $lap_period['label'] . ')';
$tunaiPct  = $sum['omzet'] > 0 ? $sum['omzet_tunai'] / $sum['omzet'] * 100 : 0;
$qrisPct   = $sum['omzet'] > 0 ? $sum['omzet_qris'] / $sum['omzet'] * 100 : 0;
$outletPct = $sum['omzet'] > 0 ? $sum['omzet_outlet'] / $sum['omzet'] * 100 : 0;
$vmPct     = $sum['omzet'] > 0 ? $sum['omzet_vm'] / $sum['omzet'] * 100 : 0;
// Perbandingan dengan periode sebelumnya (panjang hari sama)
$prev      = $lap_sales['previous'] ?? null;
$cmp       = null;
if ($prev) {
    $pFmt   = fn($d) => tanggal_id('j M Y', (int)strtotime($d));
    $pRange = $prev['from'] === $prev['to'] ? $pFmt($prev['from']) : $pFmt($prev['from']) . ' s/d ' . $pFmt($prev['to']);
    $cur    = (float)$sum['omzet'];
    $old    = (float)$prev['omzet'];
    if ($old > 0) {
        $pct = ($cur - $old) / $old * 100;
        $dir = abs($pct) < 0.05 ? 'flat' : ($pct > 0 ? 'up' : 'down');
        $txt = $dir === 'flat' ? 'Sama dengan periode sebelumnya'
             : ($dir === 'up' ? 'Naik ' : 'Turun ') . number_format(abs($pct), 1, ',', '.') . '% dibanding periode sebelumnya';
    } else {
        $dir = $cur > 0 ? 'new' : 'flat';
        $txt = $cur > 0 ? 'Periode sebelumnya belum ada penjualan' : 'Belum ada penjualan pada periode ini maupun sebelumnya';
    }
    $cmp = ['dir' => $dir, 'text' => $txt, 'range' => $pRange, 'old' => $old, 'diff' => $cur - $old, 'short' => $old > 0 && $dir !== 'flat' ? (($pct > 0 ? '+' : '−') . number_format(abs($pct), 1, ',', '.') . '%') : ''];
}
$cmpIcon = function (string $dir): string {
    if ($dir === 'up' || $dir === 'new') return '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M2 11.5 6.5 7l3 3L14 5.5M10 5.5h4v4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    if ($dir === 'down') return '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M2 4.5 6.5 9l3-3L14 10.5M10 10.5h4v-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    return '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M2 8h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>';
};
$typeLabel = ['outlet' => 'Outlet', 'vm' => 'VM'];

$exportButtons = static function (string $tableId, string $file, string $title): string {
    $id = htmlspecialchars(json_encode($tableId), ENT_QUOTES);
    $f  = htmlspecialchars(json_encode($file), ENT_QUOTES);
    $t  = htmlspecialchars(json_encode($title, JSON_UNESCAPED_UNICODE), ENT_QUOTES);
    return '<div class="lap-export">'
        . '<button type="button" class="btn btn-outline btn-sm" onclick="exportPDF(' . $id . ',' . $f . ',' . $t . ')">' . render_icon('laporan', '', 12) . '<span>PDF</span></button>'
        . '<button type="button" class="btn btn-outline btn-sm" onclick="exportCSV(' . $id . ',' . $f . ')">' . render_icon('laporan', '', 12) . '<span>CSV</span></button>'
        . '</div>';
};
?>
<div class="sales-kpi-grid is-5">
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Omzet</span>
        <div class="sales-kpi-val"><?= $lapRp($sum['omzet']) ?></div>
        <div class="sales-kpi-sub"><?php if ($cmp && $cmp['short'] !== ''): ?><span class="lap-cmp-badge is-<?= $cmp['dir'] ?>"><?= $cmpIcon($cmp['dir']) ?><?= $cmp['short'] ?></span> dibanding periode sebelumnya<?php else: ?>Total nilai penjualan periode ini<?php endif; ?></div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Jumlah transaksi</span>
        <div class="sales-kpi-val"><?= $lapNum($sum['trx']) ?></div>
        <div class="sales-kpi-sub"><?php if ($sum['trx_vm'] > 0): ?><?= $lapNum($sum['trx_outlet']) ?> struk outlet · <?= $lapNum($sum['trx_vm']) ?> hitungan VM<?php else: ?>Rata-rata <?= $lapRp($sum['avg']) ?> per transaksi<?php endif; ?></div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Qty terjual</span>
        <div class="sales-kpi-val"><?= $lapNum($sum['qty']) ?> <span class="lap-unit">pcs</span></div>
        <div class="sales-kpi-sub"><?= count($byProd) ?> produk terjual</div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Tunai vs QRIS</span>
        <div class="lap-split" aria-hidden="true">
            <span class="lap-split-tunai" style="width:<?= round($tunaiPct, 1) ?>%"></span>
            <span class="lap-split-qris" style="width:<?= round($qrisPct, 1) ?>%"></span>
        </div>
        <div class="lap-split-legend">
            <span><i class="lap-dot lap-dot-tunai"></i>Tunai <?= $lapRp($sum['omzet_tunai']) ?> · <?= $lapNum($sum['trx_tunai']) ?> trx (<?= $lapPct($tunaiPct) ?>)</span>
            <span><i class="lap-dot lap-dot-qris"></i>QRIS <?= $lapRp($sum['omzet_qris']) ?> · <?= $lapNum($sum['trx_qris']) ?> trx (<?= $lapPct($qrisPct) ?>)</span>
        </div>
    </div>
    <div class="sales-kpi-card">
        <span class="sales-kpi-label">Outlet vs VM</span>
        <div class="lap-split" aria-hidden="true">
            <span class="lap-split-outlet" style="width:<?= round($outletPct, 1) ?>%"></span>
            <span class="lap-split-vm" style="width:<?= round($vmPct, 1) ?>%"></span>
        </div>
        <div class="lap-split-legend">
            <span><i class="lap-dot lap-dot-outlet"></i>Outlet <?= $lapRp($sum['omzet_outlet']) ?> · <?= $lapNum($sum['qty_outlet']) ?> pcs (<?= $lapPct($outletPct) ?>)</span>
            <span><i class="lap-dot lap-dot-vm"></i>VM <?= $lapRp($sum['omzet_vm']) ?> · <?= $lapNum($sum['qty_vm']) ?> pcs (<?= $lapPct($vmPct) ?>)</span>
        </div>
    </div>
</div>

<?php
// ── Rincian: satu tampilan per kali (per titik / per produk / per hari) agar halaman tetap pendek ──
$TOP_PRODUK = 10;
$prodTop    = array_slice($byProd, 0, $TOP_PRODUK);
$prodRest   = array_slice($byProd, $TOP_PRODUK);
$restSum    = ['qty' => 0, 'omzet' => 0.0, 'share' => 0.0];
foreach ($prodRest as $r) { $restSum['qty'] += (int)$r['qty']; $restSum['omzet'] += (float)$r['omzet']; $restSum['share'] += (float)$r['share']; }

// Per hari diringkas otomatis: maks 31 hari = per hari, 32 sampai 92 hari = per minggu (Senin), lebih dari itu = per bulan
$dayCount = (int)round((strtotime($lap_period['to']) - strtotime($lap_period['from'])) / 86400) + 1;
$bucketBy = $dayCount <= 31 ? 'hari' : ($dayCount <= 92 ? 'minggu' : 'bulan');
$buckets  = [];
foreach ($byDay as $r) {
    $ts = strtotime($r['tgl']);
    if ($bucketBy === 'hari')        { $key = date('Y-m-d', $ts); $label = tanggal_id('j M', $ts); }
    elseif ($bucketBy === 'minggu')  { $mon = strtotime('monday this week', $ts); $key = date('Y-m-d', $mon); $label = 'Mg ' . tanggal_id('j M', $mon); }
    else                             { $key = date('Y-m', $ts); $label = tanggal_id('M Y', $ts); }
    if (!isset($buckets[$key])) $buckets[$key] = ['label' => $label, 'trx' => 0, 'qty' => 0, 'tunai' => 0.0, 'qris' => 0.0, 'omzet' => 0.0];
    $buckets[$key]['trx']   += (int)$r['trx'];
    $buckets[$key]['qty']   += (int)$r['qty'];
    $buckets[$key]['tunai'] += (float)$r['omzet_tunai'];
    $buckets[$key]['qris']  += (float)$r['omzet_qris'];
    $buckets[$key]['omzet'] += (float)$r['omzet'];
}
ksort($buckets);
$bucketWord = ['hari' => 'Tanggal', 'minggu' => 'Minggu', 'bulan' => 'Bulan'][$bucketBy];
$bucketNote = ['hari' => 'per hari', 'minggu' => 'per minggu (periode lebih dari 31 hari)', 'bulan' => 'per bulan (periode lebih dari 92 hari)'][$bucketBy];
$maxBucket  = max(1, max(array_merge([0], array_column(array_values($buckets), 'omzet'))));
// Grafik memakai deret lengkap periode (hari tanpa penjualan tetap tampil sebagai 0) agar jarak antarbatang konsisten
$chartBuckets = [];
$cTs  = strtotime($lap_period['from']);
$cEnd = strtotime($lap_period['to']);
if ($bucketBy === 'minggu') $cTs = strtotime('monday this week', $cTs);
if ($bucketBy === 'bulan')  $cTs = strtotime(date('Y-m-01', $cTs));
while ($cTs <= $cEnd && count($chartBuckets) < 400) {
    if ($bucketBy === 'hari')       { $k = date('Y-m-d', $cTs); $lbl = tanggal_id('j M', $cTs); $next = strtotime('+1 day', $cTs); }
    elseif ($bucketBy === 'minggu') { $k = date('Y-m-d', $cTs); $lbl = 'Mg ' . tanggal_id('j M', $cTs); $next = strtotime('+7 days', $cTs); }
    else                            { $k = date('Y-m', $cTs);   $lbl = tanggal_id('M Y', $cTs); $next = strtotime('+1 month', $cTs); }
    $chartBuckets[$k] = $buckets[$k] ?? ['label' => $lbl, 'trx' => 0, 'qty' => 0, 'tunai' => 0.0, 'qris' => 0.0, 'omzet' => 0.0];
    $cTs = $next;
}
$chartN     = count($chartBuckets);
$chartStep  = max(1, (int)ceil($chartN / 12));   // label sumbu X maks sekitar 12 agar tidak bertumpuk
$chartPeak  = null;
foreach ($chartBuckets as $b) if ($b['omzet'] > 0 && ($chartPeak === null || $b['omzet'] > $chartPeak['omzet'])) $chartPeak = $b;
$chartActive = count(array_filter($chartBuckets, fn($b) => $b['omzet'] > 0));

?>
<div class="card lap-card lap-rincian" id="lapRincian">
    <div class="card-header lap-rincian-head">
        <h3><?= render_icon('chart', '', 16) ?><span>Rincian penjualan</span></h3>
        <div class="lap-seg" role="tablist" aria-label="Pilih rincian">
            <button type="button" role="tab" class="lap-seg-btn" data-view="titik" aria-selected="true">Per titik <span class="lap-seg-n"><?= count($byLoc) ?></span></button>
            <button type="button" role="tab" class="lap-seg-btn" data-view="produk" aria-selected="false">Per produk <span class="lap-seg-n"><?= count($byProd) ?></span></button>
            <button type="button" role="tab" class="lap-seg-btn" data-view="hari" aria-selected="false">Per <?= $bucketBy ?> <span class="lap-seg-n"><?= count($buckets) ?></span></button>
        </div>
    </div>

    <!-- Per titik (maksimal sejumlah titik, tetap pendek) -->
    <div class="lap-view" data-view="titik" role="tabpanel">
        <div class="lap-view-bar"><span class="lap-muted">Klik judul kolom untuk mengurutkan.</span>
            <?= $exportButtons('tbl-lap-penjualan-titik', 'laporan_penjualan_titik_' . $fileSufx, 'Penjualan per Titik' . $titleSufx) ?></div>
        <div class="table-wrap">
            <table class="data-table m-cards" id="tbl-lap-penjualan-titik" data-m-title="2" data-m-hide="1">
                <thead><tr>
                    <th>Kode</th><th>Titik</th><th>Tipe</th>
                    <th class="numeric">Transaksi</th><th class="numeric">Qty</th>
                    <th class="numeric">Tunai</th><th class="numeric">QRIS</th>
                    <th class="numeric">Omzet</th><th class="numeric">Kontribusi</th>
                </tr></thead>
                <tbody>
                <?php if (!$byLoc): ?>
                    <tr><td colspan="9" class="lap-empty">Tidak ada penjualan pada periode ini.</td></tr>
                <?php else: foreach ($byLoc as $r): ?>
                    <tr>
                        <td class="mono"><?= htmlspecialchars($r['code']) ?></td>
                        <td style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($r['name']) ?></td>
                        <td><?= $typeLabel[$r['type']] ?? htmlspecialchars($r['type']) ?></td>
                        <td class="numeric mono"><?= $lapNum($r['trx']) ?></td>
                        <td class="numeric mono"><?= $lapNum($r['qty']) ?></td>
                        <td class="numeric mono"><?= $lapRp($r['omzet_tunai']) ?></td>
                        <td class="numeric mono"><?= $lapRp($r['omzet_qris']) ?></td>
                        <td class="numeric mono" style="font-weight:700;"><?= $lapRp($r['omzet']) ?></td>
                        <td class="numeric mono"><?= $lapPct($r['share']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
                <?php if ($byLoc): ?>
                <tfoot><tr class="lap-total">
                    <td colspan="3">Total</td>
                    <td class="numeric mono"><?= $lapNum($sum['trx']) ?></td>
                    <td class="numeric mono"><?= $lapNum($sum['qty']) ?></td>
                    <td class="numeric mono"><?= $lapRp($sum['omzet_tunai']) ?></td>
                    <td class="numeric mono"><?= $lapRp($sum['omzet_qris']) ?></td>
                    <td class="numeric mono"><?= $lapRp($sum['omzet']) ?></td>
                    <td class="numeric mono">100%</td>
                </tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Per produk: 10 teratas + baris "Lainnya"; "Lihat semua" menampilkan sisanya -->
    <div class="lap-view" data-view="produk" role="tabpanel" hidden>
        <div class="lap-view-bar"><span class="lap-muted"><?= count($byProd) > $TOP_PRODUK ? $TOP_PRODUK . ' produk teratas berdasarkan omzet.' : 'Diurutkan berdasarkan omzet.' ?></span>
            <?= $exportButtons('tbl-lap-penjualan-produk', 'laporan_penjualan_produk_' . $fileSufx, 'Penjualan per Produk' . $titleSufx) ?></div>
        <div class="table-wrap">
            <table class="data-table lap-prod-view m-cards" data-m-title="1">
                <thead><tr>
                    <th>Produk</th>
                    <th class="numeric">Transaksi</th><th class="numeric">Qty</th>
                    <th class="numeric">Harga rata-rata</th><th class="numeric">Omzet</th><th class="numeric">Kontribusi</th>
                </tr></thead>
                <tbody>
                <?php if (!$byProd): ?>
                    <tr><td colspan="6" class="lap-empty">Tidak ada penjualan pada periode ini.</td></tr>
                <?php else: foreach ($byProd as $i => $r): ?>
                    <tr<?= $i >= $TOP_PRODUK ? ' class="lap-prod-more" hidden' : '' ?>>
                        <td><span style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($r['nama']) ?></span> <span class="lap-muted mono"><?= htmlspecialchars($r['kode']) ?></span></td>
                        <td class="numeric mono"><?= $lapNum($r['trx']) ?></td>
                        <td class="numeric mono"><?= $lapNum($r['qty']) ?></td>
                        <td class="numeric mono"><?= $lapRp((int)$r['qty'] > 0 ? (float)$r['omzet'] / (int)$r['qty'] : 0) ?></td>
                        <td class="numeric mono" style="font-weight:700;"><?= $lapRp($r['omzet']) ?></td>
                        <td class="numeric mono"><?= $lapPct($r['share']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
                <?php if ($byProd): ?>
                <tfoot>
                    <?php if ($prodRest): ?>
                    <tr class="lap-prod-rest">
                        <td>Lainnya (<?= count($prodRest) ?> produk) <button type="button" class="lap-link-btn" id="lapProdAll">Lihat semua</button></td>
                        <td class="numeric mono">-</td>
                        <td class="numeric mono"><?= $lapNum($restSum['qty']) ?></td>
                        <td class="numeric mono">-</td>
                        <td class="numeric mono"><?= $lapRp($restSum['omzet']) ?></td>
                        <td class="numeric mono"><?= $lapPct($restSum['share']) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="lap-total">
                        <td>Total</td>
                        <td class="numeric mono"><?= $lapNum($sum['trx']) ?></td>
                        <td class="numeric mono"><?= $lapNum($sum['qty']) ?></td>
                        <td class="numeric mono">-</td>
                        <td class="numeric mono"><?= $lapRp($sum['omzet']) ?></td>
                        <td class="numeric mono">100%</td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Per hari/minggu/bulan: grafik batang (Tunai hijau + QRIS ungu) + tabel ringkas -->
    <div class="lap-view" data-view="hari" role="tabpanel" hidden>
        <div class="lap-view-bar"><span class="lap-muted">Arahkan kursor ke batang untuk melihat rincian Tunai dan QRIS.</span>
            <?= $exportButtons('tbl-lap-penjualan-harian', 'laporan_penjualan_harian_' . $fileSufx, 'Penjualan per Hari' . $titleSufx) ?></div>
        <?php if (!$buckets): ?>
            <div class="lap-empty" style="padding:28px;text-align:center;">Tidak ada penjualan pada periode ini.</div>
        <?php else: ?>
        <div class="lap-sbar" id="lapSbar">
            <div class="lap-sbar-head">
                <div class="lap-sbar-title">Omzet <?= htmlspecialchars($bucketNote) ?></div>
                <div class="lap-sbar-desc"><?= htmlspecialchars($lap_period['label']) ?></div>
            </div>
            <div class="lap-sbar-plot" role="list" aria-label="Grafik omzet <?= htmlspecialchars($bucketNote) ?>, Tunai dan QRIS">
                <div class="lap-sbar-grid" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
                <?php $ci = 0; foreach ($chartBuckets as $b):
                    $hT = $b['tunai'] / ($maxBucket * 1.12) * 100; $hQ = $b['qris'] / ($maxBucket * 1.12) * 100; // ruang kosong di atas batang tertinggi
                    $showLbl = ($ci % $chartStep === 0); $ci++; ?>
                <div class="lap-sbar-col" role="listitem" tabindex="0"
                     data-label="<?= htmlspecialchars($b['label']) ?>" data-tunai="<?= htmlspecialchars($lapRp($b['tunai'])) ?>" data-qris="<?= htmlspecialchars($lapRp($b['qris'])) ?>" data-total="<?= htmlspecialchars($lapRp($b['omzet'])) ?>"
                     aria-label="<?= htmlspecialchars($b['label']) ?>: Tunai <?= htmlspecialchars($lapRp($b['tunai'])) ?>, QRIS <?= htmlspecialchars($lapRp($b['qris'])) ?>">
                    <div class="lap-sbar-stack">
                        <?php if ($hQ > 0): ?><span class="lap-sbar-q<?= $hT > 0 ? '' : ' is-solo' ?>" style="height:<?= round($hQ, 2) ?>%"></span><?php endif; ?>
                        <?php if ($hT > 0): ?><span class="lap-sbar-t<?= $hQ > 0 ? '' : ' is-solo' ?>" style="height:<?= round($hT, 2) ?>%"></span><?php endif; ?>
                    </div>
                    <span class="lap-sbar-x" aria-hidden="true"<?= $showLbl ? '' : ' hidden' ?>><?= htmlspecialchars($b['label']) ?></span>
                </div>
                <?php endforeach; ?>
                <div class="lap-sbar-tip" id="lapSbarTip" hidden></div>
            </div>
            <div class="lap-sbar-legend"><span><i class="is-t"></i>Tunai</span><span><i class="is-q"></i>QRIS</span></div>
            <div class="lap-sbar-foot">
                <?php if ($cmp): ?>
                <div class="lap-sbar-foot-main lap-cmp is-<?= $cmp['dir'] ?>"><?= htmlspecialchars($cmp['text']) ?> <?= $cmpIcon($cmp['dir']) ?></div>
                <div class="lap-sbar-foot-sub">Periode sebelumnya <?= htmlspecialchars($cmp['range']) ?>: <?= htmlspecialchars($lapRp($cmp['old'])) ?><?php if ($cmp['diff'] != 0): ?> (selisih <?= $cmp['diff'] > 0 ? '+' : '−' ?><?= htmlspecialchars($lapRp(abs($cmp['diff']))) ?>)<?php endif; ?></div>
                <?php endif; ?>
                <?php if ($chartPeak): ?>
                <div class="lap-sbar-foot-sub">Omzet tertinggi <?= htmlspecialchars($chartPeak['label']) ?>: <?= htmlspecialchars($lapRp($chartPeak['omzet'])) ?></div>
                <?php endif; ?>
                <div class="lap-sbar-foot-sub">Ada penjualan pada <?= $chartActive ?> dari <?= $chartN ?> <?= $bucketBy ?>, total <?= htmlspecialchars($lapRp($sum['omzet'])) ?></div>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data-table m-cards" data-m-title="1">
                <thead><tr>
                    <th><?= $bucketWord ?></th>
                    <th class="numeric">Transaksi</th><th class="numeric">Qty</th>
                    <th class="numeric">Tunai</th><th class="numeric">QRIS</th><th class="numeric">Omzet</th>
                </tr></thead>
                <tbody>
                <?php foreach ($buckets as $b): ?>
                    <tr>
                        <td class="mono"><?= htmlspecialchars($b['label']) ?></td>
                        <td class="numeric mono"><?= $lapNum($b['trx']) ?></td>
                        <td class="numeric mono"><?= $lapNum($b['qty']) ?></td>
                        <td class="numeric mono"><?= $lapRp($b['tunai']) ?></td>
                        <td class="numeric mono"><?= $lapRp($b['qris']) ?></td>
                        <td class="numeric mono" style="font-weight:700;"><?= $lapRp($b['omzet']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr class="lap-total">
                    <td>Total</td>
                    <td class="numeric mono"><?= $lapNum($sum['trx']) ?></td>
                    <td class="numeric mono"><?= $lapNum($sum['qty']) ?></td>
                    <td class="numeric mono"><?= $lapRp($sum['omzet_tunai']) ?></td>
                    <td class="numeric mono"><?= $lapRp($sum['omzet_qris']) ?></td>
                    <td class="numeric mono"><?= $lapRp($sum['omzet']) ?></td>
                </tr></tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <div class="card-footer lap-note">
        Transaksi dihitung per nomor invoice; satu invoice bisa berisi beberapa produk. Ekspor PDF/CSV selalu berisi data lengkap tanpa diringkas.
    </div>
</div>

<!-- Tabel lengkap khusus Ekspor PDF/CSV (tidak ditampilkan) -->
<div hidden>
    <table id="tbl-lap-penjualan-produk">
        <thead><tr><th>ID produk</th><th>Produk</th><th>Transaksi</th><th>Qty</th><th>Harga rata-rata</th><th>Omzet</th><th>Kontribusi</th></tr></thead>
        <tbody>
        <?php foreach ($byProd as $r): ?>
            <tr><td><?= htmlspecialchars($r['kode']) ?></td><td><?= htmlspecialchars($r['nama']) ?></td><td><?= $lapNum($r['trx']) ?></td><td><?= $lapNum($r['qty']) ?></td>
                <td><?= $lapRp((int)$r['qty'] > 0 ? (float)$r['omzet'] / (int)$r['qty'] : 0) ?></td><td><?= $lapRp($r['omzet']) ?></td><td><?= $lapPct($r['share']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <table id="tbl-lap-penjualan-harian">
        <thead><tr><th>Tanggal</th><th>Transaksi</th><th>Qty</th><th>Tunai</th><th>QRIS</th><th>Omzet</th></tr></thead>
        <tbody>
        <?php foreach ($byDay as $r): ?>
            <tr><td><?= htmlspecialchars(date('d/m/Y', strtotime($r['tgl']))) ?></td><td><?= $lapNum($r['trx']) ?></td><td><?= $lapNum($r['qty']) ?></td>
                <td><?= $lapRp($r['omzet_tunai']) ?></td><td><?= $lapRp($r['omzet_qris']) ?></td><td><?= $lapRp($r['omzet']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
(function () {
    const box = document.getElementById('lapRincian');
    if (!box) return;
    const KEY = 'veloce_lap_penjualan_view';
    const btns = Array.from(box.querySelectorAll('.lap-seg-btn'));
    const views = Array.from(box.querySelectorAll('.lap-view'));
    function show(v) {
        if (!views.some(x => x.dataset.view === v)) v = 'titik';
        btns.forEach(b => b.setAttribute('aria-selected', b.dataset.view === v ? 'true' : 'false'));
        views.forEach(x => { x.hidden = x.dataset.view !== v; });
        try { localStorage.setItem(KEY, v); } catch (e) { /* storage diblokir */ }
    }
    btns.forEach(b => b.addEventListener('click', () => show(b.dataset.view)));
    let start = 'titik';
    try { start = localStorage.getItem(KEY) || 'titik'; } catch (e) { /* storage diblokir */ }
    show(start);
    const all = document.getElementById('lapProdAll');
    if (all) all.addEventListener('click', function () {
        const rows = box.querySelectorAll('.lap-prod-more');
        const open = rows.length && rows[0].hidden;
        rows.forEach(r => { r.hidden = !open; });
        box.querySelector('.lap-prod-rest').classList.toggle('is-open', open);
        this.textContent = open ? 'Tampilkan 10 teratas' : 'Lihat semua';
    });
})();

(function () {
    const box = document.getElementById('lapSbar');
    if (!box) return;
    const plot = box.querySelector('.lap-sbar-plot');
    const tip = document.getElementById('lapSbarTip');
    function show(col) {
        const d = col.dataset;
        tip.innerHTML = '';
        const h = document.createElement('div'); h.className = 'lap-sbar-tip-h'; h.textContent = d.label; tip.appendChild(h);
        [['is-t', 'Tunai', d.tunai], ['is-q', 'QRIS', d.qris], ['', 'Total', d.total]].forEach(function (r) {
            const row = document.createElement('div'); row.className = 'lap-sbar-tip-r' + (r[0] ? '' : ' is-total');
            const k = document.createElement('span'); if (r[0]) { const i = document.createElement('i'); i.className = r[0]; k.appendChild(i); }
            k.appendChild(document.createTextNode(r[1]));
            const v = document.createElement('b'); v.textContent = r[2];
            row.appendChild(k); row.appendChild(v); tip.appendChild(row);
        });
        tip.hidden = false;
        const pr = plot.getBoundingClientRect(), cr = col.getBoundingClientRect();
        // Tooltip di samping batang (kanan bila muat, kalau tidak di kiri) agar batangnya tetap terlihat
        const stack = col.querySelector('.lap-sbar-stack').getBoundingClientRect();
        const bar = col.querySelector('.lap-sbar-stack span');
        const barTop = bar ? bar.getBoundingClientRect().top - pr.top : stack.bottom - pr.top - 20;
        let x = stack.right - pr.left + 8;
        if (x + tip.offsetWidth > pr.width) x = stack.left - pr.left - tip.offsetWidth - 8;
        tip.style.left = Math.max(0, x) + 'px';
        tip.style.top = Math.max(0, Math.min(barTop, pr.height - 26 - tip.offsetHeight)) + 'px';
        box.querySelectorAll('.lap-sbar-col.is-hover').forEach(c => c.classList.remove('is-hover'));
        col.classList.add('is-hover');
    }
    function hide() { tip.hidden = true; box.querySelectorAll('.lap-sbar-col.is-hover').forEach(c => c.classList.remove('is-hover')); }
    box.querySelectorAll('.lap-sbar-col').forEach(function (col) {
        col.addEventListener('mouseenter', () => show(col));
        col.addEventListener('focus', () => show(col));
        col.addEventListener('blur', hide);
    });
    plot.addEventListener('mouseleave', hide);
    // Label sumbu X dijarangkan menurut lebar layar agar tidak saling tindih
    const labels = Array.from(box.querySelectorAll('.lap-sbar-x'));
    function thinLabels() {
        if (!labels.length || !plot.offsetWidth) return;
        labels.forEach(l => { l.hidden = false; });
        const cols = box.querySelectorAll('.lap-sbar-col');
        const colW = cols.length > 1 ? cols[1].getBoundingClientRect().left - cols[0].getBoundingClientRect().left : plot.offsetWidth;
        if (!(colW > 0)) return;
        const maxW = Math.max.apply(null, labels.map(l => l.getBoundingClientRect().width));
        const step = Math.max(1, Math.ceil((maxW + 8) / colW));
        labels.forEach((l, i) => { l.hidden = i % step !== 0; });
    }
    thinLabels();
    window.addEventListener('resize', thinLabels);
    box.closest('.lap-view') && new MutationObserver(thinLabels).observe(box.closest('.lap-view'), { attributes: true, attributeFilter: ['hidden'] });
})();
</script>

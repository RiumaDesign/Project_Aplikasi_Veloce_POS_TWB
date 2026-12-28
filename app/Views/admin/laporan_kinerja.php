<?php
/**
 * KINERJA TITIK (izin report.performance)
 * Data: $lap_performance dari AdminController::getPerformanceReport().
 */
$rows   = $lap_performance['rows'];
$tot    = $lap_performance['totals'];
$file   = 'laporan_kinerja_titik_' . $lap_period['from'] . '_' . $lap_period['to'];
$title  = 'Kinerja Titik (' . $lap_period['label'] . ')';
$typeLabel = ['outlet' => 'Outlet', 'vm' => 'VM'];
?>
<div class="card lap-card">
    <div class="card-header">
        <h3><?= render_icon('chart', '', 16) ?><span>Kinerja Outlet &amp; Vending Machine</span></h3>
        <div class="lap-export">
            <button type="button" class="btn btn-outline btn-sm" onclick="exportPDF('tbl-lap-kinerja', <?= htmlspecialchars(json_encode($file), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($title, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)"><?= render_icon('laporan', '', 12) ?><span>PDF</span></button>
            <button type="button" class="btn btn-outline btn-sm" onclick="exportCSV('tbl-lap-kinerja', <?= htmlspecialchars(json_encode($file), ENT_QUOTES) ?>)"><?= render_icon('laporan', '', 12) ?><span>CSV</span></button>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data-table m-cards" id="tbl-lap-kinerja" data-m-title="2" data-m-hide="1,7,10">
            <thead>
                <tr>
                    <th>Kode</th><th>Titik</th><th>Tipe</th>
                    <th class="numeric">Omzet</th><th class="numeric">Transaksi</th><th class="numeric">Qty</th>
                    <th class="numeric">Rata-rata/Trx</th><th class="numeric">Kontribusi</th>
                    <th class="numeric">Stok</th><th class="numeric">DO diterima</th><th class="numeric">Qty DO diterima</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="11" class="lap-empty">Belum ada outlet atau vending machine aktif.</td></tr>
            <?php else: foreach ($rows as $r): ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($r['code']) ?></td>
                    <td>
                        <span style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($r['name']) ?></span>
                        <?php if ($r['status'] !== 'active'): ?><span class="badge badge-neutral">Nonaktif</span><?php endif; ?>
                    </td>
                    <td><?= $typeLabel[$r['type']] ?? htmlspecialchars($r['type']) ?></td>
                    <td class="numeric mono" style="font-weight:700;"><?= $lapRp($r['omzet']) ?></td>
                    <td class="numeric mono"><?= $lapNum($r['trx']) ?></td>
                    <td class="numeric mono"><?= $lapNum($r['qty']) ?></td>
                    <td class="numeric mono"><?= $r['type'] === 'vm' ? '<span class="lap-muted" title="VM dicatat per hitungan, bukan per struk">-</span>' : $lapRp($r['avg']) ?></td>
                    <td class="numeric mono"><?= $lapPct($r['share']) ?></td>
                    <td class="numeric mono"><?= $lapNum($r['stok']) ?></td>
                    <td class="numeric mono"><?= $lapNum($r['do_docs']) ?></td>
                    <td class="numeric mono"><?= $lapNum($r['do_qty']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
            <?php if ($rows): ?>
            <tfoot>
                <?php foreach (['outlet' => 'Subtotal outlet', 'vm' => 'Subtotal VM'] as $grpType => $grpLabel):
                    $grp = array_filter($rows, fn($x) => $x['type'] === $grpType);
                    if (!$grp) continue;
                    $gOm = array_sum(array_column($grp, 'omzet')); $gTrx = array_sum(array_column($grp, 'trx')); ?>
                <tr class="lap-subtotal">
                    <td colspan="3"><?= $grpLabel ?> (<?= count($grp) ?> titik)</td>
                    <td class="numeric mono"><?= $lapRp($gOm) ?></td>
                    <td class="numeric mono"><?= $lapNum($gTrx) ?></td>
                    <td class="numeric mono"><?= $lapNum(array_sum(array_column($grp, 'qty'))) ?></td>
                    <td class="numeric mono"><?= $grpType === 'vm' ? '-' : $lapRp($gTrx > 0 ? $gOm / $gTrx : 0) ?></td>
                    <td class="numeric mono"><?= $lapPct($tot['omzet'] > 0 ? $gOm / $tot['omzet'] * 100 : 0) ?></td>
                    <td class="numeric mono"><?= $lapNum(array_sum(array_column($grp, 'stok'))) ?></td>
                    <td class="numeric mono"><?= $lapNum(array_sum(array_column($grp, 'do_docs'))) ?></td>
                    <td class="numeric mono"><?= $lapNum(array_sum(array_column($grp, 'do_qty'))) ?></td>
                </tr>
                <?php endforeach; ?>
                <tr class="lap-total">
                    <td colspan="3">Total</td>
                    <td class="numeric mono"><?= $lapRp($tot['omzet']) ?></td>
                    <td class="numeric mono"><?= $lapNum($tot['trx']) ?></td>
                    <td class="numeric mono"><?= $lapNum($tot['qty']) ?></td>
                    <td class="numeric mono">-</td>
                    <td class="numeric mono"><?= $tot['omzet'] > 0 ? '100%' : '0%' ?></td>
                    <td class="numeric mono"><?= $lapNum($tot['stok']) ?></td>
                    <td class="numeric mono"><?= $lapNum($tot['do_docs']) ?></td>
                    <td class="numeric mono"><?= $lapNum($tot['do_qty']) ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <div class="card-footer lap-note">
        Klik judul kolom untuk mengurutkan. Stok Saat Ini adalah posisi stok di titik hari ini (tidak mengikuti periode).
        DO Diterima menghitung Delivery Order berstatus diterima dengan tanggal DO di dalam periode.
    </div>
</div>

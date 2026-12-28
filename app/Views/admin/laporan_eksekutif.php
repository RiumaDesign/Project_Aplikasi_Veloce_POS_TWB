<?php
/**
 * RINGKASAN EKSEKUTIF (izin report.executive)
 * Satu halaman siap cetak. Data: $lap_executive dari AdminController::getExecutiveSummary().
 * Kop memakai identitas perusahaan dari Pengaturan Sistem ($company_profile).
 */
$ex   = $lap_executive;
$cur  = $ex['current'];
$prev = $ex['previous'];
$typeLabel = ['outlet' => 'Outlet', 'vm' => 'VM'];
$changeBadge = static function (?float $pct): string {
    if ($pct === null) return '<span class="lap-change lap-change-flat">Tidak ada pembanding</span>';
    $cls  = $pct > 0 ? 'lap-change-up' : ($pct < 0 ? 'lap-change-down' : 'lap-change-flat');
    $sign = $pct > 0 ? '+' : '';
    return '<span class="lap-change ' . $cls . '">' . $sign . number_format($pct, 1, ',', '.') . '%</span>';
};
$tunaiPct = $cur['omzet'] > 0 ? $cur['omzet_tunai'] / $cur['omzet'] * 100 : 0;
$qrisPct  = $cur['omzet'] > 0 ? $cur['omzet_qris'] / $cur['omzet'] * 100 : 0;
$outletPct = $cur['omzet'] > 0 ? $cur['omzet_outlet'] / $cur['omzet'] * 100 : 0;
$vmPct     = $cur['omzet'] > 0 ? $cur['omzet_vm'] / $cur['omzet'] * 100 : 0;
$contact  = array_filter([$company_profile['address'], $company_profile['phone'] !== '' ? 'Telp ' . $company_profile['phone'] : '', $company_profile['email']]);
?>
<article class="card lap-exec" aria-label="Ringkasan Eksekutif">
    <header class="lap-exec-head">
        <div>
            <div class="lap-exec-company"><?= htmlspecialchars($company_profile['name']) ?></div>
            <?php if ($contact): ?><div class="lap-exec-contact"><?= htmlspecialchars(implode(' · ', $contact)) ?></div><?php endif; ?>
        </div>
        <div class="lap-exec-meta">
            <div class="lap-exec-title">Ringkasan Eksekutif</div>
            <div>Periode <?= htmlspecialchars($lap_period['label']) ?></div>
            <div>Pembanding <?= htmlspecialchars($lap_period['prev_label']) ?></div>
            <div>Dicetak <?= tanggal_id('d M Y H:i') ?> WIB</div>
        </div>
    </header>

    <section class="lap-exec-section">
        <h2 class="lap-exec-h">Penjualan</h2>
        <div class="lap-exec-kpis">
            <div class="lap-exec-kpi">
                <span class="lap-exec-kpi-label">Omzet</span>
                <span class="lap-exec-kpi-val"><?= $lapRp($cur['omzet']) ?></span>
                <span class="lap-exec-kpi-sub"><?= $changeBadge($ex['change_omzet']) ?> sebelumnya <?= $lapRp($prev['omzet']) ?></span>
            </div>
            <div class="lap-exec-kpi">
                <span class="lap-exec-kpi-label">Transaksi</span>
                <span class="lap-exec-kpi-val"><?= $lapNum($cur['trx']) ?></span>
                <span class="lap-exec-kpi-sub"><?= $changeBadge($ex['change_trx']) ?> sebelumnya <?= $lapNum($prev['trx']) ?></span>
                <span class="lap-exec-kpi-sub"><?= $lapNum($cur['qty']) ?> pcs terjual</span>
            </div>
            <div class="lap-exec-kpi">
                <span class="lap-exec-kpi-label">Outlet / VM</span>
                <div class="lap-split" aria-hidden="true">
                    <span class="lap-split-outlet" style="width:<?= round($outletPct, 1) ?>%"></span>
                    <span class="lap-split-vm" style="width:<?= round($vmPct, 1) ?>%"></span>
                </div>
                <span class="lap-exec-kpi-sub">Outlet <?= $lapRp($cur['omzet_outlet']) ?> (<?= $lapPct($outletPct) ?>)</span>
                <span class="lap-exec-kpi-sub">VM <?= $lapRp($cur['omzet_vm']) ?> (<?= $lapPct($vmPct) ?>)</span>
            </div>
            <div class="lap-exec-kpi">
                <span class="lap-exec-kpi-label">Tunai / QRIS</span>
                <div class="lap-split" aria-hidden="true">
                    <span class="lap-split-tunai" style="width:<?= round($tunaiPct, 1) ?>%"></span>
                    <span class="lap-split-qris" style="width:<?= round($qrisPct, 1) ?>%"></span>
                </div>
                <span class="lap-exec-kpi-sub">Tunai <?= $lapRp($cur['omzet_tunai']) ?> (<?= $lapPct($tunaiPct) ?>)</span>
                <span class="lap-exec-kpi-sub">QRIS <?= $lapRp($cur['omzet_qris']) ?> (<?= $lapPct($qrisPct) ?>)</span>
            </div>
        </div>
    </section>

    <div class="lap-exec-cols">
        <section class="lap-exec-section">
            <h2 class="lap-exec-h">Top 5 Produk</h2>
            <table class="lap-exec-table" id="tbl-lap-eksekutif-produk">
                <thead><tr><th>#</th><th>Produk</th><th class="numeric">Qty</th><th class="numeric">Omzet</th></tr></thead>
                <tbody>
                <?php if (!$ex['top_products']): ?>
                    <tr><td colspan="4" class="lap-empty">Belum ada penjualan.</td></tr>
                <?php else: foreach ($ex['top_products'] as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= htmlspecialchars($r['nama']) ?></td>
                        <td class="numeric"><?= $lapNum($r['qty']) ?></td>
                        <td class="numeric"><?= $lapRp($r['omzet']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </section>
        <section class="lap-exec-section">
            <h2 class="lap-exec-h">Top 5 Titik</h2>
            <table class="lap-exec-table" id="tbl-lap-eksekutif-titik">
                <thead><tr><th>#</th><th>Titik</th><th class="numeric">Transaksi</th><th class="numeric">Omzet</th></tr></thead>
                <tbody>
                <?php if (!$ex['top_locations']): ?>
                    <tr><td colspan="4" class="lap-empty">Belum ada penjualan.</td></tr>
                <?php else: foreach ($ex['top_locations'] as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= htmlspecialchars($r['name']) ?> <span class="lap-muted"><?= $typeLabel[$r['type']] ?? '' ?> · <?= htmlspecialchars($r['code']) ?></span></td>
                        <td class="numeric"><?= $lapNum($r['trx']) ?></td>
                        <td class="numeric"><?= $lapRp($r['omzet']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </section>
    </div>

    <section class="lap-exec-section">
        <h2 class="lap-exec-h">Persediaan &amp; Logistik</h2>
        <dl class="lap-exec-ops">
            <div><dt>Stok Gudang Reguler</dt><dd><?= $lapNum($ex['stock']['tunai']) ?> pcs</dd><dd class="lap-muted">posisi saat ini</dd></div>
            <div><dt>Stok Gudang QRIS</dt><dd><?= $lapNum($ex['stock']['qris']) ?> pcs</dd><dd class="lap-muted">posisi saat ini</dd></div>
            <div><dt>Barang Masuk</dt><dd><?= $lapNum($ex['dropin']['docs']) ?> dokumen</dd><dd class="lap-muted"><?= $lapNum($ex['dropin']['qty']) ?> pcs</dd></div>
            <div><dt>Delivery Order</dt><dd><?= $lapNum($ex['do']['docs']) ?> dokumen</dd><dd class="lap-muted"><?= $lapNum($ex['do']['qty']) ?> pcs, tanpa DO batal</dd></div>
            <div><dt>Retur</dt><dd><?= $lapNum($ex['retur']['docs']) ?> dokumen</dd><dd class="lap-muted"><?= $lapNum($ex['retur']['qty']) ?> pcs</dd></div>
        </dl>
    </section>
</article>
<script>
// Aturan cetak (sembunyikan sidebar, topbar, filter) hanya berlaku di halaman ringkasan ini
document.body.classList.add('lap-print-mode');
</script>

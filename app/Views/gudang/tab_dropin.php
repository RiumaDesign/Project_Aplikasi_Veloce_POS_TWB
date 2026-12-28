<?php
/**
 * Tab Barang Masuk (Drop-In): satu form seperti surat jalan.
 * Satu surat jalan = satu vendor dan satu gudang tujuan (Gudang Reguler atau Gudang QRIS).
 * Isi produk diketik langsung per baris; server tetap membuat batch FEFO per baris.
 * Route: gudang.php?tab=dropin
 * JS: assets/js/gudang/barang-masuk.js
 */
$allVendors = $gudangCtrl->getMasterProdukAndVendors()['vendors'];
$allProds   = $gudangCtrl->getAllProducts();
$preProdId  = (int)($_GET['pre_product'] ?? 0);

// Riwayat Barang Masuk dengan filter tanggal datang (filter bersama: app/Views/gudang/_riwayat_filter.php, awalan "bm")
// Tanpa filter: 50 surat jalan terakhir. Dengan filter: semua dalam rentang (maks 500 baris).
require_once APP_PATH . '/Helpers/riwayat_filter.php';
$bmFilter = riwayat_periode('bm');
$db = getDbConnection();
if ($bmFilter['active']) {
    $stmtHist = $db->prepare("SELECT di.*, v.nama_vendor, v.kode_vendor
                               FROM drop_ins di
                               LEFT JOIN vendors v ON v.id = di.vendor_id
                               WHERE di.tanggal_dropin BETWEEN ? AND ?
                               ORDER BY di.tanggal_dropin DESC, di.id DESC LIMIT 500");
    $stmtHist->bind_param('ss', $bmFilter['from'], $bmFilter['to']);
    $stmtHist->execute();
    $resHist = $stmtHist->get_result();
} else {
    $resHist = $db->query("SELECT di.*, v.nama_vendor, v.kode_vendor
                           FROM drop_ins di
                           LEFT JOIN vendors v ON v.id = di.vendor_id
                           ORDER BY di.id DESC LIMIT 50");
}
$recentDropIns = [];
if ($resHist) {
    while ($rh = $resHist->fetch_assoc()) {
        $recentDropIns[] = $rh;
    }
}
$autoNumberDI    = 'DI-' . date('Ymd') . '-' . nomor_acak();
$sessionUserNama = portal_actor_name();
$activeVendors   = array_values(array_filter($allVendors, fn($v) => ($v['status'] ?? 'active') === 'active'));
?>

<div class="card-box">
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('dropin', '', 20) ?> Barang Masuk</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Catat barang yang datang dari vendor sesuai surat jalan. Satu surat jalan untuk satu vendor dan satu gudang.
            </p>
        </div>
    </div>

    <form action="gudang.php?action=handle_dropin" method="POST" id="dropInForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">

        <!-- ===== Data surat jalan ===== -->
        <div class="di-header">
            <div class="form-group di-field-vendor">
                <label class="form-label" for="di_vendor">Vendor *</label>
                <select name="vendor_id" id="di_vendor" class="form-control" required>
                    <option value="">-- Pilih vendor --</option>
                    <?php foreach ($activeVendors as $v): ?>
                        <option value="<?= (int)$v['id'] ?>"><?= htmlspecialchars($v['nama_vendor']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="di_nomor">No. Surat Jalan *</label>
                <input type="text" name="nomor_dropin" id="di_nomor" class="form-control" value="<?= htmlspecialchars($autoNumberDI) ?>" required style="font-family: var(--font-mono); font-weight: 700;">
            </div>
            <div class="form-group">
                <label class="form-label" for="di_tanggal">Tanggal Datang *</label>
                <input type="date" name="tanggal_dropin" id="di_tanggal" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
            </div>
            <fieldset class="form-group di-segment">
                <legend class="form-label">Masuk ke *</legend>
                <div class="di-segment-options">
                    <label class="di-seg di-seg-tunai">
                        <input type="radio" name="stock_type" value="TUNAI" checked>
                        <span><?= render_icon('cash', '', 15) ?> Gudang Reguler</span>
                    </label>
                    <label class="di-seg di-seg-qris">
                        <input type="radio" name="stock_type" value="QRIS">
                        <span><?= render_icon('qrcode', '', 15) ?> Gudang QRIS</span>
                    </label>
                </div>
            </fieldset>
        </div>

        <div class="di-meta">
            <?php if ($sessionUserNama !== ''): ?>
                <input type="hidden" name="petugas_nama" value="<?= htmlspecialchars($sessionUserNama) ?>">
                <span class="di-meta-petugas"><?= render_icon('user', '', 14) ?> Diterima oleh: <strong><?= htmlspecialchars($sessionUserNama) ?></strong></span>
            <?php else: ?>
                <label class="form-label" for="di_petugas" style="margin:0;">Diterima oleh *</label>
                <input type="text" name="petugas_nama" id="di_petugas" class="form-control" required style="max-width: 260px;">
            <?php endif; ?>
            <details class="di-note">
                <summary>+ Tambah catatan</summary>
                <input type="text" name="keterangan" class="form-control" aria-label="Catatan barang masuk" placeholder="Misalnya: kiriman reguler mingguan">
            </details>
        </div>

        <!-- ===== Daftar produk (diisi per baris) ===== -->
        <div class="di-items">
            <div class="di-items-head" aria-hidden="true">
                <span>Produk</span>
                <span>Qty (pcs)</span>
                <span>Kedaluwarsa</span>
                <span></span>
            </div>
            <div id="diRows" class="di-rows"></div>
            <div id="diEmpty" class="di-empty">Pilih vendor dulu, lalu isi produk yang datang.</div>
            <button type="button" id="diAddRow" class="btn btn-outline btn-sm di-add-row" disabled>
                <?= render_icon('package', '', 14) ?> + Tambah baris
            </button>
        </div>

        <div id="diError" class="di-error" role="alert" hidden></div>

        <!-- ===== Ringkasan & simpan ===== -->
        <div class="di-footer">
            <span id="diSummary" class="di-summary" aria-live="polite">0 produk · 0 pcs</span>
            <div class="di-footer-actions">
                <button type="button" id="diReset" class="btn btn-outline">Kosongkan</button>
                <button type="submit" id="diSubmit" class="btn btn-primary" style="padding: 10px 24px;">
                    <?= render_icon('approval', '', 16) ?> Simpan Barang Masuk
                </button>
            </div>
        </div>
    </form>

    <!-- ================= RIWAYAT BARANG MASUK ================= -->
    <div id="riwayatBM" style="margin-top: 40px; border-top: 1px solid var(--border-color); padding-top: 24px; scroll-margin-top: 80px;">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
            <div>
                <h3 style="font-size: 15px; font-weight: 800;">
                    <?= render_icon('clipboard', '', 18) ?> Riwayat Barang Masuk
                </h3>
                <span style="font-size: 12px; color: var(--text-muted);">Surat jalan barang masuk ke Gudang Sentral</span>
            </div>
            <span style="font-size: 12px; color: var(--text-muted);" aria-live="polite"><?= htmlspecialchars(riwayat_count_text($bmFilter, count($recentDropIns), 'surat jalan'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <?= riwayat_filter_form('dropin', $bmFilter, 'riwayatBM', 'Filter tanggal barang masuk') ?>

        <div class="table-responsive">
            <table class="data-table doc-htable">
                <thead>
                    <tr>
                        <th>No. surat jalan</th>
                        <th>Tanggal masuk</th>
                        <th>Vendor</th>
                        <th>Gudang tujuan</th>
                        <th class="numeric">Produk</th>
                        <th class="numeric">Qty</th>
                        <th>Penerima</th>
                    </tr>
                </thead>
                <tbody id="bmHistBody" data-doc-kind="dropin">
                    <?php if (empty($recentDropIns)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 28px; color: var(--text-muted);">
                                <?= $bmFilter['active'] ? 'Tidak ada barang masuk pada periode ini.' : 'Belum ada riwayat barang masuk di sistem.' ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentDropIns as $di): $diQris = ($di['stock_type'] ?? 'TUNAI') === 'QRIS'; ?>
                            <tr data-doc="<?= htmlspecialchars(json_encode(['id' => (int)$di['id'], 'no' => $di['nomor_dropin']], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                <td><button type="button" class="doc-open mono" aria-haspopup="dialog" title="Lihat rincian"><?= htmlspecialchars($di['nomor_dropin']) ?></button></td>
                                <td><?= htmlspecialchars(tanggal_id('j M Y', (int)strtotime($di['tanggal_dropin']))) ?></td>
                                <td style="font-weight: 600;"><?= htmlspecialchars($di['nama_vendor'] ?? '-') ?></td>
                                <td><span class="badge <?= $diQris ? 'badge-purple' : 'badge-green' ?>" style="font-size: 11px;"><?= $diQris ? 'Gudang QRIS' : 'Gudang Reguler' ?></span></td>
                                <td class="numeric"><?= (int)$di['total_item'] ?></td>
                                <td class="numeric" style="font-weight: 700; color: var(--color-success);">+<?= number_format((int)$di['total_qty'], 0, ',', '.') ?> pcs</td>
                                <td><?= htmlspecialchars($di['petugas_nama'] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($recentDropIns): ?><p class="doc-hist-foot">Klik nomor surat jalan untuk melihat rincian per produk, mencetak, atau menghapus.</p><?php endif; ?>
    </div>
</div>

<script>
// Data produk aktif untuk daftar produk per vendor (diisi dari DB, bukan contoh)
window._masterDropInProducts = <?= json_encode(array_values(array_map(function($p) {
    return [
        'id'        => (int)$p['id'],
        'nama'      => $p['nama'],
        'vendor_id' => (int)($p['vendor_id'] ?? 0),
        'ukuran'    => $p['ukuran'] ?? '',
    ];
}, $allProds)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
// Dari tombol "+ Pasokan Masuk" pada banner stok menipis: produk yang langsung diisi ke baris pertama
window._dropInPreProduct = <?= (int)$preProdId ?>;
</script>

<?php
/**
 * Tab Retur & Karantina: barang rusak atau kedaluwarsa dipindahkan ke ruang karantina Gudang Sentral.
 * Satu form: asal barang, tanggal, dan kronologi di atas, produk diisi per baris. Server membuat satu dokumen per produk
 * (nomor dasar + "-1", "-2" bila lebih dari satu produk), semuanya dalam satu transaksi.
 * Gudang: asal Gudang Sentral memilih Gudang Reguler atau Gudang QRIS; outlet/VM mengikuti cara bayar lokasinya.
 * "Dicatat oleh" = user yang login (diisi server, tidak dari browser).
 * Route: gudang.php?tab=retur, simpan ke gudang.php?action=handle_retur
 * JS: assets/js/gudang/retur.js
 */
$db = getDbConnection();

// 1. Ambil 4 KPI Eksekutif Karantina
$qKpi = $db->query("SELECT 
    COALESCE(SUM(stock_damaged), 0) as total_rusak,
    COALESCE(SUM(stock_expired), 0) as total_exp,
    COALESCE(SUM(sl.stock_damaged * p.harga), 0) + COALESCE(SUM(sl.stock_expired * p.harga), 0) as estimasi_rugi
    FROM stok_lokasi sl 
    JOIN produk p ON p.id = sl.product_id 
    WHERE sl.location_id = 1");
$kpiData = $qKpi ? $qKpi->fetch_assoc() : ['total_rusak' => 0, 'total_exp' => 0, 'estimasi_rugi' => 0];

$qCountRet = $db->query("SELECT COUNT(*) as total FROM returns");
$totalReturDocs = $qCountRet ? (int)$qCountRet->fetch_assoc()['total'] : 0;

// 2. Inventaris Barang di Ruang Karantina Gudang Sentral
$qQuarantine = $db->query("SELECT p.id, p.nama, p.vendor, p.harga, sl.stock_damaged, sl.stock_expired
                           FROM stok_lokasi sl
                           JOIN produk p ON p.id = sl.product_id
                           WHERE sl.location_id = 1 AND (sl.stock_damaged > 0 OR sl.stock_expired > 0)
                           ORDER BY (sl.stock_damaged + sl.stock_expired) DESC");
$quarantineItems = [];
if ($qQuarantine) {
    while ($q = $qQuarantine->fetch_assoc()) {
        $quarantineItems[] = $q;
    }
}

// 3. Riwayat Berita Acara Retur dengan filter tanggal (filter bersama: app/Views/gudang/_riwayat_filter.php, awalan "ret")
// Tanpa filter: 50 dokumen terakhir. Dengan filter: semua dalam rentang (maks 500 baris).
require_once APP_PATH . '/Helpers/riwayat_filter.php';
$retFilter = riwayat_periode('ret');
$retHistSql = "SELECT r.*, l.name as nama_outlet, l.code as kode_outlet,
                               r.qty as kuantitas, r.reason as alasan, r.return_number as no_retur, r.return_date as tanggal,
                               p.nama as nama_produk, p.harga,
                               COALESCE((SELECT MIN(sb.tanggal_exp)
                                         FROM stok_batches sb
                                         WHERE sb.produk_id = r.product_id
                                           AND sb.status = 'available'
                                           AND sb.qty_tersedia > 0
                                         ORDER BY sb.tanggal_exp ASC, sb.id ASC
                                         LIMIT 1), '-') AS expired_date
                        FROM returns r
                        JOIN locations l ON l.id = r.source_location_id
                        JOIN produk p ON p.id = r.product_id
";
if ($retFilter['active']) {
    $stmtRetHist = $db->prepare($retHistSql . "                        WHERE r.return_date BETWEEN ? AND ?
                        ORDER BY r.return_date DESC, r.id DESC LIMIT 500");
    $stmtRetHist->bind_param('ss', $retFilter['from'], $retFilter['to']);
    $stmtRetHist->execute();
    $qRetHist = $stmtRetHist->get_result();
} else {
    $qRetHist = $db->query($retHistSql . "                        ORDER BY r.id DESC LIMIT 50");
}
$recentRetur = [];
if ($qRetHist) {
    while ($rh = $qRetHist->fetch_assoc()) {
        $recentRetur[] = $rh;
    }
}

// 4. Data form retur: asal barang aktif dan stok yang bisa diretur (angka sama dengan yang dicek server)
$retSources      = $gudangCtrl->getReturSources();
$retStock        = $gudangCtrl->getReturStockData();
$sessionUserNama = $gudangCtrl->currentUserName();
$retGroups = ['central' => 'Gudang Sentral', 'outlet' => 'Outlet', 'vm' => 'Vending Machine'];
?>

<div class="card-box">
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('refresh', '', 20) ?> Retur</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Catat barang rusak atau kedaluwarsa yang dipindahkan ke ruang karantina Gudang Sentral.
            </p>
        </div>
    </div>

    <form action="gudang.php?action=handle_retur" method="POST" id="retForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">

        <!-- ===== Data retur ===== -->
        <div class="di-header ret-header">
            <div class="form-group">
                <label class="form-label" for="ret_source">Asal Barang *</label>
                <select name="source_location_id" id="ret_source" class="form-control" required>
                    <option value="">-- Pilih asal barang --</option>
                    <?php foreach ($retGroups as $kind => $groupLabel): ?>
                        <?php $inGroup = array_filter($retSources, fn($s) => $s['kind'] === $kind); ?>
                        <?php if ($inGroup): ?>
                            <optgroup label="<?= htmlspecialchars($groupLabel) ?>">
                                <?php foreach ($inGroup as $s): ?>
                                    <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['name'] . ' (' . $s['code'] . ')') ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="ret_tanggal">Tanggal Retur *</label>
                <input type="date" name="tanggal" id="ret_tanggal" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="form-group ret-gudang">
                <!-- Asal outlet/VM: gudang mengikuti cara bayar lokasi (hanya ditampilkan) -->
                <div id="retGudangFixed">
                    <span class="form-label" id="ret_gudang_label">Gudang</span>
                    <div class="rt-source ret-gudang-pill is-empty" id="retGudangPill" role="note" aria-labelledby="ret_gudang_label" aria-live="polite">
                        <span class="do-av-dot" aria-hidden="true"></span> <span id="retGudangText">Pilih asal barang dulu</span>
                    </div>
                </div>
                <!-- Asal Gudang Sentral: pilih gudang tempat barang rusak berada -->
                <fieldset class="di-segment" id="retGudangChoice" hidden>
                    <legend class="form-label">Gudang *</legend>
                    <div class="di-segment-options">
                        <label class="di-seg di-seg-tunai">
                            <input type="radio" name="stock_type" value="cash" checked disabled>
                            <span><?= render_icon('cash', '', 15) ?> Gudang Reguler</span>
                        </label>
                        <label class="di-seg di-seg-qris">
                            <input type="radio" name="stock_type" value="qris" disabled>
                            <span><?= render_icon('qrcode', '', 15) ?> Gudang QRIS</span>
                        </label>
                    </div>
                </fieldset>
            </div>
        </div>
        <div class="form-group ret-alasan">
            <label class="form-label" for="ret_alasan">Kronologi / Alasan *</label>
            <textarea name="alasan_retur" id="ret_alasan" class="form-control" rows="2" maxlength="<?= \App\Controllers\GudangController::RET_MAX_ALASAN ?>" required
                      placeholder="Jelaskan kapan dan bagaimana barang ditemukan rusak atau kedaluwarsa"></textarea>
        </div>

        <div class="di-meta">
            <span class="di-meta-petugas"><?= render_icon('user', '', 14) ?> Dicatat oleh: <strong><?= htmlspecialchars($sessionUserNama) ?></strong></span>
        </div>

        <p class="do-hint ret-hint">Barang yang diretur dipindahkan ke ruang karantina Gudang Sentral. Satu produk menjadi satu berita acara.</p>

        <!-- ===== Daftar produk (diisi per baris) ===== -->
        <div class="di-items ret-items">
            <div class="di-items-head" aria-hidden="true">
                <span>Produk</span>
                <span>Kondisi</span>
                <span>Qty (pcs)</span>
                <span>Stok di lokasi</span>
                <span></span>
            </div>
            <div id="retRows" class="di-rows"></div>
            <div id="retEmpty" class="di-empty">Pilih asal barang dulu, lalu isi produk yang diretur.</div>
            <button type="button" id="retAddRow" class="btn btn-outline btn-sm di-add-row" disabled>
                <?= render_icon('package', '', 14) ?> + Tambah baris
            </button>
        </div>

        <div id="retError" class="di-error" role="alert" hidden></div>

        <!-- ===== Ringkasan & simpan ===== -->
        <div class="di-footer">
            <span id="retSummary" class="di-summary" aria-live="polite">0 produk · 0 pcs</span>
            <div class="di-footer-actions">
                <button type="button" id="retReset" class="btn btn-outline">Kosongkan</button>
                <button type="submit" id="retSubmit" class="btn btn-primary" style="padding: 10px 24px;">
                    <?= render_icon('approval', '', 16) ?> Simpan ke Karantina
                </button>
            </div>
        </div>
    </form>

    <hr class="ret-sep">

    <!-- 4 Kartu KPI Eksekutif Karantina -->
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 24px;">
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; border-left: 3px solid #f43f5e;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Barang Rusak Fisik</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--color-critical); margin-top: 4px;">
                <?= number_format($kpiData['total_rusak'], 0, ',', '.') ?> <span style="font-size: 13px; font-weight: 500;">pcs</span>
            </div>
        </div>

        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; border-left: 3px solid #f59e0b;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Barang Expired (Kedaluwarsa)</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--color-warning); margin-top: 4px;">
                <?= number_format($kpiData['total_exp'], 0, ',', '.') ?> <span style="font-size: 13px; font-weight: 500;">pcs</span>
            </div>
        </div>

        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; border-left: 3px solid #7c3aed;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Estimasi Kerugian Finansial</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--text-primary); margin-top: 4px;">
                Rp <?= number_format($kpiData['estimasi_rugi'], 0, ',', '.') ?>
            </div>
        </div>

        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Total Dokumen Retur</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--text-secondary); margin-top: 4px;">
                <?= $totalReturDocs ?> <span style="font-size: 13px; font-weight: 500;">Dokumen</span>
            </div>
        </div>
    </div>

    <!-- ================= TABEL AREA KARANTINA GUDANG SENTRAL ================= -->
    <div style="margin-bottom: 34px;">
        <h3 style="font-size: 15px; font-weight: 800; margin-bottom: 12px;">
            <?= render_icon('warning', '', 16) ?> Inventaris Ruang Isolasi / Karantina Gudang Sentral
        </h3>
        <div class="table-responsive">
            <table class="data-table m-cards" data-m-title="1">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Vendor</th>
                        <th style="text-align: right;">Rusak</th>
                        <th style="text-align: right;">Expired</th>
                        <th style="text-align: right;">Retur</th>
                        <th style="text-align: right;">Nilai kerugian</th>
                        <th style="text-align: center;">Status area</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($quarantineItems)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 24px; color: var(--text-muted);">
                                Ruang karantina bersih! Tidak ada unit rusak atau expired yang terisolasi saat ini.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($quarantineItems as $qi): ?>
                            <?php 
                                $totalQ = (int)$qi['stock_damaged'] + (int)$qi['stock_expired'];
                                $valRugi = $totalQ * (int)$qi['harga'];
                            ?>
                            <tr>
                                <td style="font-weight: 700;">
                                    <?= htmlspecialchars($qi['nama']) ?>
                                </td>
                                <td>
                                    <span class="badge badge-gray"><?= htmlspecialchars($qi['vendor']) ?></span>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 800; color: var(--color-critical);">
                                    <?= $qi['stock_damaged'] ?>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 800; color: var(--color-warning);">
                                    <?= $qi['stock_expired'] ?>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 800;">
                                    <?= $totalQ ?> pcs
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 700;">
                                    Rp <?= number_format($valRugi, 0, ',', '.') ?>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge badge-red">Terisolasi</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ================= RIWAYAT BERITA ACARA RETUR ================= -->
    <div id="riwayatRetur" style="border-top: 1px solid var(--border-color); padding-top: 24px; scroll-margin-top: 80px;">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
            <h3 style="font-size: 15px; font-weight: 800;">
                <?= render_icon('clipboard', '', 18) ?> Riwayat Dokumen Berita Acara Serah Terima Retur
            </h3>
            <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                <span style="font-size: 12px; color: var(--text-muted);" aria-live="polite"><?= htmlspecialchars(riwayat_count_text($retFilter, count($recentRetur), 'dokumen'), ENT_QUOTES, 'UTF-8') ?></span>
                <button type="button" class="btn btn-sm btn-outline" onclick="exportReturExcel()">
                    <?= render_icon('chart', '', 14) ?> Export Excel
                </button>
            </div>
        </div>
        <?= riwayat_filter_form('retur', $retFilter, 'riwayatRetur', 'Filter tanggal retur') ?>

        <div class="table-responsive">
            <table class="data-table doc-htable">
                <thead>
                    <tr>
                        <th>No. BAST</th>
                        <th>Tanggal</th>
                        <th>Titik asal</th>
                        <th>Produk</th>
                        <th>Gudang</th>
                        <th class="numeric">Qty</th>
                        <th>Alasan</th>
                    </tr>
                </thead>
                <tbody data-doc-kind="retur">
                    <?php if (empty($recentRetur)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 24px; color: var(--text-muted);">
                                <?= $retFilter['active'] ? 'Tidak ada dokumen retur pada periode ini.' : 'Belum ada riwayat dokumen retur.' ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php
                            $retJenis = ['rusak' => 'Barang rusak', 'damaged' => 'Barang rusak', 'expired' => 'Expired', 'cacat_kemasan' => 'Cacat kemasan'];
                        ?>
                        <?php foreach ($recentRetur as $ret):
                            $retQris = ($ret['stock_type'] ?? 'cash') === 'qris';
                            $retData = [
                                'id' => (int)$ret['id'], 'no' => (string)$ret['no_retur'], 'tanggal' => (string)$ret['tanggal'],
                                'tgl_print' => date('d/m/Y', strtotime($ret['tanggal'])),
                                'asal' => ($ret['kode_outlet'] ?? '-') . ' · ' . ($ret['nama_outlet'] ?? '-'),
                                'produk' => (string)($ret['nama_produk'] ?? '-'), 'qty' => (int)($ret['kuantitas'] ?? 0),
                                'gudang' => $retQris ? 'qris' : 'cash', 'expired' => (string)($ret['expired_date'] ?? ''),
                                'jenis' => $retJenis[$ret['return_type'] ?? ''] ?? ucfirst((string)($ret['return_type'] ?? '-')),
                                'alasan' => (string)($ret['alasan'] ?? $ret['catatan'] ?? ''), 'petugas' => (string)($ret['created_by'] ?? ''),
                            ];
                        ?>
                            <tr data-doc="<?= htmlspecialchars(json_encode($retData, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                <td><button type="button" class="doc-open mono" aria-haspopup="dialog" title="Lihat rincian"><?= htmlspecialchars($ret['no_retur']) ?></button></td>
                                <td><?= htmlspecialchars(tanggal_id('j M Y', (int)strtotime($ret['tanggal']))) ?></td>
                                <td><?= htmlspecialchars($ret['nama_outlet'] ?? '-') ?> <span class="doc-sub-inline"><?= htmlspecialchars($ret['kode_outlet'] ?? '') ?></span></td>
                                <td style="font-weight: 600;"><?= htmlspecialchars($ret['nama_produk'] ?? '-') ?></td>
                                <td><span class="badge <?= $retQris ? 'badge-purple' : 'badge-green' ?>" style="font-size: 11px;"><?= $retQris ? 'Gudang QRIS' : 'Gudang Reguler' ?></span></td>
                                <td class="numeric" style="font-weight: 700; color: var(--color-critical);"><?= number_format($ret['kuantitas'] ?? 0, 0, ',', '.') ?> pcs</td>
                                <td class="doc-clip"><?= htmlspecialchars($ret['alasan'] ?? $ret['catatan'] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($recentRetur)): ?><p class="doc-hist-foot">Klik nomor BAST untuk melihat rincian, mencetak, atau menghapus.</p><?php endif; ?>
    </div>
</div>

<script>
// Data form Retur (assets/js/gudang/retur.js): asal barang, produk, stok per lokasi outlet/VM, stok Gudang Reguler/QRIS per produk
window._retSources = <?= json_encode($retSources, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window._retStock = <?= json_encode($retStock, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

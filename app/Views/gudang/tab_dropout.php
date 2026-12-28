<?php
/**
 * Tab Kirim Barang (Delivery Order).
 * Form DO berupa matriks: baris = produk, kolom = tujuan yang dicentang. Satu kiriman bisa ke beberapa tujuan;
 * server membuat satu DO per tujuan yang punya qty, semuanya dalam satu transaksi.
 * Gudang asal (Tunai/QRIS) mengikuti cara bayar tujuan; stok dikurangi per batch dengan kedaluwarsa terdekat lebih dulu.
 * "Dikirim oleh" = user gudang yang login (diisi server, tidak dari browser).
 * Route: gudang.php?tab=dropout
 * JS: assets/js/gudang/kirim-barang.js
 */
$allLocations = $gudangCtrl->getAllLocations();
$preDestId    = (int)($_GET['pre_destination'] ?? 0);
$preProdId    = (int)($_GET['pre_product'] ?? 0);

// Dari Monitoring (?pre_destination=ID&pre_items=PID:QTY,PID:QTY): produk + saran qty untuk tujuan itu.
// Hanya mengisi form; qty dibatasi stok gudang di JS (doApplyPrefill), server tetap memvalidasi saat Kirim DO.
$preItems = [];
if ($preDestId > 0 && isset($_GET['pre_items']) && is_string($_GET['pre_items'])) {
    foreach (array_slice(explode(',', $_GET['pre_items']), 0, 100) as $pair) {
        if (preg_match('/^\s*(\d{1,9}):(\d{1,6})\s*$/', $pair, $m) && (int)$m[1] > 0 && (int)$m[2] > 0 && !isset($preItems[(int)$m[1]])) {
            $preItems[(int)$m[1]] = ['id' => (int)$m[1], 'qty' => (int)$m[2], 'nama' => ''];
        }
    }
    if ($preItems) {
        $dbPre = getDbConnection();
        $res = $dbPre->query('SELECT id, nama FROM produk WHERE id IN (' . implode(',', array_keys($preItems)) . ')');
        while ($res && $r = $res->fetch_assoc()) $preItems[(int)$r['id']]['nama'] = (string)$r['nama'];
        $preItems = array_values(array_filter($preItems, fn($it) => $it['nama'] !== ''));
    }
}

// Tujuan DO: outlet dan VM yang aktif (Gudang Sentral ID 1 tidak termasuk)
$doDestOutlets = [];
$doDestVms     = [];
foreach ($allLocations as $l) {
    if ((int)$l['id'] === 1 || ($l['type'] ?? '') === 'warehouse' || ($l['status'] ?? 'active') !== 'active') continue;
    if (($l['type'] ?? '') === 'vm') $doDestVms[] = $l;
    else $doDestOutlets[] = $l;
}

// Ketersediaan stok per produk di Gudang Reguler dan Gudang QRIS (batch berstatus available)
$db = getDbConnection();
$doProducts = [];
$resAvail = $db->query("SELECT p.id, p.nama, p.ukuran, COALESCE(v.nama_vendor, p.vendor) AS vendor_nama,
                               SUM(CASE WHEN sb.sumber_stok = 'TUNAI' THEN sb.qty_tersedia ELSE 0 END) AS avail_tunai,
                               SUM(CASE WHEN sb.sumber_stok = 'QRIS'  THEN sb.qty_tersedia ELSE 0 END) AS avail_qris
                        FROM stok_batches sb
                        JOIN produk p ON p.id = sb.produk_id
                        LEFT JOIN vendors v ON v.id = p.vendor_id
                        WHERE sb.status = 'available' AND sb.qty_tersedia > 0
                        GROUP BY p.id, p.nama, p.ukuran, v.nama_vendor, p.vendor
                        ORDER BY vendor_nama ASC, p.nama ASC");
if ($resAvail) {
    while ($ra = $resAvail->fetch_assoc()) {
        $doProducts[] = [
            'id'          => (int)$ra['id'],
            'nama'        => (string)$ra['nama'],
            'ukuran'      => (string)($ra['ukuran'] ?? ''),
            'vendor'      => (string)($ra['vendor_nama'] ?? ''),
            'avail_tunai' => (int)$ra['avail_tunai'],
            'avail_qris'  => (int)$ra['avail_qris'],
        ];
    }
}

// Riwayat DO dengan filter tanggal kirim (filter bersama: app/Views/gudang/_riwayat_filter.php, awalan "do")
// Tanpa filter: 50 surat jalan terakhir. Dengan filter: semua dalam rentang (maks 500 baris).
require_once APP_PATH . '/Helpers/riwayat_filter.php';
$doFilter = riwayat_periode('do');
if ($doFilter['active']) {
    $stmtDOHist = $db->prepare("SELECT do.*, l.name as destination_name, l.code as destination_code
                                FROM delivery_orders do
                                JOIN locations l ON l.id = do.destination_location_id
                                WHERE do.do_date BETWEEN ? AND ?
                                ORDER BY do.do_date DESC, do.id DESC LIMIT 500");
    $stmtDOHist->bind_param('ss', $doFilter['from'], $doFilter['to']);
    $stmtDOHist->execute();
    $qDOHist = $stmtDOHist->get_result();
} else {
    $qDOHist = $db->query("SELECT do.*, l.name as destination_name, l.code as destination_code
                           FROM delivery_orders do
                           JOIN locations l ON l.id = do.destination_location_id
                           ORDER BY do.id DESC LIMIT 50");
}
$recentDOs = [];
if ($qDOHist) {
    while ($rd = $qDOHist->fetch_assoc()) {
        $recentDOs[] = $rd;
    }
}
$doCountText = riwayat_count_text($doFilter, count($recentDOs), 'surat jalan');

// Nama yang sama dengan yang disimpan server sebagai delivery_orders.driver_name
$sessionUserNama = $gudangCtrl->currentUserName();

// Tujuan untuk JS matriks (urutan sama dengan daftar centang: outlet lalu VM)
$doDestinations = [];
foreach (array_merge($doDestOutlets, $doDestVms) as $dl) {
    $doDestinations[] = [
        'id'      => (int)$dl['id'],
        'code'    => (string)$dl['code'],
        'name'    => (string)$dl['name'],
        'type'    => ($dl['type'] ?? '') === 'vm' ? 'vm' : 'outlet',
        'payment' => strtolower((string)($dl['payment_method'] ?? '')) === 'qris' ? 'qris' : 'cash',
    ];
}

// Kartu tujuan: kode + label gudang sumber (warna Tunai/QRIS) + nama. Checkbox asli tetap dipakai (keyboard & pembaca layar).
$doDestCheckbox = function (array $l) use ($preDestId) {
    $isQris = strtolower((string)($l['payment_method'] ?? '')) === 'qris';
    return sprintf(
        '<label class="do-dest-item %s"><input type="checkbox" name="destinations[]" value="%d" class="do-dest-cb" data-type="%s"%s>'
        . '<span class="do-dest-check" aria-hidden="true"></span>'
        . '<span class="do-dest-body"><span class="do-dest-top"><span class="do-dest-code">%s</span><span class="do-dest-pay">%s</span></span>'
        . '<span class="do-dest-name">%s</span></span></label>',
        $isQris ? 'is-qris' : 'is-tunai',
        (int)$l['id'],
        ($l['type'] ?? '') === 'vm' ? 'vm' : 'outlet',
        $preDestId === (int)$l['id'] ? ' checked' : '',
        htmlspecialchars((string)$l['code']),
        $isQris ? 'QRIS' : 'Tunai',
        htmlspecialchars((string)$l['name'])
    );
};
?>

<div class="card-box">
    <!-- Header Tab & Switcher Sub-Fitur -->
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('truck', '', 20) ?> Distribusi Delivery Order (DO)</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Kirim barang dari gudang ke outlet dan vending machine.
            </p>
        </div>
    </div><!-- .card-header-flex -->

    <!-- ================= FORMULIR DELIVERY ORDER ================= -->
    <div id="sectionDOForm">
        <form action="gudang.php?action=handle_dropout_do" method="POST" id="doForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">

            <!-- ===== Data pengiriman ===== -->
            <div class="do-top">
                <div class="form-group do-date">
                    <label class="form-label" for="do_tanggal">Tanggal Kirim *</label>
                    <input type="date" name="do_date" id="do_tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="di-meta do-meta">
                    <span class="di-meta-petugas"><?= render_icon('user', '', 14) ?> Dikirim oleh: <strong><?= htmlspecialchars($sessionUserNama) ?></strong></span>
                    <details class="di-note">
                        <summary>+ Tambah catatan</summary>
                        <input type="text" name="notes" id="do_catatan" class="form-control" maxlength="1000" aria-label="Catatan pengiriman" placeholder="Misalnya: stok untuk akhir pekan">
                    </details>
                </div>
            </div>

            <!-- ===== Pilih tujuan (boleh lebih dari satu) ===== -->
            <fieldset class="do-dest" aria-describedby="doDestHint">
                <legend class="form-label do-dest-legend">Tujuan *</legend>
                <div class="do-dest-bar">
                    <p id="doDestHint" class="do-hint">Pilih satu atau beberapa tujuan. Satu tujuan = satu surat jalan.</p>
                    <div class="do-dest-bar-right">
                        <span class="do-dest-total" id="doDestTotal" aria-live="polite">0 tujuan dipilih</span>
                        <button type="button" class="btn btn-outline btn-sm" id="doPickNone">Hapus pilihan</button>
                    </div>
                </div>
                <div class="do-dest-legend-pills" aria-hidden="true">
                    <span class="do-legend-item"><span class="do-dest-pay is-tunai">Tunai</span> diambil dari Gudang Reguler</span>
                    <span class="do-legend-item"><span class="do-dest-pay is-qris">QRIS</span> diambil dari Gudang QRIS</span>
                </div>
                <?php if ($doDestOutlets): ?>
                    <div class="do-dest-group" role="group" aria-labelledby="doDestOutletTitle">
                        <div class="do-dest-head">
                            <span class="do-dest-title" id="doDestOutletTitle">Outlet</span>
                            <span class="do-dest-count" data-count-for="outlet">0 dari <?= count($doDestOutlets) ?></span>
                            <button type="button" class="do-dest-link" id="doPickOutlets">Pilih semua outlet</button>
                        </div>
                        <div class="do-dest-grid">
                            <?php foreach ($doDestOutlets as $dl) echo $doDestCheckbox($dl); ?>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ($doDestVms): ?>
                    <div class="do-dest-group" role="group" aria-labelledby="doDestVmTitle">
                        <div class="do-dest-head">
                            <span class="do-dest-title" id="doDestVmTitle">Vending Machine</span>
                            <span class="do-dest-count" data-count-for="vm">0 dari <?= count($doDestVms) ?></span>
                            <button type="button" class="do-dest-link" id="doPickVms">Pilih semua VM</button>
                        </div>
                        <div class="do-dest-grid">
                            <?php foreach ($doDestVms as $dl) echo $doDestCheckbox($dl); ?>
                        </div>
                    </div>
                <?php endif; ?>
            </fieldset>

            <!-- ===== Matriks produk x tujuan ===== -->
            <div class="do-matrix-block">
                <div id="doPrefillNote" class="do-prefill-note" role="status" hidden></div>
                <div class="do-matrix-title" id="doMatrixTitle">Produk yang dikirim (pcs per tujuan)</div>
                <div class="do-matrix-wrap" id="doMatrixWrap" role="region" aria-labelledby="doMatrixTitle" tabindex="0">
                    <table class="do-matrix" id="doMatrix">
                        <thead id="doMatrixHead"></thead>
                        <tbody id="doMatrixBody"></tbody>
                        <tfoot id="doMatrixFoot"></tfoot>
                    </table>
                </div>
                <p id="doMatrixEmpty" class="di-empty">Centang minimal satu tujuan untuk mengisi qty.</p>
                <button type="button" id="doAddProduct" class="btn btn-outline btn-sm di-add-row">
                    <?= render_icon('package', '', 14) ?> + Tambah produk
                </button>
            </div>

            <div id="doError" class="di-error" role="alert" hidden></div>

            <!-- ===== Ringkasan & kirim ===== -->
            <div class="di-footer">
                <span id="doSummary" class="di-summary" aria-live="polite">0 surat jalan · 0 pcs</span>
                <div class="di-footer-actions">
                    <button type="button" id="doReset" class="btn btn-outline">Kosongkan</button>
                    <button type="submit" id="doSubmit" class="btn btn-primary" style="padding: 10px 24px;">
                        <?= render_icon('truck', '', 16) ?> <span id="doSubmitText">Kirim DO</span>
                    </button>
                </div>
            </div>
        </form>

        <script>
        // Stok tersedia per produk di Gudang Reguler dan Gudang QRIS (dari DB saat halaman dibuka)
        window._doProducts = <?= json_encode($doProducts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        // Tujuan aktif (outlet dan VM) untuk kolom matriks
        window._doDestinations = <?= json_encode($doDestinations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        // Dari tombol kirim di tab Stok (?pre_product=ID): produk yang langsung diisi ke baris pertama
        window._doPreProduct = <?= (int)$preProdId ?>;
        // Dari Monitoring: tujuan + produk dengan saran qty (diisi ke matriks, tidak langsung dikirim)
        window._doPreDest  = <?= (int)$preDestId ?>;
        window._doPreItems = <?= json_encode($preItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        </script>

        <!-- Riwayat Delivery Order Terkini (bagian dari mode DO) -->
        <div id="riwayatDO" style="margin-top: 38px; border-top: 1px solid var(--border-color); padding-top: 24px; scroll-margin-top: 80px;">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
                <h3 style="font-size: 15px; font-weight: 800;">
                    <?= render_icon('clipboard', '', 18) ?> Riwayat Surat Jalan Delivery Order
                </h3>
                <span style="font-size: 12px; color: var(--text-muted);" aria-live="polite"><?= htmlspecialchars($doCountText, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <?= riwayat_filter_form('dropout', $doFilter, 'riwayatDO', 'Filter tanggal kirim') ?>

            <div class="table-responsive">
                <table class="data-table doc-htable">
                    <thead>
                        <tr>
                            <th>No. DO</th>
                            <th>Tanggal kirim</th>
                            <th>Tujuan</th>
                            <th>Sumber gudang</th>
                            <th>Petugas</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody data-doc-kind="dropout">
                        <?php if (empty($recentDOs)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 24px; color: var(--text-muted);">
                                    <?= $doFilter['active'] ? 'Tidak ada surat jalan pada periode ini.' : 'Belum ada pengiriman DO tercatat.' ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php
                                // Status dari kolom delivery_orders.status (draft, sent, received, cancelled)
                                $doStatusMap = [
                                    'draft'     => ['Draf', 'badge-gray'],
                                    'sent'      => ['Dikirim', 'badge-blue'],
                                    'received'  => ['Diterima', 'badge-green'],
                                    'cancelled' => ['Dibatalkan', 'badge-red'],
                                ];
                            ?>
                            <?php foreach ($recentDOs as $rdo):
                                [$doStatusLabel, $doStatusClass] = $doStatusMap[$rdo['status'] ?? ''] ?? [($rdo['status'] ?? '') !== '' ? ucfirst((string)$rdo['status']) : '-', 'badge-gray'];
                                $doDriver = trim((string)($rdo['driver_name'] ?? '')) !== '' ? (string)$rdo['driver_name'] : '-';
                                $doData = [
                                    'id' => (int)$rdo['id'], 'no' => (string)$rdo['do_number'], 'tanggal' => (string)$rdo['do_date'],
                                    'tgl_print' => date('d/m/Y', strtotime($rdo['do_date'])),
                                    'tujuan' => $rdo['destination_code'] . ' · ' . $rdo['destination_name'], 'gudang' => (string)$rdo['stock_type'],
                                    'petugas' => $doDriver, 'status' => $doStatusLabel,
                                ];
                            ?>
                                <tr data-doc="<?= htmlspecialchars(json_encode($doData, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                    <td><button type="button" class="doc-open mono" aria-haspopup="dialog" title="Lihat rincian"><?= htmlspecialchars((string)$rdo['do_number']) ?></button></td>
                                    <td><?= htmlspecialchars(tanggal_id('j M Y', (int)strtotime($rdo['do_date']))) ?></td>
                                    <td style="font-weight: 600;"><?= htmlspecialchars((string)$rdo['destination_name']) ?> <span class="doc-sub-inline"><?= htmlspecialchars((string)$rdo['destination_code']) ?></span></td>
                                    <td><span class="badge <?= $rdo['stock_type'] === 'qris' ? 'badge-purple' : 'badge-green' ?>" style="font-size: 11px;"><?= $rdo['stock_type'] === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler' ?></span></td>
                                    <td><?= htmlspecialchars($doDriver) ?></td>
                                    <td><span class="badge <?= $doStatusClass ?>"><?= htmlspecialchars($doStatusLabel) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($recentDOs)): ?><p class="doc-hist-foot">Klik nomor DO untuk melihat rincian per produk, mencetak surat jalan, atau menghapus.</p><?php endif; ?>
        </div>
    </div><!-- #sectionDOForm -->
</div>

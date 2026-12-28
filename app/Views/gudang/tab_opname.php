<?php
/**
 * Tab 8: Stock Opname Fisik Persediaan & Rekonsiliasi (Dual-Track: Reguler & QRIS)
 * Route: gudang.php?tab=opname
 */
$allLocations = $gudangCtrl->getAllLocations();
$allProds     = $gudangCtrl->getAllProducts();
$auditLocId   = (int)($_GET['audit_location_id'] ?? 1);

// Identifikasi jenis lokasi yang diaudit
$selectedLoc = null;
foreach ($allLocations as $loc) {
    if ((int)$loc['id'] === $auditLocId) {
        $selectedLoc = $loc;
        break;
    }
}
$isWarehouse = ($auditLocId === 1 || ($selectedLoc && $selectedLoc['type'] === 'warehouse'));
$isQrisVm    = ($selectedLoc && $selectedLoc['type'] === 'vm' && $selectedLoc['payment_method'] === 'qris');
$isCashOnly  = ($selectedLoc && !$isWarehouse && !$isQrisVm);

// Ambil stok sistem untuk lokasi terpilih (Dual-Track Reguler & QRIS)
$db = getDbConnection();
$prodSystemStocks = [];

if ($isWarehouse) {
    // Gudang Sentral: stok langsung terbagi atas Reguler dan QRIS di master produk
    $resSS = $db->query("SELECT p.id, p.nama, p.vendor, p.harga,
                                COALESCE(p.stok_gudang_cash, 0) as system_qty_cash,
                                COALESCE(p.stok_gudang_qris, 0) as system_qty_qris,
                                (COALESCE(p.stok_gudang_cash, 0) + COALESCE(p.stok_gudang_qris, 0)) as system_qty
                         FROM produk p
                         ORDER BY p.nama ASC");
} else {
    // Titik Luar (Outlet / VM): stok tercatat di tabel stok_lokasi
    $resSS = $db->query("SELECT p.id, p.nama, p.vendor, p.harga,
                                COALESCE(sl.quantity, 0) as loc_quantity
                         FROM produk p
                         LEFT JOIN stok_lokasi sl ON sl.product_id = p.id AND sl.location_id = $auditLocId
                         ORDER BY p.nama ASC");
}

if ($resSS) {
    while ($r = $resSS->fetch_assoc()) {
        if ($isWarehouse) {
            $r['system_qty_cash'] = (int)$r['system_qty_cash'];
            $r['system_qty_qris'] = (int)$r['system_qty_qris'];
            $r['system_qty']      = (int)$r['system_qty'];
        } else {
            $locQty = (int)($r['loc_quantity'] ?? 0);
            if ($isQrisVm) {
                $r['system_qty_cash'] = 0;
                $r['system_qty_qris'] = $locQty;
                $r['system_qty']      = $locQty;
            } else {
                $r['system_qty_cash'] = $locQty;
                $r['system_qty_qris'] = 0;
                $r['system_qty']      = $locQty;
            }
        }
        $prodSystemStocks[] = $r;
    }
}

// 4 KPI Audit Opname Dual-Track
$qAuditKPI = $db->query("SELECT 
    COUNT(*) as total_docs,
    COALESCE(SUM(CASE WHEN EXISTS (SELECT 1 FROM stock_opname_items soi WHERE soi.opname_id = so.id
        AND (soi.difference_qty_cash <> 0 OR soi.difference_qty_qris <> 0)) THEN 1 ELSE 0 END), 0) as docs_selisih
    FROM stock_opname so");
$auditKpiRow = $qAuditKPI ? $qAuditKPI->fetch_assoc() : ['total_docs' => 0, 'docs_selisih' => 0];

$qVarianceKPI = $db->query("SELECT 
    COALESCE(SUM(difference_qty_cash), 0) as sum_diff_cash,
    COALESCE(SUM(difference_qty_qris), 0) as sum_diff_qris,
    SUM(CASE WHEN difference_qty_cash != 0 OR difference_qty_qris != 0 THEN 1 ELSE 0 END) as total_diff_sku
    FROM stock_opname_items");
$varRow = $qVarianceKPI ? $qVarianceKPI->fetch_assoc() : ['sum_diff_cash' => 0, 'sum_diff_qris' => 0, 'total_diff_sku' => 0];

// Riwayat Sesi Opname dengan rincian selisih Reguler & QRIS
$qOpHist = $db->query("SELECT so.*, l.name as location_name, l.code as location_code,
                              (SELECT COUNT(*) FROM stock_opname_items soi WHERE soi.opname_id = so.id) as total_items,
                              (SELECT COALESCE(SUM(difference_qty_cash), 0) FROM stock_opname_items soi WHERE soi.opname_id = so.id) as sum_diff_cash,
                              (SELECT COALESCE(SUM(difference_qty_qris), 0) FROM stock_opname_items soi WHERE soi.opname_id = so.id) as sum_diff_qris,
                              (SELECT COUNT(*) FROM stock_opname_items soi WHERE soi.opname_id = so.id AND (soi.difference_qty_cash != 0 OR soi.difference_qty_qris != 0 OR soi.difference_qty != 0)) as total_selisih
                       FROM stock_opname so
                       JOIN locations l ON l.id = so.location_id
                       ORDER BY so.id DESC LIMIT 50");
$recentOpnames = [];
if ($qOpHist) {
    while ($ro = $qOpHist->fetch_assoc()) {
        $recentOpnames[] = $ro;
    }
}
$autoNumberSOP = 'SOP-' . date('Ymd') . '-' . nomor_acak();
?>

<div class="card-box">
    <!-- Header Tab -->
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('opname', '', 20) ?> Stock Opname Fisik & Rekonsiliasi Dual-Track</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Audit fisik terisolasi antara <strong>Gudang Reguler</strong> dan <strong>Gudang QRIS</strong>, juga stok di outlet dan vending machine, untuk mencocokkan persediaan riil & rekonsiliasi otomatis.
            </p>
        </div>
        <div style="font-size: 12px; color: var(--text-muted); font-family: var(--font-mono);">
            Dual-Track (Reguler vs QRIS) Stock Adjustment Terintegrasi
        </div>
    </div>

    <!-- 4 KPI Audit Opname Dual-Track -->
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 24px;">
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Total Dokumen Selesai</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--text-primary); margin-top: 4px;">
                <?= $auditKpiRow['total_docs'] ?> <span style="font-size: 13px; font-weight: 500;">Dokumen</span>
            </div>
        </div>
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; border-left: 3px solid #f59e0b;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Dokumen Ada Selisih</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--color-warning); margin-top: 4px;">
                <?= $auditKpiRow['docs_selisih'] ?> <span style="font-size: 13px; font-weight: 500;">Sesi</span>
            </div>
        </div>
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; border-left: 3px solid #3b82f6;">
            <div style="font-size: 11px; font-weight: 700; color: var(--primary); text-transform: uppercase;">Selisih Akumulasi Reguler</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: <?= $varRow['sum_diff_cash'] < 0 ? 'var(--color-critical)' : ($varRow['sum_diff_cash'] > 0 ? 'var(--primary)' : 'var(--color-success)') ?>; margin-top: 4px;">
                <?= $varRow['sum_diff_cash'] > 0 ? '+' . $varRow['sum_diff_cash'] : $varRow['sum_diff_cash'] ?> <span style="font-size: 13px; font-weight: 500;">pcs</span>
            </div>
        </div>
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; border-left: 3px solid #10b981;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-success); text-transform: uppercase;">Selisih Akumulasi QRIS</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: <?= $varRow['sum_diff_qris'] < 0 ? 'var(--color-critical)' : ($varRow['sum_diff_qris'] > 0 ? 'var(--color-success)' : 'var(--color-success)') ?>; margin-top: 4px;">
                <?= $varRow['sum_diff_qris'] > 0 ? '+' . $varRow['sum_diff_qris'] : $varRow['sum_diff_qris'] ?> <span style="font-size: 13px; font-weight: 500;">pcs</span>
            </div>
        </div>
    </div>

    <!-- Formulir Audit Opname Interaktif -->
    <form action="gudang.php?action=handle_stock_opname" method="POST" id="opnameForm" onsubmit="return validateOpnameForm()">
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 20px; margin-bottom: 24px;">
            <div class="form-grid-4">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">No. Dokumen Stock Opname</label>
                    <input type="text" name="opname_number" class="form-control" value="<?= $autoNumberSOP ?>" readonly style="font-family: var(--font-mono); font-weight: 700;">
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Lokasi yang Diaudit</label>
                    <select name="location_id" class="form-control" onchange="window.location.href='gudang.php?tab=opname&audit_location_id=' + this.value">
                        <?php foreach ($allLocations as $loc): ?>
                            <option value="<?= (int)$loc['id'] ?>" <?= ($auditLocId === (int)$loc['id']) ? 'selected' : '' ?>>
                                [<?= htmlspecialchars($loc['code']) ?>] <?= htmlspecialchars($loc['name']) ?> (<?= htmlspecialchars(strtoupper($loc['type'])) ?> - <?= htmlspecialchars(strtoupper($loc['payment_method'] ?? '')) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Petugas Auditor / Pemeriksa</label>
                    <input type="text" name="auditor_name" class="form-control" value="<?= htmlspecialchars(portal_actor_name()) ?>" required>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Tanggal Pelaksanaan Audit</label>
                    <input type="date" name="opname_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>

            <div class="form-group" style="margin-top: 14px; margin-bottom: 0;">
                <label class="form-label">Catatan / Keterangan Sesi Opname</label>
                <input type="text" name="notes" class="form-control" placeholder="Contoh: Audit Rutin Dual-Track (Reguler & QRIS) Akhir Bulan...">
            </div>
        </div>

        <!-- Tabel Rekonsiliasi SKU Dual-Track (Reguler vs QRIS) -->
        <div style="margin-bottom: 20px;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                <h3 style="font-size: 15px; font-weight: 800;">
                    <?= render_icon('clipboard', '', 18) ?> Lembar Pencatatan Fisik Dual-Track vs Sistem (Live Variance)
                </h3>
                <span id="badgeOpnameLiveVariance" class="badge badge-green" style="font-size: 12px; padding: 6px 12px;">
                    Semua Item Klop (0 Selisih)
                </span>
            </div>

            <div class="table-responsive">
                <table class="data-table m-cards" id="opnameItemsTable" data-m-title="2" data-m-hide="1">
                    <thead>
                        <tr>
                            <th rowspan="2" style="width: 45px; text-align: center;">No</th>
                            <th rowspan="2" style="min-width: 170px;">Produk</th>
                            <th rowspan="2" style="width: 110px;">Vendor</th>
                            <th colspan="3" style="text-align: center; background: rgba(59, 130, 246, 0.08); border-left: 2px solid #3b82f6; border-right: 1px solid var(--border-color); font-weight: 800; color: var(--primary);">
                                <?= render_icon('cart', '', 13) ?> <?= $isWarehouse ? 'GUDANG REGULER' : 'STOK TUNAI' ?>
                            </th>
                            <th colspan="3" style="text-align: center; background: rgba(16, 185, 129, 0.08); border-left: 2px solid #10b981; border-right: 1px solid var(--border-color); font-weight: 800; color: var(--color-success);">
                                <?= render_icon('dashboard', '', 13) ?> <?= $isWarehouse ? 'GUDANG QRIS' : 'STOK QRIS' ?>
                            </th>
                            <th rowspan="2" style="text-align: center; width: 110px;">Total selisih</th>
                            <th rowspan="2" style="min-width: 180px;">Alasan</th>
                        </tr>
                        <tr>
                            <th style="text-align: right; width: 75px; background: rgba(59, 130, 246, 0.03); border-left: 2px solid #3b82f6;">Sistem</th>
                            <th style="text-align: right; width: 95px; background: rgba(59, 130, 246, 0.03);">Fisik</th>
                            <th style="text-align: center; width: 75px; background: rgba(59, 130, 246, 0.03); border-right: 1px solid var(--border-color);">Selisih</th>
                            <th style="text-align: right; width: 75px; background: rgba(16, 185, 129, 0.03); border-left: 2px solid #10b981;">Sistem</th>
                            <th style="text-align: right; width: 95px; background: rgba(16, 185, 129, 0.03);">Fisik</th>
                            <th style="text-align: center; width: 75px; background: rgba(16, 185, 129, 0.03); border-right: 1px solid var(--border-color);">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($prodSystemStocks)): ?>
                            <tr>
                                <td colspan="11" style="text-align: center; padding: 24px; color: var(--text-muted);">
                                    Tidak ada produk terdaftar untuk diaudit.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($prodSystemStocks as $idx => $ps): ?>
                                <tr class="opname-row">
                                    <td style="font-family: var(--font-mono); color: var(--text-muted); text-align: center;"><?= $idx + 1 ?></td>
                                    <td style="font-weight: 700;">
                                        <input type="hidden" name="items[<?= $idx ?>][product_id]" value="<?= $ps['id'] ?>">
                                        <?= htmlspecialchars($ps['nama']) ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-gray" style="font-size: 11px;"><?= htmlspecialchars($ps['vendor']) ?></span>
                                    </td>
                                    
                                    <!-- JALUR TUNAI -->
                                    <td style="text-align: right; font-family: var(--font-mono); font-weight: 700; background: rgba(59, 130, 246, 0.02); border-left: 2px solid #3b82f6;">
                                        <input type="hidden" name="items[<?= $idx ?>][system_qty_cash]" class="sys-qty-cash" value="<?= $ps['system_qty_cash'] ?>">
                                        <?= $ps['system_qty_cash'] ?>
                                    </td>
                                    <td style="background: rgba(59, 130, 246, 0.02);">
                                        <?php if ($isQrisVm): ?>
                                            <input type="number" name="items[<?= $idx ?>][physical_qty_cash]" class="form-control phys-qty-cash" 
                                                   value="0" readonly
                                                   style="text-align: right; font-family: var(--font-mono); font-weight: 700; background: var(--bg-subtle); color: var(--text-muted); min-height: 36px; padding: 4px 8px;">
                                        <?php else: ?>
                                            <input type="number" name="items[<?= $idx ?>][physical_qty_cash]" class="form-control phys-qty-cash" 
                                                   value="<?= $ps['system_qty_cash'] ?>" min="0" required 
                                                   style="text-align: right; font-family: var(--font-mono); font-weight: 800; min-height: 36px; padding: 4px 8px;" 
                                                   oninput="calculateOpnameRowDual(this)">
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center; background: rgba(59, 130, 246, 0.02); border-right: 1px solid var(--border-color);">
                                        <span class="badge badge-green badge-diff-cash" style="font-family: var(--font-mono); font-size: 11px; padding: 3px 6px;">0</span>
                                    </td>

                                    <!-- JALUR QRIS -->
                                    <td style="text-align: right; font-family: var(--font-mono); font-weight: 700; background: rgba(16, 185, 129, 0.02); border-left: 2px solid #10b981;">
                                        <input type="hidden" name="items[<?= $idx ?>][system_qty_qris]" class="sys-qty-qris" value="<?= $ps['system_qty_qris'] ?>">
                                        <?= $ps['system_qty_qris'] ?>
                                    </td>
                                    <td style="background: rgba(16, 185, 129, 0.02);">
                                        <?php if ($isCashOnly): ?>
                                            <input type="number" name="items[<?= $idx ?>][physical_qty_qris]" class="form-control phys-qty-qris" 
                                                   value="0" readonly
                                                   style="text-align: right; font-family: var(--font-mono); font-weight: 700; background: var(--bg-subtle); color: var(--text-muted); min-height: 36px; padding: 4px 8px;">
                                        <?php else: ?>
                                            <input type="number" name="items[<?= $idx ?>][physical_qty_qris]" class="form-control phys-qty-qris" 
                                                   value="<?= $ps['system_qty_qris'] ?>" min="0" required 
                                                   style="text-align: right; font-family: var(--font-mono); font-weight: 800; min-height: 36px; padding: 4px 8px;" 
                                                   oninput="calculateOpnameRowDual(this)">
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center; background: rgba(16, 185, 129, 0.02); border-right: 1px solid var(--border-color);">
                                        <span class="badge badge-green badge-diff-qris" style="font-family: var(--font-mono); font-size: 11px; padding: 3px 6px;">0</span>
                                    </td>

                                    <!-- TOTAL VARIANCE -->
                                    <td style="text-align: center;">
                                        <span class="badge badge-green badge-diff-total" style="font-family: var(--font-mono); font-size: 11px; padding: 4px 8px;">
                                            0 (Klop)
                                        </span>
                                    </td>

                                    <!-- KETERANGAN -->
                                    <td>
                                        <input type="text" name="items[<?= $idx ?>][reason]" class="form-control item-reason-input" 
                                               placeholder="Catatan jika berselisih..." style="min-height: 36px; font-size: 11px; padding: 4px 8px;">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div style="display: flex; align-items: center; justify-content: flex-end; gap: 14px; border-top: 1px solid var(--border-color); padding-top: 18px;">
            <button type="button" class="btn btn-outline" onclick="copySystemToPhysical()">
                <?= render_icon('refresh', '', 16) ?> Samakan Semua Fisik dengan Sistem
            </button>
            <button type="submit" class="btn btn-primary" style="padding: 10px 28px; font-size: 14px;">
                <?= render_icon('approval', '', 16) ?> Simpan Hasil Opname & Koreksi Sistem
            </button>
        </div>
    </form>

    <!-- Riwayat Sesi Stock Opname -->
    <div id="riwayatOpname" style="margin-top: 38px; border-top: 1px solid var(--border-color); padding-top: 24px; scroll-margin-top: 80px;">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
            <h3 style="font-size: 15px; font-weight: 800;">
                <?= render_icon('clipboard', '', 18) ?> Riwayat stock opname
            </h3>
            <button type="button" class="btn btn-sm btn-outline" onclick="exportOpnameExcel()">
                <?= render_icon('chart', '', 14) ?> Export Excel
            </button>
        </div>

        <div class="table-responsive">
            <table class="data-table doc-htable">
                <thead>
                    <tr>
                        <th>No. dokumen</th>
                        <th>Tanggal</th>
                        <th>Lokasi</th>
                        <th>Petugas</th>
                        <th class="numeric">Produk</th>
                        <th class="numeric">Selisih Reguler</th>
                        <th class="numeric">Selisih QRIS</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody data-doc-kind="opname">
                    <?php if (empty($recentOpnames)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 24px; color: var(--text-muted);">
                                Belum ada riwayat stock opname tercatat.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php
                            $opDiff = function (int $n): string {
                                if ($n === 0) return '<span class="doc-diff is-ok">0</span>';
                                return '<span class="doc-diff ' . ($n > 0 ? 'is-plus' : 'is-minus') . '">' . ($n > 0 ? '+' : '−') . number_format(abs($n), 0, ',', '.') . ' pcs</span>';
                            };
                        ?>
                        <?php foreach ($recentOpnames as $ro):
                            $opSelisih = (int)$ro['total_selisih'];
                            $opData = [
                                'id' => (int)$ro['id'], 'no' => (string)$ro['opname_number'], 'tanggal' => (string)$ro['opname_date'],
                                'lokasi' => $ro['location_code'] . ' · ' . $ro['location_name'], 'petugas' => (string)$ro['auditor_name'],
                                'status' => $opSelisih > 0 ? $opSelisih . ' produk berselisih' : 'Semua cocok', 'notes' => (string)($ro['notes'] ?? ''),
                            ];
                        ?>
                            <tr data-doc="<?= htmlspecialchars(json_encode($opData, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                <td><button type="button" class="doc-open mono" aria-haspopup="dialog" title="Lihat rincian"><?= htmlspecialchars($ro['opname_number']) ?></button></td>
                                <td><?= htmlspecialchars(tanggal_id('j M Y', (int)strtotime($ro['opname_date']))) ?></td>
                                <td style="font-weight: 600;"><?= htmlspecialchars($ro['location_name']) ?> <span class="doc-sub-inline"><?= htmlspecialchars($ro['location_code']) ?></span></td>
                                <td><?= htmlspecialchars($ro['auditor_name']) ?></td>
                                <td class="numeric"><?= (int)$ro['total_items'] ?></td>
                                <td class="numeric"><?= $opDiff((int)$ro['sum_diff_cash']) ?></td>
                                <td class="numeric"><?= $opDiff((int)$ro['sum_diff_qris']) ?></td>
                                <td><span class="badge <?= $opSelisih > 0 ? 'badge-yellow' : 'badge-green' ?>"><?= $opSelisih > 0 ? $opSelisih . ' berselisih' : 'Cocok' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($recentOpnames)): ?><p class="doc-hist-foot">Klik nomor dokumen untuk melihat rincian per produk, mencetak, atau menghapus.</p><?php endif; ?>
    </div>
</div>

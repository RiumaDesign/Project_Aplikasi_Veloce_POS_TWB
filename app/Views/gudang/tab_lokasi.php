<?php
/**
 * TAB KELOLA LOKASI DISTRIBUSI (OUTLET & VM) - VELOCE POS ENTERPRISE
 * PT Taman Wisata Borobudur
 */

// Fetch all locations from DB
$res_lok = $db->query("
    SELECT l.*,
        COALESCE(SUM(sl.quantity), 0) AS total_stok_aktif
    FROM locations l
    LEFT JOIN stok_lokasi sl ON sl.location_id = l.id
    WHERE l.id != 1
    GROUP BY l.id
    ORDER BY l.type ASC, l.code ASC
");
$locations = [];
if ($res_lok) {
    while ($row = $res_lok->fetch_assoc()) $locations[] = $row;
}

$locations = array_map(function($l) {
    $status = strtolower((string)($l['status'] ?? ''));
    $isLegacyActive = !empty($l['is_active']) ? (int)$l['is_active'] : 1;
    $l['is_active'] = ($status === 'inactive' || $status === 'maintenance') ? 0 : ($status === 'active' ? 1 : (int)$isLegacyActive);
    return $l;
}, $locations);

// Argumen JS aman untuk atribut onclick: JSON (tanda kutip, baris baru, </script> ter-escape) lalu di-escape untuk atribut HTML.
$lokasiJsArg = fn($v) => htmlspecialchars(json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

$outlets = array_values(array_filter($locations, fn($l) => $l['type'] === 'outlet'));
$vms     = array_values(array_filter($locations, fn($l) => $l['type'] === 'vm'));
$total_outlets = count($outlets);
$total_vms     = count($vms);
$total_active  = count(array_filter($locations, fn($l) => ($l['is_active'] ?? 1) == 1));
?>

<div class="page-section-header" style="display:flex; align-items:flex-start; justify-content:space-between; margin-bottom:20px; padding-bottom:16px; border-bottom:1px solid var(--border);">
    <div>
        <h2 style="margin:0; font-size:18px; font-weight:700; color:var(--text-dark); display:flex; align-items:center; gap:8px;">
            <?= render_icon('settings', 'tab-svg', 20) ?>
            Kelola Lokasi Distribusi
        </h2>
        <p style="margin:4px 0 0; font-size:12.5px; color:var(--text-muted);">
            Manajemen titik distribusi produk: Outlet Kasir Ritel &amp; Vending Machine IoT Kawasan Borobudur
        </p>
    </div>
    <div style="display:flex; gap:8px; align-items:center;">
        <button class="btn-action btn-primary" onclick="openModalTambahLokasi('outlet')" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('warehouse', 'btn-svg', 14) ?>
            <span>+ Outlet Baru</span>
        </button>
        <button class="btn-action btn-secondary" onclick="openModalTambahLokasi('vm')" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('monitor', 'btn-svg', 14) ?>
            <span>+ VM Baru</span>
        </button>
    </div>
</div>

<!-- KPI Cards -->
<div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:12px; margin-bottom:20px;">
    <div class="card-box" style="padding:16px; text-align:center;">
        <div style="font-size:10.5px; font-weight:600; text-transform:uppercase; color:var(--text-muted); margin-bottom:6px; letter-spacing:.5px;">Total Titik</div>
        <div style="font-size:30px; font-weight:800; color:var(--primary); line-height:1;"><?= count($locations) ?></div>
        <div style="font-size:11.5px; color:var(--text-muted); margin-top:4px;">Titik Distribusi</div>
    </div>
    <div class="card-box" style="padding:16px; text-align:center;">
        <div style="font-size:10.5px; font-weight:600; text-transform:uppercase; color:var(--text-muted); margin-bottom:6px; letter-spacing:.5px;">Outlet Kasir</div>
        <div style="font-size:30px; font-weight:800; color:var(--color-success); line-height:1;"><?= $total_outlets ?></div>
        <div style="font-size:11.5px; color:var(--text-muted); margin-top:4px;">Kasir Ritel Kawasan</div>
    </div>
    <div class="card-box" style="padding:16px; text-align:center;">
        <div style="font-size:10.5px; font-weight:600; text-transform:uppercase; color:var(--text-muted); margin-bottom:6px; letter-spacing:.5px;">Vending Machine</div>
        <div style="font-size:30px; font-weight:800; color:var(--color-purple); line-height:1;"><?= $total_vms ?></div>
        <div style="font-size:11.5px; color:var(--text-muted); margin-top:4px;">Unit IoT Kawasan</div>
    </div>
    <div class="card-box" style="padding:16px; text-align:center;">
        <div style="font-size:10.5px; font-weight:600; text-transform:uppercase; color:var(--text-muted); margin-bottom:6px; letter-spacing:.5px;">Status Aktif</div>
        <div style="font-size:30px; font-weight:800; color:var(--color-success); line-height:1;"><?= $total_active ?></div>
        <div style="font-size:11.5px; color:var(--text-muted); margin-top:4px;">Titik Operasional</div>
    </div>
</div>

<!-- ─── TABEL OUTLET KASIR ─── -->
<div class="card-box" style="margin-bottom:20px;">
    <div style="display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid var(--border);">
        <h3 style="margin:0; font-size:13.5px; font-weight:700; display:flex; align-items:center; gap:8px; color:var(--text-dark);">
            <?= render_icon('user', 'tab-svg', 16) ?>
            Outlet Kasir Ritel
            <span style="background:var(--hm-ok-bg); color:var(--color-success); font-size:10px; font-weight:700; padding:2px 8px; border-radius:20px;"><?= $total_outlets ?> Titik</span>
        </h3>
        <span style="font-size:11.5px; color:var(--text-muted);">Kasir pembayaran tunai &amp; QRIS kawasan wisata</span>
    </div>
    <div class="table-responsive" style="overflow-x:auto;">
        <table class="data-table m-cards" id="tbl-outlet" data-m-title="3" data-m-hide="1">
            <thead>
                <tr>
                    <th style="width:40px;">#</th>
                    <th>Kode</th>
                    <th>Titik</th>
                    <th>Keterangan</th>
                    <th style="text-align:center;">Kapasitas</th>
                    <th style="text-align:center;">Stok</th>
                    <th style="text-align:center;">Status</th>
                    <th style="text-align:center; width:160px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($outlets)): ?>
                <tr>
                    <td colspan="8" style="text-align:center; padding:36px; color:var(--text-muted); font-size:13px;">
                        Belum ada outlet kasir terdaftar. Klik <strong>+ Outlet Baru</strong> untuk menambah.
                    </td>
                </tr>
            <?php else: ?>
                <?php for ($i = 0; $i < count($outlets); $i++):
                    $loc = $outlets[$i];
                    $statusValue = strtolower((string)($loc['status'] ?? ''));
                    $aktif = ($statusValue === 'active' || ($statusValue === '' && (($loc['is_active'] ?? 1) == 1)));
                    $payment = strtolower((string)($loc['payment_method'] ?? 'cash'));
                    $lokasiLabel = ($payment === 'qris') ? 'Bayar QRIS' : 'Bayar Tunai';
                    $lokasiColor = ($payment === 'qris') ? 'var(--color-purple)' : 'var(--color-success)';
                ?>
                <tr>
                    <td style="color:var(--text-muted);"><?= $i+1 ?></td>
                    <td><code style="font-weight:700; color:var(--primary); font-size:12px;"><?= htmlspecialchars($loc['code']) ?></code></td>
                    <td style="font-weight:600; color:var(--text-dark);"><?= htmlspecialchars($loc['name']) ?></td>
                    <td style="font-size:11.5px; color:var(--text-muted);">
                        <?= htmlspecialchars($loc['description'] ?? '-') ?>
                        <div style="margin-top:5px; display:inline-block; padding:2px 7px; border-radius:12px; background:rgba(15, 118, 110, 0.08); color:<?= $lokasiColor ?>; font-weight:700; font-size:10px; letter-spacing:0.2px;">
                            <?= $lokasiLabel ?>
                        </div>
                    </td>
                    <td style="text-align:center; font-weight:600; font-family:monospace;">
                        <?= !empty($loc['capacity']) ? number_format((int)$loc['capacity'], 0, ',', '.').' unit' : '-' ?>
                    </td>
                    <td style="text-align:center; font-weight:700; font-family:monospace; color:var(--primary);">
                        <?= number_format($loc['total_stok_aktif']) ?> pcs
                    </td>
                    <td style="text-align:center;">
                        <span style="display:inline-block; padding:3px 10px; border-radius:20px; font-size:10.5px; font-weight:600; background:<?= $aktif ? 'var(--hm-ok-bg)' : 'var(--color-critical-bg)' ?>; color:<?= $aktif ? 'var(--color-success)' : 'var(--color-critical)' ?>;">
                            <span aria-hidden="true" style="display:inline-block; width:7px; height:7px; border-radius:50%; background:currentColor; margin-right:5px; vertical-align:middle;"></span><?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                        </span>
                    </td>
                    <td style="text-align:center;">
                        <div style="display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap; justify-content:center;">
                            <button class="btn-action" style="padding:4px 10px; font-size:11.5px; background:var(--primary-solid); color:#fff; border:none; border-radius:6px; cursor:pointer;" 
                                    onclick="openModalEditLokasi(<?= (int)$loc['id'] ?>, <?= $lokasiJsArg((string)$loc['code']) ?>, <?= $lokasiJsArg((string)$loc['name']) ?>, 'outlet', <?= $lokasiJsArg((string)($loc['description'] ?? $loc['address'] ?? '')) ?>, <?= (int)($loc['capacity'] ?? 0) ?>, <?= $lokasiJsArg($payment) ?>, <?= $aktif ? 1 : 0 ?>)">
                                <?= render_icon('edit', '', 13) ?> Edit
                            </button>
                            <button class="btn-action" style="padding:4px 10px; font-size:11.5px; background:<?= $aktif ? 'var(--color-warning-bg)' : 'var(--hm-ok-bg)' ?>; color:<?= $aktif ? 'var(--color-warning)' : 'var(--color-success)' ?>; border:1px solid <?= $aktif ? 'var(--color-warning-border)' : 'var(--color-success-border)' ?>; border-radius:6px; cursor:pointer;"
                                    onclick="toggleStatusLokasi(<?= (int)$loc['id'] ?>, <?= $aktif ? 0 : 1 ?>, <?= $lokasiJsArg((string)$loc['name']) ?>)">
                                <?= $aktif ? render_icon('pause', '', 13) . ' Nonaktif' : render_icon('play', '', 13) . ' Aktifkan' ?>
                            </button>
                            <button class="btn-action btn-lokasi-hapus" type="button"
                                    onclick="hapusLokasi(<?= (int)$loc['id'] ?>, <?= $lokasiJsArg((string)$loc['code']) ?>, <?= $lokasiJsArg((string)$loc['name']) ?>)"
                                    aria-label="Hapus <?= htmlspecialchars((string)$loc['name'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= render_icon('trash', '', 13) ?> Hapus
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endfor; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ─── TABEL VENDING MACHINE ─── -->
<div class="card-box" style="margin-bottom:20px;">
    <div style="display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid var(--border);">
        <h3 style="margin:0; font-size:13.5px; font-weight:700; display:flex; align-items:center; gap:8px; color:var(--text-dark);">
            <?= render_icon('chart', 'tab-svg', 16) ?>
            Vending Machine IoT
            <span style="background:var(--color-purple-bg); color:var(--color-purple); font-size:10px; font-weight:700; padding:2px 8px; border-radius:20px;"><?= $total_vms ?> Unit</span>
        </h3>
        <span style="font-size:11.5px; color:var(--text-muted);">Mesin otomatis QRIS &amp; Tunai tersebar di seluruh kawasan Borobudur</span>
    </div>
    <div class="table-responsive" style="overflow-x:auto;">
        <table class="data-table m-cards" id="tbl-vm" data-m-title="3" data-m-hide="1">
            <thead>
                <tr>
                    <th style="width:40px;">#</th>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Keterangan</th>
                    <th style="text-align:center;">Kapasitas</th>
                    <th style="text-align:center;">Stok</th>
                    <th style="text-align:center;">Status</th>
                    <th style="text-align:center; width:160px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($vms)): ?>
                <tr>
                    <td colspan="8" style="text-align:center; padding:36px; color:var(--text-muted); font-size:13px;">
                        Belum ada Vending Machine terdaftar. Klik <strong>+ VM Baru</strong> untuk menambah.
                    </td>
                </tr>
            <?php else: ?>
                <?php for ($i = 0; $i < count($vms); $i++):
                    $loc = $vms[$i];
                    $statusValue = strtolower((string)($loc['status'] ?? ''));
                    $aktif = ($statusValue === 'active' || ($statusValue === '' && (($loc['is_active'] ?? 1) == 1)));
                    $payment = strtolower((string)($loc['payment_method'] ?? 'qris'));
                    $lokasiLabel = ($payment === 'qris') ? 'Bayar QRIS' : 'Bayar Tunai';
                    $lokasiColor = ($payment === 'qris') ? 'var(--color-purple)' : 'var(--color-success)';
                ?>
                <tr>
                    <td style="color:var(--text-muted);"><?= $i+1 ?></td>
                    <td><code style="font-weight:700; color:var(--color-purple); font-size:12px;"><?= htmlspecialchars($loc['code']) ?></code></td>
                    <td style="font-weight:600; color:var(--text-dark);"><?= htmlspecialchars($loc['name']) ?></td>
                    <td style="font-size:11.5px; color:var(--text-muted);">
                        <?= htmlspecialchars($loc['description'] ?? '-') ?>
                        <div style="margin-top:5px; display:inline-block; padding:2px 7px; border-radius:12px; background:rgba(124, 58, 237, 0.08); color:<?= $lokasiColor ?>; font-weight:700; font-size:10px; letter-spacing:0.2px;">
                            <?= $lokasiLabel ?>
                        </div>
                    </td>
                    <td style="text-align:center; font-weight:600; font-family:monospace;">
                        <?= !empty($loc['capacity']) ? number_format((int)$loc['capacity'], 0, ',', '.').' unit' : '-' ?>
                    </td>
                    <td style="text-align:center; font-weight:700; font-family:monospace; color:var(--color-purple);">
                        <?= number_format($loc['total_stok_aktif']) ?> pcs
                    </td>
                    <td style="text-align:center;">
                        <span style="display:inline-block; padding:3px 10px; border-radius:20px; font-size:10.5px; font-weight:600; background:<?= $aktif ? 'var(--hm-ok-bg)' : 'var(--color-critical-bg)' ?>; color:<?= $aktif ? 'var(--color-success)' : 'var(--color-critical)' ?>;">
                            <span aria-hidden="true" style="display:inline-block; width:7px; height:7px; border-radius:50%; background:currentColor; margin-right:5px; vertical-align:middle;"></span><?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                        </span>
                    </td>
                    <td style="text-align:center;">
                        <div style="display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap; justify-content:center;">
                            <button class="btn-action" style="padding:4px 10px; font-size:11.5px; background:#7c3aed; color:#fff; border:none; border-radius:6px; cursor:pointer;"
                                    onclick="openModalEditLokasi(<?= (int)$loc['id'] ?>, <?= $lokasiJsArg((string)$loc['code']) ?>, <?= $lokasiJsArg((string)$loc['name']) ?>, 'vm', <?= $lokasiJsArg((string)($loc['description'] ?? $loc['address'] ?? '')) ?>, <?= (int)($loc['capacity'] ?? 0) ?>, <?= $lokasiJsArg($payment) ?>, <?= $aktif ? 1 : 0 ?>)">
                                <?= render_icon('edit', '', 13) ?> Edit
                            </button>
                            <button class="btn-action" style="padding:4px 10px; font-size:11.5px; background:<?= $aktif ? 'var(--color-warning-bg)' : 'var(--hm-ok-bg)' ?>; color:<?= $aktif ? 'var(--color-warning)' : 'var(--color-success)' ?>; border:1px solid <?= $aktif ? 'var(--color-warning-border)' : 'var(--color-success-border)' ?>; border-radius:6px; cursor:pointer;"
                                    onclick="toggleStatusLokasi(<?= (int)$loc['id'] ?>, <?= $aktif ? 0 : 1 ?>, <?= $lokasiJsArg((string)$loc['name']) ?>)">
                                <?= $aktif ? render_icon('pause', '', 13) . ' Nonaktif' : render_icon('play', '', 13) . ' Aktifkan' ?>
                            </button>
                            <button class="btn-action btn-lokasi-hapus" type="button"
                                    onclick="hapusLokasi(<?= (int)$loc['id'] ?>, <?= $lokasiJsArg((string)$loc['code']) ?>, <?= $lokasiJsArg((string)$loc['name']) ?>)"
                                    aria-label="Hapus <?= htmlspecialchars((string)$loc['name'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= render_icon('trash', '', 13) ?> Hapus
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endfor; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ─── MODAL TAMBAH LOKASI ─── -->
<div id="modal-tambah-lokasi" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.45); z-index:9000; align-items:center; justify-content:center;" role="dialog" aria-modal="true" aria-label="Tambah Lokasi Distribusi">
    <div style="background:var(--bg-card); color:var(--text-primary); border:1px solid var(--border-color); border-radius:12px; width:100%; max-width:520px; box-shadow:var(--shadow-xl); overflow:hidden;">
        <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; background:var(--bg-main);">
            <h3 style="margin:0; font-size:15px; font-weight:700; display:flex; align-items:center; gap:8px;"><?= render_icon('dropin', '', 16) ?> Tambah Lokasi Distribusi</h3>
            <button type="button" class="modal-close-btn" aria-label="Tutup" style="border:none; background:none; font-size:22px; cursor:pointer; color:var(--text-muted); line-height:1;" onclick="document.getElementById('modal-tambah-lokasi').style.display='none'">×</button>
        </div>
        <form method="POST" action="gudang.php?action=handle_add_lokasi">
            <div style="padding:20px; display:flex; flex-direction:column; gap:14px;">
                <div>
                    <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Tipe Lokasi *</label>
                    <select name="type" id="tambah-tipe-lokasi" class="form-control" required>
                        <option value="outlet">Outlet Kasir Ritel</option>
                        <option value="vm">Vending Machine (VM) IoT</option>
                    </select>
                </div>
                <div>
                    <label for="tambah-payment-method" style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Metode Pembayaran *</label>
                    <select name="payment_method" id="tambah-payment-method" class="form-control" required>
                        <option value="cash">Tunai (stok dari Gudang Reguler)</option>
                        <option value="qris">QRIS (stok dari Gudang QRIS)</option>
                    </select>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div>
                        <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Kode Lokasi *</label>
                        <input type="text" name="code" id="tambah-kode" class="form-control" placeholder="Cth: OUT-04" maxlength="20" required style="text-transform:uppercase;">
                        <small style="font-size:10.5px; color:var(--text-muted);">OUT-xx untuk Outlet · VM-xx untuk VM</small>
                    </div>
                    <div>
                        <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Kapasitas (unit maksimal)</label>
                        <input type="number" name="capacity" class="form-control" placeholder="Cth: 40" min="1" max="9999">
                        <small style="font-size:10.5px; color:var(--text-muted);">Opsional. Jumlah botol/kaleng maksimal yang muat; dipakai untuk bar isi dan saran qty DO di Monitoring.</small>
                    </div>
                </div>
                <div>
                    <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Nama / Label Titik *</label>
                    <input type="text" name="name" class="form-control" placeholder="Cth: Outlet Kencana Utara / VM Balkondes" required maxlength="100">
                </div>
                <div>
                    <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Keterangan / Lokasi Fisik</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Cth: Depan pintu gerbang utama, zona parkir..." maxlength="255"></textarea>
                </div>
            </div>
            <div style="padding:14px 20px; border-top:1px solid var(--border-color); display:flex; gap:8px; justify-content:flex-end; background:var(--bg-main);">
                <button type="button" class="btn-action btn-secondary" onclick="document.getElementById('modal-tambah-lokasi').style.display='none'">Batal</button>
                <button type="submit" class="btn-action btn-primary" style="display:inline-flex;align-items:center;gap:6px;">
                    <?= render_icon('check', 'btn-svg', 14) ?> Simpan Lokasi
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ─── MODAL EDIT LOKASI ─── -->
<div id="modal-edit-lokasi" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.45); z-index:9000; align-items:center; justify-content:center;" role="dialog" aria-modal="true" aria-label="Edit Lokasi Distribusi">
    <div style="background:var(--bg-card); color:var(--text-primary); border:1px solid var(--border-color); border-radius:12px; width:100%; max-width:520px; box-shadow:var(--shadow-xl); overflow:hidden;">
        <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; background:var(--bg-main);">
            <h3 style="margin:0; font-size:15px; font-weight:700; display:flex; align-items:center; gap:8px;"><?= render_icon('cog', '', 16) ?> Edit Lokasi Distribusi</h3>
            <button type="button" class="modal-close-btn" aria-label="Tutup" style="border:none; background:none; font-size:22px; cursor:pointer; color:var(--text-muted); line-height:1;" onclick="document.getElementById('modal-edit-lokasi').style.display='none'">×</button>
        </div>
        <form method="POST" action="gudang.php?action=handle_edit_lokasi">
            <input type="hidden" name="id" id="edit-lokasi-id">
            <div style="padding:20px; display:flex; flex-direction:column; gap:14px;">
                <div>
                    <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Tipe Lokasi</label>
                    <select name="type" id="edit-tipe-lokasi" class="form-control" required>
                        <option value="outlet">Outlet Kasir Ritel</option>
                        <option value="vm">Vending Machine (VM) IoT</option>
                    </select>
                </div>
                <div>
                    <label for="edit-payment-method" style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Metode Pembayaran</label>
                    <select name="payment_method" id="edit-payment-method" class="form-control" required>
                        <option value="cash">Tunai (stok dari Gudang Reguler)</option>
                        <option value="qris">QRIS (stok dari Gudang QRIS)</option>
                    </select>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div>
                        <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Kode Lokasi *</label>
                        <input type="text" name="code" id="edit-kode" class="form-control" required maxlength="20" style="text-transform:uppercase;">
                    </div>
                    <div>
                        <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Kapasitas (unit maksimal)</label>
                        <input type="number" name="capacity" id="edit-kapasitas" class="form-control" min="1" max="9999">
                        <small style="font-size:10.5px; color:var(--text-muted);">Opsional. Jumlah botol/kaleng maksimal yang muat; dipakai untuk bar isi dan saran qty DO di Monitoring.</small>
                    </div>
                </div>
                <div>
                    <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Nama / Label Titik *</label>
                    <input type="text" name="name" id="edit-nama" class="form-control" required maxlength="100">
                </div>
                <div>
                    <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Keterangan / Lokasi Fisik</label>
                    <textarea name="description" id="edit-deskripsi" class="form-control" rows="2" maxlength="255"></textarea>
                </div>
                <div>
                    <label style="font-size:12px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:4px;">Status Operasional</label>
                    <select name="status" id="edit-status" class="form-control">
                        <option value="active">Aktif Operasional</option>
                        <option value="inactive">Nonaktif</option>
                        <option value="maintenance">Maintenance</option>
                    </select>
                </div>
            </div>
            <div style="padding:14px 20px; border-top:1px solid var(--border-color); display:flex; gap:8px; justify-content:flex-end; background:var(--bg-main);">
                <button type="button" class="btn-action btn-secondary" onclick="document.getElementById('modal-edit-lokasi').style.display='none'">Batal</button>
                <button type="submit" class="btn-action btn-primary" style="display:inline-flex;align-items:center;gap:6px;">
                    <?= render_icon('check', 'btn-svg', 14) ?> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openModalTambahLokasi(tipe) {
    const m = document.getElementById('modal-tambah-lokasi');
    const sel = document.getElementById('tambah-tipe-lokasi');
    const pay = document.getElementById('tambah-payment-method');
    const kode = document.getElementById('tambah-kode');
    if (sel) sel.value = tipe;
    if (pay) pay.value = tipe === 'vm' ? 'qris' : 'cash';
    if (kode) kode.placeholder = tipe === 'vm' ? 'Cth: VM-10' : 'Cth: OUT-04';
    if (m) { m.style.display = 'flex'; focusLokasiModal(m); }
}
function openModalEditLokasi(id, code, nama, tipe, deskripsi, kapasitas, paymentMethod, aktif) {
    document.getElementById('edit-lokasi-id').value = id;
    document.getElementById('edit-kode').value = code;
    document.getElementById('edit-nama').value = nama;
    document.getElementById('edit-deskripsi').value = deskripsi;
    document.getElementById('edit-kapasitas').value = kapasitas || '';
    document.getElementById('edit-tipe-lokasi').value = tipe;
    document.getElementById('edit-payment-method').value = paymentMethod || (tipe === 'vm' ? 'qris' : 'cash');
    document.getElementById('edit-status').value = aktif ? 'active' : 'inactive';
    const m = document.getElementById('modal-edit-lokasi');
    if (m) { m.style.display = 'flex'; focusLokasiModal(m); }
}
function toggleStatusLokasi(id, newStatus, nama) {
    const nextStatus = newStatus === 1 ? 'active' : 'inactive';
    const label = nextStatus === 'active' ? 'mengaktifkan' : 'menonaktifkan';
    customConfirm('Apakah Anda yakin ingin ' + label + ' lokasi "' + nama + '"?', { title: 'Ubah Status Lokasi', type: 'warning', okText: 'Ya, ' + (nextStatus === 'active' ? 'Aktifkan' : 'Nonaktifkan') }).then(function(ok) {
        if (!ok) return;
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'gudang.php?action=handle_toggle_lokasi';
        [['id', id], ['status', nextStatus], ['csrf_token', <?= json_encode($csrfToken ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>]].forEach(function(pair) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = pair[0];
            input.value = pair[1];
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
    });
}
function hapusLokasi(id, kode, nama) {
    customConfirm('Hapus lokasi "' + kode + ' - ' + nama + '" secara permanen? Lokasi yang sudah punya stok, kasir, atau riwayat transaksi tidak akan dihapus; gunakan Nonaktif untuk lokasi seperti itu.', { title: 'Hapus Lokasi', type: 'danger', okText: 'Ya, Hapus' }).then(function(ok) {
        if (!ok) return;
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'gudang.php?action=handle_delete_lokasi';
        [['id', id], ['csrf_token', <?= json_encode($csrfToken ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>]].forEach(function(pair) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = pair[0];
            input.value = pair[1];
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
    });
}
function focusLokasiModal(m) {
    const first = m.querySelector('input:not([type=hidden]), select, textarea');
    if (first) setTimeout(function() { first.focus(); }, 30);
}
// Tutup modal klik backdrop
['modal-tambah-lokasi','modal-edit-lokasi'].forEach(function(id) {
    const el = document.getElementById(id);
    if (el) el.addEventListener('click', function(e) {
        if (e.target === el) el.style.display = 'none';
    });
});
// Tutup modal dengan tombol Escape
document.addEventListener('keydown', function(e) {
    if (e.key !== 'Escape' || document.querySelector('#globalConfirmOverlay.active')) return;
    ['modal-tambah-lokasi','modal-edit-lokasi'].forEach(function(id) {
        const el = document.getElementById(id);
        if (el && el.style.display !== 'none') el.style.display = 'none';
    });
});
</script>

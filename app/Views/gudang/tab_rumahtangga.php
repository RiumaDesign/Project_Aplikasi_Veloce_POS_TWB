<?php
/**
 * Tab Rumah Tangga: minuman untuk rapat dan tamu, selalu diambil dari Gudang Reguler (Gudang Sentral).
 * Satu form: data rapat di atas, produk diisi per baris. Server memotong batch TUNAI dengan kedaluwarsa terdekat lebih dulu.
 * "Dicatat oleh" = user yang login (diisi server, tidak dari browser).
 * Route: gudang.php?tab=rumahtangga, simpan ke gudang.php?action=handle_rumahtangga
 * JS: assets/js/gudang/rumah-tangga.js
 */
$db = getDbConnection();

// Produk yang bisa diambil: stok Gudang Reguler > 0 (angka sama dengan yang dicek server)
$rtProducts = $gudangCtrl->getRumahTanggaProducts();
$rtPetugasOk = $gudangCtrl->rumahTanggaPetugasTerdaftar();
$sessionUserNama = $gudangCtrl->currentUserName();

// Saran isian diambil dari data yang pernah tercatat, bukan daftar nama contoh
$rtPicHistory = [];
$resPjHist = $db->query("SELECT penanggung_jawab FROM rumah_tangga WHERE penanggung_jawab <> '' GROUP BY penanggung_jawab ORDER BY MAX(id) DESC LIMIT 10");
while ($resPjHist && ($pjRow = $resPjHist->fetch_assoc())) $rtPicHistory[] = $pjRow['penanggung_jawab'];
$rtDivisiHistory = [];
$resDivHist = $db->query("SELECT divisi FROM rumah_tangga WHERE divisi <> '' GROUP BY divisi ORDER BY MAX(id) DESC LIMIT 10");
while ($resDivHist && ($divRow = $resDivHist->fetch_assoc())) $rtDivisiHistory[] = $divRow['divisi'];

// Riwayat pengambilan dengan filter tanggal (filter bersama: app/Views/gudang/_riwayat_filter.php, awalan "rt")
// Tanpa filter: 50 pengambilan terakhir. Dengan filter: semua dalam rentang (maks 500 baris).
require_once APP_PATH . '/Helpers/riwayat_filter.php';
$rtFilter = riwayat_periode('rt');
if ($rtFilter['active']) {
    $stmtRTHist = $db->prepare("SELECT rt.*, p.nama as nama_produk, p.gambar, p.vendor
                                 FROM rumah_tangga rt
                                 JOIN produk p ON p.id = rt.id_produk
                                 WHERE rt.tanggal BETWEEN ? AND ?
                                 ORDER BY rt.tanggal DESC, rt.id DESC LIMIT 500");
    $stmtRTHist->bind_param('ss', $rtFilter['from'], $rtFilter['to']);
    $stmtRTHist->execute();
    $qRTHist = $stmtRTHist->get_result();
} else {
    $qRTHist = $db->query("SELECT rt.*, p.nama as nama_produk, p.gambar, p.vendor
                           FROM rumah_tangga rt
                           JOIN produk p ON p.id = rt.id_produk
                           ORDER BY rt.id DESC LIMIT 50");
}
$recentRT = [];
if ($qRTHist) {
    while ($r = $qRTHist->fetch_assoc()) {
        $recentRT[] = $r;
    }
}
?>

<div class="card-box">
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('coffee', '', 20) ?> Rumah Tangga</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Catat minuman yang diambil untuk rapat dan tamu.
            </p>
        </div>
    </div>

    <form action="gudang.php?action=handle_rumahtangga" method="POST" id="rtForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">

        <!-- ===== Data rapat ===== -->
        <div class="di-header rt-header">
            <div class="form-group">
                <label class="form-label" for="rt_tanggal">Tanggal *</label>
                <input type="date" name="tanggal" id="rt_tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="rt_pic">Penanggung Jawab (PIC) *</label>
                <input type="text" name="penanggung_jawab" id="rt_pic" class="form-control" maxlength="150" autocomplete="off" required
                       list="rt_pic_list" placeholder="Nama yang menerima minuman">
                <datalist id="rt_pic_list">
                    <?php foreach ($rtPicHistory as $v): ?><option value="<?= htmlspecialchars($v) ?>"><?php endforeach; ?>
                </datalist>
            </div>
            <div class="form-group">
                <label class="form-label" for="rt_divisi">Divisi / Unit *</label>
                <input type="text" name="divisi" id="rt_divisi" class="form-control" maxlength="100" autocomplete="off" required
                       list="rt_divisi_list" placeholder="Divisi atau unit pemohon">
                <datalist id="rt_divisi_list">
                    <?php foreach ($rtDivisiHistory as $v): ?><option value="<?= htmlspecialchars($v) ?>"><?php endforeach; ?>
                </datalist>
            </div>
            <div class="form-group">
                <span class="form-label" id="rt_source_label">Diambil dari</span>
                <div class="rt-source" role="note" aria-labelledby="rt_source_label">
                    <span class="do-av-dot" aria-hidden="true"></span> Gudang Reguler
                </div>
            </div>
        </div>
        <div class="form-group rt-agenda">
            <label class="form-label" for="rt_agenda">Agenda / Keperluan *</label>
            <input type="text" name="keperluan" id="rt_agenda" class="form-control" maxlength="255" autocomplete="off" required
                   placeholder="Nama rapat atau keperluan tamu">
        </div>

        <div class="di-meta">
            <span class="di-meta-petugas"><?= render_icon('user', '', 14) ?> Dicatat oleh: <strong><?= htmlspecialchars($sessionUserNama) ?></strong></span>
        </div>
        <?php if (!$rtPetugasOk): ?>
            <div class="di-error rt-warn" role="note">
                Akun ini belum terdaftar sebagai petugas gudang, jadi pengambilan belum bisa disimpan. Minta admin mendaftarkan akun ini sebagai petugas gudang.
            </div>
        <?php endif; ?>

        <p class="do-hint rt-hint">Minuman untuk rapat dan tamu diambil dari Gudang Reguler, kedaluwarsa terdekat dipakai lebih dulu.</p>

        <!-- ===== Daftar produk (diisi per baris) ===== -->
        <div class="di-items rt-items">
            <div class="di-items-head" aria-hidden="true">
                <span>Produk</span>
                <span>Qty (pcs)</span>
                <span>Stok tersedia</span>
                <span></span>
            </div>
            <div id="rtRows" class="di-rows"></div>
            <div id="rtEmpty" class="di-empty" hidden></div>
            <button type="button" id="rtAddRow" class="btn btn-outline btn-sm di-add-row">
                <?= render_icon('package', '', 14) ?> + Tambah baris
            </button>
        </div>

        <div id="rtError" class="di-error" role="alert" hidden></div>

        <!-- ===== Ringkasan & simpan ===== -->
        <div class="di-footer">
            <span id="rtSummary" class="di-summary" aria-live="polite">0 produk · 0 pcs</span>
            <div class="di-footer-actions">
                <button type="button" id="rtReset" class="btn btn-outline">Kosongkan</button>
                <button type="submit" id="rtSubmit" class="btn btn-primary" style="padding: 10px 24px;">
                    <?= render_icon('approval', '', 16) ?> Simpan Pengambilan
                </button>
            </div>
        </div>
    </form>

    <!-- ================= RIWAYAT PENGAMBILAN KONSUMSI RAPAT ================= -->
    <div id="riwayatRT" style="margin-top: 40px; border-top: 1px solid var(--border-color); padding-top: 24px; scroll-margin-top: 80px;">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
            <div>
                <h3 style="font-size: 15px; font-weight: 800;">
                    <?= render_icon('clipboard', '', 18) ?> Riwayat Pengambilan Rumah Tangga
                </h3>
                <span style="font-size: 12px; color: var(--text-muted);">Minuman rapat dan tamu yang diambil dari Gudang Reguler</span>
            </div>
            <span style="font-size: 12px; color: var(--text-muted);" aria-live="polite"><?= htmlspecialchars(riwayat_count_text($rtFilter, count($recentRT), 'pengambilan'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <?= riwayat_filter_form('rumahtangga', $rtFilter, 'riwayatRT', 'Filter tanggal pengambilan') ?>

        <div class="table-responsive">
            <table class="data-table doc-htable">
                <thead>
                    <tr>
                        <th>No. bukti</th>
                        <th>Tanggal</th>
                        <th>Produk</th>
                        <th class="numeric">Qty</th>
                        <th>Keperluan</th>
                        <th>PIC</th>
                        <th>Divisi</th>
                    </tr>
                </thead>
                <tbody data-doc-kind="rumahtangga">
                    <?php if (empty($recentRT)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 28px; color: var(--text-muted);">
                                <?= $rtFilter['active'] ? 'Tidak ada pengambilan pada periode ini.' : 'Belum ada catatan pengeluaran konsumsi rapat di sistem.' ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentRT as $rt):
                            $rtData = [
                                'id' => (int)$rt['id'], 'no' => (string)$rt['no_dokumen'], 'tanggal' => (string)$rt['tanggal'],
                                'tgl_print' => date('d/m/Y', strtotime($rt['tanggal'])), 'produk' => (string)$rt['nama_produk'],
                                'qty' => (int)$rt['kuantitas'], 'keperluan' => (string)$rt['keperluan'], 'pic' => (string)$rt['penanggung_jawab'],
                                'divisi' => (string)($rt['divisi'] ?? ''),
                            ];
                        ?>
                            <tr data-doc="<?= htmlspecialchars(json_encode($rtData, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                <td><button type="button" class="doc-open mono" aria-haspopup="dialog" title="Lihat rincian"><?= htmlspecialchars($rt['no_dokumen']) ?></button></td>
                                <td><?= htmlspecialchars(tanggal_id('j M Y', (int)strtotime($rt['tanggal']))) ?></td>
                                <td style="font-weight: 600;"><?= htmlspecialchars($rt['nama_produk']) ?></td>
                                <td class="numeric" style="font-weight: 700;"><?= number_format($rt['kuantitas'], 0, ',', '.') ?> pcs</td>
                                <td class="doc-clip"><?= htmlspecialchars($rt['keperluan']) ?></td>
                                <td><?= htmlspecialchars($rt['penanggung_jawab']) ?></td>
                                <td><?= htmlspecialchars(($rt['divisi'] ?? '') !== '' ? $rt['divisi'] : '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($recentRT)): ?><p class="doc-hist-foot">Klik nomor bukti untuk melihat rincian, mencetak, atau menghapus.</p><?php endif; ?>
    </div>
</div>

<script>
// Produk dengan stok Gudang Reguler (untuk form Rumah Tangga, assets/js/gudang/rumah-tangga.js)
window._rtProducts = <?= json_encode($rtProducts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

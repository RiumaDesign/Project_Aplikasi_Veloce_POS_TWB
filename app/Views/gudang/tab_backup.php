<?php
/**
 * Tab 10: Backup & Restore Data Basis Logistik
 * Route: gudang.php?tab=backup
 */
$backupList = $gudangCtrl->getBackupList();
$db = getDbConnection();

// Hitung total tabel dan estimasi record di database
$resTables = $db->query("SHOW TABLE STATUS");
$totalTables = 0;
$totalRows = 0;
$totalSize = 0;
if ($resTables) {
    while ($ts = $resTables->fetch_assoc()) {
        $totalTables++;
        $totalRows += (int)($ts['Rows'] ?? 0);
        $totalSize += (int)($ts['Data_length'] ?? 0) + (int)($ts['Index_length'] ?? 0);
    }
}
$dbSizeMb = round($totalSize / (1024 * 1024), 2);
?>

<div class="card-box">
    <!-- Header Tab -->
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('backup', '', 20) ?> Pusat Cadangan (Backup) & Pemulihan Basis Data</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Pencadangan rutin struktur database, master produk, batch lot persediaan, mutasi arus stok, dan berita acara operasional.
            </p>
        </div>
        <div style="font-size: 12px; color: var(--text-muted); font-family: var(--font-mono);">
            Database Aktif: <strong style="color:var(--primary);">veloce_pos_gudang</strong> · MySQL Server
        </div>
    </div>

    <!-- 3 KPI Status Basis Data -->
    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-bottom: 24px;">
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Total Tabel Terproteksi</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--text-primary); margin-top: 4px;">
                <?= $totalTables ?> <span style="font-size: 13px; font-weight: 500;">Tabel</span>
            </div>
            <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">Termasuk relasi master & log transaksi</div>
        </div>
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; border-left: 3px solid #10b981;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-success); text-transform: uppercase;">Total Baris Data (Records)</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--color-success); margin-top: 4px;">
                <?= number_format($totalRows, 0, ',', '.') ?> <span style="font-size: 13px; font-weight: 500;">Baris</span>
            </div>
            <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">Seluruh riwayat logistik tercatat aman</div>
        </div>
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; border-left: 3px solid #3b82f6;">
            <div style="font-size: 11px; font-weight: 700; color: var(--primary); text-transform: uppercase;">File Cadangan Tersimpan</div>
            <div style="font-size: 24px; font-weight: 800; font-family: var(--font-mono); color: var(--primary); margin-top: 4px;">
                <?= count($backupList) ?> <span style="font-size: 13px; font-weight: 500;">Snapshot</span>
            </div>
            <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">Arsip snapshot lokal di server</div>
        </div>
    </div>

    <?php $bolehBackup = !empty($gudangCanBackup); ?>
    <?php if ($bolehBackup): ?>
    <!-- 2 Panel Operasi Utama: Unduh/Buat Snapshot & Restore File -->
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
        <!-- Panel 1: Buat & Unduh Cadangan -->
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 20px;">
            <h3 style="font-size: 15px; font-weight: 800; margin-bottom: 8px;">
                <?= render_icon('database', '', 16) ?> Unduh & Snapshot Cadangan Database
            </h3>
            <p style="font-size: 12.5px; color: var(--text-muted); margin-bottom: 18px; line-height: 1.5;">
                Ekspor basis data lengkap ke dalam format skrip <strong>.SQL</strong> standar. File mencakup definisi skema tabel (DDL) serta seluruh data transaksi (DML).
            </p>

            <div style="display: flex; flex-direction: column; gap: 10px;">
                <a href="gudang.php?action=download_sql_backup" class="btn btn-primary" style="padding: 10px 18px; font-size: 13px; justify-content: center;">
                    <?= render_icon('dropin', '', 14) ?> Unduh File SQL Database Sekarang (.sql)
                </a>

                <form action="gudang.php?action=create_backup_snapshot" method="POST" style="margin: 0;">
                    <input type="hidden" name="action" value="create_backup_snapshot">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                    <button type="submit" class="btn btn-outline" style="width: 100%; padding: 10px 18px; font-size: 13px; justify-content: center;">
                        <?= render_icon('database', '', 14) ?> Simpan Snapshot Baru ke Direktori Server
                    </button>
                </form>
            </div>
            <div style="font-size: 11px; color: var(--text-muted); margin-top: 12px;">
                <?= render_icon('info', '', 13) ?> Disarankan mengunduh cadangan sebelum melakukan penyesuaian data skala besar atau tutup buku tahunan.
            </div>
        </div>

        <!-- Panel 2: Unggah & Pulihkan Database -->
        <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 20px;">
            <h3 style="font-size: 15px; font-weight: 800; margin-bottom: 8px; color: var(--text-primary);">
                <?= render_icon('refresh', '', 16) ?> Pulihkan (Restore) Database dari File SQL
            </h3>
            <p style="font-size: 12.5px; color: var(--text-muted); margin-bottom: 18px; line-height: 1.5;">
                Pulihkan struktur dan data dari file backup <code>.sql</code> yang pernah diunduh sebelumnya. Sistem akan mengeksekusi skrip pemulihan secara berurutan.
            </p>

            <form action="gudang.php?action=handle_restore_sql" method="POST" enctype="multipart/form-data" 
                  data-confirm="PERINGATAN: Memulihkan database akan menimpa data saat ini. Pastikan Anda telah membuat cadangan terkini sebelum melanjutkan. Lanjutkan proses restore?">
                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-size: 12px;">Pilih File Cadangan (.sql)</label>
                    <input type="file" name="sql_file" class="form-control" accept=".sql" required style="padding: 6px 10px; font-size: 12px;">
                </div>
                <button type="submit" class="btn btn-outline" style="width: 100%; padding: 10px 18px; font-size: 13px; justify-content: center; color: var(--color-critical); border-color: var(--color-critical-border);">
                    <?= render_icon('warning', '', 14) ?> Unggah & Terapkan Pemulihan (Restore)
                </button>
            </form>
            <div style="font-size: 11px; color: var(--color-critical); margin-top: 12px;">
                <?= render_icon('warning', '', 13) ?> Harap berhati-hati: Data yang berjalan saat ini akan diselaraskan persis seperti kondisi pada file cadangan.
            </div>
        </div>
    </div>

    <?php else: ?>
    <div class="critical-banner" role="status" style="margin-bottom: 24px;">
        <div class="banner-content">
            <div class="banner-icon"><?= render_icon('lock', '', 18) ?></div>
            <div>
                <div class="banner-title">Hanya bisa dilihat</div>
                <div class="banner-desc">Membuat, mengunduh, memulihkan, dan menghapus cadangan hanya bisa dilakukan Administrator dengan izin Kelola backup &amp; restore. Hubungi Administrator bila perlu cadangan.</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Tabel Riwayat File Snapshot Cadangan di Server -->
    <div style="border-top: 1px solid var(--border-color); padding-top: 24px;">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
            <h3 style="font-size: 15px; font-weight: 800;">
                <?= render_icon('clipboard', '', 16) ?> Arsip Snapshot Cadangan Tersimpan di Server (Folder /backups)
            </h3>
            <span style="font-size: 12px; color: var(--text-muted);">
                Total <?= count($backupList) ?> Berkas Cadangan Tersedia
            </span>
        </div>

        <div class="table-responsive">
            <table class="data-table m-cards" data-m-title="2" data-m-hide="1">
                <thead>
                    <tr>
                        <th style="width: 45px; text-align: center;">No</th>
                        <th>Nama file</th>
                        <th>Waktu</th>
                        <th style="text-align: right; width: 140px;">Ukuran file</th>
                        <th style="text-align: center; width: 130px;">Integritas</th>
                        <?php if ($bolehBackup): ?><th style="text-align: center; width: 220px;">Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($backupList)): ?>
                        <tr>
                            <td colspan="<?= $bolehBackup ? 6 : 5 ?>" style="text-align: center; padding: 28px; color: var(--text-muted);">
                                Belum ada snapshot cadangan tersimpan di folder server. <?= $bolehBackup ? 'Klik <strong>"Simpan Snapshot Baru ke Direktori Server"</strong> untuk membuat arsip perdana.' : '' ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($backupList as $idx => $b): ?>
                            <tr>
                                <td style="text-align: center; font-family: var(--font-mono); color: var(--text-muted);"><?= $idx + 1 ?></td>
                                <td style="font-family: var(--font-mono); font-weight: 700; color: var(--primary);">
                                    <?= htmlspecialchars($b['filename']) ?>
                                </td>
                                <td style="font-size: 12px; font-family: var(--font-mono);">
                                    <?= htmlspecialchars((string)$b['date_str']) ?>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 700;">
                                    <?= $b['size_kb'] ?> KB
                                </td>
                                <td style="text-align: center;">
                                    <?php // Isi file baru divalidasi saat restore, jadi di sini hanya label format ?>
                                    <span class="badge badge-gray">File .SQL</span>
                                </td>
                                <?php if ($bolehBackup): ?>
                                <td style="text-align: center;">
                                    <div style="display: inline-flex; gap: 6px; align-items: center;">
                                        <!-- Tombol Restore dari snapshot ini -->
                                        <form action="gudang.php?action=handle_restore_sql" method="POST" style="display:inline; margin:0;"
                                              data-confirm="Pulihkan database menggunakan file <?= htmlspecialchars($b['filename']) ?>?">
                                            <input type="hidden" name="restore_file" value="<?= htmlspecialchars($b['filename']) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" style="min-height:28px; padding:3px 8px; font-size:11px;" title="Pulihkan Data dari Snapshot Ini">
                                                <?= render_icon('refresh', '', 13) ?> Pulihkan
                                            </button>
                                        </form>

                                        <!-- Tombol Hapus Snapshot -->
                                        <form action="gudang.php?action=delete_backup_file" method="POST" style="display:inline; margin:0;"
                                              data-confirm="Hapus file cadangan <?= htmlspecialchars($b['filename']) ?> dari server?">
                                            <input type="hidden" name="action" value="delete_backup_file">
                                            <input type="hidden" name="filename" value="<?= htmlspecialchars($b['filename']) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" style="min-height:28px; padding:3px 8px; font-size:11px; color: var(--accent-rose);" title="Hapus Berkas Cadangan">
                                                <?= render_icon('trash', '', 14) ?> Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>


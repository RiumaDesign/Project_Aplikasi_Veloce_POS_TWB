<?php
/**
 * Tab Master Vendor (Prinsipal / Distributor)
 * Route: gudang.php?tab=vendor
 */
$masterData = $gudangCtrl->getMasterProdukAndVendors();
$vendors    = $masterData['vendors'];
$products   = $masterData['products'];

// Hitung SKU dan stok per vendor_id (bukan teks nama vendor)
$vendorStats = [];
foreach ($vendors as $v) {
    $vendorStats[(int)$v['id']] = ['sku' => 0, 'stok' => 0];
}
foreach ($products as $p) {
    $pvId = (int)($p['vendor_id'] ?? 0);
    if ($pvId > 0 && isset($vendorStats[$pvId])) {
        $vendorStats[$pvId]['sku']++;
        $vendorStats[$pvId]['stok'] += (int)$p['stok_gudang'];
    }
}
?>

<div class="card-box">
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('building', '', 20) ?> Master Vendor</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Vendor dan distributor penyuplai minuman ke Gudang Sentral, beserta jumlah produk dan stoknya.
            </p>
        </div>
        <div class="toolbar-flex">
            <button type="button" class="btn btn-primary btn-sm" onclick="openAddVendorModal()">
                <?= render_icon('building', '', 14) ?> + Daftarkan Vendor Baru
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table m-cards" data-m-title="2">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama vendor</th>
                    <th>Alamat</th>
                    <th>Kontak</th>
                    <th style="text-align: center;">Total SKU</th>
                    <th style="text-align: right;">Stok gudang</th>
                    <th style="text-align: center;">Status</th>
                    <th style="text-align: center;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($vendors)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; padding: 32px; color: var(--text-muted);">
                            Belum ada vendor terdaftar. Klik <strong>"+ Daftarkan Vendor Baru"</strong> untuk menambahkan.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($vendors as $v):
                    $vid = (int)$v['id'];
                    $sku = (int)($vendorStats[$vid]['sku'] ?? 0);
                ?>
                    <tr>
                        <td style="font-family: var(--font-mono); font-weight: 700; color: var(--primary);">
                            <?= htmlspecialchars($v['kode_vendor']) ?>
                        </td>
                        <td style="font-weight: 700; color: var(--text-primary);">
                            <?= htmlspecialchars($v['nama_vendor']) ?>
                        </td>
                        <td style="font-size: 12px; color: var(--text-secondary); max-width: 260px;">
                            <?= htmlspecialchars($v['alamat'] ?? '-') ?>
                        </td>
                        <td style="font-family: var(--font-mono); font-size: 12px;">
                            <?= htmlspecialchars($v['kontak'] ?? '-') ?>
                        </td>
                        <td style="text-align: center; font-weight: 700;">
                            <?php if ($sku > 0): ?>
                                <a href="gudang.php?tab=produk&amp;vendor=<?= $vid ?>" title="Lihat produk vendor ini di Master Produk"><?= $sku ?> item</a>
                            <?php else: ?>
                                0 item
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; font-family: var(--font-mono); font-weight: 800;">
                            <?= number_format((int)($vendorStats[$vid]['stok'] ?? 0), 0, ',', '.') ?> pcs
                        </td>
                        <td style="text-align: center;">
                            <?php if ($v['status'] === 'active'): ?>
                                <span class="badge badge-green">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-gray">Non-Aktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: center;">
                            <div style="display: inline-flex; gap: 4px;">
                                <button type="button" class="btn btn-sm btn-outline" style="min-height:30px; padding:3px 7px; font-size:11px;"
                                        onclick="openEditVendorModal(<?= htmlspecialchars(json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES) ?>)" title="Ubah Data Vendor" aria-label="Ubah data vendor <?= htmlspecialchars($v['nama_vendor']) ?>">
                                    <?= render_icon('edit', '', 14) ?>
                                </button>
                                <form action="gudang.php?action=handle_delete_vendor" method="POST" style="display:inline;" data-confirm="Hapus vendor <?= htmlspecialchars($v['nama_vendor']) ?>? Vendor yang masih dipakai produk tidak bisa dihapus; vendor yang sudah punya riwayat hanya dinonaktifkan.">
                                    <input type="hidden" name="action" value="handle_delete_vendor">
                                    <input type="hidden" name="id" value="<?= $vid ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                                    <button type="submit" class="btn btn-sm btn-outline" style="min-height:30px; padding:3px 7px; font-size:11px; color: var(--accent-rose);" title="Hapus Vendor" aria-label="Hapus vendor <?= htmlspecialchars($v['nama_vendor']) ?>">
                                        <?= render_icon('trash', '', 14) ?>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

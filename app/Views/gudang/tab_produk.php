<?php
/**
 * Tab Master Produk (vendor dikelola terpisah di tab_vendor.php)
 * Route: gudang.php?tab=produk
 */
$masterData     = $gudangCtrl->getMasterProdukAndVendors();
$vendors        = $masterData['vendors'];
$products       = $masterData['products'];

// Hitung SKU dan stok per vendor_id (bukan teks nama vendor) untuk pill filter.
$vendorStats    = [];
foreach ($vendors as $v) {
    $vendorStats[(int)$v['id']] = ['sku' => 0, 'stok' => 0];
}
$tanpaVendorSku = 0;
foreach ($products as $p) {
    $pvId = (int)($p['vendor_id'] ?? 0);
    if ($pvId > 0 && isset($vendorStats[$pvId])) {
        $vendorStats[$pvId]['sku']++;
        $vendorStats[$pvId]['stok'] += (int)$p['stok_gudang'];
    } else {
        $tanpaVendorSku++;
    }
}
?>

<div class="card-box">
    <!-- Header Tab -->
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('package', '', 20) ?> Master Produk</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Daftar produk minuman, harga jual, vendor, dan stok di Gudang Reguler serta Gudang QRIS.
            </p>
        </div>
        <div class="toolbar-flex">
            <button type="button" class="btn btn-primary btn-sm" onclick="openAddProdukModal()">
                <?= render_icon('package', '', 14) ?> + Tambah Produk Baru
            </button>
        </div>
    </div>

    <div>
        <!-- Filter Pills & Search Bar Produk -->
        <div class="toolbar-flex" style="justify-content: space-between; margin-bottom: 16px;">
            <div style="display: flex; gap: 6px; flex-wrap: wrap;" id="vendorFilterPills">
                <button type="button" class="btn btn-sm btn-primary" onclick="filterProdukByVendor('all')" data-vendor-id="all" aria-pressed="true" style="min-height:34px;">
                    Semua Vendor (<?= count($products) ?>)
                </button>
                <?php foreach ($vendors as $v): ?>
                    <button type="button" class="btn btn-sm btn-outline" onclick="filterProdukByVendor('<?= (int)$v['id'] ?>')" data-vendor-id="<?= (int)$v['id'] ?>" aria-pressed="false" style="min-height:34px;">
                        <?= htmlspecialchars($v['nama_vendor']) ?> (<?= (int)$vendorStats[(int)$v['id']]['sku'] ?>)
                    </button>
                <?php endforeach; ?>
                <?php if ($tanpaVendorSku > 0): ?>
                    <button type="button" class="btn btn-sm btn-outline" onclick="filterProdukByVendor('none')" data-vendor-id="none" aria-pressed="false" style="min-height:34px;">
                        Tanpa Vendor Terdaftar (<?= (int)$tanpaVendorSku ?>)
                    </button>
                <?php endif; ?>
            </div>
            <div class="search-input-box">
                <span class="search-icon-pos"><?= render_icon('search', '', 16) ?></span>
                <input type="text" id="searchMasterProduk" placeholder="Cari nama atau SKU..." onkeyup="filterMasterProdukTable()">
            </div>
        </div>

        <!-- Tabel Master Produk -->
        <div class="table-responsive">
            <table class="data-table m-cards" id="masterProdukTable" data-m-title="2">
                <thead>
                    <tr>
                        <th style="width: 50px;">ID produk</th>
                        <th>Produk</th>
                        <th>Vendor</th>
                        <th>Kategori & satuan</th>
                        <th style="text-align: right;">Harga jual</th>
                        <th style="text-align: right;">Gudang Reguler</th>
                        <th style="text-align: right;">Gudang QRIS</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: center; width: 110px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 32px; color: var(--text-muted);">
                                Belum ada data produk di katalog. Klik <strong>"+ Tambah Produk Baru"</strong> untuk mendaftarkan produk.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($products as $p):
                            $rowVid = (int)($p['vendor_id'] ?? 0);
                        ?>
                            <tr class="master-prod-row" data-name="<?= htmlspecialchars(mb_strtolower($p['nama'])) ?>" data-vendor="<?= htmlspecialchars(mb_strtoupper($p['vendor'])) ?>" data-vendor-id="<?= ($rowVid > 0 && isset($vendorStats[$rowVid])) ? $rowVid : 'none' ?>">
                                <td style="font-family: var(--font-mono); font-weight: 700; color: var(--text-muted);">
                                    #<?= sprintf('%03d', $p['id']) ?>
                                </td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <div style="width: 40px; height: 40px; border-radius: 8px; background: var(--bg-main); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                                            <?php if (!empty($p['gambar']) && file_exists(APP_ROOT . '/' . $p['gambar'])): ?>
                                                <img src="<?= htmlspecialchars($p['gambar']) ?>" alt="" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                            <?php else: ?>
                                                <?= render_icon('package', '', 20) ?>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div style="font-weight: 700; color: var(--text-primary);">
                                                <?= htmlspecialchars($p['nama']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-muted); font-family: var(--font-mono);">
                                                <?= htmlspecialchars($p['ukuran'] ?? '') ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-gray" style="font-weight: 700;"><?= htmlspecialchars($p['vendor']) ?></span>
                                </td>
                                <td>
                                    <span style="font-size: 12px; color: var(--text-secondary);">
                                        <?= htmlspecialchars($p['sub_kategori']) ?> · <strong><?= htmlspecialchars($p['satuan'] ?? 'Botol') ?></strong>
                                        <?php if (!empty($p['ukuran'])): ?> (<?= htmlspecialchars($p['ukuran']) ?>)<?php endif; ?>
                                    </span>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 700; color: var(--color-success);">
                                    Rp <?= number_format(produk_harga_jual($p), 0, ',', '.') ?>
                                    <?php if (!empty($p['harga_vm']) && (int)$p['harga_vm'] !== produk_harga_jual($p)): ?>
                                        <span style="display:block; font-size: 11px; font-weight: 600; color: var(--text-muted);">VM Rp <?= number_format((int)$p['harga_vm'], 0, ',', '.') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 800; color: var(--color-success);">
                                    <?= number_format($p['stok_gudang_cash'], 0, ',', '.') ?>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 800; color: var(--color-purple);">
                                    <?= number_format($p['stok_gudang_qris'], 0, ',', '.') ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php if (($p['status'] ?? 'active') === 'active'): ?>
                                        <span class="badge badge-green">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge badge-gray">Non-Aktif</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <div style="display: inline-flex; gap: 4px;">
                                        <button type="button" class="btn btn-sm btn-outline" style="min-height:30px; padding:3px 7px; font-size:11px;"
                                                onclick="openEditProdukModal(<?= htmlspecialchars(json_encode($p), ENT_QUOTES) ?>)" title="Ubah Data Produk" aria-label="Ubah Data Produk">
                                            <?= render_icon('edit', '', 14) ?>
                                        </button>
                                        <form action="gudang.php?action=handle_delete_product" method="POST" style="display:inline;" data-confirm="Hapus produk <?= htmlspecialchars($p['nama']) ?>? Jika produk sudah punya stok atau riwayat transaksi, produk hanya dinonaktifkan agar laporan lama tetap utuh.">
                                            <input type="hidden" name="action" value="handle_delete_product">
                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" style="min-height:30px; padding:3px 7px; font-size:11px; color: var(--accent-rose);" title="Hapus Produk" aria-label="Hapus Produk">
                                                <?= render_icon('trash', '', 14) ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php
// Pilih filter vendor dari tautan Master Vendor (gudang.php?tab=produk&vendor=ID)
$preVendor = isset($_GET['vendor']) ? (int)$_GET['vendor'] : 0;
if ($preVendor > 0 && isset($vendorStats[$preVendor])):
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof filterProdukByVendor === 'function') filterProdukByVendor(<?= json_encode((string)$preVendor) ?>);
});
</script>
<?php endif; ?>

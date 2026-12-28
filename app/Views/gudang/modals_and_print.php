<?php
/**
 * Modals & Printable Official Documents
 * Sistem Logistik Gudang Sentral - PT Taman Wisata Borobudur
 */
$allLocsModal = $gudangCtrl->getAllLocations();
$allProdsModal = $gudangCtrl->getAllProducts();
$allVendorsModal = $gudangCtrl->getMasterProdukAndVendors()['vendors'];
$printUserName = portal_actor_name();
$outletCountModal = 0;
$vmCountModal = 0;
foreach ($allLocsModal as $al) {
    if ($al['type'] === 'outlet') $outletCountModal++;
    if ($al['type'] === 'vm') $vmCountModal++;
}
?>

<!-- ================= 2. MODAL TAMBAH PRODUK BARU ================= -->
<div id="modal-add-produk-gudang" class="modal-backdrop">
    <div class="modal-dialog" role="dialog" aria-modal="true" style="max-width: 680px;">
        <form action="gudang.php?action=handle_add_product" method="POST" enctype="multipart/form-data">
            <div class="modal-header">
                <h3><?= render_icon('package', '', 18) ?> Pendaftaran Produk Minuman Baru</h3>
                <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-add-produk-gudang')"><?= render_icon('close', '', 16) ?></button>
            </div>
            <div class="modal-body" style="max-height: 80vh; overflow-y: auto;">
                <!-- Upload Foto Produk -->
                <div class="form-group">
                    <label class="form-label">Foto Produk</label>
                    <div style="display: flex; gap: 16px; align-items: center;">
                        <div id="add_foto_preview_box" style="width: 72px; height: 72px; border-radius: var(--radius-sm); border: 2px dashed var(--border-color); background: var(--bg-main); display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                            <img id="add_foto_preview" src="" alt="" style="max-width: 100%; max-height: 100%; object-fit: contain; display: none;">
                            <span id="add_foto_placeholder" style="font-size: 26px; line-height: 0; color: var(--text-muted);"><?= render_icon('camera', '', 26) ?></span>
                        </div>
                        <div style="flex: 1;">
                            <input type="file" name="foto" id="add_foto_input" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif" onchange="previewUploadImage(this, 'add_foto_preview', 'add_foto_placeholder')">
                            <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px;">
                                Format: JPG, PNG, WEBP (Max 2MB)
                            </span>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Nama Produk Minuman *</label>
                    <input type="text" name="nama" class="form-control" placeholder="Contoh: AQUA 600ml" required>
                </div>

                <input type="hidden" name="sub_kategori" value="Minuman">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Satuan *</label>
                        <select name="satuan" class="form-control" required>
                            <option value="Botol" selected>Botol</option>
                            <option value="Kaleng">Kaleng</option>
                            <option value="Cup">Cup</option>
                            <option value="Dus">Dus</option>
                            <option value="Pcs">Pcs</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ukuran / Volume</label>
                        <input type="text" name="ukuran" class="form-control" placeholder="Contoh: 600ml">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 4px;">
                    <label class="form-label" for="add_prod_harga">Harga jual outlet (Rp) *</label>
                    <input type="number" name="harga_tunai" id="add_prod_harga" class="form-control" placeholder="Contoh: 4000" min="1" required>
                </div>
                <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 16px;">
                    Harga di outlet kasir, sama untuk Tunai maupun QRIS.
                </div>
                <div class="form-group" style="margin-bottom: 4px;">
                    <label class="form-label" for="add_prod_harga_vm">Harga VM (Rp)</label>
                    <input type="number" name="harga_vm" id="add_prod_harga_vm" class="form-control" placeholder="Kosongkan untuk mengikuti harga jual" min="1">
                </div>
                <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 16px;">
                    Harga di vending machine, dipakai di Penjualan VM. Kosongkan bila sama dengan harga jual outlet.
                </div>

                <!-- Stok awal di Gudang Sentral: dua gudang (Reguler dan QRIS). Warna mengikuti tabel Master Produk. -->
                <div style="background: rgba(59, 130, 246, 0.04); border: 1px solid rgba(59, 130, 246, 0.2); border-radius: var(--radius-sm); padding: 14px 16px; margin-bottom: 16px;">
                    <div style="font-size: 12px; font-weight: 700; color: var(--text-primary); margin-bottom: 10px; display: flex; align-items: center; gap: 6px;">
                        <?= render_icon('warehouse', '', 14) ?> Stok Awal di Gudang Sentral (Opsional)
                    </div>
                    <div class="form-grid-2">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label" for="add_prod_stok_tunai" style="font-size: 11px; color: var(--color-success); display: flex; align-items: center; gap: 5px;"><?= render_icon('cash', '', 14) ?> Gudang Reguler (pcs)</label>
                            <input type="number" name="stok_awal_tunai" id="add_prod_stok_tunai" class="form-control" value="0" min="0" style="font-family: var(--font-mono); font-weight: 700; text-align: right;">
                        </div>
                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label" for="add_prod_stok_qris" style="font-size: 11px; color: var(--color-purple); display: flex; align-items: center; gap: 5px;"><?= render_icon('qrcode', '', 14) ?> Gudang QRIS (pcs)</label>
                            <input type="number" name="stok_awal_qris" id="add_prod_stok_qris" class="form-control" value="0" min="0" style="font-family: var(--font-mono); font-weight: 700; text-align: right;">
                        </div>
                    </div>
                    <div class="form-group" id="add_prod_exp_group" style="margin: 10px 0 0;" hidden>
                        <label class="form-label" for="add_prod_exp" style="font-size: 11px;">Tanggal kedaluwarsa stok awal * <span style="font-weight: 400; color: var(--text-muted);">(sesuai kemasan)</span></label>
                        <input type="date" name="tanggal_exp_awal" id="add_prod_exp" class="form-control" min="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                    </div>
                    <script>
                    (function () {
                        var t = document.getElementById('add_prod_stok_tunai'), q = document.getElementById('add_prod_stok_qris');
                        var g = document.getElementById('add_prod_exp_group'), e = document.getElementById('add_prod_exp');
                        function sync() {
                            var ada = (parseInt(t.value, 10) || 0) + (parseInt(q.value, 10) || 0) > 0;
                            g.hidden = !ada; e.required = ada;
                        }
                        t.addEventListener('input', sync); q.addEventListener('input', sync); sync();
                    })();
                    </script>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 8px; line-height: 1.4;">
                        <?= render_icon('info', '', 13) ?> Gudang Reguler dan Gudang QRIS dicatat terpisah. Jika diisi lebih dari 0, sistem otomatis membuat batch stok awal dan mutasi penerimaan. Stok juga bisa ditambahkan nanti lewat menu Barang Masuk.
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Vendor *</label>
                        <select name="vendor" class="form-control" required>
                            <?php foreach ($allVendorsModal as $v): ?>
                                <option value="<?= htmlspecialchars($v['nama_vendor']) ?>"><?= htmlspecialchars($v['nama_vendor']) ?> (<?= htmlspecialchars($v['kode_vendor']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Status Produk</label>
                        <div style="padding-top: 6px;">
                            <label class="toggle-switch-wrapper">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="add_status_toggle" checked onchange="toggleAddProductStatus(this)">
                                    <span class="toggle-slider"></span>
                                </span>
                                <span id="add_status_text" style="font-size: 13px; font-weight: 600; color: #10b981;">Aktif (Tersedia)</span>
                            </label>
                            <input type="hidden" name="status" id="add_prod_status" value="active">
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-add-produk-gudang')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Produk</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= 3. MODAL EDIT PRODUK ================= -->
<div id="modal-edit-produk-gudang" class="modal-backdrop">
    <div class="modal-dialog" role="dialog" aria-modal="true" style="max-width: 680px;">
        <form action="gudang.php?action=handle_edit_product" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="id" id="edit_prod_id">
            <div class="modal-header">
                <h3><?= render_icon('edit', '', 18) ?> Perbarui Data Katalog Produk</h3>
                <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-edit-produk-gudang')"><?= render_icon('close', '', 16) ?></button>
            </div>
            <div class="modal-body" style="max-height: 80vh; overflow-y: auto;">
                <!-- Upload Foto Produk -->
                <div class="form-group">
                    <label class="form-label">Foto Produk</label>
                    <div style="display: flex; gap: 16px; align-items: center;">
                        <div id="edit_foto_preview_box" style="width: 72px; height: 72px; border-radius: var(--radius-sm); border: 2px dashed var(--border-color); background: var(--bg-main); display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                            <img id="edit_foto_preview" src="" alt="" style="max-width: 100%; max-height: 100%; object-fit: contain; display: none;">
                            <span id="edit_foto_placeholder" style="font-size: 26px; line-height: 0; color: var(--text-muted);"><?= render_icon('camera', '', 26) ?></span>
                        </div>
                        <div style="flex: 1;">
                            <input type="file" name="foto" id="edit_foto_input" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif" onchange="previewUploadImage(this, 'edit_foto_preview', 'edit_foto_placeholder')">
                            <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px;">
                                Kosongkan jika tidak mengganti foto produk. Format: JPG, PNG, WEBP (Max 2MB).
                            </span>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Nama Produk Minuman *</label>
                    <input type="text" name="nama" id="edit_prod_nama" class="form-control" required>
                </div>

                <input type="hidden" name="sub_kategori" id="edit_prod_subkat" value="Minuman">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Satuan *</label>
                        <select name="satuan" id="edit_prod_satuan" class="form-control" required>
                            <option value="Botol">Botol</option>
                            <option value="Kaleng">Kaleng</option>
                            <option value="Cup">Cup</option>
                            <option value="Dus">Dus</option>
                            <option value="Pcs">Pcs</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ukuran / Volume</label>
                        <input type="text" name="ukuran" id="edit_prod_ukuran" class="form-control">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 4px;">
                    <label class="form-label" for="edit_prod_harga_tunai">Harga jual outlet (Rp) *</label>
                    <input type="number" name="harga_tunai" id="edit_prod_harga_tunai" class="form-control" required min="1">
                </div>
                <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 16px;">
                    Harga di outlet kasir, sama untuk Tunai maupun QRIS.
                </div>
                <div class="form-group" style="margin-bottom: 4px;">
                    <label class="form-label" for="edit_prod_harga_vm">Harga VM (Rp)</label>
                    <input type="number" name="harga_vm" id="edit_prod_harga_vm" class="form-control" placeholder="Kosongkan untuk mengikuti harga jual" min="1">
                </div>
                <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 16px;">
                    Harga di vending machine, dipakai di Penjualan VM. Kosongkan bila sama dengan harga jual outlet.
                </div>

                <div class="form-grid-2">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Vendor *</label>
                        <select name="vendor" id="edit_prod_vendor" class="form-control" required>
                            <?php foreach ($allVendorsModal as $v): ?>
                                <option value="<?= htmlspecialchars($v['nama_vendor']) ?>"><?= htmlspecialchars($v['nama_vendor']) ?> (<?= htmlspecialchars($v['kode_vendor']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Status Produk</label>
                        <div style="padding-top: 6px;">
                            <label class="toggle-switch-wrapper">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="edit_status_toggle" onchange="toggleEditProductStatus(this)">
                                    <span class="toggle-slider"></span>
                                </span>
                                <span id="edit_status_text" style="font-size: 13px; font-weight: 600; color: #10b981;">Aktif (Tersedia)</span>
                            </label>
                            <input type="hidden" name="status" id="edit_prod_status" value="active">
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-edit-produk-gudang')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= 3B. MODAL DETAIL AUDIT DIFF (OLD VS NEW VALUE) ================= -->
<div id="modal-audit-diff" class="modal-backdrop">
    <div class="modal-dialog" role="dialog" aria-modal="true" style="max-width: 650px;">
        <div class="modal-header">
            <h3><?= render_icon('audit', '', 18) ?> Rincian Log Audit & Perubahan Nilai Data</h3>
            <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-audit-diff')"><?= render_icon('close', '', 16) ?></button>
        </div>
        <div class="modal-body" id="auditDiffBody">
            <div style="text-align: center; padding: 20px; color: var(--text-muted);">Memuat data audit...</div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('modal-audit-diff')">Tutup</button>
        </div>
    </div>
</div>

<!-- ================= 4. MODAL TAMBAH VENDOR MITRA ================= -->
<div id="modal-add-vendor-gudang" class="modal-backdrop">
    <div class="modal-dialog" role="dialog" aria-modal="true">
        <form action="gudang.php?action=handle_add_vendor" method="POST">
            <div class="modal-header">
                <h3><?= render_icon('building', '', 18) ?> Registrasi Vendor Baru</h3>
                <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-add-vendor-gudang')"><?= render_icon('close', '', 16) ?></button>
            </div>
            <div class="modal-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Kode Vendor</label>
                        <input type="text" name="kode_vendor" class="form-control" placeholder="Contoh: VND-NESTLE" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nama Perusahaan / Distributor</label>
                        <input type="text" name="nama_vendor" class="form-control" placeholder="PT Tirta Distribusi Nusantara" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Alamat Depo / Kantor</label>
                    <textarea name="alamat" class="form-control" rows="2" placeholder="Jl. Raya Magelang - Borobudur KM..."></textarea>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Kontak PIC / Sales</label>
                        <input type="text" name="kontak" class="form-control" placeholder="Bpk. Hendra (0812-xxxx)">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status Kemitraan</label>
                        <select name="status" class="form-control">
                            <option value="active">Aktif</option>
                            <option value="inactive">Non-Aktif</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-add-vendor-gudang')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Vendor</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= 5. MODAL EDIT VENDOR MITRA ================= -->
<div id="modal-edit-vendor-gudang" class="modal-backdrop">
    <div class="modal-dialog" role="dialog" aria-modal="true">
        <form action="gudang.php?action=handle_edit_vendor" method="POST">
            <input type="hidden" name="id" id="edit_vendor_id">
            <div class="modal-header">
                <h3><?= render_icon('edit', '', 18) ?> Perbarui Profil Vendor</h3>
                <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-edit-vendor-gudang')"><?= render_icon('close', '', 16) ?></button>
            </div>
            <div class="modal-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Kode Vendor</label>
                        <input type="text" name="kode_vendor" id="edit_vendor_kode" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nama Perusahaan</label>
                        <input type="text" name="nama_vendor" id="edit_vendor_nama" class="form-control" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Alamat Depo / Kantor</label>
                    <textarea name="alamat" id="edit_vendor_alamat" class="form-control" rows="2"></textarea>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Kontak PIC / Sales</label>
                        <input type="text" name="kontak" id="edit_vendor_kontak" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" id="edit_vendor_status" class="form-control">
                            <option value="active">Aktif</option>
                            <option value="inactive">Non-Aktif</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-edit-vendor-gudang')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Profil</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= 6. MODAL REFILL SLOT VM ================= -->
<div id="modal-refill-slot-vm" class="modal-backdrop">
    <div class="modal-dialog" role="dialog" aria-modal="true">
        <form action="gudang.php?action=handle_refill_vm_slot" method="POST">
            <input type="hidden" name="vm_id" id="refill_vm_id">
            <input type="hidden" name="slot_number" id="refill_slot_number">
            <div class="modal-header">
                <h3><?= render_icon('dropin', '', 18) ?> Angsuran Cepat Slot Mesin Vending (<span id="refillSlotCode">R1-C1</span>)</h3>
                <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-refill-slot-vm')"><?= render_icon('close', '', 16) ?></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Pilihan Produk Minuman untuk Slot Ini</label>
                    <select name="product_id" id="refill_prod_id" class="form-control" required>
                        <?php foreach ($allProdsModal as $ap): ?>
                            <option value="<?= $ap['id'] ?>"><?= htmlspecialchars($ap['nama']) ?> (Stok Gudang: <?= $ap['stok_gudang'] ?> pcs)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Stok Fisik Aktual Slot Saat Ini</label>
                        <input type="text" id="refill_cur_stock" class="form-control" readonly style="font-family: var(--font-mono); font-weight:700;">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Jumlah Botol Tambahan (Refill)</label>
                        <input type="number" name="qty_refill" class="form-control" min="1" max="15" placeholder="Contoh: 10" required style="font-family: var(--font-mono); font-weight:800;">
                    </div>
                </div>
                <p style="font-size: 11px; color: var(--text-muted);">
                    * Angsuran akan langsung dipotong dari batch terlama (FEFO) di Gudang Sentral Borobudur dan angka display vending machine diperbarui secara otomatis.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-refill-slot-vm')">Batal</button>
                <button type="submit" class="btn btn-primary">Isi Ulang Slot</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= 7. MODAL RINCIAN BATCH & EXP FEFO ================= -->
<div id="modal-batch-detail-gudang" class="modal-backdrop">
    <div class="modal-dialog" role="dialog" aria-modal="true" style="max-width: 780px;">
        <div class="modal-header">
            <h3><?= render_icon('clock', '', 18) ?> Rincian Batch & Kedaluwarsa FEFO: <span id="batchModalProdName" style="color:var(--primary);"></span></h3>
            <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-batch-detail-gudang')"><?= render_icon('close', '', 16) ?></button>
        </div>
        <div class="modal-body" id="batchModalContent">
            <!-- Diisi dinamis via AJAX / Script -->
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('modal-batch-detail-gudang')">Tutup</button>
        </div>
    </div>
</div>

<!-- ================= TEMPLATE CETAK DOKUMEN RESMI PT TWB (PRINT STYLESHEET) ================= -->
<div id="printableDocContainer" class="print-doc-container" style="display: none;">
    <div style="background:#fff; color:#111; width:100%; max-width:900px; margin:0 auto; padding:10px 18px 18px; font-family: Arial, Helvetica, sans-serif;">
        <div style="display:flex; align-items:center; justify-content:space-between; border-bottom:2px solid #111; padding-bottom:10px; margin-bottom:18px;">
            <div style="display:flex; align-items:center; gap:14px;">
                <?php $printLogo = brand_logo(46); ?>
                <?php if ($printLogo): ?>
                <div style="height:46px; display:flex; align-items:center; background:#fff;"><?= $printLogo ?></div>
                <?php else: ?>
                <div style="width:56px; height:56px; border:2px solid #111; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:22px; background:#fff;">
                    TWB
                </div>
                <?php endif; ?>
                <div>
                    <div style="font-size:16px; font-weight:800; letter-spacing:0.3px; text-transform:uppercase; line-height:1.2;">
                        PT TAMAN WISATA BOROBUDUR
                    </div>
                    <div style="font-size:11px; font-weight:700; margin-top:3px; text-transform:uppercase; color:#333;">
                        SUB-UNIT RUMAH TANGGA & LOGISTIK
                    </div>
                    <div style="font-size:10px; margin-top:2px; color:#444;">
                        Kawasan Candi Borobudur, Magelang
                    </div>
                </div>
            </div>
        </div>

        <div style="text-align:center; margin-bottom:12px;">
            <div style="font-size:22px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:8px; color:#000;">
                <span id="printDocTitle">BUKTI PENGELUARAN INTERNAL KONSUMSI RAPAT</span>
            </div>
            <div style="display:inline-block; background:#fff; border:1px solid #000; padding:6px 18px; font-size:14px; font-weight:800; letter-spacing:1px; border-radius:0; color:#000;">
                <span id="printDocNumber">-</span>
            </div>
        </div>

        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:18px 28px; font-size:12px; margin-bottom:18px; align-items:start;">
            <div style="padding-right:10px;">
                <div style="display:grid; grid-template-columns: 165px 1fr; margin-bottom:7px; line-height:1.4;">
                    <div style="font-weight:700;" id="printLblDate">Tanggal</div>
                    <div>: <span id="printDocDate">-</span></div>
                </div>
                <div style="display:grid; grid-template-columns: 165px 1fr; margin-bottom:7px; line-height:1.4;">
                    <div style="font-weight:700;" id="printLblOrigin">Asal</div>
                    <div>: <span id="printDocOrigin">-</span></div>
                </div>
                <div style="display:grid; grid-template-columns: 165px 1fr; line-height:1.4;">
                    <div style="font-weight:700;" id="printLblDest">Tujuan</div>
                    <div>: <span id="printDocDest">-</span></div>
                </div>
            </div>
            <div style="padding-left:10px;">
                <div style="display:grid; grid-template-columns: 150px 1fr; margin-bottom:7px; line-height:1.4;">
                    <div style="font-weight:700;" id="printLblOfficer">Petugas Gudang</div>
                    <div>: <span id="printDocOfficer"><?= htmlspecialchars($printUserName !== '' ? $printUserName : '-') ?></span></div>
                </div>
                <div style="display:grid; grid-template-columns: 150px 1fr; margin-bottom:7px; line-height:1.4;">
                    <div style="font-weight:700;" id="printLblDriver">Penanggung Jawab</div>
                    <div>: <span id="printDocDriver">-</span></div>
                </div>
                <div style="display:grid; grid-template-columns: 150px 1fr; line-height:1.4;">
                    <div style="font-weight:700;" id="printLblNotes">Keterangan</div>
                    <div>: <span id="printDocNotes">-</span></div>
                </div>
            </div>
        </div>

        <table style="width:100%; border-collapse:collapse; margin-bottom:20px; font-size:12px; border:1px solid #000; table-layout:fixed; background:#fff; color:#000;">
            <thead>
                <tr style="background:#fff; color:#000; font-weight:700;">
                    <th style="border:1px solid #000; padding:7px 6px; width:38px; text-align:center; vertical-align:middle;">No</th>
                    <th id="printColName" style="border:1px solid #000; padding:7px 8px; text-align:left; vertical-align:middle;">Produk</th>
                    <th id="printColC3" style="border:1px solid #000; padding:7px 8px; width:95px; text-align:center; vertical-align:middle;">Satuan</th>
                    <th id="printColQty" style="border:1px solid #000; padding:7px 8px; width:110px; text-align:right; vertical-align:middle;">Qty</th>
                    <th id="printColNote" style="border:1px solid #000; padding:7px 8px; width:170px; text-align:left; vertical-align:middle;">Keterangan</th>
                </tr>
            </thead>
            <tbody id="printDocItemsBody"></tbody>
        </table>

        <div id="printSignGrid" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap:26px; margin-top:18px; font-size:12px;">
            <div style="text-align:center; padding-top:8px;">
                <div style="font-weight:700; margin-bottom:36px;" id="printSignOfficerLabel">Petugas Gudang Sentral</div>
                <div style="border-bottom:1px dotted #111; width:100%; height:22px; margin-bottom:6px;"></div>
                <div style="font-weight:700;" id="printSignOfficer"><?= $printUserName !== '' ? htmlspecialchars($printUserName) : '( ............................ )' ?></div>
                <div style="font-size:11px; margin-top:2px;">NPP: ............</div>
            </div>
            <div style="text-align:center; padding-top:8px; display:none;" id="printSignDriverBlock">
                <div style="font-weight:700; margin-bottom:36px;">Dikirim oleh</div>
                <div style="border-bottom:1px dotted #111; width:100%; height:22px; margin-bottom:6px;"></div>
                <div style="font-weight:700;" id="printSignDriver">( ............................ )</div>
            </div>
            <div style="text-align:center; padding-top:8px;">
                <div style="font-weight:700; margin-bottom:36px;" id="printSignReceiverLabel">Penerima</div>
                <div style="border-bottom:1px dotted #111; width:100%; height:22px; margin-bottom:6px;"></div>
                <div style="font-weight:700;" id="printSignReceiver">( ............................ )</div>
                <div style="font-size:11px; margin-top:2px;">NPP: ............</div>
            </div>
        </div>
    </div>
</div>

<!-- ====================================================================================
     8. MODAL FILTER UTAMA SEBELUM MENCETAK PDF LAPORAN GUDANG (STANDAR 10 PARAMETER)
     ==================================================================================== -->
<div id="modal-filter-cetak-laporan" class="modal-backdrop">
    <div class="modal-dialog" role="dialog" aria-modal="true" style="max-width: 760px; width: 95%;">
        <div class="modal-header" style="background: var(--bg-main); border-bottom: 1px solid var(--border-color); padding: 16px 20px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="line-height: 0; color: var(--text-primary);"><?= render_icon('print', '', 20) ?></span>
                <div>
                    <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: var(--text-primary);">
                        Filter Utama Cetak PDF Laporan
                    </h3>
                    <p style="margin: 2px 0 0; font-size: 12px; color: var(--text-muted);">
                        Standar parameter filter komprehensif sebelum mengekspor atau mencetak dokumen resmi.
                    </p>
                </div>
            </div>
            <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-filter-cetak-laporan')"><?= render_icon('close', '', 16) ?></button>
        </div>

        <form id="formFilterCetakLaporan" onsubmit="handleCetakLaporanSubmit(event)">
            <div class="modal-body" style="padding: 20px; max-height: 72vh; overflow-y: auto;">
                
                <!-- 1. JENIS LAPORAN (WAJIB) -->
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 800; display: flex; justify-content: space-between;">
                        <span>1. Jenis Laporan <span style="color:#e11d48;">*</span></span>
                        <span style="font-size: 10.5px; font-weight: 700; color: var(--color-info); background: var(--color-info-bg); padding: 1px 6px; border-radius: 4px;">Wajib</span>
                    </label>
                    <select name="jenis_laporan" id="print_jenis_laporan" class="form-control" required onchange="handleJenisLaporanChange(this.value)" style="font-weight: 700;">
                        <option value="matriks_stok">Matriks Stok Silang (Cross-Location Heatmap Matrix)</option>
                        <option value="posisi_stok">Rekapitulasi Posisi Stok (Gudang, Outlet &amp; VM)</option>
                        <option value="mutasi_stok">Mutasi Stok Fisik (Buku Besar Logistik Terpadu)</option>
                        <option value="audit_trail">Audit Trail &amp; Log Sistem (Aktivitas Staff)</option>
                    </select>
                </div>

                <!-- 2. RENTANG TANGGAL (WAJIB HISTORIS) & QUICK PRESETS -->
                <div class="form-group" style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px; margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <label class="form-label" style="margin: 0; font-weight: 800;">
                            2. Rentang Tanggal <span style="color:#e11d48;">*</span>
                        </label>
                        <span style="font-size: 10.5px; font-weight: 700; color: var(--color-success); background: var(--color-success-bg); padding: 1px 6px; border-radius: 4px;">Wajib Historis</span>
                    </div>

                    <!-- Preset Buttons -->
                    <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="applyPrintDatePreset('today')" style="padding: 3px 10px; font-size: 11.5px;">Hari Ini</button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="applyPrintDatePreset('7days')" style="padding: 3px 10px; font-size: 11.5px;">7 Hari Terakhir</button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="applyPrintDatePreset('30days')" style="padding: 3px 10px; font-size: 11.5px;">30 Hari Terakhir</button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="applyPrintDatePreset('thismonth')" style="padding: 3px 10px; font-size: 11.5px;">Bulan Ini</button>
                    </div>

                    <div class="form-grid-2" style="margin-bottom: 0;">
                        <div>
                            <label style="font-size: 11px; color: var(--text-muted); display: block; margin-bottom: 4px;">Dari</label>
                            <input type="date" name="tgl_mulai" id="print_tgl_mulai" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div>
                            <label style="font-size: 11px; color: var(--text-muted); display: block; margin-bottom: 4px;">Sampai</label>
                            <input type="date" name="tgl_selesai" id="print_tgl_selesai" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                </div>

                <!-- 3. RENTANG WAKTU (OPSIONAL) & TOGGLE 24 JAM -->
                <div class="form-group" style="margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label class="form-label" style="margin: 0; font-weight: 800;">
                            3. Rentang Waktu (Jam Operasional)
                        </label>
                        <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 11.5px; font-weight: 600; color: var(--text-muted);">
                            <input type="checkbox" id="print_all_hours" checked onchange="togglePrintAllHours(this.checked)">
                            24 Jam Penuh
                        </label>
                    </div>
                    <div class="form-grid-2" id="print_time_inputs_container" style="opacity: 0.55; pointer-events: none;">
                        <div>
                            <input type="time" name="jam_mulai" id="print_jam_mulai" class="form-control" value="00:00">
                        </div>
                        <div>
                            <input type="time" name="jam_selesai" id="print_jam_selesai" class="form-control" value="23:59">
                        </div>
                    </div>
                </div>

                <!-- DUA KOLOM: LOKASI & VENDOR -->
                <div class="form-grid-2" style="margin-bottom: 16px;">
                    <!-- 4. LOKASI (SANGAT PENTING) -->
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 800; display: flex; justify-content: space-between;">
                            <span>4. Lokasi Distribusi</span>
                            <span style="font-size: 10px; font-weight: 700; color: var(--color-warning); background: var(--color-warning-bg); padding: 1px 5px; border-radius: 4px;">Sangat Penting</span>
                        </label>
                        <select name="lokasi_id" id="print_lokasi_id" class="form-control">
                            <option value="all">Seluruh Titik Kawasan (Gudang, <?= $outletCountModal ?> Outlet &amp; <?= $vmCountModal ?> VM)</option>
                            <option value="1">[WH-CENTRAL] Gudang Sentral Borobudur</option>
                            <option value="outlets">Seluruh Outlet Kasir (<?= $outletCountModal ?> Outlet)</option>
                            <option value="vms">Seluruh Vending Machine (<?= $vmCountModal ?> VM)</option>
                            <optgroup label="Spesifik Outlet Kasir">
                                <?php foreach ($allLocsModal as $al): if ($al['type'] === 'outlet'): ?>
                                    <option value="<?= (int)$al['id'] ?>">[<?= htmlspecialchars($al['code']) ?>] <?= htmlspecialchars($al['name']) ?></option>
                                <?php endif; endforeach; ?>
                            </optgroup>
                            <optgroup label="Spesifik Vending Machine (VM)">
                                <?php foreach ($allLocsModal as $al): if ($al['type'] === 'vm'): ?>
                                    <option value="<?= (int)$al['id'] ?>">[<?= htmlspecialchars($al['code']) ?>] <?= htmlspecialchars($al['name']) ?></option>
                                <?php endif; endforeach; ?>
                            </optgroup>
                        </select>
                    </div>

                    <!-- 5. VENDOR (SESUAI LAPORAN) -->
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 800; display: flex; justify-content: space-between;">
                            <span>5. Vendor Pemasok</span>
                            <span style="font-size: 10px; font-weight: 700; color: var(--text-muted); background: var(--bg-subtle); padding: 1px 5px; border-radius: 4px;">Sesuai Laporan</span>
                        </label>
                        <select name="vendor_id" id="print_vendor_id" class="form-control">
                            <option value="all">Semua Vendor Resmi</option>
                            <?php foreach ($allVendorsModal as $v): ?>
                                <option value="<?= $v['id'] ?>">[<?= htmlspecialchars($v['kode_vendor']) ?>] <?= htmlspecialchars($v['nama_vendor']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- DUA KOLOM: PRODUK & JENIS STOK -->
                <div class="form-grid-2" style="margin-bottom: 16px;">
                    <!-- 6. PRODUK (OPSIONAL) -->
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 800; display: flex; justify-content: space-between;">
                            <span>6. Produk / SKU</span>
                            <span style="font-size: 10px; font-weight: 700; color: var(--text-muted); background: var(--bg-subtle); padding: 1px 5px; border-radius: 4px;">Opsional</span>
                        </label>
                        <select name="product_id" id="print_product_id" class="form-control">
                            <option value="0">Semua SKU Produk Minuman</option>
                            <?php foreach ($allProdsModal as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['nama']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- 7. JENIS STOK (PENTING) -->
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 800; display: flex; justify-content: space-between;">
                            <span>7. Jenis Stok (Gudang)</span>
                            <span style="font-size: 10px; font-weight: 700; color: var(--color-purple); background: var(--color-purple-bg); padding: 1px 5px; border-radius: 4px;">Penting</span>
                        </label>
                        <select name="stock_type" id="print_stock_type" class="form-control">
                            <option value="all">Semua Gudang (Reguler &amp; QRIS)</option>
                            <option value="cash">Khusus Gudang Reguler (Outlet Kasir)</option>
                            <option value="qris">Khusus Gudang QRIS (Vending Machine)</option>
                        </select>
                    </div>
                </div>

                <!-- DUA KOLOM: PENANGGUNG JAWAB & STATUS TRANSAKSI -->
                <div class="form-grid-2" style="margin-bottom: 16px;">
                    <!-- 8. PENANGGUNG JAWAB (PENTING) -->
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 800; display: flex; justify-content: space-between;">
                            <span>8. Penanggung Jawab</span>
                            <span style="font-size: 10px; font-weight: 700; color: var(--color-purple); background: var(--color-purple-bg); padding: 1px 5px; border-radius: 4px;">Penting</span>
                        </label>
                        <select name="petugas" id="print_petugas" class="form-control">
                            <option value="all" selected>Semua Staf &amp; Log Sistem</option>
                            <?php $printUserLogin = (string)(portal_actor()['username'] ?? ''); ?>
                            <?php if ($printUserLogin !== ''): ?>
                                <option value="<?= htmlspecialchars($printUserLogin) ?>"><?= htmlspecialchars($printUserName !== '' ? $printUserName : $printUserLogin) ?> (Akun Saya)</option>
                            <?php endif; ?>
                            <option value="admin">Administrator Sistem</option>
                            <option value="kasir">Seluruh Staf Kasir Outlet</option>
                        </select>
                    </div>

                    <!-- 9. STATUS TRANSAKSI (SESUAI LAPORAN) -->
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 800; display: flex; justify-content: space-between;">
                            <span>9. Status Transaksi</span>
                            <span style="font-size: 10px; font-weight: 700; color: var(--text-muted); background: var(--bg-subtle); padding: 1px 5px; border-radius: 4px;">Sesuai Laporan</span>
                        </label>
                        <select name="status_transaksi" id="print_status_transaksi" class="form-control">
                            <option value="all">Semua Status</option>
                            <option value="completed">Selesai / Terverifikasi</option>
                            <option value="pending">Tertunda / Draft</option>
                            <option value="cancelled">Dibatalkan / Retur</option>
                        </select>
                    </div>
                </div>

                <!-- 10. FORMAT DOKUMEN (PENGATURAN CETAK) -->
                <div class="form-group" style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px; margin-bottom: 0;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label class="form-label" style="margin: 0; font-weight: 800;">
                            10. Format Dokumen &amp; Orientasi Kertas
                        </label>
                        <span style="font-size: 10px; font-weight: 700; color: var(--color-info); background: var(--color-info-bg); padding: 1px 5px; border-radius: 4px;">Pengaturan Cetak</span>
                    </div>
                    <div style="display: flex; gap: 20px; align-items: center;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px; font-weight: 700;">
                            <input type="radio" name="format_dokumen" id="format_landscape" value="landscape" checked>
                            <span>Landscape (Melebar, disarankan untuk Matriks Stok Silang)</span>
                        </label>
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px; font-weight: 700;">
                            <input type="radio" name="format_dokumen" id="format_portrait" value="portrait">
                            <span>Portrait (Tegak, disarankan untuk Mutasi &amp; Audit)</span>
                        </label>
                    </div>
                </div>

            </div>

            <div class="modal-footer" style="padding: 16px 20px; background: var(--bg-main); border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-filter-cetak-laporan')">
                    Batal
                </button>
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="btn btn-outline" onclick="previewLaporanPdf()" id="btnPreviewLaporanModal" style="font-weight: 700; height: 38px;">
                        <?= render_icon('eye', '', 15) ?> Pratinjau Pop-Up
                    </button>
                    <button type="button" class="btn btn-primary" onclick="executePrintDirectlyFromFilter()" id="btnExecutePrintLaporan" style="font-weight: 800; min-width: 170px; height: 38px; box-shadow: var(--shadow-sm);">
                        <?= render_icon('print', '', 15) ?> Cetak PDF Sekarang
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ====================================================================================
     9. MODAL POP-UP PRATINJAU DOKUMEN PDF LAPORAN GUDANG PT TWC BOROBUDUR
     ==================================================================================== -->
<div id="modal-preview-pdf-laporan" class="modal-backdrop" style="z-index: 1050;">
    <div class="modal-dialog" role="dialog" aria-modal="true" style="max-width: 1120px; width: 96%; height: 92vh; display: flex; flex-direction: column; background: var(--bg-card); border-radius: var(--radius-sm); box-shadow: var(--shadow-xl); overflow: hidden;">
        <!-- Modal Header -->
        <div class="modal-header" style="background: var(--bg-main); border-bottom: 1px solid var(--border-color); padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-shrink: 0;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="line-height: 0; color: var(--text-primary);"><?= render_icon('document', '', 22) ?></span>
                <div>
                    <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: var(--text-primary);" id="previewModalHeaderTitle">
                        Pratinjau Dokumen PDF Resmi
                    </h3>
                    <p style="margin: 2px 0 0; font-size: 11.5px; color: var(--text-muted);" id="previewModalHeaderSubtitle">
                        PT Taman Wisata Borobudur · Divisi Logistik &amp; Pergudangan
                    </p>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <button type="button" class="btn btn-outline btn-sm" onclick="backToFilterModal()" style="font-weight: 700; height: 34px;">
                    <?= render_icon('arrow-left', '', 14) ?> Ubah Filter
                </button>
                <button type="button" class="btn btn-outline btn-sm" onclick="openPrintInNewTab()" style="font-weight: 600; height: 34px;">
                    <?= render_icon('external', '', 14) ?> Tab Baru
                </button>
                <button type="button" class="btn btn-primary btn-sm" onclick="triggerDirectPrintPdf()" style="font-weight: 800; height: 34px; box-shadow: var(--shadow-sm);">
                    <?= render_icon('print', '', 14) ?> Cetak / Simpan ke PDF
                </button>
                <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-preview-pdf-laporan')" style="font-size: 18px; margin-left: 6px;"><?= render_icon('close', '', 16) ?></button>
            </div>
        </div>

        <!-- Scrollable Paper Studio Canvas -->
        <div class="modal-body" style="background: #1e293b; padding: 24px; overflow-y: auto; flex-grow: 1; display: flex; justify-content: center;">
            <div id="printLaporanDocumentCanvas" style="background: #ffffff; color: #0f172a; width: 100%; max-width: 1020px; padding: 24px 30px; border-radius: 4px; box-shadow: 0 10px 30px rgba(0,0,0,0.4); font-family: 'Inter', -apple-system, BlinkMacSystemFont, Arial, sans-serif;">
                
                <!-- Kop Surat Resmi PT TWC Borobudur -->
                <div style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2.5px solid #0f172a; padding-bottom: 12px; margin-bottom: 14px;">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <div style="width: 48px; height: 48px; border-radius: 8px; background: #0284c7; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 900; font-size: 22px; letter-spacing: -1px;">
                            TWC
                        </div>
                        <div>
                            <h2 style="margin: 0; font-size: 15px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.5px; color: #0f172a;">
                                PT TAMAN WISATA BOROBUDUR
                            </h2>
                            <div style="font-size: 11px; font-weight: 700; color: #334155; margin-top: 1px;">
                                DIVISI LOGISTIK PERGUDANGAN &amp; MANAJEMEN VENDING MACHINE IOT
                            </div>
                            <div style="font-size: 10px; color: #64748b;">
                                Jl. Badrawati, Kawasan Candi Borobudur, Magelang, Jawa Tengah 56553
                            </div>
                        </div>
                    </div>
                    <div style="text-align: right; font-size: 10.5px; line-height: 1.4;">
                        <div style="font-weight: 800; font-family: monospace; font-size: 11px;" id="printLaporanDocNo">LAP-MTRX-000000</div>
                        <div style="color: #64748b;">Tanggal Cetak: <span id="printLaporanTglCetak" style="font-weight: 700; color: #0f172a;">-</span></div>
                        <div style="color: #64748b;">Klasifikasi: <span style="font-weight: 700; color: #0284c7;">Internal Operasional Resmi</span></div>
                    </div>
                </div>

                <!-- Judul Dokumen Laporan -->
                <div style="text-align: center; margin-bottom: 14px;">
                    <h1 id="printLaporanTitle" style="margin: 0; font-size: 16px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.3px; color: #0f172a;">
                        MATRIKS SEBARAN STOK SILANG (CROSS-LOCATION HEATMAP MATRIX)
                    </h1>
                    <div id="printLaporanSubtitle" style="font-size: 11.5px; color: #475569; margin-top: 3px; font-weight: 600;">
                        Kawasan Terpadu Candi Borobudur (Gudang Sentral, <?= $outletCountModal ?> Outlet &amp; <?= $vmCountModal ?> Vending Machine)
                    </div>
                </div>

                <!-- Parameter Filter Summary Bar (10 Filter Chips Metadata) -->
                <div style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 14px; margin-bottom: 16px; font-size: 11px;">
                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px 14px;">
                        <div>
                            <span style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; display: block;">Periode Tanggal</span>
                            <strong id="metaPeriode" style="color: #0f172a;">-</strong>
                        </div>
                        <div>
                            <span style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; display: block;">Rentang Waktu</span>
                            <strong id="metaJam" style="color: #0f172a;">24 Jam Operasional</strong>
                        </div>
                        <div>
                            <span style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; display: block;">Lokasi / Titik</span>
                            <strong id="metaLokasi" style="color: #0f172a;">Semua Titik Kawasan</strong>
                        </div>
                        <div>
                            <span style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; display: block;">Vendor</span>
                            <strong id="metaVendor" style="color: #0f172a;">Semua Vendor</strong>
                        </div>
                        <div>
                            <span style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; display: block;">Filter Produk</span>
                            <strong id="metaProduk" style="color: #0f172a;">Semua SKU Minuman</strong>
                        </div>
                        <div>
                            <span style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; display: block;">Jenis Stok (Gudang)</span>
                            <strong id="metaJenisStok" style="color: #0f172a;">Semua Gudang (Reguler &amp; QRIS)</strong>
                        </div>
                        <div>
                            <span style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; display: block;">Penanggung Jawab</span>
                            <strong id="metaPetugas" style="color: #0f172a;">-</strong>
                        </div>
                        <div>
                            <span style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; display: block;">Status Transaksi</span>
                            <strong id="metaStatus" style="color: #0f172a;">Semua Status</strong>
                        </div>
                    </div>
                </div>

                <!-- Isi Konten Tabel Dinamis -->
                <div id="printLaporanTableContent" style="margin-bottom: 20px;"></div>

                <!-- Lembar Pengesahan Resmi (3 Tier Formal Signature Block) -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 20px; margin-top: 24px; font-size: 11px; text-align: center; page-break-inside: avoid;">
                    <div style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px;">
                        <div style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700;">Petugas Pelaksana Gudang</div>
                        <div style="font-weight: 700; margin-top: 2px;">Dibuat &amp; Dihitung Oleh:</div>
                        <div style="height: 48px;"></div>
                        <div style="font-weight: 800; border-top: 1px dotted #64748b; padding-top: 4px; color: #0f172a;">
                            <?= $printUserName !== '' ? htmlspecialchars($printUserName) : '( ............................ )' ?>
                        </div>
                        <div style="font-size: 9.5px; color: #64748b;">NPP: ............</div>
                    </div>

                    <div style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px;">
                        <div style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700;">Supervisor Logistik &amp; VM</div>
                        <div style="font-weight: 700; margin-top: 2px;">Diverifikasi Oleh:</div>
                        <div style="height: 48px;"></div>
                        <div style="font-weight: 800; border-top: 1px dotted #64748b; padding-top: 4px; color: #0f172a;">
                            ( ............................ )
                        </div>
                        <div style="font-size: 9.5px; color: #64748b;">NPP: ............</div>
                    </div>

                    <div style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px;">
                        <div style="color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700;">Manajemen Unit Operasional</div>
                        <div style="font-weight: 700; margin-top: 2px;">Disetujui Oleh:</div>
                        <div style="height: 48px;"></div>
                        <div style="font-weight: 800; border-top: 1px dotted #64748b; padding-top: 4px; color: #0f172a;">
                            ( ............................ )
                        </div>
                        <div style="font-size: 9.5px; color: #64748b;">NPP: ............</div>
                    </div>
                </div>

                <!-- Footer & Legal Disclaimer -->
                <div style="margin-top: 18px; border-top: 1px solid #e2e8f0; padding-top: 8px; display: flex; justify-content: space-between; align-items: center; font-size: 9px; color: #64748b;">
                    <div>
                        Dicetak otomatis dari sistem gudang PT Taman Wisata Borobudur.
                    </div>
                    <div>
                        Halaman 1 dari 1 &bull; Dokumen Sah PT TWC Borobudur
                    </div>
                </div>

            </div>
        </div>

        <!-- Modal Footer -->
        <div class="modal-footer" style="padding: 12px 20px; background: var(--bg-main); border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-shrink: 0;">
            <div style="font-size: 12px; color: var(--text-muted); display: flex; align-items: center; gap: 8px;">
                <?= render_icon('info', '', 14) ?><span><em>Pada jendela cetak Chrome, pilih Destination: <strong>Save as PDF (Simpan sebagai PDF)</strong>.</em></span>
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-preview-pdf-laporan')">
                    Tutup
                </button>
                <button type="button" class="btn btn-primary" onclick="triggerDirectPrintPdf()" style="font-weight: 800; min-width: 170px;">
                    <?= render_icon('print', '', 15) ?> Cetak / Simpan PDF
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ================= POP-UP RINCIAN DOKUMEN (bersama: Barang masuk, DO, Rumah tangga, Retur) =================
     Diisi lewat docDetail.show() di assets/js/gudang/dokumen.js; desain sama dengan rincian Penjualan VM dan rincian struk/shift Admin. -->
<div id="modal-doc-detail" class="modal-backdrop">
    <div class="modal-dialog pvm-modal" role="dialog" aria-modal="true" aria-labelledby="docModalTitle">
        <div class="modal-header">
            <h3 id="docModalTitle">Rincian dokumen</h3>
            <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-doc-detail')"><?= render_icon('close', '', 16) ?></button>
        </div>
        <div class="modal-body" id="docModalBody"></div>
        <div class="modal-footer pvm-modal-foot">
            <?php if (empty($gudangReadOnly)): ?>
            <form method="POST" id="docDeleteForm" class="doc-foot-left" hidden>
                <input type="hidden" name="action" id="docDeleteAction">
                <input type="hidden" name="id" id="docDeleteId">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                <button type="submit" class="btn btn-outline pvm-void-btn"><?= render_icon('trash', '', 14) ?> Hapus</button>
            </form>
            <?php endif; ?>
            <button type="button" class="btn btn-outline doc-foot-btn" id="docPrintBtn" hidden><?= render_icon('print', '', 14) ?> Cetak</button>
            <button type="button" class="btn btn-outline pvm-modal-close" onclick="closeModal('modal-doc-detail')">Tutup</button>
        </div>
    </div>
</div>

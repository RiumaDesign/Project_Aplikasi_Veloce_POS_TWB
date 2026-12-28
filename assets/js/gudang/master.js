/**
 * Portal Gudang. Tab Produk dan Vendor.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// 5. Tab 3: Master Produk & Vendor
function filterProdukByVendor(vendorId) {
    const key = String(vendorId);
    document.querySelectorAll('#vendorFilterPills button').forEach(p => {
        const active = p.getAttribute('data-vendor-id') === key;
        p.className = active ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-outline';
        p.setAttribute('aria-pressed', active ? 'true' : 'false');
    });

    const rows = document.querySelectorAll('.master-prod-row');
    rows.forEach(r => {
        const v = r.getAttribute('data-vendor-id') || 'none';
        if (key === 'all' || v === key) {
            r.style.display = '';
        } else {
            r.style.display = 'none';
        }
    });
}

function filterMasterProdukTable() {
    const q = document.getElementById('searchMasterProduk').value.toLowerCase();
    const rows = document.querySelectorAll('.master-prod-row');
    rows.forEach(r => {
        const name = r.getAttribute('data-name') || '';
        if (name.includes(q)) {
            r.style.display = '';
        } else {
            r.style.display = 'none';
        }
    });
}

function previewUploadImage(input, imgId, placeholderId) {
    const img = document.getElementById(imgId);
    const placeholder = document.getElementById(placeholderId);
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            img.src = e.target.result;
            img.style.display = 'block';
            if (placeholder) placeholder.style.display = 'none';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function openAddProdukModal() {
    const img = document.getElementById('add_foto_preview');
    const ph = document.getElementById('add_foto_placeholder');
    if (img) { img.src = ''; img.style.display = 'none'; }
    if (ph) ph.style.display = 'block';
    
    // Reset toggle to Active
    const toggle = document.getElementById('add_status_toggle');
    if (toggle) toggle.checked = true;
    const hidden = document.getElementById('add_prod_status');
    if (hidden) hidden.value = 'active';
    const label = document.getElementById('add_status_text');
    if (label) {
        label.innerText = 'Aktif (Tersedia)';
        label.style.color = '#10b981';
    }

    openModal('modal-add-produk-gudang');
}

function toggleAddProductStatus(el) {
    const isChecked = el.checked;
    const hidden = document.getElementById('add_prod_status');
    const label = document.getElementById('add_status_text');
    if (isChecked) {
        hidden.value = 'active';
        label.innerText = 'Aktif (Tersedia)';
        label.style.color = '#10b981';
    } else {
        hidden.value = 'inactive';
        label.innerText = 'Non-Aktif (Disembunyikan)';
        label.style.color = 'var(--text-muted)';
    }
}

function toggleEditProductStatus(el) {
    const isChecked = el.checked;
    const hidden = document.getElementById('edit_prod_status');
    const label = document.getElementById('edit_status_text');
    if (isChecked) {
        hidden.value = 'active';
        label.innerText = 'Aktif (Tersedia)';
        label.style.color = '#10b981';
    } else {
        hidden.value = 'inactive';
        label.innerText = 'Non-Aktif (Disembunyikan)';
        label.style.color = 'var(--text-muted)';
    }
}

function openEditProdukModal(prod) {
    document.getElementById('edit_prod_id').value = prod.id;
    document.getElementById('edit_prod_nama').value = prod.nama;
    document.getElementById('edit_prod_subkat').value = prod.sub_kategori || 'Minuman';
    document.getElementById('edit_prod_satuan').value = prod.satuan || 'Botol';
    document.getElementById('edit_prod_ukuran').value = prod.ukuran || '';
    document.getElementById('edit_prod_harga_tunai').value = prod.harga_tunai || prod.harga || 0;
    document.getElementById('edit_prod_harga_vm').value = prod.harga_vm ? prod.harga_vm : '';
    document.getElementById('edit_prod_vendor').value = prod.vendor || '';

    // Status toggle switch
    const isAct = (prod.status === 'active' || !prod.status);
    document.getElementById('edit_prod_status').value = isAct ? 'active' : 'inactive';
    const editToggle = document.getElementById('edit_status_toggle');
    if (editToggle) editToggle.checked = isAct;
    const editLabel = document.getElementById('edit_status_text');
    if (editLabel) {
        if (isAct) {
            editLabel.innerText = 'Aktif (Tersedia)';
            editLabel.style.color = '#10b981';
        } else {
            editLabel.innerText = 'Non-Aktif (Disembunyikan)';
            editLabel.style.color = 'var(--text-muted)';
        }
    }

    // Image preview
    const img = document.getElementById('edit_foto_preview');
    const ph = document.getElementById('edit_foto_placeholder');
    if (prod.gambar) {
        img.src = prod.gambar;
        img.style.display = 'block';
        if (ph) ph.style.display = 'none';
    } else {
        img.src = '';
        img.style.display = 'none';
        if (ph) ph.style.display = 'block';
    }

    openModal('modal-edit-produk-gudang');
}

function openAddVendorModal() {
    openModal('modal-add-vendor-gudang');
}

function openEditVendorModal(v) {
    document.getElementById('edit_vendor_id').value = v.id;
    document.getElementById('edit_vendor_kode').value = v.kode_vendor;
    document.getElementById('edit_vendor_nama').value = v.nama_vendor;
    document.getElementById('edit_vendor_alamat').value = v.alamat || '';
    document.getElementById('edit_vendor_kontak').value = v.kontak || '';
    document.getElementById('edit_vendor_status').value = v.status;
    openModal('modal-edit-vendor-gudang');
}

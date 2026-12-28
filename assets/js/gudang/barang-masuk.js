/**
 * Portal Gudang. Tab Barang masuk: form surat jalan.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// =========================================================================
// 6. TAB BARANG MASUK: form surat jalan (satu vendor, satu gudang, produk per baris)
// =========================================================================
const DI_TRASH_ICON = GUDANG.icons.trash;
let diRowSeq = 0;

function diEl(id) { return document.getElementById(id); }

function diVendorId() {
    const v = diEl('di_vendor');
    return v ? parseInt(v.value || '0', 10) : 0;
}

function diProductOptions(vendorId, selectedId) {
    const list = (window._masterDropInProducts || []).filter(p => p.vendor_id === vendorId);
    let html = '<option value="">' + (list.length ? '-- Pilih produk --' : 'Vendor ini belum punya produk aktif') + '</option>';
    list.forEach(p => {
        // Ukuran hanya ditambahkan bila belum tertulis di nama (mis. "Coca-Cola 390ml")
        const ukuran = (p.ukuran || '').trim();
        const sudahAda = ukuran && p.nama.toLowerCase().replace(/\s+/g, '').includes(ukuran.toLowerCase().replace(/\s+/g, ''));
        const label = escapeHtml(p.nama) + (ukuran && !sudahAda ? ' (' + escapeHtml(ukuran) + ')' : '');
        html += `<option value="${p.id}"${p.id === selectedId ? ' selected' : ''}>${label}</option>`;
    });
    return html;
}

function diShowError(msg, focusEl) {
    const box = diEl('diError');
    if (!box) return;
    box.textContent = msg;
    box.hidden = !msg;
    if (focusEl && typeof focusEl.focus === 'function') focusEl.focus();
}

function diRows() {
    return Array.from(document.querySelectorAll('#diRows .di-row'));
}

// Tanggal Y-m-d + n hari (tanpa geser zona waktu)
function diAddDays(ymd, n) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(ymd || '')) return '';
    const [y, m, d] = ymd.split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d + n)).toISOString().slice(0, 10);
}
function diToday() {
    const t = new Date();
    return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-${String(t.getDate()).padStart(2, '0')}`;
}
// Kedaluwarsa paling awal yang diterima: sesudah tanggal datang dan sesudah hari ini (sama dengan cek server)
function diMinExp() {
    const tgl = diEl('di_tanggal') ? diEl('di_tanggal').value : '';
    const a = diAddDays(tgl, 1), b = diAddDays(diToday(), 1);
    return a > b ? a : b;
}
// Sisa hari sampai kedaluwarsa, dihitung dari hari ini
function diDaysUntil(ymd) {
    const [y, m, d] = ymd.split('-').map(Number);
    const [ty, tm, td] = diToday().split('-').map(Number);
    return Math.round((Date.UTC(y, m - 1, d) - Date.UTC(ty, tm - 1, td)) / 86400000);
}

function diAddRow(productId, focus) {
    const vendorId = diVendorId();
    if (!vendorId) {
        diShowError('Pilih vendor dulu sebelum menambah produk.', diEl('di_vendor'));
        return null;
    }
    const i = diRowSeq++;
    const minExp = diMinExp();
    const row = document.createElement('div');
    row.className = 'di-row';
    row.innerHTML = `
        <div class="di-cell">
            <label class="di-cell-label" for="di_p_${i}">Produk</label>
            <select id="di_p_${i}" name="items[${i}][produk_id]" class="form-control di-prod" required>${diProductOptions(vendorId, productId || 0)}</select>
        </div>
        <div class="di-cell">
            <label class="di-cell-label" for="di_q_${i}">Qty (pcs)</label>
            <input id="di_q_${i}" name="items[${i}][qty]" type="number" min="1" step="1" inputmode="numeric" class="form-control di-qty" required>
        </div>
        <div class="di-cell">
            <label class="di-cell-label" for="di_e_${i}">Kedaluwarsa</label>
            <input id="di_e_${i}" name="items[${i}][tanggal_exp]" type="date" class="form-control di-exp" required${minExp ? ` min="${escapeHtml(minExp)}"` : ''}>
        </div>
        <div class="di-cell di-cell-remove">
            <button type="button" class="btn btn-sm btn-outline di-remove" aria-label="Hapus baris produk">${DI_TRASH_ICON}</button>
        </div>`;
    diEl('diRows').appendChild(row);
    diRefresh();
    if (focus !== false) {
        const target = productId ? row.querySelector('.di-qty') : row.querySelector('.di-prod');
        target.focus();
    }
    return row;
}

function diClearRows() {
    diEl('diRows').innerHTML = '';
    diRefresh();
}

function diRefresh() {
    const rows = diRows();
    const vendorId = diVendorId();
    let produk = 0;
    let pcs = 0;
    rows.forEach(r => {
        const pid = parseInt(r.querySelector('.di-prod').value || '0', 10);
        const qty = parseInt(r.querySelector('.di-qty').value || '0', 10);
        if (pid > 0 && qty > 0) { produk++; pcs += qty; }
    });
    diEl('diSummary').textContent = `${produk} produk · ${pcs.toLocaleString('id-ID')} pcs`;
    diEl('diAddRow').disabled = !vendorId;
    const empty = diEl('diEmpty');
    empty.hidden = rows.length > 0;
    empty.textContent = vendorId ? 'Belum ada baris produk. Klik "+ Tambah baris".' : 'Pilih vendor dulu, lalu isi produk yang datang.';
}

function diValidate() {
    const vendor = diEl('di_vendor');
    if (!diVendorId()) return ['Pilih vendor surat jalan ini.', vendor];
    const nomor = diEl('di_nomor');
    if (!nomor.value.trim()) return ['Nomor surat jalan wajib diisi.', nomor];
    const tgl = diEl('di_tanggal');
    if (!tgl.value) return ['Tanggal datang wajib diisi.', tgl];
    const petugas = diEl('di_petugas');
    if (petugas && !petugas.value.trim()) return ['Nama penerima wajib diisi.', petugas];
    const rows = diRows();
    if (rows.length === 0) return ['Tambahkan minimal satu produk.', diEl('diAddRow')];
    for (let n = 0; n < rows.length; n++) {
        const r = rows[n];
        const label = `Baris ${n + 1}`;
        const prod = r.querySelector('.di-prod');
        const qty = r.querySelector('.di-qty');
        const exp = r.querySelector('.di-exp');
        if (!prod.value) return [`${label}: pilih produk.`, prod];
        if (!(parseInt(qty.value || '0', 10) > 0)) return [`${label}: qty harus lebih dari 0.`, qty];
        if (!exp.value) return [`${label}: tanggal kedaluwarsa wajib diisi.`, exp];
        if (exp.value <= tgl.value) return [`${label}: tanggal kedaluwarsa harus sesudah tanggal datang (minimal 1 hari setelahnya).`, exp];
        if (exp.value <= diToday()) return [`${label}: barang sudah kedaluwarsa atau kedaluwarsa hari ini, tidak bisa dicatat sebagai stok. Periksa lagi tanggalnya.`, exp];
    }
    return null;
}

function diInit() {
    const form = diEl('dropInForm');
    if (!form) return;

    const vendorSel = diEl('di_vendor');
    vendorSel.dataset.prev = vendorSel.value;

    vendorSel.addEventListener('change', function () {
        const hasFilled = diRows().some(r => r.querySelector('.di-prod').value);
        const apply = () => {
            vendorSel.dataset.prev = vendorSel.value;
            diShowError('');
            diClearRows();
            if (diVendorId()) diAddRow(0, true);
        };
        if (!hasFilled) { apply(); return; }
        customConfirm('Ganti vendor akan mengosongkan daftar produk yang sudah diisi. Lanjutkan?', { title: 'Ganti Vendor', type: 'warning', okText: 'Ya, Ganti' }).then(function (ok) {
            if (ok) apply();
            else vendorSel.value = vendorSel.dataset.prev || '';
        });
    });

    diEl('di_tanggal').addEventListener('change', function () {
        const minExp = diMinExp();
        document.querySelectorAll('#diRows .di-exp').forEach(e => { e.min = minExp; });
    });

    diEl('diAddRow').addEventListener('click', () => diAddRow(0, true));

    diEl('diReset').addEventListener('click', function () {
        if (diRows().length === 0) return;
        customConfirm('Kosongkan semua baris produk?', { title: 'Kosongkan Daftar', type: 'warning', okText: 'Ya, Kosongkan' }).then(function (ok) {
            if (ok) { diClearRows(); diShowError(''); }
        });
    });

    form.addEventListener('click', function (e) {
        const btn = e.target.closest('.di-remove');
        if (!btn) return;
        const row = btn.closest('.di-row');
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        diRefresh();
        (next ? next.querySelector('.di-prod') : diEl('diAddRow')).focus();
    });

    form.addEventListener('input', diRefresh);
    form.addEventListener('change', diRefresh);

    // Enter tidak pernah langsung menyimpan: pindah ke isian berikutnya, di kolom terakhir buat baris baru
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName === 'BUTTON' || e.target.tagName === 'SUMMARY') return;
        e.preventDefault();
        const row = e.target.closest('.di-row');
        if (row && e.target.classList.contains('di-exp')) {
            if (row === diRows().slice(-1)[0]) diAddRow(0, true);
            else row.nextElementSibling.querySelector('.di-prod').focus();
            return;
        }
        const fields = Array.from(form.querySelectorAll('input:not([type=hidden]):not([type=radio]), select'))
            .filter(el => !el.disabled && el.offsetParent !== null);
        const idx = fields.indexOf(e.target);
        if (idx > -1 && fields[idx + 1]) fields[idx + 1].focus();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        const problem = diValidate();
        if (problem) { diShowError(problem[0], problem[1]); return; }
        diShowError('');
        const vendorName = vendorSel.options[vendorSel.selectedIndex].text.trim();
        const gudang = form.querySelector('input[name=stock_type]:checked').value === 'QRIS' ? 'Gudang QRIS' : 'Gudang Reguler';
        // Peringatan bila ada produk yang kedaluwarsa kurang dari 30 hari lagi (masih boleh disimpan setelah dicek)
        const shortExp = diRows().map(r => {
            const sel = r.querySelector('.di-prod');
            const exp = r.querySelector('.di-exp').value;
            return { name: sel.options[sel.selectedIndex].text.trim(), days: diDaysUntil(exp) };
        }).filter(x => x.days < 30);
        const warnText = shortExp.length
            ? ` Perhatian: ${shortExp.map(x => `${x.name} kedaluwarsa ${x.days} hari lagi`).join(', ')}. Pastikan tanggal kedaluwarsa sudah benar.`
            : '';
        customConfirm(`Simpan barang masuk dari ${vendorName} ke ${gudang}: ${diEl('diSummary').textContent}?${warnText}`, { title: shortExp.length ? 'Kedaluwarsa Dekat' : 'Simpan Barang Masuk', type: shortExp.length ? 'warning' : 'info', okText: shortExp.length ? 'Tanggal Sudah Benar, Simpan' : 'Ya, Simpan' }).then(function (ok) {
            if (ok) form.submit();
        });
    });

    // Dari banner stok menipis (?pre_product=ID): pilih vendor produk itu dan isi baris pertama
    const pre = parseInt(window._dropInPreProduct || 0, 10);
    const preProd = (window._masterDropInProducts || []).find(p => p.id === pre);
    if (preProd && preProd.vendor_id && vendorSel.querySelector(`option[value="${preProd.vendor_id}"]`)) {
        vendorSel.value = String(preProd.vendor_id);
        vendorSel.dataset.prev = vendorSel.value;
        diAddRow(preProd.id, true);
    }
    diRefresh();
}
document.addEventListener('DOMContentLoaded', diInit);

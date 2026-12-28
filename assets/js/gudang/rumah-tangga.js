/**
 * Portal Gudang. Tab Rumah tangga: minuman rapat dan tamu.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// =========================================================================
// 6b. TAB RUMAH TANGGA: minuman rapat & tamu, selalu dari Gudang Reguler
//     Data rapat di atas, produk per baris. Kelas .di-* dari Barang Masuk (bagian 6),
//     nomor baris dan tampilan stok dari Kirim Barang (bagian 7).
// =========================================================================
let rtRowSeq = 0;
let rtLiveError = false;   // pesan di #rtError berasal dari cek stok otomatis (bukan dari tombol simpan)

function rtEl(id) { return document.getElementById(id); }

function rtFindProduct(id) {
    return (window._rtProducts || []).find(p => p.id === id) || null;
}

// Ukuran hanya ditambahkan bila belum tertulis di nama (aturan sama dengan Barang Masuk dan Kirim Barang)
function rtProductLabel(p) {
    const ukuran = (p.ukuran || '').trim();
    const sudahAda = ukuran && p.nama.toLowerCase().replace(/\s+/g, '').includes(ukuran.toLowerCase().replace(/\s+/g, ''));
    return p.nama + (ukuran && !sudahAda ? ' (' + ukuran + ')' : '');
}

function rtNum(n) {
    return Number(n).toLocaleString('id-ID');
}

// '' = 0; bilangan bulat >= 0; selain itu NaN (tidak valid)
function rtParseQty(v) {
    const s = String(v == null ? '' : v).trim();
    if (s === '') return 0;
    return /^\d+$/.test(s) ? parseInt(s, 10) : NaN;
}

// Produk dengan stok Gudang Reguler, dikelompokkan per vendor
// Dipakai Rumah Tangga dan DO: produk yang sudah dipilih di satu baris tidak bisa dipilih lagi di baris lain.
// Opsinya dinonaktifkan dengan keterangan "(sudah di baris N)". Baris pemilik pertama tetap bisa diganti.
function syncUsedProductOptions(selects) {
    const owner = new Map();
    selects.forEach((s, i) => { if (s.value && !owner.has(s.value)) owner.set(s.value, i + 1); });
    selects.forEach((s, i) => {
        Array.from(s.options).forEach(o => {
            if (!o.value) return;
            if (o.dataset.label === undefined) o.dataset.label = o.textContent;
            const ownerRow = owner.get(o.value);
            const taken = ownerRow !== undefined && ownerRow !== i + 1 && s.value !== o.value;
            o.disabled = taken;
            o.textContent = taken ? `${o.dataset.label} (sudah di baris ${ownerRow})` : o.dataset.label;
        });
    });
}

function rtProductOptions(selectedId) {
    let html = '<option value="">-- Pilih produk --</option>';
    let group = null;
    (window._rtProducts || []).forEach(p => {
        const vendor = p.vendor || 'Lainnya';
        if (vendor !== group) {
            if (group !== null) html += '</optgroup>';
            html += `<optgroup label="${escapeHtml(vendor)}">`;
            group = vendor;
        }
        html += `<option value="${p.id}"${p.id === selectedId ? ' selected' : ''}>${escapeHtml(rtProductLabel(p))}</option>`;
    });
    if (group !== null) html += '</optgroup>';
    return html;
}

function rtShowError(msg, focusEl) {
    const box = rtEl('rtError');
    if (!box) return;
    rtLiveError = false;
    box.textContent = msg;
    box.hidden = !msg;
    document.querySelectorAll('#rtForm [aria-invalid="true"]').forEach(el => el.removeAttribute('aria-invalid'));
    if (msg && focusEl && focusEl.matches && focusEl.matches('input, select')) focusEl.setAttribute('aria-invalid', 'true');
    if (focusEl && typeof focusEl.focus === 'function') focusEl.focus();
}

function rtRows() {
    return Array.from(document.querySelectorAll('#rtRows .di-row'));
}

function rtAddRow(productId, focus) {
    if (!(window._rtProducts || []).length) return null;
    const i = rtRowSeq++;
    const row = document.createElement('div');
    row.className = 'di-row rt-row';
    row.innerHTML = `
        <div class="di-cell">
            <label class="di-cell-label" for="rt_p_${i}">Produk</label>
            <span class="do-prod-cell"><span class="do-rownum" aria-hidden="true"></span>
            <select id="rt_p_${i}" name="items[${i}][product_id]" class="form-control rt-prod">${rtProductOptions(productId || 0)}</select></span>
        </div>
        <div class="di-cell">
            <label class="di-cell-label" for="rt_q_${i}">Qty (pcs)</label>
            <input id="rt_q_${i}" name="items[${i}][quantity]" type="number" min="1" step="1" inputmode="numeric" class="form-control rt-qty">
        </div>
        <div class="di-cell rt-avail">
            <span class="di-cell-label">Stok tersedia</span>
            <span class="rt-avail-val"></span>
        </div>
        <div class="di-cell di-cell-remove">
            <button type="button" class="btn btn-sm btn-outline di-remove rt-remove" aria-label="Hapus baris">${DI_TRASH_ICON}</button>
        </div>`;
    rtEl('rtRows').appendChild(row);
    rtRefresh();
    if (focus) {
        const target = productId ? row.querySelector('.rt-qty') : row.querySelector('.rt-prod');
        target.focus();
    }
    return row;
}

// Hitung tiap baris: produk, qty, stok, melebihi stok atau tidak
function rtCompute() {
    let produk = 0, pcs = 0;
    const base = rtRows().map((el, idx) => {
        const pid = parseInt(el.querySelector('.rt-prod').value || '0', 10);
        const p = rtFindProduct(pid);
        const qtyRaw = el.querySelector('.rt-qty').value;
        const qty = rtParseQty(qtyRaw);
        return { el: el, idx: idx, p: p, qtyRaw: String(qtyRaw || '').trim(), qty: qty };
    });
    // Stok dicek dari total semua baris per produk, bukan per baris saja
    const totalPerProduct = {};
    base.forEach(c => { if (c.p && c.qty > 0) totalPerProduct[c.p.id] = (totalPerProduct[c.p.id] || 0) + c.qty; });
    const rows = base.map(c => {
        const total = c.p ? (totalPerProduct[c.p.id] || 0) : 0;
        const over = !!c.p && c.qty > 0 && total > c.p.avail;
        if (c.p && c.qty > 0) { produk++; pcs += c.qty; }
        return Object.assign(c, { total: total, over: over });
    });
    return { rows: rows, produk: produk, pcs: pcs };
}

function rtOverMessage(c) {
    const semua = c.total > c.qty ? ' total semua baris' : '';
    return `Baris ${c.idx + 1}: ${rtProductLabel(c.p)} melebihi stok Gudang Reguler (diminta${semua} ${rtNum(c.total)}, tersedia ${rtNum(c.p.avail)})`;
}

function rtSummaryText(s) {
    return `${s.produk} produk · ${rtNum(s.pcs)} pcs`;
}

// Perbarui nomor baris, stok tersedia, tanda melebihi stok, dan ringkasan
function rtRefresh() {
    syncUsedProductOptions(rtRows().map(el => el.querySelector('.rt-prod')));
    const s = rtCompute();
    let firstOver = '';
    s.rows.forEach(c => {
        const label = c.p ? rtProductLabel(c.p) : '';
        c.el.querySelector('.do-rownum').textContent = c.idx + 1;
        c.el.querySelector('.rt-remove').setAttribute('aria-label', `Hapus baris ${c.idx + 1}${label ? ' (' + label + ')' : ''}`);
        const av = c.el.querySelector('.rt-avail-val');
        av.innerHTML = c.p
            ? `<span class="do-av-t${c.over ? ' is-over' : ''}"><span class="do-av-dot" aria-hidden="true"></span>Reguler <b>${rtNum(c.p.avail)}</b></span>`
            : '<span class="do-av-none">-</span>';
        c.el.classList.toggle('rt-row-over', c.over);
        const q = c.el.querySelector('.rt-qty');
        q.classList.toggle('has-qty', c.qty > 0);
        if (c.p) q.max = c.p.avail; else q.removeAttribute('max');
        if (c.over) q.setAttribute('aria-invalid', 'true');
        else q.removeAttribute('aria-invalid');
        if (!firstOver && c.over) firstOver = rtOverMessage(c);
    });
    rtEl('rtSummary').textContent = rtSummaryText(s);

    const hasProducts = (window._rtProducts || []).length > 0;
    rtEl('rtAddRow').disabled = !hasProducts;
    const empty = rtEl('rtEmpty');
    if (!hasProducts) {
        empty.textContent = 'Stok Gudang Reguler sedang kosong. Catat barang masuk dulu sebelum mengambil minuman.';
        empty.hidden = false;
    } else {
        empty.textContent = 'Belum ada baris produk. Klik "+ Tambah baris".';
        empty.hidden = s.rows.length > 0;
    }

    // Stok kurang langsung ditampilkan; pesan hilang sendiri setelah qty diperbaiki
    const box = rtEl('rtError');
    if (firstOver) {
        box.textContent = firstOver;
        box.hidden = false;
        rtLiveError = true;
    } else if (rtLiveError) {
        box.textContent = '';
        box.hidden = true;
        rtLiveError = false;
    }
    return s;
}

function rtValidate() {
    const tgl = rtEl('rt_tanggal');
    if (!/^\d{4}-\d{2}-\d{2}$/.test(tgl.value)) return ['Tanggal wajib diisi.', tgl];
    const pic = rtEl('rt_pic');
    if (!pic.value.trim()) return ['Penanggung jawab (PIC) wajib diisi.', pic];
    const divisi = rtEl('rt_divisi');
    if (!divisi.value.trim()) return ['Divisi / unit wajib diisi.', divisi];
    const agenda = rtEl('rt_agenda');
    if (!agenda.value.trim()) return ['Agenda / keperluan wajib diisi.', agenda];

    const s = rtCompute();
    const seen = {};
    let filled = 0;
    for (const c of s.rows) {
        const sel = c.el.querySelector('.rt-prod');
        const qty = c.el.querySelector('.rt-qty');
        const label = `Baris ${c.idx + 1}`;
        if (!c.p && c.qtyRaw === '') continue; // baris kosong tidak disimpan
        if (!c.p) return [`${label}: pilih produk.`, sel];
        if (isNaN(c.qty) || c.qty <= 0) return [`${label}: qty ${rtProductLabel(c.p)} harus bilangan bulat lebih dari 0.`, qty];
        if (seen[c.p.id]) return [`${label}: ${rtProductLabel(c.p)} sudah ada di baris ${seen[c.p.id]}. Gabungkan qty-nya di satu baris.`, sel];
        seen[c.p.id] = c.idx + 1;
        if (c.over) return [rtOverMessage(c) + '.', qty];
        filled++;
    }
    if (!filled) {
        const first = s.rows[0];
        return ['Tambahkan minimal satu produk dengan qty.', first ? first.el.querySelector('.rt-prod') : rtEl('rtAddRow')];
    }
    return null;
}

function rtInit() {
    const form = rtEl('rtForm');
    if (!form) return;

    rtEl('rtAddRow').addEventListener('click', () => rtAddRow(0, true));

    rtEl('rtReset').addEventListener('click', function () {
        const hasData = rtRows().some(r => r.querySelector('.rt-prod').value || r.querySelector('.rt-qty').value);
        if (!hasData) return;
        customConfirm('Kosongkan semua baris produk?', { title: 'Kosongkan Daftar', type: 'warning', okText: 'Ya, Kosongkan' }).then(function (ok) {
            if (!ok) return;
            rtEl('rtRows').innerHTML = '';
            rtShowError('');
            rtAddRow(0, true);
        });
    });

    form.addEventListener('click', function (e) {
        const btn = e.target.closest('.rt-remove');
        if (!btn) return;
        const row = btn.closest('.di-row');
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        rtShowError('');
        rtRefresh();
        (next ? next.querySelector('.rt-prod') : rtEl('rtAddRow')).focus();
    });

    form.addEventListener('input', rtRefresh);
    form.addEventListener('change', rtRefresh);

    // Enter tidak pernah langsung menyimpan: pindah ke isian berikutnya; di qty baris terakhir tambah baris baru
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName === 'BUTTON' || e.target.tagName === 'SUMMARY') return;
        e.preventDefault();
        const row = e.target.closest('.di-row');
        if (row && e.target.classList.contains('rt-prod')) {
            if (e.target.value) row.querySelector('.rt-qty').focus();
            return;
        }
        if (row && e.target.classList.contains('rt-qty')) {
            const rows = rtRows();
            if (row === rows[rows.length - 1]) rtAddRow(0, true);
            else row.nextElementSibling.querySelector('.rt-prod').focus();
            return;
        }
        const fields = Array.from(form.querySelectorAll('input:not([type=hidden]), select'))
            .filter(el => !el.disabled && el.offsetParent !== null);
        const idx = fields.indexOf(e.target);
        if (idx > -1 && fields[idx + 1]) fields[idx + 1].focus();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        const problem = rtValidate();
        if (problem) { rtShowError(problem[0], problem[1]); return; }
        rtShowError('');
        const s = rtCompute();
        const agenda = rtEl('rt_agenda').value.trim();
        const pic = rtEl('rt_pic').value.trim();
        customConfirm(`Simpan pengambilan untuk ${agenda} (PIC: ${pic}): ${rtSummaryText(s)} dari Gudang Reguler?`, { title: 'Simpan Pengambilan', type: 'info', okText: 'Ya, Simpan' }).then(function (ok) {
            if (!ok) return;
            // Baris kosong ikut terkirim agar nomor baris di pesan server sama dengan di layar; server melewatinya
            rtEl('rtSubmit').disabled = true;
            form.submit();
        });
    });

    // Baris pertama dibuat tanpa mengambil fokus dari halaman
    rtAddRow(0, false);
    rtRefresh();
}
document.addEventListener('DOMContentLoaded', rtInit);

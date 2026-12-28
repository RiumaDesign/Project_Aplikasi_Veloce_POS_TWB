/**
 * Portal Gudang. Tab Retur: barang rusak dan expired ke karantina.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// =========================================================================
// 6c. TAB RETUR: barang rusak / kedaluwarsa ke karantina Gudang Sentral
//     Asal barang + tanggal + kronologi di atas, produk per baris. Kelas .di-* dari Barang Masuk (bagian 6),
//     nomor baris dan tampilan stok dari Kirim Barang (bagian 7), cek stok per produk seperti Rumah Tangga (6b).
//     Gudang: asal Gudang Sentral memilih Gudang Reguler / Gudang QRIS; outlet/VM mengikuti cara bayar lokasi.
// =========================================================================
let retRowSeq = 0;
let retLiveError = false;   // pesan di #retError berasal dari cek stok otomatis (bukan dari tombol simpan)
const RET_CONDITIONS = [['rusak', 'Rusak / bocor'], ['expired', 'Kedaluwarsa']];

function retEl(id) { return document.getElementById(id); }

function retSource() {
    const sel = retEl('ret_source');
    const id = sel ? parseInt(sel.value || '0', 10) : 0;
    return (window._retSources || []).find(s => s.id === id) || null;
}

// 'cash' atau 'qris': Gudang Sentral dari pilihan tombol, outlet/VM dari cara bayar lokasi
function retStockType(src) {
    if (!src) return '';
    if (src.kind === 'central') {
        const r = Array.from(document.querySelectorAll('#retForm input[name=stock_type]')).find(x => x.checked);
        return r && r.value === 'qris' ? 'qris' : 'cash';
    }
    return src.payment === 'qris' ? 'qris' : 'cash';
}

function retGudangLabel(st) {
    return st === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler';
}

// Stok per produk di asal yang dipilih: { [productId]: qty }
function retStockMap(src) {
    const data = window._retStock || {};
    if (!src) return {};
    if (src.kind === 'central') return ((data.central || {})[retStockType(src)]) || {};
    return ((data.locations || {})[src.id]) || {};
}

function retAvail(src, pid) {
    return parseInt(retStockMap(src)[pid] || 0, 10) || 0;
}

// Produk yang punya stok di asal ini, urut vendor lalu nama
function retProducts(src) {
    const map = retStockMap(src);
    return ((window._retStock || {}).products || []).filter(p => (parseInt(map[p.id] || 0, 10) || 0) > 0);
}

function retFindProduct(id) {
    return ((window._retStock || {}).products || []).find(p => p.id === id) || null;
}

function retProductOptions(src, selectedId) {
    let html = '<option value="">-- Pilih produk --</option>';
    let group = null;
    retProducts(src).forEach(p => {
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

function retConditionOptions() {
    return RET_CONDITIONS.map(([v, l]) => `<option value="${v}">${l}</option>`).join('');
}

function retShowError(msg, focusEl) {
    const box = retEl('retError');
    if (!box) return;
    retLiveError = false;
    box.textContent = msg;
    box.hidden = !msg;
    document.querySelectorAll('#retForm [aria-invalid="true"]').forEach(el => el.removeAttribute('aria-invalid'));
    if (msg && focusEl && focusEl.matches && focusEl.matches('input, select, textarea')) focusEl.setAttribute('aria-invalid', 'true');
    if (focusEl && typeof focusEl.focus === 'function') focusEl.focus();
}

function retRows() {
    return Array.from(document.querySelectorAll('#retRows .di-row'));
}

function retAddRow(productId, focus) {
    const src = retSource();
    if (!src || !retProducts(src).length) return null;
    const i = retRowSeq++;
    const row = document.createElement('div');
    row.className = 'di-row ret-row';
    row.innerHTML = `
        <div class="di-cell">
            <label class="di-cell-label" for="ret_p_${i}">Produk</label>
            <span class="do-prod-cell"><span class="do-rownum" aria-hidden="true"></span>
            <select id="ret_p_${i}" name="items[${i}][product_id]" class="form-control ret-prod">${retProductOptions(src, productId || 0)}</select></span>
        </div>
        <div class="di-cell">
            <label class="di-cell-label" for="ret_c_${i}">Kondisi</label>
            <select id="ret_c_${i}" name="items[${i}][condition]" class="form-control ret-cond">${retConditionOptions()}</select>
        </div>
        <div class="di-cell">
            <label class="di-cell-label" for="ret_q_${i}">Qty (pcs)</label>
            <input id="ret_q_${i}" name="items[${i}][quantity]" type="number" min="1" step="1" inputmode="numeric" class="form-control ret-qty">
        </div>
        <div class="di-cell rt-avail ret-avail">
            <span class="di-cell-label">Stok di lokasi</span>
            <span class="ret-avail-val"></span>
        </div>
        <div class="di-cell di-cell-remove">
            <button type="button" class="btn btn-sm btn-outline di-remove ret-remove" aria-label="Hapus baris">${DI_TRASH_ICON}</button>
        </div>`;
    retEl('retRows').appendChild(row);
    retRefresh();
    if (focus) {
        const target = productId ? row.querySelector('.ret-qty') : row.querySelector('.ret-prod');
        target.focus();
    }
    return row;
}

// Hitung tiap baris: produk, qty, stok, melebihi stok atau tidak (stok dicek dari total semua baris per produk)
function retCompute() {
    const src = retSource();
    let produk = 0, pcs = 0;
    const base = retRows().map((el, idx) => {
        const pid = parseInt(el.querySelector('.ret-prod').value || '0', 10);
        const p = retFindProduct(pid);
        const qtyRaw = el.querySelector('.ret-qty').value;
        return { el: el, idx: idx, p: p, avail: p ? retAvail(src, p.id) : 0, qtyRaw: String(qtyRaw || '').trim(), qty: rtParseQty(qtyRaw) };
    });
    const totalPerProduct = {};
    base.forEach(c => { if (c.p && c.qty > 0) totalPerProduct[c.p.id] = (totalPerProduct[c.p.id] || 0) + c.qty; });
    const rows = base.map(c => {
        const total = c.p ? (totalPerProduct[c.p.id] || 0) : 0;
        const over = !!c.p && c.qty > 0 && total > c.avail;
        if (c.p && c.qty > 0) { produk++; pcs += c.qty; }
        return Object.assign(c, { total: total, over: over });
    });
    return { src: src, rows: rows, produk: produk, pcs: pcs };
}

// "Gudang Reguler" / "Gudang QRIS" untuk Gudang Sentral, nama lokasi untuk outlet/VM
function retStockPlace(src) {
    if (!src) return '';
    return src.kind === 'central' ? retGudangLabel(retStockType(src)) : src.name;
}

function retOverMessage(c, src) {
    const semua = c.total > c.qty ? ' total semua baris' : '';
    return `Baris ${c.idx + 1}: ${rtProductLabel(c.p)} melebihi stok ${retStockPlace(src)} (diminta${semua} ${rtNum(c.total)}, tersedia ${rtNum(c.avail)})`;
}

function retSummaryText(s) {
    return `${s.produk} produk · ${rtNum(s.pcs)} pcs`;
}

// Label gudang di samping asal barang: tombol pilihan untuk Gudang Sentral, label tetap untuk outlet/VM
function retSyncGudang() {
    const src = retSource();
    const choice = retEl('retGudangChoice');
    const fixed = retEl('retGudangFixed');
    const pill = retEl('retGudangPill');
    const isCentral = !!src && src.kind === 'central';
    choice.hidden = !isCentral;
    fixed.hidden = isCentral;
    choice.querySelectorAll('input[name=stock_type]').forEach(r => { r.disabled = !isCentral; });
    pill.classList.toggle('is-empty', !src);
    pill.classList.toggle('is-qris', !!src && !isCentral && src.payment === 'qris');
    retEl('retGudangText').textContent = !src ? 'Pilih asal barang dulu' : retGudangLabel(retStockType(src));
}

// Perbarui nomor baris, stok di lokasi, tanda melebihi stok, dan ringkasan
function retRefresh() {
    syncUsedProductOptions(retRows().map(el => el.querySelector('.ret-prod')));
    const s = retCompute();
    const st = retStockType(s.src);
    const avClass = st === 'qris' ? 'do-av-q' : 'do-av-t';
    const avLabel = s.src && s.src.kind === 'central' ? (st === 'qris' ? 'QRIS' : 'Reguler') : (s.src ? s.src.code : '');
    let firstOver = '';
    s.rows.forEach(c => {
        const label = c.p ? rtProductLabel(c.p) : '';
        c.el.querySelector('.do-rownum').textContent = c.idx + 1;
        c.el.querySelector('.ret-remove').setAttribute('aria-label', `Hapus baris ${c.idx + 1}${label ? ' (' + label + ')' : ''}`);
        c.el.querySelector('.ret-avail-val').innerHTML = c.p
            ? `<span class="${avClass}${c.over ? ' is-over' : ''}"><span class="do-av-dot" aria-hidden="true"></span>${escapeHtml(avLabel)} <b>${rtNum(c.avail)}</b></span>`
            : '<span class="do-av-none">-</span>';
        c.el.classList.toggle('rt-row-over', c.over);
        const q = c.el.querySelector('.ret-qty');
        q.classList.toggle('has-qty', c.qty > 0);
        if (c.p) q.max = c.avail; else q.removeAttribute('max');
        if (c.over) q.setAttribute('aria-invalid', 'true');
        else q.removeAttribute('aria-invalid');
        if (!firstOver && c.over) firstOver = retOverMessage(c, s.src);
    });
    retEl('retSummary').textContent = retSummaryText(s);

    const hasProducts = !!s.src && retProducts(s.src).length > 0;
    retEl('retAddRow').disabled = !hasProducts;
    const empty = retEl('retEmpty');
    if (!s.src) {
        empty.textContent = 'Pilih asal barang dulu, lalu isi produk yang diretur.';
        empty.hidden = false;
    } else if (!hasProducts) {
        empty.textContent = s.src.kind === 'central'
            ? `Tidak ada stok di ${retGudangLabel(st)}.`
            : `Tidak ada stok di ${s.src.name}.`;
        empty.hidden = false;
    } else {
        empty.textContent = 'Belum ada baris produk. Klik "+ Tambah baris".';
        empty.hidden = s.rows.length > 0;
    }

    // Stok kurang langsung ditampilkan; pesan hilang sendiri setelah qty diperbaiki
    const box = retEl('retError');
    if (firstOver) {
        box.textContent = firstOver;
        box.hidden = false;
        retLiveError = true;
    } else if (retLiveError) {
        box.textContent = '';
        box.hidden = true;
        retLiveError = false;
    }
    return s;
}

function retValidate() {
    const srcSel = retEl('ret_source');
    if (!retSource()) return ['Pilih asal barang.', srcSel];
    const tgl = retEl('ret_tanggal');
    if (!/^\d{4}-\d{2}-\d{2}$/.test(tgl.value)) return ['Tanggal retur wajib diisi.', tgl];
    const maxTgl = tgl.getAttribute('max') || '';
    if (maxTgl && tgl.value > maxTgl) return ['Tanggal retur tidak boleh setelah hari ini.', tgl];
    const alasan = retEl('ret_alasan');
    if (!alasan.value.trim()) return ['Kronologi / alasan wajib diisi.', alasan];
    const maxLen = parseInt(alasan.getAttribute('maxlength') || '0', 10);
    if (maxLen && alasan.value.trim().length > maxLen) return [`Kronologi / alasan terlalu panjang (maksimal ${maxLen} karakter).`, alasan];

    const s = retCompute();
    const seen = {};
    let filled = 0;
    for (const c of s.rows) {
        const sel = c.el.querySelector('.ret-prod');
        const qty = c.el.querySelector('.ret-qty');
        const cond = c.el.querySelector('.ret-cond');
        const label = `Baris ${c.idx + 1}`;
        if (!c.p && c.qtyRaw === '') continue; // baris kosong tidak disimpan
        if (!c.p) return [`${label}: pilih produk.`, sel];
        if (isNaN(c.qty) || c.qty <= 0) return [`${label}: qty ${rtProductLabel(c.p)} harus bilangan bulat lebih dari 0.`, qty];
        if (!RET_CONDITIONS.some(([v]) => v === cond.value)) return [`${label}: pilih kondisi barang.`, cond];
        if (seen[c.p.id]) return [`${label}: ${rtProductLabel(c.p)} sudah ada di baris ${seen[c.p.id]}.`, sel];
        seen[c.p.id] = c.idx + 1;
        filled++;
    }
    if (!filled) {
        const first = s.rows[0];
        return ['Tambahkan minimal satu produk dengan qty.', first ? first.el.querySelector('.ret-prod') : retEl('retAddRow')];
    }
    // Stok dicek setelah semua baris lengkap dan tidak ganda (urutan sama dengan server)
    const over = s.rows.find(c => c.over);
    if (over) return [retOverMessage(over, s.src) + '.', over.el.querySelector('.ret-qty')];
    return null;
}

function retHasFilledRows() {
    return retRows().some(r => r.querySelector('.ret-prod').value || r.querySelector('.ret-qty').value);
}

// Kosongkan: semua baris dihapus, lalu satu baris kosong baru (bila ada stok di asal ini)
function retResetRows(focus) {
    retEl('retRows').innerHTML = '';
    retShowError('');
    retSyncGudang();
    retRefresh();
    retAddRow(0, focus);
}

// Baris yang produknya tidak punya stok di asal/gudang yang sedang dipilih
function retRowsWithoutStock() {
    const src = retSource();
    return retRows().filter(r => {
        const pid = parseInt(r.querySelector('.ret-prod').value || '0', 10);
        return pid > 0 && retAvail(src, pid) <= 0;
    });
}

// Asal atau gudang berganti: pilihan produk tiap baris dibuat ulang dari stok di tempat baru.
// Produk yang masih ada stoknya tetap (qty dan kondisi tidak berubah, angka stok ikut tempat baru);
// baris yang produknya tidak ada stoknya di sana dihapus. Bila tidak ada baris tersisa, dibuat satu baris kosong.
function retApplySource() {
    const src = retSource();
    retShowError('');
    retSyncGudang();
    retRowsWithoutStock().forEach(r => r.remove());
    if (!src || !retProducts(src).length) retEl('retRows').innerHTML = '';
    retRows().forEach(r => {
        const sel = r.querySelector('.ret-prod');
        const pid = parseInt(sel.value || '0', 10);
        sel.innerHTML = retProductOptions(src, pid);
    });
    retRefresh();
    if (!retRows().length) retAddRow(0, false);
}

// Konfirmasi hanya bila ada baris terisi yang akan terhapus; batal = kembali ke pilihan sebelumnya
function retConfirmPlaceChange(title, revert) {
    const lost = retRowsWithoutStock();
    if (!lost.length) { retApplySource(); return; }
    const src = retSource();
    const names = lost.map(r => {
        const p = retFindProduct(parseInt(r.querySelector('.ret-prod').value, 10));
        return p ? rtProductLabel(p) : '';
    }).filter(Boolean).join(', ');
    const place = src ? retStockPlace(src) : '';
    const msg = `${lost.length} produk tidak punya stok di ${place} dan akan dihapus dari daftar: ${names}. Lanjutkan?`;
    customConfirm(msg, { title: title, type: 'warning', okText: 'Ya, Ganti' }).then(function (ok) {
        if (ok) retApplySource();
        else revert();
    });
}

function retInit() {
    const form = retEl('retForm');
    if (!form) return;

    const srcSel = retEl('ret_source');
    srcSel.dataset.prev = srcSel.value;
    srcSel.addEventListener('change', function () {
        const prev = srcSel.dataset.prev || '';
        srcSel.dataset.prev = srcSel.value;
        retConfirmPlaceChange('Ganti Asal Barang', function () {
            srcSel.value = prev;
            srcSel.dataset.prev = prev;
            retSyncGudang();
            retRefresh();
        });
    });

    const radios = Array.from(form.querySelectorAll('input[name=stock_type]'));
    let prevStock = retStockType({ kind: 'central' });
    radios.forEach(r => r.addEventListener('change', function () {
        if (!this.checked) return;
        const prev = prevStock;
        prevStock = this.value;
        retConfirmPlaceChange('Ganti Gudang', function () {
            prevStock = prev;
            radios.forEach(x => { x.checked = x.value === prev; });
            retSyncGudang();
            retRefresh();
        });
    }));

    retEl('retAddRow').addEventListener('click', () => retAddRow(0, true));

    retEl('retReset').addEventListener('click', function () {
        if (!retHasFilledRows()) return;
        customConfirm('Kosongkan semua baris produk?', { title: 'Kosongkan Daftar', type: 'warning', okText: 'Ya, Kosongkan' }).then(function (ok) {
            if (ok) retResetRows(true);
        });
    });

    form.addEventListener('click', function (e) {
        const btn = e.target.closest('.ret-remove');
        if (!btn) return;
        const row = btn.closest('.di-row');
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        retShowError('');
        retRefresh();
        (next ? next.querySelector('.ret-prod') : retEl('retAddRow')).focus();
    });

    form.addEventListener('input', function (e) { if (e.target.name !== 'stock_type') retRefresh(); });
    form.addEventListener('change', function (e) { if (e.target !== srcSel && e.target.name !== 'stock_type') retRefresh(); });

    // Enter tidak pernah langsung menyimpan: pindah ke isian berikutnya; di qty baris terakhir tambah baris baru.
    // Di kotak kronologi Enter tetap membuat baris baru di teks.
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName === 'BUTTON' || e.target.tagName === 'TEXTAREA') return;
        e.preventDefault();
        const row = e.target.closest('.di-row');
        if (row && e.target.classList.contains('ret-prod')) {
            if (e.target.value) row.querySelector('.ret-cond').focus();
            return;
        }
        if (row && e.target.classList.contains('ret-cond')) {
            row.querySelector('.ret-qty').focus();
            return;
        }
        if (row && e.target.classList.contains('ret-qty')) {
            const rows = retRows();
            if (row === rows[rows.length - 1]) retAddRow(0, true);
            else row.nextElementSibling.querySelector('.ret-prod').focus();
            return;
        }
        const fields = Array.from(form.querySelectorAll('input:not([type=hidden]):not([type=radio]), select, textarea'))
            .filter(el => !el.disabled && el.offsetParent !== null);
        const idx = fields.indexOf(e.target);
        if (idx > -1 && fields[idx + 1]) fields[idx + 1].focus();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        const problem = retValidate();
        if (problem) { retShowError(problem[0], problem[1]); return; }
        retShowError('');
        const s = retCompute();
        customConfirm(`Simpan retur dari ${s.src.name} (${retGudangLabel(retStockType(s.src))}): ${retSummaryText(s)} ke karantina?`, { title: 'Simpan Retur', type: 'warning', okText: 'Ya, Simpan' }).then(function (ok) {
            if (!ok) return;
            // Baris kosong ikut terkirim agar nomor baris di pesan server sama dengan di layar; server melewatinya
            retEl('retSubmit').disabled = true;
            form.submit();
        });
    });

    retSyncGudang();
    retRefresh();
    // Asal yang dipulihkan browser (kembali ke halaman): langsung siapkan satu baris
    if (retSource()) retAddRow(0, false);
}
document.addEventListener('DOMContentLoaded', retInit);

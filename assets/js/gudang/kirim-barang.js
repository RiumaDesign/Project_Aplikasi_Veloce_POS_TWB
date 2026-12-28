/**
 * Portal Gudang. Tab Kirim barang (delivery order): matriks produk x tujuan.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// =========================================================================
// 7. TAB KIRIM BARANG (DELIVERY ORDER): matriks produk x tujuan
//    Baris = produk, kolom = tujuan yang dicentang. Tiap tujuan yang punya qty menjadi satu surat jalan.
//    Gudang asal tiap tujuan mengikuti cara bayar: QRIS -> Gudang QRIS, selain itu Gudang Reguler.
//    Footer, pesan error, dan catatan memakai kelas .di-* dari Barang Masuk (bagian 6).
// =========================================================================
let doRowSeq = 0;
let doRowsState = [];      // [{ key, pid, qty: { [destId]: string } }]
let doLiveError = false;   // pesan di #doError berasal dari cek stok otomatis (bukan dari tombol kirim)

function doEl(id) { return document.getElementById(id); }

function doAllDests() {
    return (window._doDestinations || []).map(d => ({
        id: d.id,
        code: d.code,
        nama: d.name,
        type: d.type,
        qris: d.payment === 'qris',
        gudang: d.payment === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler',
        terasAdem: d.code === 'OUT-TERAS-ADEM',
        short: d.type === 'vm' ? d.code : d.name
    }));
}

function doCheckboxes() {
    return Array.from(document.querySelectorAll('#doForm .do-dest-cb'));
}

// Tujuan yang dicentang, urut sesuai daftar (outlet lalu VM)
function doSelectedDests() {
    const checked = doCheckboxes().filter(cb => cb.checked).map(cb => parseInt(cb.value, 10));
    return doAllDests().filter(d => checked.includes(d.id));
}

function doFindDest(id) {
    return doAllDests().find(d => d.id === id) || null;
}

function doFindProduct(id) {
    return (window._doProducts || []).find(p => p.id === id) || null;
}

function doAvail(p, dest) {
    if (!p || !dest) return 0;
    return dest.qris ? (p.avail_qris || 0) : (p.avail_tunai || 0);
}

// Ukuran hanya ditambahkan bila belum tertulis di nama (aturan sama dengan Barang Masuk)
function doProductLabel(p) {
    const ukuran = (p.ukuran || '').trim();
    const sudahAda = ukuran && p.nama.toLowerCase().replace(/\s+/g, '').includes(ukuran.toLowerCase().replace(/\s+/g, ''));
    return p.nama + (ukuran && !sudahAda ? ' (' + ukuran + ')' : '');
}

// Alasan sel tidak bisa diisi; string kosong berarti bisa diisi
function doCellBlocked(p, dest) {
    if (!p) return 'Pilih produk dulu';
    if (dest.terasAdem && !/aqua/i.test(p.nama)) return 'Outlet Teras Adem hanya menerima produk AQUA';
    if (doAvail(p, dest) <= 0) return 'Stok ' + dest.gudang + ' kosong';
    return '';
}

// '' = 0; bilangan bulat >= 0; selain itu NaN (tidak valid)
function doParseQty(v) {
    const s = String(v == null ? '' : v).trim();
    if (s === '') return 0;
    return /^\d+$/.test(s) ? parseInt(s, 10) : NaN;
}

function doNum(n) {
    return Number(n).toLocaleString('id-ID');
}

// Semua produk yang punya stok di minimal satu gudang, dikelompokkan per vendor
function doProductOptions(selectedId) {
    let html = '<option value="">-- Pilih produk --</option>';
    let group = null;
    (window._doProducts || []).forEach(p => {
        const vendor = p.vendor || 'Lainnya';
        if (vendor !== group) {
            if (group !== null) html += '</optgroup>';
            html += `<optgroup label="${escapeHtml(vendor)}">`;
            group = vendor;
        }
        html += `<option value="${p.id}"${p.id === selectedId ? ' selected' : ''}>${escapeHtml(doProductLabel(p))}</option>`;
    });
    if (group !== null) html += '</optgroup>';
    return html;
}

function doShowError(msg, focusEl) {
    const box = doEl('doError');
    if (!box) return;
    doLiveError = false;
    box.textContent = msg;
    box.hidden = !msg;
    document.querySelectorAll('#doForm [aria-invalid="true"]').forEach(el => el.removeAttribute('aria-invalid'));
    if (msg && focusEl && focusEl.matches && focusEl.matches('input, select')) focusEl.setAttribute('aria-invalid', 'true');
    if (focusEl && typeof focusEl.focus === 'function') focusEl.focus();
}

function doNewRow(pid) {
    return { key: doRowSeq++, pid: pid || 0, qty: {} };
}

// Hapus qty pada sel yang tidak bisa diisi (setelah ganti produk)
function doCleanRow(row) {
    const p = doFindProduct(row.pid);
    Object.keys(row.qty).forEach(id => {
        const d = doFindDest(parseInt(id, 10));
        if (!d || doCellBlocked(p, d)) delete row.qty[id];
    });
}

// Ada qty terisi (bukan kosong/0) untuk tujuan ini di salah satu baris?
function doDestHasQty(destId) {
    return doRowsState.some(r => String(r.qty[destId] || '').trim() !== '' && doParseQty(r.qty[destId]) !== 0);
}

function doClearDest(destId) {
    doRowsState.forEach(r => { delete r.qty[destId]; });
}

function doRenderHead(dests) {
    let html = '<tr><th scope="col" class="do-col-prod">Produk</th>';
    dests.forEach(d => {
        // Kode + label gudang sumber, nama lokasi di baris kedua (dipotong rapi bila panjang)
        html += `<th scope="col" class="do-col-dest ${d.qris ? 'is-qris' : 'is-tunai'}" title="${escapeHtml(d.nama + ' (' + d.code + ')')}">`
            + `<span class="do-th-top"><span class="do-th-name">${escapeHtml(d.code)}</span>`
            + `<span class="do-pill ${d.qris ? 'is-qris' : 'is-tunai'}">${d.qris ? 'QRIS' : 'Tunai'}</span></span>`
            + `<span class="do-th-sub">${escapeHtml(d.nama)}</span>`
            + `<span class="do-sr">, ${escapeHtml(d.gudang)}</span></th>`;
    });
    html += '<th scope="col" class="do-col-num">Total</th><th scope="col" class="do-col-avail">Stok</th>'
        + '<th scope="col" class="do-col-act"><span class="do-sr">Hapus baris</span></th></tr>';
    doEl('doMatrixHead').innerHTML = html;

    // Baris total per tujuan (satu tujuan = satu surat jalan); angka diisi oleh doRefresh
    const foot = doEl('doMatrixFoot');
    if (foot) {
        let f = '<tr><th scope="row" class="do-col-prod">Total per surat jalan</th>';
        dests.forEach(d => { f += `<td class="do-foot-dest" data-dest-total="${d.id}">0</td>`; });
        f += '<td class="do-col-num do-foot-grand" id="doFootGrand">0</td><td class="do-col-avail"></td><td class="do-col-act"></td></tr>';
        foot.innerHTML = dests.length ? f : '';
    }
}

function doRowHtml(row, idx, dests) {
    const p = doFindProduct(row.pid);
    const label = p ? doProductLabel(p) : '';
    let html = `<tr class="do-mrow" data-key="${row.key}">`
        + `<th scope="row" class="do-col-prod"><span class="do-prod-cell"><span class="do-rownum" aria-hidden="true">${idx + 1}</span>`
        + `<select id="do_p_${row.key}" class="form-control do-prod" aria-label="Produk baris ${idx + 1}">${doProductOptions(row.pid)}</select></span></th>`;
    dests.forEach(d => {
        const blocked = doCellBlocked(p, d);
        if (blocked) {
            html += `<td class="do-cell is-na" title="${escapeHtml(blocked)}"><span aria-hidden="true">-</span><span class="do-sr">${escapeHtml(d.short)}: ${escapeHtml(blocked)}</span></td>`;
        } else {
            const val = row.qty[d.id] != null ? String(row.qty[d.id]) : '';
            html += `<td class="do-cell"><input id="do_q_${row.key}_${d.id}" type="number" min="0" step="1" inputmode="numeric"`
                + ` class="form-control do-qty" name="qty[${d.id}][${p.id}]" data-dest="${d.id}" value="${escapeHtml(val)}"`
                + ` aria-label="Qty ${escapeHtml(label)} untuk ${escapeHtml(d.short)}"></td>`;
        }
    });
    html += `<td class="do-col-num do-row-total">0</td>`
        + `<td class="do-col-avail do-avail">${p
            ? `<span class="do-av-t"><span class="do-av-dot" aria-hidden="true"></span>Reguler <b>${doNum(p.avail_tunai || 0)}</b></span>`
              + `<span class="do-av-q"><span class="do-av-dot" aria-hidden="true"></span>QRIS <b>${doNum(p.avail_qris || 0)}</b></span>`
            : '<span class="do-av-none">-</span>'}</td>`
        + `<td class="do-col-act"><button type="button" class="btn btn-sm btn-outline di-remove do-remove" aria-label="Hapus baris ${idx + 1}${label ? ' (' + escapeHtml(label) + ')' : ''}">${DI_TRASH_ICON}</button></td></tr>`;
    return html;
}

// Bangun ulang kepala dan isi matriks dari state; fokus dikembalikan ke elemen dengan id yang sama
function doRender() {
    const activeId = document.activeElement && document.activeElement.id;
    const dests = doSelectedDests();
    doRenderHead(dests);
    doEl('doMatrixBody').innerHTML = doRowsState.map((r, i) => doRowHtml(r, i, dests)).join('');
    doEl('doMatrixEmpty').hidden = dests.length > 0;
    if (activeId && activeId.indexOf('do_') === 0) {
        const again = doEl(activeId);
        if (again) again.focus();
    }
    doRefresh();
}

// Hitung permintaan per baris per gudang, jumlah DO, dan total pcs
function doCompute() {
    const dests = doSelectedDests();
    const perDest = {};
    const base = doRowsState.map((r, idx) => {
        const p = doFindProduct(r.pid);
        let tunai = 0, qris = 0, total = 0, invalid = null;
        if (p) {
            dests.forEach(d => {
                if (doCellBlocked(p, d)) return;
                const q = doParseQty(r.qty[d.id]);
                if (isNaN(q)) { if (!invalid) invalid = d; return; }
                if (q <= 0) return;
                if (d.qris) qris += q; else tunai += q;
                total += q;
                perDest[d.id] = (perDest[d.id] || 0) + q;
            });
        }
        return { row: r, idx: idx, p: p, tunai: tunai, qris: qris, total: total, invalid: invalid };
    });
    // Stok dicek dari total semua baris per produk per gudang (bukan per baris saja)
    const aggT = {}, aggQ = {};
    base.forEach(c => {
        if (!c.p) return;
        aggT[c.p.id] = (aggT[c.p.id] || 0) + c.tunai;
        aggQ[c.p.id] = (aggQ[c.p.id] || 0) + c.qris;
    });
    const rows = base.map(c => Object.assign(c, {
        aggT: c.p ? aggT[c.p.id] : 0,
        aggQ: c.p ? aggQ[c.p.id] : 0,
        overT: !!c.p && c.tunai > 0 && aggT[c.p.id] > (c.p.avail_tunai || 0),
        overQ: !!c.p && c.qris > 0 && aggQ[c.p.id] > (c.p.avail_qris || 0)
    }));
    const doDests = dests.filter(d => perDest[d.id] > 0);
    const pcs = doDests.reduce((s, d) => s + perDest[d.id], 0);
    return { dests: dests, rows: rows, doDests: doDests, pcs: pcs };
}

function doOverMessage(c) {
    const label = doProductLabel(c.p);
    if (c.overT) return `Baris ${c.idx + 1}: ${label} melebihi stok Gudang Reguler (diminta${c.aggT > c.tunai ? ' total semua baris' : ''} ${doNum(c.aggT)}, tersedia ${doNum(c.p.avail_tunai || 0)})`;
    if (c.overQ) return `Baris ${c.idx + 1}: ${label} melebihi stok Gudang QRIS (diminta${c.aggQ > c.qris ? ' total semua baris' : ''} ${doNum(c.aggQ)}, tersedia ${doNum(c.p.avail_qris || 0)})`;
    return '';
}

// Perbarui total baris, status stok, ringkasan, dan teks tombol tanpa membangun ulang tabel
// Hitungan "x dari y" per kelompok dan total tujuan terpilih di atas daftar tujuan
function doUpdateDestCounts() {
    const cbs = doCheckboxes();
    ['outlet', 'vm'].forEach(type => {
        const el = document.querySelector(`#doForm .do-dest-count[data-count-for="${type}"]`);
        if (!el) return;
        const ofType = cbs.filter(cb => cb.dataset.type === type);
        el.textContent = `${ofType.filter(cb => cb.checked).length} dari ${ofType.length}`;
    });
    const total = doEl('doDestTotal');
    if (total) {
        const n = cbs.filter(cb => cb.checked).length;
        total.textContent = n ? `${n} tujuan dipilih` : 'Belum ada tujuan dipilih';
    }
}

function doRefresh() {
    doUpdateDestCounts();
    syncUsedProductOptions(Array.from(document.querySelectorAll('#doMatrixBody .do-prod')));
    const s = doCompute();
    let firstOver = '';
    s.rows.forEach(c => {
        const tr = document.querySelector(`#doMatrixBody tr[data-key="${c.row.key}"]`);
        if (!tr) return;
        tr.querySelector('.do-row-total').textContent = doNum(c.total);
        tr.classList.toggle('do-mrow-over', c.overT || c.overQ);
        const t = tr.querySelector('.do-av-t');
        const q = tr.querySelector('.do-av-q');
        if (t) t.classList.toggle('is-over', c.overT);
        if (q) q.classList.toggle('is-over', c.overQ);
        tr.querySelectorAll('.do-qty').forEach(inp => {
            const d = doFindDest(parseInt(inp.dataset.dest, 10));
            const qv = doParseQty(inp.value);
            const over = d && (d.qris ? c.overQ : c.overT) && qv > 0;
            if (over) inp.setAttribute('aria-invalid', 'true'); else inp.removeAttribute('aria-invalid');
            // Sel yang sudah berisi qty diberi latar tipis agar mudah dibedakan dari yang kosong
            inp.classList.toggle('has-qty', qv > 0);
        });
        if (!firstOver && (c.overT || c.overQ)) firstOver = doOverMessage(c);
    });

    // Total per tujuan (satu kolom = satu surat jalan) dan total keseluruhan
    s.dests.forEach(d => {
        const cell = document.querySelector(`#doMatrixFoot [data-dest-total="${d.id}"]`);
        if (!cell) return;
        const v = s.rows.reduce((sum, c) => {
            if (!c.p || doCellBlocked(c.p, d)) return sum;
            const q = doParseQty(c.row.qty[d.id]);
            return sum + (q > 0 ? q : 0);
        }, 0);
        cell.textContent = doNum(v);
        cell.classList.toggle('is-zero', v === 0);
    });
    const grand = doEl('doFootGrand');
    if (grand) grand.textContent = doNum(s.pcs);

    const n = s.doDests.length;
    doEl('doSummary').textContent = `${n} surat jalan · ${doNum(s.pcs)} pcs`;
    doEl('doSubmitText').textContent = n > 1 ? `Kirim ${n} DO` : 'Kirim DO';

    // Stok kurang langsung ditampilkan; pesan hilang sendiri setelah qty diperbaiki
    const box = doEl('doError');
    if (firstOver) {
        box.textContent = firstOver;
        box.hidden = false;
        doLiveError = true;
    } else if (doLiveError) {
        box.textContent = '';
        box.hidden = true;
        doLiveError = false;
    }
    return s;
}

function doValidate() {
    const tgl = doEl('do_tanggal');
    if (!tgl.value) return ['Tanggal kirim wajib diisi.', tgl];
    const s = doCompute();
    if (!s.dests.length) return ['Pilih minimal satu tujuan.', doCheckboxes()[0] || null];
    const seen = {};
    for (const c of s.rows) {
        const tr = document.querySelector(`#doMatrixBody tr[data-key="${c.row.key}"]`);
        if (!c.p) continue; // baris tanpa produk tidak dikirim
        const label = doProductLabel(c.p);
        const sel = tr ? tr.querySelector('.do-prod') : null;
        if (seen[c.p.id]) return [`Baris ${c.idx + 1}: ${label} sudah ada di baris ${seen[c.p.id]}. Gabungkan qty-nya di satu baris.`, sel];
        seen[c.p.id] = c.idx + 1;
        if (c.invalid) {
            return [`Baris ${c.idx + 1}: qty ${label} untuk ${c.invalid.short} harus bilangan bulat 0 atau lebih.`, doEl(`do_q_${c.row.key}_${c.invalid.id}`)];
        }
        if (c.overT || c.overQ) {
            const target = s.dests.find(d => (c.overQ ? d.qris : !d.qris) && doEl(`do_q_${c.row.key}_${d.id}`));
            return [doOverMessage(c) + '.', target ? doEl(`do_q_${c.row.key}_${target.id}`) : sel];
        }
    }
    if (s.pcs <= 0) {
        return ['Isi qty minimal satu produk untuk satu tujuan.', document.querySelector('#doMatrixBody .do-qty') || doEl('doAddProduct')];
    }
    return null;
}

function doAddProductRow(pid, focus) {
    const row = doNewRow(pid);
    doRowsState.push(row);
    doRender();
    if (focus !== false) {
        const el = doEl('do_p_' + row.key);
        if (el) el.focus();
    }
    return row;
}

// Enter: sel berikutnya ke kanan, lalu baris berikutnya; di sel terakhir baris terakhir tambah baris produk
function doEnterNext(tr, el) {
    const cells = Array.from(tr.querySelectorAll('.do-qty'));
    const idx = cells.indexOf(el);
    if (idx === -1 && !el.value) return; // produk belum dipilih
    const next = cells[idx + 1];
    if (next) { next.focus(); if (next.select) next.select(); return; }
    const nextTr = tr.nextElementSibling;
    if (nextTr) {
        const first = nextTr.querySelector('.do-qty') || nextTr.querySelector('.do-prod');
        first.focus();
        if (first.select && first.classList.contains('do-qty')) first.select();
        return;
    }
    doAddProductRow(0, true);
}

// Ubah centang tujuan; tujuan yang sudah berisi qty perlu konfirmasi sebelum dilepas
function doOnDestToggle(cb) {
    const id = parseInt(cb.value, 10);
    if (cb.checked || !doDestHasQty(id)) {
        if (!cb.checked) doClearDest(id);
        doShowError('');
        doRender();
        return;
    }
    const d = doFindDest(id);
    customConfirm(`Hapus tujuan ${d ? d.short : ''}? Qty yang sudah diisi untuk tujuan ini akan dihapus.`, { title: 'Hapus Tujuan', type: 'warning', okText: 'Ya, Hapus' }).then(function (ok) {
        if (ok) { doClearDest(id); cb.checked = false; doShowError(''); doRender(); }
        else { cb.checked = true; cb.focus(); }
    });
}

function doPickType(type) {
    doCheckboxes().forEach(cb => { if (cb.dataset.type === type) cb.checked = true; });
    doRender();
}

function doPickNone() {
    const filled = doSelectedDests().filter(d => doDestHasQty(d.id));
    const apply = () => {
        doCheckboxes().forEach(cb => { cb.checked = false; });
        doRowsState.forEach(r => { r.qty = {}; });
        doShowError('');
        doRender();
    };
    if (!filled.length) { apply(); return; }
    customConfirm(`Hapus semua tujuan? Qty untuk ${filled.map(d => d.short).join(', ')} akan dihapus.`, { title: 'Hapus Pilihan Tujuan', type: 'warning', okText: 'Ya, Hapus' }).then(function (ok) {
        if (ok) apply();
    });
}

// Dari Monitoring (?pre_destination=ID&pre_items=PID:QTY,...): isi baris produk dan sel qty tujuan itu.
// Qty saran dibatasi stok gudang sesuai cara bayar tujuan (Tunai/QRIS); produk tanpa stok dilewati dengan catatan.
// Tidak pernah mengirim otomatis: staf memeriksa lalu menekan Kirim DO.
function doApplyPrefill() {
    const items = Array.isArray(window._doPreItems) ? window._doPreItems : [];
    const box = doEl('doPrefillNote');
    if (!items.length || !box) return;
    const destId = parseInt(window._doPreDest || 0, 10);
    const dest = doFindDest(destId);
    const cb = doCheckboxes().find(c => parseInt(c.value, 10) === destId);
    const notes = [];
    const rows = [];
    if (!dest || !cb) {
        notes.push('Tujuan dari Monitoring tidak aktif atau tidak ditemukan, jadi saran qty tidak diisi.');
    } else {
        cb.checked = true;
        items.forEach(it => {
            const p = doFindProduct(parseInt(it.id, 10));
            const want = parseInt(it.qty, 10) || 0;
            if (!p) { notes.push(`${it.nama}: tidak ada stok di ${dest.gudang}, tidak diisi.`); return; }
            const blocked = doCellBlocked(p, dest);
            if (blocked) { notes.push(`${doProductLabel(p)}: ${blocked}, tidak diisi.`); return; }
            const avail = doAvail(p, dest);
            const qty = Math.min(want, avail);
            if (qty < want) notes.push(`${doProductLabel(p)}: saran ${doNum(want)} pcs, diisi ${doNum(qty)} pcs (sisa stok ${dest.gudang}).`);
            const row = doNewRow(p.id);
            row.qty[dest.id] = String(qty);
            rows.push(row);
        });
        if (rows.length) doRowsState = rows;
    }
    const head = dest
        ? `Diisi dari Monitoring untuk ${dest.code}: ${rows.length} produk dengan saran qty. Periksa dan ubah qty bila perlu, lalu tekan Kirim DO.`
        : 'Saran dari Monitoring tidak bisa dipakai.';
    box.innerHTML = `<strong>${escapeHtml(head)}</strong>`
        + (notes.length ? '<ul>' + notes.map(n => `<li>${escapeHtml(n)}</li>`).join('') + '</ul>' : '');
    box.classList.toggle('has-warn', notes.length > 0);
    box.hidden = false;
}

function doInit() {
    const form = doEl('doForm');
    if (!form) return;

    // Baris pertama; produk dari ?pre_product dipakai bila ada stoknya
    const pre = parseInt(window._doPreProduct || 0, 10);
    doRowsState = [doNewRow(doFindProduct(pre) ? pre : 0)];
    doApplyPrefill();

    doCheckboxes().forEach(cb => cb.addEventListener('change', () => doOnDestToggle(cb)));
    doEl('doPickOutlets').addEventListener('click', () => doPickType('outlet'));
    doEl('doPickVms').addEventListener('click', () => doPickType('vm'));
    doEl('doPickNone').addEventListener('click', doPickNone);
    doEl('doAddProduct').addEventListener('click', () => doAddProductRow(0, true));

    doEl('doReset').addEventListener('click', function () {
        const hasData = doRowsState.some(r => r.pid || Object.keys(r.qty).length);
        if (!hasData) return;
        customConfirm('Kosongkan semua produk dan qty? Pilihan tujuan tetap.', { title: 'Kosongkan Daftar', type: 'warning', okText: 'Ya, Kosongkan' }).then(function (ok) {
            if (!ok) return;
            doRowsState = [doNewRow(0)];
            const prefillNote = doEl('doPrefillNote');
            if (prefillNote) prefillNote.hidden = true;
            doShowError('');
            doRender();
        });
    });

    const body = doEl('doMatrixBody');
    body.addEventListener('click', function (e) {
        const btn = e.target.closest('.do-remove');
        if (!btn) return;
        const tr = btn.closest('tr');
        const key = parseInt(tr.dataset.key, 10);
        const pos = doRowsState.findIndex(r => r.key === key);
        doRowsState.splice(pos, 1);
        doRender();
        const next = doRowsState[pos] || doRowsState[pos - 1];
        (next ? doEl('do_p_' + next.key) : doEl('doAddProduct')).focus();
    });
    body.addEventListener('change', function (e) {
        if (!e.target.classList.contains('do-prod')) return;
        const key = parseInt(e.target.closest('tr').dataset.key, 10);
        const row = doRowsState.find(r => r.key === key);
        row.pid = parseInt(e.target.value || '0', 10);
        doCleanRow(row);
        doRender();
    });
    body.addEventListener('input', function (e) {
        if (!e.target.classList.contains('do-qty')) return;
        const key = parseInt(e.target.closest('tr').dataset.key, 10);
        const row = doRowsState.find(r => r.key === key);
        row.qty[e.target.dataset.dest] = e.target.value;
        doRefresh();
    });

    // Enter tidak pernah langsung mengirim
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName === 'BUTTON' || e.target.tagName === 'SUMMARY') return;
        e.preventDefault();
        const tr = e.target.closest('#doMatrixBody tr');
        if (tr) { doEnterNext(tr, e.target); return; }
        if (e.target.type === 'checkbox') return;
        const fields = Array.from(form.querySelectorAll('input:not([type=hidden]), select'))
            .filter(el => !el.disabled && el.offsetParent !== null);
        const idx = fields.indexOf(e.target);
        if (idx > -1 && fields[idx + 1]) fields[idx + 1].focus();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        const problem = doValidate();
        if (problem) { doShowError(problem[0], problem[1]); return; }
        doShowError('');
        const s = doCompute();
        const n = s.doDests.length;
        customConfirm(`Kirim ${n} DO (${doNum(s.pcs)} pcs) ke: ${s.doDests.map(d => d.short).join(', ')}?`, { title: 'Kirim DO', type: 'info', okText: 'Ya, Kirim' }).then(function (ok) {
            if (!ok) return;
            doEl('doSubmit').disabled = true;
            form.submit();
        });
    });

    doRender();
}
document.addEventListener('DOMContentLoaded', doInit);

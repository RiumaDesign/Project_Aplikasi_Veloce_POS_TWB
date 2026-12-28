/**
 * Portal Gudang. Tab Monitoring: kartu titik, matriks, drawer rincian, tampilan per produk.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// 4. Tab 2: Monitoring Multi-Titik
//    Data dari window._monData (tab_monitoring.php). Filter status + jenis + cari berjalan di browser dan diingat
//    di localStorage. Drawer detail titik: dialog dengan focus trap, Esc untuk menutup.
const MON_STORE_KEY = 'gd_monitoring_filter_v1';
const MON_STATE_LABEL = { perlu: 'Perlu diisi', menipis: 'Menipis', aman: 'Aman', kosong: 'Belum diisi' };
const MON_ITEM_LABEL = { habis: 'Habis', kritis: 'Kritis', menipis: 'Menipis', aman: 'Aman' };
const MON_TYPE_LABEL = { outlet: 'Outlet', vm_qris: 'VM QRIS', vm_tunai: 'VM Tunai' };
const MON_TYPE_BADGE = { outlet: 'badge-blue', vm_qris: 'badge-purple', vm_tunai: 'badge-green' };
let monFilter = { status: 'all', type: 'all', q: '', view: 'location' };
let monLastFocus = null;

function monStoreGet() {
    try { return JSON.parse(localStorage.getItem(MON_STORE_KEY) || 'null') || {}; } catch (e) { return {}; }
}
function monStoreSave() {
    try { localStorage.setItem(MON_STORE_KEY, JSON.stringify({ status: monFilter.status, type: monFilter.type, view: monFilter.view })); } catch (e) { /* penyimpanan browser tidak tersedia */ }
}
function monNum(n) { return Number(n || 0).toLocaleString('id-ID'); }
function monDate(s) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || ''));
    return m ? `${m[3]}/${m[2]}/${m[1]}` : '-';
}
function monFindLoc(id) {
    return ((window._monData && window._monData.locations) || []).find(l => l.id === id) || null;
}
function monDaysText(it) {
    if (it.qty <= 0) return 'Sudah habis';
    if (it.days === null || it.days === undefined) return 'Belum ada penjualan 7 hari';
    if (it.days < 1) return 'Kurang dari 1 hari';
    return '± ' + it.days + ' hari';
}

function switchMonitorSubPanel(type) {
    const locView = document.getElementById('subPanelLocationView');
    const prodView = document.getElementById('subPanelProductView');
    const btn1 = document.getElementById('btnSubPanel1');
    const btn2 = document.getElementById('btnSubPanel2');
    if (!locView || !prodView) return;
    const isLoc = type !== 'product';
    locView.hidden = !isLoc;
    prodView.hidden = isLoc;
    btn1.classList.toggle('is-active', isLoc);
    btn2.classList.toggle('is-active', !isLoc);
    btn1.setAttribute('aria-pressed', isLoc ? 'true' : 'false');
    btn2.setAttribute('aria-pressed', isLoc ? 'false' : 'true');
    monFilter.view = isLoc ? 'location' : 'product';
    monStoreSave();
    if (!isLoc) renderProductDistribution();
}

// Terapkan filter ke kartu, hitungan chip, kolom matriks, dan teks hasil
function filterLocationCards() {
    const search = document.getElementById('searchLocationInput');
    monFilter.q = search ? search.value.trim().toLowerCase() : '';
    const cards = Array.from(document.querySelectorAll('#locationCardsGrid .mon-card'));
    const counts = { all: 0, perlu: 0, menipis: 0, aman: 0, kosong: 0 };
    let shown = 0;
    cards.forEach(c => {
        const typeOk = monFilter.type === 'all' || c.dataset.type === monFilter.type;
        const qOk = !monFilter.q || (c.dataset.search || '').includes(monFilter.q);
        if (typeOk && qOk) { counts.all++; counts[c.dataset.state]++; }
        const show = typeOk && qOk && (monFilter.status === 'all' || c.dataset.state === monFilter.status);
        c.hidden = !show;
        if (show) shown++;
    });
    document.querySelectorAll('#monStatusSeg [data-filter-status]').forEach(b => {
        const on = b.dataset.filterStatus === monFilter.status;
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        const cnt = b.querySelector('.mon-chip-count');
        if (cnt) cnt.textContent = counts[b.dataset.filterStatus] || 0;
    });
    document.querySelectorAll('#monTypeSeg [data-filter-type]').forEach(b => {
        const on = b.dataset.filterType === monFilter.type;
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    document.querySelectorAll('.mon-summary [data-mon-status]').forEach(b => {
        b.classList.toggle('is-active', b.dataset.monStatus === monFilter.status);
        b.setAttribute('aria-pressed', b.dataset.monStatus === monFilter.status ? 'true' : 'false');
    });
    document.querySelectorAll('.mon-matrix [data-col-type]').forEach(td => {
        td.hidden = monFilter.type !== 'all' && td.dataset.colType !== monFilter.type;
    });
    const res = document.getElementById('monResult');
    if (res) res.textContent = `Menampilkan ${shown} dari ${cards.length} titik`;
    const empty = document.getElementById('monEmpty');
    if (empty) empty.hidden = shown > 0;
    monStoreSave();
}

function monSetFilter(key, val) {
    monFilter[key] = val;
    filterLocationCards();
}

// ---------- Drawer detail titik ----------
function monDrawerFocusables() {
    const d = document.getElementById('monDrawer');
    return Array.from(d.querySelectorAll('a[href], button:not([disabled]), input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter(el => !el.hidden && el.offsetParent !== null);
}

function monOpenDrawer(locId, trigger) {
    const loc = monFindLoc(locId);
    const drawer = document.getElementById('monDrawer');
    if (!loc || !drawer) return;
    const data = window._monData || {};
    monLastFocus = trigger || document.activeElement;

    document.getElementById('monDrawerCode').textContent = loc.code;
    document.getElementById('monDrawerTitle').textContent = loc.name;
    document.getElementById('monDrawerTags').innerHTML =
        `<span class="mon-pill is-${loc.state}">${escapeHtml(MON_STATE_LABEL[loc.state] || '')}</span>`
        + `<span class="badge ${MON_TYPE_BADGE[loc.type] || 'badge-gray'}">${escapeHtml(MON_TYPE_LABEL[loc.type] || '')}</span>`
        + (loc.status === 'maintenance' ? '<span class="badge badge-gray">Perawatan</span>' : '');

    // Ringkasan
    let html = '<div class="mon-dstats">'
        + `<div><span>Stok di titik</span><strong>${monNum(loc.total)} unit</strong></div>`
        + `<div><span>Terjual 7 hari</span><strong>${monNum(loc.sold7)} pcs</strong></div>`
        + `<div><span>DO terakhir</span><strong>${loc.last_do ? escapeHtml(monDate(loc.last_do.date)) : 'Belum ada'}</strong>`
        + (loc.last_do ? `<small>${escapeHtml(loc.last_do.no)} · ${monNum(loc.last_do.qty)} pcs</small>` : '') + '</div>'
        + '</div>';
    if (loc.capacity > 0) {
        html += `<div class="mon-fill"><div class="mon-fill-text"><span>Isi <strong>${monNum(loc.total)}</strong> dari kapasitas ${monNum(loc.capacity)}</span><span class="mon-muted">${loc.fill_pct}%</span></div>`
            + `<div class="mon-bar" aria-hidden="true"><span class="is-fill" style="width:${Number(loc.fill_pct) || 0}%"></span></div></div>`;
    } else {
        html += '<p class="mon-line mon-muted">Kapasitas titik belum diatur di Kelola Lokasi, jadi bar isi tidak ditampilkan.</p>';
    }

    if (!loc.items.length) {
        html += '<div class="mon-empty"><p>Titik ini belum pernah menerima kiriman produk.</p></div>';
    } else {
        html += '<table class="mon-dtable"><caption class="mon-sr">Stok per produk di ' + escapeHtml(loc.name) + '</caption><thead><tr>'
            + '<th scope="col">Produk</th><th scope="col">Stok</th><th scope="col">Terjual 7 hari</th><th scope="col">Perkiraan habis</th>'
            + '<th scope="col">Expired terdekat</th><th scope="col">DO terakhir</th></tr></thead><tbody>';
        loc.items.forEach(it => {
            let exp = '-';
            if (it.exp_near) {
                const cls = it.exp_days < 0 ? 'mon-txt-habis' : (it.exp_days <= 30 ? 'mon-txt-menipis' : '');
                const note = it.exp_days < 0 ? 'lewat' : it.exp_days + ' hari lagi';
                exp = `<span class="${cls}">${escapeHtml(monDate(it.exp_near))}</span> <small>(${escapeHtml(note)})</small>`;
            }
            const extra = (it.dmg > 0 || it.exp > 0) ? `<small>Rusak ${monNum(it.dmg)}, expired ${monNum(it.exp)}</small>` : '';
            const sugg = it.sugg > 0 ? `<small class="mon-sugg">Saran kirim ${monNum(it.sugg)} pcs</small>` : '';
            html += '<tr>'
                + `<th scope="row" data-label="Produk"><span class="mon-dprod">${escapeHtml(it.nama)}</span>${sugg}</th>`
                + `<td data-label="Stok"><span><strong class="mon-txt-${it.state}">${monNum(it.qty)}</strong> <span class="mon-ichip is-${it.state}">${MON_ITEM_LABEL[it.state]}</span></span>${extra}</td>`
                + `<td data-label="Terjual 7 hari">${monNum(it.sold7)} pcs${it.sold7 > 0 ? `<small>${String(it.avg).replace('.', ',')} / hari</small>` : ''}</td>`
                + `<td data-label="Perkiraan habis">${escapeHtml(monDaysText(it))}</td>`
                + `<td data-label="Expired terdekat">${exp}</td>`
                + `<td data-label="DO terakhir">${it.last_do ? `${escapeHtml(monDate(it.last_do.date))}<small>${escapeHtml(it.last_do.no)} · ${monNum(it.last_do.qty)} pcs</small>` : '<span class="mon-muted">-</span>'}</td>`
                + '</tr>';
        });
        html += '</tbody></table>';
        html += '<p class="mon-note">Perkiraan habis = stok dibagi rata-rata terjual per hari selama 7 hari terakhir. Exp terdekat diambil dari kiriman DO 90 hari terakhir.</p>';
    }
    document.getElementById('monDrawerBody').innerHTML = html;

    // Aksi
    let foot = '';
    if (data.canSend && loc.do_url) {
        const n = loc.sugg.length;
        foot += `<a href="${escapeHtml(loc.do_url)}" class="btn btn-primary" title="${escapeHtml(loc.sugg_tip)}">${GUDANG.icons.truck} ${n ? 'Kirim DO dengan saran qty (' + n + ' produk)' : 'Kirim DO ke titik ini'}</a>`;
        if (n) foot += `<p class="mon-note">${escapeHtml(loc.sugg_tip)}</p>`;
    } else if (!data.canSend) {
        foot += '<p class="mon-note">Mode baca saja: Kirim DO memerlukan izin Kelola data master.</p>';
    }
    foot += '<button type="button" class="btn btn-outline" data-mon-close>Tutup</button>';
    document.getElementById('monDrawerFoot').innerHTML = foot;

    document.getElementById('monDrawerBackdrop').hidden = false;
    drawer.hidden = false;
    document.body.classList.add('mon-drawer-open');
    document.getElementById('monDrawerClose').focus();
}

function monCloseDrawer() {
    const drawer = document.getElementById('monDrawer');
    if (!drawer || drawer.hidden) return;
    drawer.hidden = true;
    document.getElementById('monDrawerBackdrop').hidden = true;
    document.body.classList.remove('mon-drawer-open');
    if (monLastFocus && document.contains(monLastFocus)) monLastFocus.focus();
}

function monInit() {
    const grid = document.getElementById('locationCardsGrid');
    if (!grid || !window._monData) return;

    // Pilihan terakhir; ?sub_type=... dari tautan lama tetap dihormati
    const saved = monStoreGet();
    const validStatus = ['all', 'perlu', 'menipis', 'aman', 'kosong'];
    const validType = ['all', 'outlet', 'vm_qris', 'vm_tunai'];
    if (validStatus.includes(saved.status)) monFilter.status = saved.status;
    if (validType.includes(saved.type)) monFilter.type = saved.type;
    const urlType = new URLSearchParams(location.search).get('sub_type');
    const mapType = { all: 'all', outlet: 'outlet', vm_qris: 'vm_qris', vm_cash: 'vm_tunai', vm_tunai: 'vm_tunai' };
    if (urlType && mapType[urlType]) monFilter.type = mapType[urlType];

    document.querySelectorAll('#monStatusSeg [data-filter-status]').forEach(b => b.addEventListener('click', () => monSetFilter('status', b.dataset.filterStatus)));
    document.querySelectorAll('#monTypeSeg [data-filter-type]').forEach(b => b.addEventListener('click', () => monSetFilter('type', b.dataset.filterType)));
    document.querySelectorAll('.mon-summary [data-mon-status]').forEach(b => b.addEventListener('click', () => {
        // Klik lagi pada status yang sama mengembalikan ke Semua
        monSetFilter('status', monFilter.status === b.dataset.monStatus ? 'all' : b.dataset.monStatus);
    }));
    const search = document.getElementById('searchLocationInput');
    if (search) search.addEventListener('input', filterLocationCards);
    const reset = document.getElementById('monResetFilter');
    if (reset) reset.addEventListener('click', () => {
        monFilter.status = 'all'; monFilter.type = 'all';
        if (search) search.value = '';
        filterLocationCards();
        if (search) search.focus();
    });

    // Klik kartu (di luar tombol/tautan) atau tombol Detail membuka drawer
    grid.addEventListener('click', e => {
        const btn = e.target.closest('.mon-detail-btn');
        if (btn) { monOpenDrawer(parseInt(btn.dataset.locId, 10), btn); return; }
        if (e.target.closest('a, button')) return;
        const card = e.target.closest('.mon-card');
        if (card) monOpenDrawer(parseInt(card.dataset.locId, 10), card.querySelector('.mon-detail-btn'));
    });

    const drawer = document.getElementById('monDrawer');
    document.getElementById('monDrawerClose').addEventListener('click', monCloseDrawer);
    document.getElementById('monDrawerBackdrop').addEventListener('click', monCloseDrawer);
    drawer.addEventListener('click', e => { if (e.target.closest('[data-mon-close]')) monCloseDrawer(); });
    drawer.addEventListener('keydown', e => {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); monCloseDrawer(); return; }
        if (e.key !== 'Tab') return;
        const f = monDrawerFocusables();
        if (!f.length) { e.preventDefault(); return; }
        const first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });

    filterLocationCards();
    if (saved.view === 'product') switchMonitorSubPanel('product');
}
document.addEventListener('DOMContentLoaded', monInit);

// Tampilan per produk: sebaran satu produk ke semua titik (status memakai aturan yang sama dengan kartu)
function renderProductDistribution() {
    const sel = document.getElementById('selectProductInspect');
    const container = document.getElementById('productDistributionContainer');
    const data = window._monData;
    if (!sel || !container || !data) return;
    const pid = parseInt(sel.value || '0', 10);
    const prod = (data.products || []).find(p => p.id === pid);
    if (!prod) {
        container.innerHTML = '<div class="mon-empty"><p>Belum ada produk aktif.</p></div>';
        return;
    }
    const rank = { habis: 0, kritis: 1, menipis: 2, aman: 3 };
    const rows = [];
    const never = [];
    (data.locations || []).forEach(l => {
        const it = l.items.find(x => x.pid === pid);
        if (it) rows.push({ l: l, it: it }); else never.push(l);
    });
    rows.sort((a, b) => (rank[a.it.state] - rank[b.it.state]) || a.l.code.localeCompare(b.l.code));
    const totalLuar = rows.reduce((s, r) => s + r.it.qty, 0);
    const sold7 = rows.reduce((s, r) => s + r.it.sold7, 0);
    const need = rows.filter(r => r.it.state === 'habis' || r.it.state === 'kritis').length;

    let html = '<div class="mon-dstats mon-pstats">'
        + `<div><span>Gudang Reguler</span><strong>${monNum(prod.tunai)} pcs</strong></div>`
        + `<div><span>Gudang QRIS</span><strong>${monNum(prod.qris)} pcs</strong></div>`
        + `<div><span>Di titik jual</span><strong>${monNum(totalLuar)} pcs</strong><small>${rows.length} titik</small></div>`
        + `<div><span>Terjual 7 hari</span><strong>${monNum(sold7)} pcs</strong>${need ? `<small class="mon-txt-habis">${need} titik habis atau kritis</small>` : ''}</div>`
        + '</div>';

    if (!rows.length) {
        html += '<div class="mon-empty"><p>Produk ini belum pernah dikirim ke outlet atau vending machine.</p></div>';
    } else {
        const max = Math.max(1, ...rows.map(r => r.it.qty));
        html += '<ul class="mon-plist">';
        rows.forEach(r => {
            const pct = Math.round(r.it.qty / max * 100);
            html += '<li>'
                + `<div class="mon-plist-top"><span><span class="mon-code">${escapeHtml(r.l.code)}</span> ${escapeHtml(r.l.name)} <span class="badge ${MON_TYPE_BADGE[r.l.type] || 'badge-gray'}">${escapeHtml(MON_TYPE_LABEL[r.l.type] || '')}</span></span>`
                + `<span><strong class="mon-txt-${r.it.state}">${monNum(r.it.qty)} pcs</strong> <span class="mon-ichip is-${r.it.state}">${MON_ITEM_LABEL[r.it.state]}</span></span></div>`
                + `<div class="mon-bar" aria-hidden="true"><span class="is-${r.it.state}" style="width:${pct}%"></span></div>`
                + `<div class="mon-plist-sub">Perkiraan habis: ${escapeHtml(monDaysText(r.it))}${r.it.last_do ? ' · DO terakhir ' + escapeHtml(monDate(r.it.last_do.date)) : ''}</div>`
                + '</li>';
        });
        html += '</ul>';
    }
    if (never.length) {
        html += `<p class="mon-note">Belum pernah dikirim ke: ${never.map(l => escapeHtml(l.code)).join(', ')}.</p>`;
    }
    container.innerHTML = html;
}

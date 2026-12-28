/**
 * Portal Gudang. Pop-up rincian dokumen bersama untuk semua riwayat.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

/* =========================================================================
 * POP-UP RINCIAN DOKUMEN (bersama): Barang masuk, DO, Rumah tangga, Retur
 * docDetail.show({ title, alert, loading, meta: [[label, nilai]], itemsTitle, columns: [[label, kelas]],
 *                  rows: [[teks, kelas, tebal?]], total: [[teks, kelas, colspan]], note, onPrint, del: { action, id, confirm } })
 * Riwayat cukup memberi tbody[data-doc-kind] dan tr[data-doc]; klik baris memanggil docDetailOpen[kind](tr).
 * ========================================================================= */
const docDetail = (function () {
    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const nf = new Intl.NumberFormat('id-ID');
    let printFn = null;
    function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined && text !== null) e.textContent = text; return e; }
    function date(d) {
        if (!d) return '-';
        const m = String(d).match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (m) return +m[3] + ' ' + MONTHS[+m[2] - 1] + ' ' + m[1];
        const m2 = String(d).match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        return m2 ? +m2[1] + ' ' + MONTHS[+m2[2] - 1] + ' ' + m2[3] : String(d);
    }
    function show(c) {
        const body = document.getElementById('docModalBody');
        if (!body) return;
        document.getElementById('docModalTitle').textContent = c.title || 'Rincian dokumen';
        body.textContent = '';
        if (c.alert) body.appendChild(el('p', 'pvm-alert', c.alert));
        if (c.loading) body.appendChild(el('p', 'pvm-modal-note', 'Memuat rincian...'));
        if (c.meta && c.meta.length) {
            const dl = el('dl', 'pvm-meta');
            c.meta.forEach(p => { const w = el('div'); w.appendChild(el('dt', '', p[0])); w.appendChild(el('dd', '', p[1] === '' || p[1] === null || p[1] === undefined ? '-' : p[1])); dl.appendChild(w); });
            body.appendChild(dl);
        }
        if (c.columns) {
            body.appendChild(el('h4', 'pvm-sec', c.itemsTitle || 'Produk'));
            const wrap = el('div', 'table-responsive');
            const t = el('table', 'data-table pvm-modal-table');
            const hr = el('tr'); c.columns.forEach(h => hr.appendChild(el('th', h[1] || '', h[0])));
            const th = el('thead'); th.appendChild(hr); t.appendChild(th);
            const tb = el('tbody');
            (c.rows || []).forEach(r => {
                const tr = el('tr');
                r.forEach(cell => { const td = el('td', cell[1] || ''); if (cell[2]) td.appendChild(el('strong', '', cell[0])); else td.textContent = cell[0]; tr.appendChild(td); });
                tb.appendChild(tr);
            });
            if (!(c.rows || []).length) { const tr = el('tr'); const td = el('td', '', 'Tidak ada produk pada dokumen ini.'); td.colSpan = c.columns.length; tr.appendChild(td); tb.appendChild(tr); }
            t.appendChild(tb);
            if (c.total) {
                const tf = el('tfoot'); const tr = el('tr');
                c.total.forEach(cell => { const td = el('td', cell[1] || '', cell[0]); if (cell[2]) td.colSpan = cell[2]; tr.appendChild(td); });
                tf.appendChild(tr); t.appendChild(tf);
            }
            wrap.appendChild(t); body.appendChild(wrap);
        }
        if (c.note) body.appendChild(el('p', 'pvm-modal-note', c.note));

        printFn = c.onPrint || null;
        document.getElementById('docPrintBtn').hidden = !printFn;
        const f = document.getElementById('docDeleteForm');
        if (f) {
            f.hidden = !c.del;
            if (c.del) {
                f.setAttribute('action', 'gudang.php?action=' + c.del.action);
                document.getElementById('docDeleteAction').value = c.del.action;
                document.getElementById('docDeleteId').value = c.del.id;
                f.setAttribute('data-confirm', c.del.confirm);
            }
        }
        const m = document.getElementById('modal-doc-detail');
        if (m && !m.classList.contains('show')) openModal('modal-doc-detail');
    }
    document.addEventListener('DOMContentLoaded', () => {
        const btn = document.getElementById('docPrintBtn');
        if (btn) btn.addEventListener('click', () => { const fn = printFn; closeModal('modal-doc-detail'); if (fn) fn(); });
        document.querySelectorAll('tbody[data-doc-kind]').forEach(tb => tb.addEventListener('click', e => {
            const tr = e.target.closest('tr[data-doc]');
            const open = window.docDetailOpen && window.docDetailOpen[tb.dataset.docKind];
            if (tr && open) open(tr);
        }));
    });
    return { show, date, nf };
})();
window.docDetailOpen = window.docDetailOpen || {};
const docNum = n => docDetail.nf.format(+n || 0);
const docGudang = t => String(t || '').toLowerCase() === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler';

// Barang masuk: rincian dari ajax_get_dropin_detail (sama dengan cetak)
docDetailOpen.dropin = function (tr) {
    const d0 = JSON.parse(tr.dataset.doc);
    const del = { action: 'handle_delete_dropin', id: d0.id, confirm: 'Hapus dokumen barang masuk ' + d0.no + '? Stok yang masuk dari dokumen ini ikut ditarik.' };
    const onPrint = () => printDropInDoc(d0.id, d0.no);
    docDetail.show({ title: 'Barang masuk ' + d0.no, loading: true, onPrint, del });
    fetch('gudang.php?action=ajax_get_dropin_detail&di_id=' + encodeURIComponent(d0.id), { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(d => {
            if (!d || !d.status) throw new Error();
            const items = Array.isArray(d.items) ? d.items : [];
            const tot = items.reduce((a, it) => a + (+it.jumlah || 0), 0);
            docDetail.show({
                title: 'Barang masuk ' + d0.no, onPrint, del,
                meta: [['Vendor', d.vendor], ['Gudang tujuan', docGudang(d.gudang)], ['Tanggal masuk', docDetail.date(d.tanggal)],
                       ['Penerima', d.petugas], ['Produk', docNum(d.total_item) + ' produk'], ['Qty', docNum(d.total_qty) + ' pcs']],
                itemsTitle: 'Produk (' + items.length + ')',
                columns: [['Produk'], ['Kode lot', 'mono'], ['Tanggal expired'], ['Qty', 'numeric']],
                rows: items.map(it => [[it.nama_produk], [it.batch_code || '-', 'mono'], [docDetail.date(it.tanggal_exp)], [docNum(it.jumlah) + ' pcs', 'numeric', true]]),
                total: [['Total', '', 3], [docNum(tot) + ' pcs', 'numeric']],
                note: d.keterangan && d.keterangan !== '-' ? 'Keterangan: ' + d.keterangan : ''
            });
        })
        .catch(() => docDetail.show({ title: 'Barang masuk ' + d0.no, alert: 'Rincian tidak dapat dimuat. Muat ulang halaman lalu coba lagi.', onPrint, del }));
};

// Delivery order: rincian dari ajax_get_do_detail (sama dengan cetak surat jalan)
docDetailOpen.dropout = function (tr) {
    const d0 = JSON.parse(tr.dataset.doc);
    const del = { action: 'handle_delete_do', id: d0.id, confirm: 'Hapus surat jalan Delivery Order ' + d0.no + '? Barang ditarik kembali ke Gudang Sentral.' };
    const onPrint = () => printSuratJalanDO(d0.id, d0.no, d0.tgl_print);
    const meta = [['Tujuan', d0.tujuan], ['Sumber gudang', docGudang(d0.gudang)], ['Tanggal kirim', docDetail.date(d0.tanggal)], ['Petugas', d0.petugas], ['Status', d0.status]];
    docDetail.show({ title: 'Delivery order ' + d0.no, loading: true, meta, onPrint, del });
    fetch('gudang.php?action=ajax_get_do_detail&do_id=' + encodeURIComponent(d0.id), { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(d => {
            if (!d || !d.status) throw new Error();
            const items = Array.isArray(d.items) ? d.items : [];
            const tot = items.reduce((a, it) => a + (+it.qty_sent || 0), 0);
            docDetail.show({
                title: 'Delivery order ' + d0.no, onPrint, del, meta: meta.concat([['Qty', docNum(tot) + ' pcs']]),
                itemsTitle: 'Produk (' + items.length + ')',
                columns: [['Produk'], ['Kode lot', 'mono'], ['Tanggal expired'], ['Qty', 'numeric']],
                rows: items.map(it => [[it.nama_produk], [it.batch_code || '-', 'mono'], [docDetail.date(it.expired_date)], [docNum(it.qty_sent) + ' pcs', 'numeric', true]]),
                total: [['Total', '', 3], [docNum(tot) + ' pcs', 'numeric']],
                note: d.notes ? 'Catatan: ' + d.notes : ''
            });
        })
        .catch(() => docDetail.show({ title: 'Delivery order ' + d0.no, alert: 'Rincian tidak dapat dimuat. Muat ulang halaman lalu coba lagi.', meta, onPrint, del }));
};

// Rumah tangga: satu dokumen = satu produk, data dari baris tabel
docDetailOpen.rumahtangga = function (tr) {
    const d = JSON.parse(tr.dataset.doc);
    docDetail.show({
        title: 'Rumah tangga ' + d.no,
        meta: [['Tanggal', docDetail.date(d.tanggal)], ['Sumber gudang', 'Gudang Reguler'], ['PIC', d.pic], ['Divisi', d.divisi]],
        itemsTitle: 'Produk',
        columns: [['Produk'], ['Qty', 'numeric']],
        rows: [[[d.produk], [docNum(d.qty) + ' pcs', 'numeric', true]]],
        note: d.keperluan ? 'Keperluan: ' + d.keperluan : '',
        onPrint: () => printRumahTanggaDoc(d.no, d.tgl_print, d.produk, d.qty, d.keperluan, d.pic),
        del: { action: 'handle_delete_rumahtangga', id: d.id, confirm: 'Hapus catatan pengambilan ' + d.no + '?' }
    });
};

// Retur: satu dokumen BAST = satu produk, data dari baris tabel
docDetailOpen.retur = function (tr) {
    const d = JSON.parse(tr.dataset.doc);
    docDetail.show({
        title: 'Retur ' + d.no,
        meta: [['Titik asal', d.asal], ['Gudang', docGudang(d.gudang)], ['Tanggal', docDetail.date(d.tanggal)], ['Jenis retur', d.jenis], ['Dicatat oleh', d.petugas]],
        itemsTitle: 'Produk',
        columns: [['Produk'], ['Tanggal expired'], ['Qty', 'numeric']],
        rows: [[[d.produk], [docDetail.date(d.expired)], [docNum(d.qty) + ' pcs', 'numeric', true]]],
        note: d.alasan ? 'Alasan: ' + d.alasan : '',
        onPrint: () => printReturDoc(d.no, d.tgl_print, d.asal, d.produk, d.qty, d.alasan || '-', d.expired || '-', String(d.gudang).toLowerCase() === 'qris' ? 'qris' : 'cash'),
        del: { action: 'handle_delete_retur', id: d.id, confirm: 'Hapus dokumen retur ' + d.no + '? Data retur akan dihapus.' }
    });
};

// Stock opname: rincian dari ajax_get_opname_detail (sama dengan cetak berita acara)
docDetailOpen.opname = function (tr) {
    const d0 = JSON.parse(tr.dataset.doc);
    const del = { action: 'handle_delete_opname', id: d0.id, confirm: 'Hapus dokumen stock opname ' + d0.no + '? Data opname dan penyesuaian terkait akan dihapus.' };
    const onPrint = () => printOpnameDoc(d0.id, d0.no);
    const meta = [['Lokasi', d0.lokasi], ['Tanggal', docDetail.date(d0.tanggal)], ['Petugas', d0.petugas], ['Status', d0.status]];
    const sign = n => (+n === 0 ? '0' : (+n > 0 ? '+' : '−') + docNum(Math.abs(+n)));
    docDetail.show({ title: 'Stock opname ' + d0.no, loading: true, meta, onPrint, del });
    fetch('gudang.php?action=ajax_get_opname_detail&so_id=' + encodeURIComponent(d0.id), { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(d => {
            if (!d || !d.status) throw new Error();
            const items = Array.isArray(d.items) ? d.items : [];
            docDetail.show({
                title: 'Stock opname ' + d0.no, onPrint, del, meta,
                itemsTitle: 'Hitungan per produk (' + items.length + ')',
                columns: [['Produk'], ['Sistem', 'numeric'], ['Fisik', 'numeric'], ['Selisih Reguler', 'numeric'], ['Selisih QRIS', 'numeric']],
                rows: items.map(it => [[it.nama_produk], [docNum(it.system_qty), 'numeric'], [docNum(it.physical_qty), 'numeric'],
                                       [sign(it.difference_qty_cash), 'numeric', +it.difference_qty_cash !== 0], [sign(it.difference_qty_qris), 'numeric', +it.difference_qty_qris !== 0]]),
                note: d0.notes ? 'Keterangan: ' + d0.notes : ''
            });
        })
        .catch(() => docDetail.show({ title: 'Stock opname ' + d0.no, alert: 'Rincian tidak dapat dimuat. Muat ulang halaman lalu coba lagi.', meta, onPrint, del }));
};

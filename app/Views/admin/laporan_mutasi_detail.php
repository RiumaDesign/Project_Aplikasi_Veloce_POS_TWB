<?php
/**
 * Pop-up rincian dokumen di Laporan > Arus mutasi (barang masuk dan delivery order).
 * Desain sama dengan rincian struk. Data dari admin.php?tab=laporan&subtab=mutasi&format=json&jenis=...&detail=...
 */
?>
<div class="modal-overlay" id="modal-mutasi">
    <div class="modal lap-struk-modal" role="dialog" aria-modal="true" aria-labelledby="modal-mutasi-title">
        <div class="modal-header">
            <h3 id="modal-mutasi-title">Rincian dokumen</h3>
            <button type="button" class="modal-close" id="modal-mutasi-close" aria-label="Tutup"><?= render_icon('close', '', 15) ?></button>
        </div>
        <div class="modal-body" id="modal-mutasi-body"></div>
    </div>
</div>
<script>
(function () {
    'use strict';
    var box = document.getElementById('lapMutasi');
    var modal = document.getElementById('modal-mutasi');
    if (!box || !modal) return;
    var body = document.getElementById('modal-mutasi-body');
    var title = document.getElementById('modal-mutasi-title');
    var closeBtn = document.getElementById('modal-mutasi-close');
    var lastBtn = null;
    var nf = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
    var BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    var STATUS = { pending: 'Menunggu', sent: 'Dikirim', received: 'Diterima', cancelled: 'Dibatalkan' };
    var tgl = function (s) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || ''));
        return m ? Number(m[3]) + ' ' + BULAN[Number(m[2]) - 1] + ' ' + m[1] : '-';
    };
    var el = function (tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    };
    var say = function (text) { body.textContent = ''; body.appendChild(el('p', 'lap-muted', text)); };

    function close() {
        modal.classList.remove('open');
        if (lastBtn && document.contains(lastBtn)) lastBtn.focus();
    }
    closeBtn.addEventListener('click', close);
    modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('open')) close(); });

    function render(d) {
        body.textContent = '';
        var pairs = d.jenis === 'masuk'
            ? [['Tanggal', tgl(d.tanggal)], ['Vendor', d.vendor], ['Gudang', d.gudang], ['Petugas', d.petugas]]
            : [['Tanggal', tgl(d.tanggal)], ['Tujuan', d.tujuan], ['Gudang asal', d.gudang], ['Status', STATUS[d.status] || d.status || '-'], ['Dikirim oleh', d.pengirim]];
        var meta = el('dl', 'lap-struk-meta');
        pairs.forEach(function (p) {
            var w = el('div');
            w.appendChild(el('dt', '', p[0]));
            w.appendChild(el('dd', '', p[1] || '-'));
            meta.appendChild(w);
        });
        body.appendChild(meta);

        var wrap = el('div', 'table-wrap');
        var t = el('table', 'data-table lap-struk-items-table');
        var thead = el('thead'), hr = el('tr');
        [['Produk', ''], ['Lot', 'mut-lot-col'], ['Expired', ''], ['Qty', 'numeric']].forEach(function (h) { hr.appendChild(el('th', h[1], h[0])); });
        thead.appendChild(hr); t.appendChild(thead);
        var tb = el('tbody');
        (d.items || []).forEach(function (it) {
            var tr = el('tr');
            // Di HP kolom Lot disembunyikan dan kodenya tampil kecil di bawah nama produk
            var pc = el('td', '', it.produk);
            if (it.lot && it.lot !== '-') pc.appendChild(el('small', 'mut-lot mono', it.lot));
            tr.appendChild(pc);
            tr.appendChild(el('td', 'mono mut-lot-col', it.lot || '-'));
            tr.appendChild(el('td', '', it.expired ? tgl(it.expired) : '-'));
            tr.appendChild(el('td', 'numeric', nf.format(it.qty) + ' pcs'));
            tb.appendChild(tr);
        });
        if (!(d.items || []).length) {
            var er = el('tr'), ec = el('td', 'lap-empty', 'Dokumen ini tidak punya rincian produk.');
            ec.colSpan = 4; er.appendChild(ec); tb.appendChild(er);
        }
        t.appendChild(tb);
        var tf = el('tfoot'), fr = el('tr'), lbl = el('td', '', 'Total');
        fr.appendChild(lbl);
        fr.appendChild(el('td', 'mut-lot-col', ''));
        fr.appendChild(el('td', '', ''));
        fr.appendChild(el('td', 'numeric', nf.format(d.total || 0) + ' pcs'));
        tf.appendChild(fr); t.appendChild(tf);
        wrap.appendChild(t);
        body.appendChild(wrap);
        if (d.catatan) body.appendChild(el('p', 'lap-muted', 'Catatan: ' + d.catatan));
    }

    function open(row) {
        var jenis = row.getAttribute('data-doc-jenis'), no = row.getAttribute('data-doc-no');
        lastBtn = row.querySelector('.lap-struk-open');
        title.textContent = (jenis === 'masuk' ? 'Barang masuk ' : 'Delivery order ') + no;
        say('Memuat rincian...');
        modal.classList.add('open');
        closeBtn.focus();
        var qs = new URLSearchParams({ tab: 'laporan', subtab: 'mutasi', format: 'json', jenis: jenis, detail: no });
        fetch('admin.php?' + qs.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!modal.classList.contains('open')) return;
                if (res && res.success && res.dokumen) { render(res.dokumen); return; }
                say((res && res.message) || 'Rincian tidak dapat dimuat.');
            })
            .catch(function () { say('Tidak dapat terhubung ke server. Coba lagi.'); });
    }

    box.addEventListener('click', function (e) {
        var row = e.target.closest('tr[data-doc-no]');
        if (row) open(row);
    });
})();
</script>

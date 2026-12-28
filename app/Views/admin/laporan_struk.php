<?php
/**
 * LAPORAN TRANSAKSI PER STRUK (izin report.sales)
 * Data: $lap_struk dari AdminController::getStrukReport(), filter $lap_struk_filters.
 * Satu baris = satu struk (invoice_no). Struk void sudah terhapus dari penjualan, jadi tidak tampil;
 * jumlahnya ditampilkan di ringkasan. Bila periode mencakup hari ini, daftar diperbarui otomatis tiap 15 detik
 * lewat GET admin.php?tab=laporan&subtab=struk&format=json (lihat admin.php).
 */
$sum      = $lap_struk['summary'];
$bills    = $lap_struk['bills'];
$f        = $lap_struk_filters;
$today    = date('Y-m-d');
$isLive   = $lap_period['from'] <= $today && $lap_period['to'] >= $today;
$timeOnly = $lap_period['from'] === $lap_period['to'];
$fmtTime  = static fn(string $dt): string => date($timeOnly ? 'H:i:s' : 'd/m/Y H:i', (int)strtotime($dt));
$metodeLbl = ['tunai' => 'Tunai', 'qris' => 'QRIS'];

// Query dasar (periode + filter) untuk endpoint JSON dan tombol "Muat lebih banyak"
$baseQuery = ['tab' => 'laporan', 'subtab' => 'struk', 'periode' => $lap_period['preset']];
if ($lap_period['preset'] === 'custom') { $baseQuery['dari'] = $lap_period['from']; $baseQuery['sampai'] = $lap_period['to']; }
if ($f['lokasi'] > 0)    $baseQuery['lokasi'] = $f['lokasi'];
if ($f['metode'] !== '') $baseQuery['metode'] = $f['metode'];
if ($f['kasir'] > 0)     $baseQuery['kasir']  = $f['kasir'];
if ($f['cari'] !== '')   $baseQuery['cari']   = $f['cari'];
$jsonUrl  = 'admin.php?' . http_build_query($baseQuery + ['batas' => $f['batas'], 'format' => 'json']);
$moreUrl  = 'admin.php?' . http_build_query($baseQuery + ['batas' => $f['batas'] + \App\Controllers\AdminController::STRUK_PAGE]);
$fileSufx = $lap_period['from'] . '_' . $lap_period['to'];
$pdfTitle = 'Transaksi per Struk (' . $lap_period['label'] . ')';
$jsAttr   = static fn($v): string => htmlspecialchars(json_encode($v, JSON_UNESCAPED_UNICODE), ENT_QUOTES);
?>
<div class="lap-struk-chips" id="lap-struk-sum">
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label">Jumlah struk</span>
        <span class="lap-struk-chip-val" data-sum="struk"><?= $lapNum($sum['struk']) ?></span>
    </div>
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label">Total omzet</span>
        <span class="lap-struk-chip-val" data-sum="omzet"><?= $lapRp($sum['omzet']) ?></span>
    </div>
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label"><i class="lap-dot lap-dot-tunai"></i>Tunai</span>
        <span class="lap-struk-chip-val" data-sum="omzet_tunai"><?= $lapRp($sum['omzet_tunai']) ?></span>
        <span class="lap-struk-chip-sub"><span data-sum="struk_tunai"><?= $lapNum($sum['struk_tunai']) ?></span> struk</span>
    </div>
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label"><i class="lap-dot lap-dot-qris"></i>QRIS</span>
        <span class="lap-struk-chip-val" data-sum="omzet_qris"><?= $lapRp($sum['omzet_qris']) ?></span>
        <span class="lap-struk-chip-sub"><span data-sum="struk_qris"><?= $lapNum($sum['struk_qris']) ?></span> struk</span>
    </div>
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label">Dibatalkan (void)</span>
        <span class="lap-struk-chip-val" data-sum="void"><?= $lapNum($sum['void']) ?></span>
        <span class="lap-struk-chip-sub">tidak masuk daftar &amp; omzet</span>
    </div>
</div>

<div class="card lap-card" id="lap-struk-card"
     data-json-url="<?= htmlspecialchars($jsonUrl) ?>"
     data-live="<?= $isLive ? '1' : '0' ?>"
     data-time-only="<?= $timeOnly ? '1' : '0' ?>">
    <div class="card-header">
        <h3><?= render_icon('receipt', '', 16) ?><span>Transaksi per struk</span></h3>
        <div class="lap-struk-tools">
            <?php if ($isLive): ?>
            <span class="lap-live" id="lap-live" data-state="on">
                <span class="lap-live-dot" aria-hidden="true"></span>
                <span id="lap-live-text">Live · diperbarui <?= date('H:i:s') ?></span>
            </span>
            <button type="button" class="btn btn-outline btn-sm lap-live-btn" id="lap-live-toggle" aria-pressed="false" aria-controls="tbl-lap-struk">
                <span class="lap-live-ico-pause"><?= render_icon('pause', '', 12) ?></span>
                <span class="lap-live-ico-play" hidden><?= render_icon('play', '', 12) ?></span>
                <span class="lap-live-btn-text">Jeda</span>
            </button>
            <?php endif; ?>
            <div class="lap-export">
                <button type="button" class="btn btn-outline btn-sm" onclick="exportPDF('tbl-lap-struk', <?= $jsAttr('laporan_struk_' . $fileSufx) ?>, <?= $jsAttr($pdfTitle) ?>)"><?= render_icon('laporan', '', 12) ?><span>PDF</span></button>
                <button type="button" class="btn btn-outline btn-sm" onclick="exportCSV('tbl-lap-struk', <?= $jsAttr('laporan_struk_' . $fileSufx) ?>)"><?= render_icon('laporan', '', 12) ?><span>CSV</span></button>
            </div>
        </div>
    </div>
    <div class="sr-only" id="lap-struk-announce" role="status" aria-live="polite"></div>
    <div class="table-wrap">
        <table class="data-table lap-struk-table m-cards" id="tbl-lap-struk" data-m-title="2" data-m-hide="1">
            <thead>
                <tr>
                    <th class="numeric">No</th>
                    <th>No. struk</th>
                    <th><?= $timeOnly ? 'Jam' : 'Waktu' ?></th>
                    <th>Titik</th>
                    <th class="numeric">Jumlah pembelian</th>
                    <th>Metode pembayaran</th>
                    <th>Nama kasir</th>
                </tr>
            </thead>
            <tbody id="lap-struk-body">
            <?php if (!$bills): ?>
                <tr class="lap-struk-empty"><td colspan="7" class="lap-empty">Belum ada transaksi pada periode dan filter ini.</td></tr>
            <?php else: foreach ($bills as $i => $b): ?>
                <tr data-invoice="<?= htmlspecialchars($b['invoice']) ?>">
                    <td class="numeric muted"><?= $lapNum($i + 1) ?></td>
                    <td><button type="button" class="lap-struk-open mono" data-invoice="<?= htmlspecialchars($b['invoice']) ?>" aria-haspopup="dialog" title="Lihat rincian struk"><?= htmlspecialchars($b['invoice']) ?></button></td>
                    <td class="mono"><?= htmlspecialchars($fmtTime($b['waktu'])) ?></td>
                    <td><?= htmlspecialchars($b['lokasi']) ?></td>
                    <td class="numeric"><strong><?= $lapRp($b['total']) ?></strong> <span class="lap-struk-items">· <?= $lapNum($b['qty']) ?> item</span></td>
                    <td><span class="lap-pay lap-pay-<?= $b['metode'] ?>"><?= $metodeLbl[$b['metode']] ?></span></td>
                    <td><?= htmlspecialchars($b['kasir']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer lap-struk-foot">
        <span id="lap-struk-count">Menampilkan <?= $lapNum(count($bills)) ?> dari <?= $lapNum($sum['struk']) ?> struk, terbaru di atas.</span>
        <a href="<?= htmlspecialchars($moreUrl) ?>" class="btn btn-outline btn-sm" id="lap-struk-more" <?= $lap_struk['has_more'] ? '' : 'hidden' ?>>Muat lebih banyak</a>
    </div>
</div>

<!-- Rincian struk -->
<div class="modal-overlay" id="modal-struk">
    <div class="modal lap-struk-modal" role="dialog" aria-modal="true" aria-labelledby="modal-struk-title">
        <div class="modal-header">
            <h3 id="modal-struk-title">Rincian struk</h3>
            <button type="button" class="modal-close" id="modal-struk-close" aria-label="Tutup"><?= render_icon('close', '', 15) ?></button>
        </div>
        <div class="modal-body" id="modal-struk-body"></div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var card = document.getElementById('lap-struk-card');
    var tbody = document.getElementById('lap-struk-body');
    if (!card || !tbody) return;

    var JSON_URL = card.getAttribute('data-json-url');
    var TIME_ONLY = card.getAttribute('data-time-only') === '1';
    var LIVE = card.getAttribute('data-live') === '1';
    var INTERVAL = 15000;
    var METODE = { tunai: 'Tunai', qris: 'QRIS' };

    var nf = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
    var rp = function (v) { return 'Rp ' + nf.format(Number(v) || 0); };
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var fmtTime = function (s) {
        var m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})/.exec(String(s || ''));
        if (!m) return '-';
        return TIME_ONLY ? m[4] + ':' + m[5] + ':' + m[6] : m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5];
    };
    var fmtFull = function (s) {
        var m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2}:\d{2})/.exec(String(s || ''));
        return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] : '-';
    };
    var el = function (tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    };
    var getJson = function (url) {
        return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) {
                return r.json().catch(function () { return null; }).then(function (data) {
                    if (!data || typeof data !== 'object') data = { success: false, message: 'Respons server tidak dapat dibaca.' };
                    data._status = r.status;
                    return data;
                });
            });
    };

    // ── Rincian struk (modal) ──
    var modal = document.getElementById('modal-struk');
    var modalBody = document.getElementById('modal-struk-body');
    var modalTitle = document.getElementById('modal-struk-title');
    var closeBtn = document.getElementById('modal-struk-close');
    var lastInvoice = null;

    function closeStruk() {
        modal.classList.remove('open');
        // Baris bisa sudah dibangun ulang oleh pembaruan live: cari tombolnya lagi lewat nomor struk
        var btn = lastInvoice ? tbody.querySelector('.lap-struk-open[data-invoice="' + CSS.escape(lastInvoice) + '"]') : null;
        if (btn) btn.focus();
    }
    closeBtn.addEventListener('click', closeStruk);
    modal.addEventListener('click', function (e) { if (e.target === modal) closeStruk(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('open')) closeStruk();
    });

    function renderDetail(s) {
        modalBody.textContent = '';
        var meta = el('dl', 'lap-struk-meta');
        [['Waktu', fmtFull(s.waktu)],
         ['Titik', s.lokasi], ['Kasir', s.kasir], ['Shift', s.shift], ['Metode', METODE[s.metode] || '-']]
            .forEach(function (p) {
                var d = el('div');
                d.appendChild(el('dt', '', p[0]));
                d.appendChild(el('dd', '', p[1]));
                meta.appendChild(d);
            });
        modalBody.appendChild(meta);

        var wrap = el('div', 'table-wrap');
        var t = el('table', 'data-table lap-struk-items-table');
        var thead = el('thead'); var hr = el('tr');
        [['Produk', ''], ['Qty', 'numeric'], ['Harga', 'numeric'], ['Subtotal', 'numeric']].forEach(function (h) { hr.appendChild(el('th', h[1], h[0])); });
        thead.appendChild(hr); t.appendChild(thead);
        var tb = el('tbody');
        (s.items || []).forEach(function (it) {
            var tr = el('tr');
            tr.appendChild(el('td', '', it.produk));
            tr.appendChild(el('td', 'numeric', nf.format(it.qty)));
            tr.appendChild(el('td', 'numeric', rp(it.harga)));
            tr.appendChild(el('td', 'numeric', rp(it.subtotal)));
            tb.appendChild(tr);
        });
        t.appendChild(tb);
        var tf = el('tfoot'); var fr = el('tr');
        var lbl = el('td', '', 'Total'); lbl.colSpan = 3; fr.appendChild(lbl);
        fr.appendChild(el('td', 'numeric', rp(s.total)));
        tf.appendChild(fr); t.appendChild(tf);
        wrap.appendChild(t);
        modalBody.appendChild(wrap);
    }

    function openStruk(invoice) {
        lastInvoice = invoice;
        modalTitle.textContent = 'Struk ' + invoice;
        modalBody.textContent = '';
        modalBody.appendChild(el('p', 'lap-muted', 'Memuat rincian...'));
        modal.classList.add('open');
        closeBtn.focus();
        getJson(JSON_URL + '&detail=' + encodeURIComponent(invoice)).then(function (res) {
            if (!modal.classList.contains('open')) return;
            if (res.success && res.struk) { renderDetail(res.struk); return; }
            modalBody.textContent = '';
            modalBody.appendChild(el('p', 'lap-muted', res.message || 'Rincian struk tidak dapat dimuat.'));
        }).catch(function () {
            modalBody.textContent = '';
            modalBody.appendChild(el('p', 'lap-muted', 'Tidak dapat terhubung ke server. Coba lagi.'));
        });
    }

    tbody.addEventListener('click', function (e) {
        var row = e.target.closest('tr[data-invoice]');
        if (row) openStruk(row.getAttribute('data-invoice'));
    });

    if (!LIVE) return;

    // ── Pembaruan live ──
    var liveBox = document.getElementById('lap-live');
    var liveText = document.getElementById('lap-live-text');
    var toggle = document.getElementById('lap-live-toggle');
    var announce = document.getElementById('lap-struk-announce');
    var countEl = document.getElementById('lap-struk-count');
    var table = document.getElementById('tbl-lap-struk');
    var moreEl = document.getElementById('lap-struk-more');
    var paused = false, timer = null, busy = false, lastTime = liveText.textContent.replace(/^.*diperbarui /, ''), stopped = false;

    function setState(state, text) {
        liveBox.setAttribute('data-state', state);
        liveText.textContent = text;
    }

    function buildRow(b, i, isNew) {
        var tr = el('tr', isNew ? 'lap-struk-new' : '');
        tr.setAttribute('data-invoice', b.invoice);
        tr.appendChild(el('td', 'numeric muted', nf.format(i + 1)));
        var td = el('td');
        var btn = el('button', 'lap-struk-open mono', b.invoice);
        btn.type = 'button';
        btn.title = 'Lihat rincian struk';
        btn.setAttribute('aria-haspopup', 'dialog');
        btn.setAttribute('data-invoice', b.invoice);
        td.appendChild(btn); tr.appendChild(td);
        tr.appendChild(el('td', 'mono', fmtTime(b.waktu)));
        tr.appendChild(el('td', '', b.lokasi));
        var amt = el('td', 'numeric');
        amt.appendChild(el('strong', '', rp(b.total)));
        amt.appendChild(document.createTextNode(' '));
        amt.appendChild(el('span', 'lap-struk-items', '· ' + nf.format(b.qty) + ' item'));
        tr.appendChild(amt);
        var mt = el('td');
        mt.appendChild(el('span', 'lap-pay lap-pay-' + (b.metode === 'qris' ? 'qris' : 'tunai'), METODE[b.metode] || 'Tunai'));
        tr.appendChild(mt);
        tr.appendChild(el('td', '', b.kasir));
        return tr;
    }

    function apply(res) {
        var known = {};
        tbody.querySelectorAll('tr[data-invoice]').forEach(function (r) { known[r.getAttribute('data-invoice')] = true; });
        var focusedInvoice = document.activeElement && document.activeElement.classList.contains('lap-struk-open')
            ? document.activeElement.getAttribute('data-invoice') : null;
        var frag = document.createDocumentFragment();
        var added = 0;
        (res.bills || []).forEach(function (b, i) {
            var isNew = !known[b.invoice];
            if (isNew) added++;
            frag.appendChild(buildRow(b, i, isNew));
        });
        tbody.textContent = '';
        if (!res.bills || !res.bills.length) {
            var tr = el('tr', 'lap-struk-empty');
            var td = el('td', 'lap-empty', 'Belum ada transaksi pada periode dan filter ini.');
            td.colSpan = 7; tr.appendChild(td); frag.appendChild(tr);
        }
        tbody.appendChild(frag);
        if (focusedInvoice) {
            var again = tbody.querySelector('.lap-struk-open[data-invoice="' + CSS.escape(focusedInvoice) + '"]');
            if (again) again.focus();
        }
        table.querySelectorAll('thead th[aria-sort]').forEach(function (h) {
            h.setAttribute('aria-sort', 'none');
            var ind = h.querySelector('.sort-indicator'); if (ind) ind.textContent = '';
        });

        var s = res.summary || {};
        document.querySelectorAll('#lap-struk-sum [data-sum]').forEach(function (n) {
            var k = n.getAttribute('data-sum');
            n.textContent = k.indexOf('omzet') === 0 ? rp(s[k]) : nf.format(s[k] || 0);
        });
        countEl.textContent = 'Menampilkan ' + nf.format((res.bills || []).length) + ' dari ' + nf.format(s.struk || 0) + ' struk, terbaru di atas.';
        if (moreEl) moreEl.hidden = !res.has_more;
        if (added > 0) announce.textContent = nf.format(added) + ' struk baru masuk.';
    }
    function schedule() {
        clearTimeout(timer);
        if (!paused && !stopped && document.visibilityState === 'visible') timer = setTimeout(poll, INTERVAL);
    }

    function poll() {
        if (busy || paused || stopped) return;
        busy = true;
        getJson(JSON_URL + '&poll=1').then(function (res) {
            if (res._status === 401 || res._status === 403) {
                stopped = true;
                setState('error', res._status === 401 ? 'Sesi berakhir. Muat ulang halaman untuk masuk kembali.' : 'Akses laporan ini dicabut.');
                toggle.disabled = true;
                return;
            }
            if (!res.success) { setState('error', 'Gagal memperbarui, mencoba lagi'); return; }
            apply(res);
            lastTime = res.server_time || lastTime;
            if (!paused) setState('on', 'Live · diperbarui ' + lastTime);
        }).catch(function () {
            setState('error', 'Koneksi terputus, mencoba lagi');
        }).then(function () { busy = false; schedule(); });
    }

    toggle.addEventListener('click', function () {
        paused = !paused;
        toggle.setAttribute('aria-pressed', paused ? 'true' : 'false');
        toggle.querySelector('.lap-live-btn-text').textContent = paused ? 'Lanjutkan' : 'Jeda';
        toggle.querySelector('.lap-live-ico-pause').hidden = paused;
        toggle.querySelector('.lap-live-ico-play').hidden = !paused;
        if (paused) {
            clearTimeout(timer);
            setState('paused', 'Dijeda · terakhir ' + lastTime);
        } else {
            setState('on', 'Live · memperbarui...');
            poll();
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') { clearTimeout(timer); return; }
        if (!paused && !stopped) poll();
    });

    schedule();
})();
</script>

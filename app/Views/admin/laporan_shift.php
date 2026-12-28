<?php
/**
 * LAPORAN SHIFT KASIR (izin report.sales)
 * Data: $lap_shift dari AdminController::getShiftReport(), filter $lap_shift_filters.
 * Satu baris = satu shift (cashier_sessions), periode berdasarkan waktu buka shift.
 * Rumus rekonsiliasi sama dengan CashierController::closeShift (lihat komentar di AdminController).
 * Rincian shift dimuat lewat GET admin.php?tab=laporan&subtab=shift&format=json&detail=KODE (lihat admin.php).
 */
$sum    = $lap_shift['summary'];
$shifts = $lap_shift['shifts'];
$f      = $lap_shift_filters;
$fmtDt  = static fn(?string $dt): string => $dt ? date('d/m/Y H:i', (int)strtotime($dt)) : '-';
// Selisih bertanda: +Rp 5.000 / −Rp 5.000 (tanda minus U+2212 agar tidak terbaca sebagai tanda hubung)
$fmtDiff = static function (?float $v) use ($lapRp): string {
    if ($v === null) return '-';
    if (abs($v) < 0.01) return 'Rp 0';
    return ($v > 0 ? '+' : "\u{2212}") . $lapRp(abs($v));
};
$diffCls = static fn(?float $v): string => $v === null ? 'lap-shift-diff-na' : (abs($v) < 0.01 ? 'lap-shift-diff-ok' : 'lap-shift-diff-bad');
$statusPill = [
    'ditutup'       => ['Ditutup', 'badge-success'],
    'terbuka'       => ['Terbuka', 'badge-info'],
    'perlu_ditutup' => ['Perlu ditutup', 'badge-warn'],
];

$baseQuery = ['tab' => 'laporan', 'subtab' => 'shift', 'periode' => $lap_period['preset']];
if ($lap_period['preset'] === 'custom') { $baseQuery['dari'] = $lap_period['from']; $baseQuery['sampai'] = $lap_period['to']; }
if ($f['lokasi'] > 0)    $baseQuery['lokasi'] = $f['lokasi'];
if ($f['kasir'] > 0)     $baseQuery['kasir']  = $f['kasir'];
if ($f['status'] !== '') $baseQuery['status'] = $f['status'];
$jsonUrl  = 'admin.php?' . http_build_query($baseQuery + ['format' => 'json']);
$moreUrl  = 'admin.php?' . http_build_query($baseQuery + ['batas' => $f['batas'] + \App\Controllers\AdminController::SHIFT_PAGE]);
$fileSufx = $lap_period['from'] . '_' . $lap_period['to'];
$pdfTitle = 'Laporan Shift Kasir (' . $lap_period['label'] . ')';
$jsAttr   = static fn($v): string => htmlspecialchars(json_encode($v, JSON_UNESCAPED_UNICODE), ENT_QUOTES);
$selisihBad = abs($sum['selisih_kas']) >= 0.01;
?>
<div class="lap-struk-chips lap-shift-chips" id="lap-shift-sum">
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label">Jumlah shift</span>
        <span class="lap-struk-chip-val"><?= $lapNum($sum['shift']) ?></span>
        <span class="lap-struk-chip-sub"><?= $lapNum($sum['trx']) ?> transaksi</span>
    </div>
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label">Terbuka</span>
        <span class="lap-struk-chip-val"><?= $lapNum($sum['terbuka']) ?></span>
        <span class="lap-struk-chip-sub<?= $sum['perlu_ditutup'] > 0 ? ' lap-shift-warn' : '' ?>"><?= $lapNum($sum['perlu_ditutup']) ?> perlu ditutup</span>
    </div>
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label">Total penjualan</span>
        <span class="lap-struk-chip-val"><?= $lapRp($sum['total']) ?></span>
        <span class="lap-struk-chip-sub"><?= $lapNum($sum['void']) ?> struk void</span>
    </div>
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label"><i class="lap-dot lap-dot-tunai"></i>Total tunai</span>
        <span class="lap-struk-chip-val"><?= $lapRp($sum['tunai']) ?></span>
    </div>
    <div class="lap-struk-chip">
        <span class="lap-struk-chip-label"><i class="lap-dot lap-dot-qris"></i>Total QRIS</span>
        <span class="lap-struk-chip-val"><?= $lapRp($sum['qris']) ?></span>
    </div>
    <div class="lap-struk-chip<?= $selisihBad ? ' lap-shift-chip-bad' : '' ?>">
        <span class="lap-struk-chip-label">Total selisih</span>
        <span class="lap-struk-chip-val <?= $selisihBad ? 'lap-shift-diff-bad' : '' ?>"><?= $fmtDiff($sum['selisih_kas']) ?></span>
        <span class="lap-struk-chip-sub">shift yang sudah ditutup</span>
    </div>
    <div class="lap-struk-chip<?= $sum['shift_selisih'] > 0 ? ' lap-shift-chip-bad' : '' ?>">
        <span class="lap-struk-chip-label">Shift dengan selisih</span>
        <span class="lap-struk-chip-val <?= $sum['shift_selisih'] > 0 ? 'lap-shift-diff-bad' : '' ?>"><?= $lapNum($sum['shift_selisih']) ?></span>
        <span class="lap-struk-chip-sub">kas atau QRIS</span>
    </div>
</div>

<div class="card lap-card" id="lap-shift-card" data-json-url="<?= htmlspecialchars($jsonUrl) ?>">
    <div class="card-header">
        <h3><?= render_icon('clock', '', 16) ?><span>Laporan shift kasir</span></h3>
        <div class="lap-export">
            <button type="button" class="btn btn-outline btn-sm" onclick="exportPDF('tbl-lap-shift', <?= $jsAttr('laporan_shift_' . $fileSufx) ?>, <?= $jsAttr($pdfTitle) ?>)"><?= render_icon('laporan', '', 12) ?><span>PDF</span></button>
            <button type="button" class="btn btn-outline btn-sm" onclick="exportCSV('tbl-lap-shift', <?= $jsAttr('laporan_shift_' . $fileSufx) ?>)"><?= render_icon('laporan', '', 12) ?><span>CSV</span></button>
        </div>
    </div>
    <!-- Tampilan ringkas 6 kolom (tanpa geser ke samping). Tabel lengkap 13 kolom di bawahnya disembunyikan, dipakai Ekspor PDF/CSV. -->
    <div class="table-wrap">
        <table class="data-table lap-struk-table lap-shift-compact m-cards" data-m-title="1">
            <thead>
                <tr>
                    <th>Shift</th>
                    <th>Waktu</th>
                    <th class="numeric">Penjualan</th>
                    <th class="numeric">Saldo akhir</th>
                    <th class="numeric">Selisih</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody id="lap-shift-body">
            <?php if (!$shifts): ?>
                <tr><td colspan="6" class="lap-empty">Belum ada shift pada periode dan filter ini.</td></tr>
            <?php else: foreach ($shifts as $s): [$stLbl, $stCls] = $statusPill[$s['status']]; ?>
                <tr data-shift="<?= htmlspecialchars($s['kode']) ?>"<?= $s['status'] === 'perlu_ditutup' ? ' class="lap-shift-stale"' : '' ?>>
                    <td>
                        <button type="button" class="lap-struk-open mono" data-shift="<?= htmlspecialchars($s['kode']) ?>" aria-haspopup="dialog" title="Lihat rincian shift"><?= htmlspecialchars($s['kode']) ?></button>
                        <span class="lap-shift-sub"><?= htmlspecialchars($s['lokasi']) ?> · <?= htmlspecialchars($s['kasir']) ?></span>
                    </td>
                    <td>
                        <span class="mono">Buka <?= htmlspecialchars($fmtDt($s['dibuka'])) ?></span>
                        <?php if ($s['terbuka']): ?>
                        <span class="lap-shift-sub lap-shift-open-dur">Terbuka · <?= htmlspecialchars($s['durasi']) ?></span>
                        <?php else: ?>
                        <span class="lap-shift-sub mono">Tutup <?= htmlspecialchars($fmtDt($s['ditutup'])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="numeric">
                        <strong><?= $lapRp($s['total']) ?></strong>
                        <span class="lap-shift-sub">Tunai <?= $lapRp($s['tunai']) ?> · QRIS <?= $lapRp($s['qris']) ?></span>
                    </td>
                    <td class="numeric">
                        <span><?= $s['kas_fisik'] === null ? '<span class="lap-muted">belum ditutup</span>' : $lapRp($s['kas_fisik']) ?></span>
                        <span class="lap-shift-sub">seharusnya <?= $lapRp($s['kas_seharusnya']) ?> · saldo awal <?= $lapRp($s['modal_kas']) ?></span>
                    </td>
                    <td class="numeric <?= $diffCls($s['selisih_kas']) ?>"><strong><?= $fmtDiff($s['selisih_kas']) ?></strong></td>
                    <td><span class="badge <?= $stCls ?>"><?= $stLbl ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <div class="table-wrap" hidden>
        <table class="data-table lap-struk-table lap-shift-table" id="tbl-lap-shift">
            <thead>
                <tr>
                    <th>Kode shift</th>
                    <th>Titik</th>
                    <th>Kasir</th>
                    <th>Dibuka</th>
                    <th>Ditutup</th>
                    <th class="numeric">Saldo awal</th>
                    <th class="numeric">Tunai</th>
                    <th class="numeric">QRIS</th>
                    <th class="numeric">Total</th>
                    <th class="numeric">Kas seharusnya</th>
                    <th class="numeric">Saldo akhir</th>
                    <th class="numeric">Selisih</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$shifts): ?>
                <tr><td colspan="13" class="lap-empty">Belum ada shift pada periode dan filter ini.</td></tr>
            <?php else: foreach ($shifts as $s): [$stLbl, $stCls] = $statusPill[$s['status']]; ?>
                <tr<?= $s['status'] === 'perlu_ditutup' ? ' class="lap-shift-stale"' : '' ?>>
                    <td><?= htmlspecialchars($s['kode']) ?></td>
                    <td><?= htmlspecialchars($s['lokasi']) ?></td>
                    <td><?= htmlspecialchars($s['kasir']) ?></td>
                    <td class="mono"><?= htmlspecialchars($fmtDt($s['dibuka'])) ?></td>
                    <?php if ($s['terbuka']): ?>
                    <td class="lap-shift-open-dur">Terbuka · <?= htmlspecialchars($s['durasi']) ?></td>
                    <?php else: ?>
                    <td class="mono"><?= htmlspecialchars($fmtDt($s['ditutup'])) ?></td>
                    <?php endif; ?>
                    <td class="numeric"><?= $lapRp($s['modal_kas']) ?></td>
                    <td class="numeric"><?= $lapRp($s['tunai']) ?></td>
                    <td class="numeric"><?= $lapRp($s['qris']) ?></td>
                    <td class="numeric"><strong><?= $lapRp($s['total']) ?></strong></td>
                    <td class="numeric"><?= $lapRp($s['kas_seharusnya']) ?></td>
                    <td class="numeric"><?= $s['kas_fisik'] === null ? '<span class="lap-muted">belum ditutup</span>' : $lapRp($s['kas_fisik']) ?></td>
                    <td class="numeric <?= $diffCls($s['selisih_kas']) ?>"><?= $fmtDiff($s['selisih_kas']) ?></td>
                    <td><span class="badge <?= $stCls ?>"><?= $stLbl ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer lap-struk-foot">
        <span>Menampilkan <?= $lapNum(count($shifts)) ?> dari <?= $lapNum($sum['shift']) ?> shift, terbaru di atas. Shift terbuka lebih dari <?= \App\Controllers\AdminController::SHIFT_STALE_HOURS ?> jam ditandai perlu ditutup.</span>
        <?php if ($lap_shift['has_more']): ?>
        <a href="<?= htmlspecialchars($moreUrl) ?>" class="btn btn-outline btn-sm">Muat lebih banyak</a>
        <?php endif; ?>
    </div>
</div>

<!-- Rincian shift -->
<div class="modal-overlay" id="modal-shift">
    <div class="modal lap-struk-modal lap-shift-modal" role="dialog" aria-modal="true" aria-labelledby="modal-shift-title">
        <div class="modal-header">
            <h3 id="modal-shift-title">Rincian shift</h3>
            <button type="button" class="modal-close" id="modal-shift-close" aria-label="Tutup"><?= render_icon('close', '', 15) ?></button>
        </div>
        <div class="modal-body" id="modal-shift-body"></div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var card = document.getElementById('lap-shift-card');
    var tbody = document.getElementById('lap-shift-body');
    if (!card || !tbody) return;

    var JSON_URL = card.getAttribute('data-json-url');
    var METODE = { tunai: 'Tunai', qris: 'QRIS' };
    var STATUS = { ditutup: ['Ditutup', 'badge-success'], terbuka: ['Terbuka', 'badge-info'], perlu_ditutup: ['Perlu ditutup', 'badge-warn'] };

    var nf = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
    var rp = function (v) { return 'Rp ' + nf.format(Number(v) || 0); };
    var diff = function (v) {
        if (v === null || v === undefined) return '-';
        v = Number(v) || 0;
        if (Math.abs(v) < 0.01) return 'Rp 0';
        return (v > 0 ? '+' : '−') + rp(Math.abs(v));
    };
    var diffCls = function (v) {
        if (v === null || v === undefined) return 'lap-shift-diff-na';
        return Math.abs(Number(v) || 0) < 0.01 ? 'lap-shift-diff-ok' : 'lap-shift-diff-bad';
    };
    var fmtFull = function (s) {
        var m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2})/.exec(String(s || ''));
        return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] : '-';
    };
    var fmtJam = function (s) {
        var m = /(\d{2}:\d{2}:\d{2})$/.exec(String(s || ''));
        return m ? m[1] : '-';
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
                    return data;
                });
            });
    };

    var modal = document.getElementById('modal-shift');
    var modalBody = document.getElementById('modal-shift-body');
    var modalTitle = document.getElementById('modal-shift-title');
    var closeBtn = document.getElementById('modal-shift-close');
    var lastCode = null;

    function closeShift() {
        modal.classList.remove('open');
        var btn = lastCode ? tbody.querySelector('.lap-struk-open[data-shift="' + CSS.escape(lastCode) + '"]') : null;
        if (btn) btn.focus();
    }
    closeBtn.addEventListener('click', closeShift);
    modal.addEventListener('click', function (e) { if (e.target === modal) closeShift(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('open')) closeShift();
    });

    function section(title) {
        var h = el('h4', 'lap-shift-sec', title);
        modalBody.appendChild(h);
    }
    function table(heads, rows, foot) {
        var wrap = el('div', 'table-wrap');
        var t = el('table', 'data-table lap-struk-items-table');
        var thead = el('thead'); var hr = el('tr');
        heads.forEach(function (h) { hr.appendChild(el('th', h[1], h[0])); });
        thead.appendChild(hr); t.appendChild(thead);
        var tb = el('tbody');
        rows.forEach(function (cells) {
            var tr = el('tr');
            cells.forEach(function (c) { tr.appendChild(el('td', c[1] || '', c[0])); });
            tb.appendChild(tr);
        });
        t.appendChild(tb);
        if (foot) {
            var tf = el('tfoot'); var fr = el('tr');
            foot.forEach(function (c) { var td = el('td', c[1] || '', c[0]); if (c[2]) td.colSpan = c[2]; fr.appendChild(td); });
            tf.appendChild(fr); t.appendChild(tf);
        }
        wrap.appendChild(t);
        modalBody.appendChild(wrap);
    }

    function renderDetail(s) {
        modalBody.textContent = '';
        var st = STATUS[s.status] || STATUS.ditutup;

        var meta = el('dl', 'lap-struk-meta');
        [['Titik', s.lokasi], ['Kasir', s.kasir],
         ['Dibuka', fmtFull(s.dibuka) + (s.dibuka_oleh ? ' oleh ' + s.dibuka_oleh : '')],
         ['Ditutup', s.terbuka ? 'Belum ditutup' : fmtFull(s.ditutup) + (s.ditutup_oleh ? ' oleh ' + s.ditutup_oleh : '')],
         ['Durasi', (s.terbuka ? 'Terbuka ' : '') + s.durasi],
         ['Transaksi', nf.format(s.trx) + ' struk' + (s.void > 0 ? ', ' + nf.format(s.void) + ' void' : '')]]
            .forEach(function (p) {
                var d = el('div');
                d.appendChild(el('dt', '', p[0]));
                d.appendChild(el('dd', '', p[1]));
                meta.appendChild(d);
            });
        var stWrap = el('div'); stWrap.appendChild(el('dt', '', 'Status'));
        var dd = el('dd'); dd.appendChild(el('span', 'badge ' + st[1], st[0])); stWrap.appendChild(dd);
        meta.appendChild(stWrap);
        modalBody.appendChild(meta);

        if (s.status === 'perlu_ditutup') {
            modalBody.appendChild(el('p', 'lap-shift-alert', 'Shift ini sudah terbuka ' + s.durasi + '. Minta kasir menutup shift dan menghitung kas fisik.'));
        }

        section('Rekonsiliasi');
        var na = s.terbuka ? 'belum ditutup' : null;
        table(
            [['', ''], ['Tunai', 'numeric'], ['QRIS', 'numeric']],
            [
                [['Saldo awal'], [rp(s.modal_kas), 'numeric'], [rp(s.modal_qris), 'numeric']],
                [['Penjualan' + (s.terbuka ? ' (berjalan)' : '')], [rp(s.tunai), 'numeric'], [rp(s.qris), 'numeric']],
                [['Seharusnya'], [rp(s.kas_seharusnya), 'numeric'], [rp(s.qris_seharusnya), 'numeric']],
                [['Saldo akhir (dihitung kasir)'], [na || rp(s.kas_fisik), 'numeric'], [na || rp(s.qris_fisik), 'numeric']]
            ],
            [['Selisih'], [diff(s.selisih_kas), 'numeric ' + diffCls(s.selisih_kas)], [diff(s.selisih_qris), 'numeric ' + diffCls(s.selisih_qris)]]
        );
        if (!s.terbuka && Math.abs((Number(s.tercatat) || 0) - (Number(s.total) || 0)) >= 0.01) {
            modalBody.appendChild(el('p', 'lap-muted', 'Total transaksi yang masih tercatat (' + rp(s.tercatat) + ') berbeda dengan total saat tutup shift. Kemungkinan ada perubahan data setelah shift ditutup.'));
        }

        section('Catatan');
        var notes = el('dl', 'lap-struk-meta');
        [['Saat buka', s.catatan_buka || '-'], ['Saat tutup', s.terbuka ? '-' : (s.catatan_tutup || '-')]].forEach(function (p) {
            var d = el('div');
            d.appendChild(el('dt', '', p[0]));
            d.appendChild(el('dd', 'lap-shift-note', p[1]));
            notes.appendChild(d);
        });
        modalBody.appendChild(notes);

        section('Transaksi (' + nf.format((s.transaksi || []).length) + ')');
        if (!s.transaksi || !s.transaksi.length) {
            modalBody.appendChild(el('p', 'lap-muted', 'Belum ada transaksi pada shift ini.'));
        } else {
            var totT = 0, totQ = 0;
            table(
                [['No. struk', ''], ['Jam', ''], ['Metode', ''], ['Total', 'numeric']],
                s.transaksi.map(function (t) {
                    if (t.metode === 'qris') totQ += t.total; else totT += t.total;
                    return [[t.invoice, 'mono'], [fmtJam(t.waktu), 'mono'], [METODE[t.metode] || 'Tunai'], [rp(t.total), 'numeric']];
                }),
                [['Total · tunai ' + rp(totT) + ' · QRIS ' + rp(totQ), '', 3], [rp(totT + totQ), 'numeric']]
            );
        }

        if (s.produk && s.produk.length) {
            section('Ringkasan produk');
            var totQty = 0, totOmzet = 0;
            table(
                [['Produk', ''], ['Qty', 'numeric'], ['Omzet', 'numeric']],
                s.produk.map(function (p) {
                    totQty += p.qty; totOmzet += p.omzet;
                    return [[p.produk], [nf.format(p.qty), 'numeric'], [rp(p.omzet), 'numeric']];
                }),
                [['Total'], [nf.format(totQty), 'numeric'], [rp(totOmzet), 'numeric']]
            );
        }

        if (s.void_list && s.void_list.length) {
            section('Struk dibatalkan (void)');
            table(
                [['Waktu', ''], ['Keterangan', '']],
                s.void_list.map(function (v) { return [[fmtFull(v.waktu), 'mono'], [v.alasan, 'lap-shift-note']]; })
            );
        }
    }

    function openShift(code) {
        lastCode = code;
        modalTitle.textContent = 'Shift ' + code;
        modalBody.textContent = '';
        modalBody.appendChild(el('p', 'lap-muted', 'Memuat rincian...'));
        modal.classList.add('open');
        closeBtn.focus();
        getJson(JSON_URL + '&detail=' + encodeURIComponent(code)).then(function (res) {
            if (!modal.classList.contains('open')) return;
            if (res.success && res.shift) { renderDetail(res.shift); return; }
            modalBody.textContent = '';
            modalBody.appendChild(el('p', 'lap-muted', res.message || 'Rincian shift tidak dapat dimuat.'));
        }).catch(function () {
            modalBody.textContent = '';
            modalBody.appendChild(el('p', 'lap-muted', 'Tidak dapat terhubung ke server. Coba lagi.'));
        });
    }

    tbody.addEventListener('click', function (e) {
        var row = e.target.closest('tr[data-shift]');
        if (row) openShift(row.getAttribute('data-shift'));
    });
})();
</script>

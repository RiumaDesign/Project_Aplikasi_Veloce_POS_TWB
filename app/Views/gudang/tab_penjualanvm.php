<?php
/**
 * TAB PENJUALAN VM (hitung sisa)
 * VM tidak terhubung ke aplikasi: staf menghitung sisa barang di setiap mesin, terjual = stok tercatat - sisa.
 * Semua VM yang sudah diisi lengkap disimpan sekaligus sebagai satu batch (GudangController::handleVmSales).
 * Riwayat dokumen di bawah; dokumen terakhir per VM bisa dibatalkan (handleVoidVmSale).
 */
require_once APP_PATH . '/Helpers/riwayat_filter.php';

$pvmToday   = date('Y-m-d');
$pvmTanggal = (string)($_GET['tanggal'] ?? $pvmToday);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pvmTanggal) || $pvmTanggal > $pvmToday) $pvmTanggal = $pvmToday;
$pvmMinDate = date('Y-m-d', strtotime('-31 days'));
if ($pvmTanggal < $pvmMinDate) $pvmTanggal = $pvmMinDate;

$pvmData    = $gudangCtrl->getVmSalesPageData($pvmTanggal);
$pvmFilter  = riwayat_periode('pvm');
$pvmHistory = $gudangCtrl->getVmSalesHistory($pvmFilter, $pvmFilter['active'] ? 500 : 50);
$pvmCanSave = empty($gudangReadOnly);
$pvmE   = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$pvmRp  = fn($n) => 'Rp ' . number_format((float)$n, 0, ',', '.');
$pvmTgl = fn($d) => $d ? tanggal_id('j M Y', (int)strtotime($d)) : '-';
$pvmCnt = ['all' => count($pvmData['vms']), 'qris' => 0, 'tunai' => 0];
foreach ($pvmData['vms'] as $v) $pvmCnt[$v['lane']]++;
?>

<div class="card-box pvm">
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('receipt', '', 20) ?> Penjualan VM</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Hitung sisa barang di setiap mesin. Terjual = stok tercatat dikurangi sisa yang dihitung.
            </p>
        </div>
    </div>

    <?php if (!$pvmData['vms']): ?>
        <p class="pvm-empty">Belum ada vending machine aktif. Tambahkan VM di menu Pengaturan.</p>
    <?php else: ?>

    <form method="GET" action="gudang.php" class="hist-filter pvm-filter" id="pvmDateForm">
        <input type="hidden" name="tab" value="penjualanvm">
        <label class="lap-field" style="flex:0 0 auto;max-width:none">
            <span>Tanggal hitung</span>
            <input type="date" name="tanggal" class="form-control" value="<?= $pvmE($pvmTanggal) ?>" min="<?= $pvmMinDate ?>" max="<?= $pvmToday ?>" style="width:170px" onchange="this.form.submit()">
        </label>
        <div class="lap-field lap-field-seg">
            <span id="pvmLaneLabel">Jenis VM</span>
            <div class="gd-period-seg" role="group" aria-labelledby="pvmLaneLabel">
                <button type="button" class="gd-period-btn is-active" data-lane="all" aria-pressed="true">Semua (<?= $pvmCnt['all'] ?>)</button>
                <button type="button" class="gd-period-btn" data-lane="qris" aria-pressed="false">VM QRIS (<?= $pvmCnt['qris'] ?>)</button>
                <button type="button" class="gd-period-btn" data-lane="tunai" aria-pressed="false">VM Tunai (<?= $pvmCnt['tunai'] ?>)</button>
            </div>
        </div>
    </form>

    <div class="pvm-grid">
        <aside class="pvm-card" aria-label="Daftar VM">
            <div class="pvm-list-h"><span>Pilih VM untuk diisi</span><span id="pvmDoneCount"></span></div>
            <div id="pvmList"></div>
        </aside>

        <section class="pvm-card" aria-live="polite">
            <div class="pvm-form-h">
                <div>
                    <h3 id="pvmTitle"></h3>
                    <p id="pvmSub"></p>
                </div>
                <div class="pvm-period" id="pvmPeriod"></div>
            </div>
            <div id="pvmBody"></div>
        </section>
    </div>

    <?php if ($pvmCanSave): ?>
    <form method="POST" action="gudang.php?action=handle_vm_sales" id="pvmSaveForm" class="pvm-batch" aria-label="Ringkasan batch"
          data-confirm="">
        <input type="hidden" name="csrf_token" value="<?= $pvmE($csrfToken ?? '') ?>">
        <input type="hidden" name="tanggal" value="<?= $pvmE($pvmTanggal) ?>">
        <input type="hidden" name="payload" id="pvmPayload">
        <div><div class="pvm-batch-k">VM siap disimpan</div><div class="pvm-batch-v" id="bVm">0</div></div>
        <div><div class="pvm-batch-k">Terjual</div><div class="pvm-batch-v" id="bSold">0 pcs</div></div>
        <div><div class="pvm-batch-k">Omzet</div><div class="pvm-batch-v" id="bOmzet">Rp 0</div></div>
        <button type="submit" class="btn btn-primary pvm-save" id="bSave" disabled>Simpan penjualan VM</button>
    </form>
    <?php else: ?>
        <p class="pvm-note">Mode baca saja: Anda bisa melihat hitungan, tetapi tidak bisa menyimpan penjualan VM.</p>
    <?php endif; ?>
    <?php endif; ?>

    <!-- ================= RIWAYAT ================= -->
    <?php
        // Data rincian untuk pop-up (dibangun di browser dari JSON ini, tanpa permintaan ke server)
        $pvmDocs = [];
        foreach ($pvmHistory as $h) {
            $pvmDocs[(int)$h['id']] = [
                'id' => (int)$h['id'], 'doc' => $h['doc_no'], 'code' => $h['loc_code'], 'name' => $h['loc_name'],
                'lane' => $h['payment_method'], 'tanggal' => $pvmTgl($h['tanggal_hitung']),
                'periode' => $h['period_from'] ? 'sejak ' . $pvmTgl($h['period_from']) : 'hitungan pertama',
                'waktu' => tanggal_id('j M Y H:i', (int)strtotime($h['counted_at'])), 'oleh' => $h['created_by'] ?: '-',
                'qty' => (int)$h['total_qty'], 'expected' => (float)$h['expected'], 'status' => $h['status'], 'catatan' => (string)($h['catatan'] ?? ''),
                'void_by' => (string)($h['voided_by'] ?? ''), 'void_reason' => (string)($h['void_reason'] ?? ''),
                'void_at' => $h['voided_at'] ? tanggal_id('j M Y H:i', (int)strtotime($h['voided_at'])) : '',
                'can_void' => $h['can_void'] && $pvmCanSave,
                'items' => array_map(fn($it) => [
                    'nama' => $it['nama'], 'tercatat' => (int)$it['stok_tercatat'], 'sisa' => (int)$it['sisa'],
                    'terjual' => (int)$it['terjual'], 'harga' => (float)$it['harga'], 'subtotal' => (float)$it['subtotal'],
                ], $h['items']),
            ];
        }
    ?>
    <div id="riwayatPvm" class="pvm-hist">
        <div class="pvm-hist-h">
            <h3><?= render_icon('clipboard', '', 18) ?> Riwayat penjualan VM</h3>
            <span class="pvm-muted" aria-live="polite"><?= $pvmE(riwayat_count_text($pvmFilter, count($pvmHistory), 'dokumen')) ?></span>
        </div>
        <?= riwayat_filter_form('penjualanvm', $pvmFilter, 'riwayatPvm', 'Filter tanggal penjualan VM') ?>
        <div class="table-responsive">
            <table class="data-table pvm-htable">
                <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Tanggal hitung</th>
                        <th class="numeric">Terjual</th>
                        <th class="numeric">Omzet</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody id="pvmHistBody">
                <?php if (!$pvmHistory): ?>
                    <tr><td colspan="5" class="pvm-empty-row"><?= $pvmFilter['active'] ? 'Tidak ada penjualan VM pada periode ini.' : 'Belum ada penjualan VM yang dicatat.' ?></td></tr>
                <?php else: foreach ($pvmHistory as $h): $isVoid = $h['status'] === 'batal'; ?>
                    <tr class="<?= $isVoid ? 'pvm-void' : '' ?>" data-pvm="<?= (int)$h['id'] ?>">
                        <td>
                            <button type="button" class="pvm-doc-open mono" data-pvm="<?= (int)$h['id'] ?>" aria-haspopup="dialog" title="Lihat rincian"><?= $pvmE($h['doc_no']) ?></button>
                            <span class="pvm-sub"><?= $pvmE($h['loc_code']) ?><span class="pvm-hide-m"> · <?= $pvmE($h['loc_name']) ?></span><span class="pvm-show-m"> · <?= number_format((int)$h['total_qty'], 0, ',', '.') ?> pcs</span> <span class="pvm-lane is-<?= $h['payment_method'] ?>"><?= $h['payment_method'] === 'qris' ? 'QRIS' : 'Tunai' ?></span><?php if ($isVoid): ?> <span class="badge badge-red pvm-badge-m">Batal</span><?php endif; ?></span>
                        </td>
                        <td>
                            <span><?= $pvmE($pvmTgl($h['tanggal_hitung'])) ?></span>
                            <span class="pvm-sub"><?= $h['period_from'] ? 'sejak ' . $pvmE($pvmTgl($h['period_from'])) : 'hitungan pertama' ?> · <?= $pvmE($h['created_by'] ?: '-') ?></span>
                        </td>
                        <td class="numeric">
                            <strong><?= number_format((int)$h['total_qty'], 0, ',', '.') ?> pcs</strong>
                        </td>
                        <td class="numeric">
                            <strong><?= $pvmRp($h['expected']) ?></strong>
                        </td>
                        <td>
                            <span class="badge <?= $isVoid ? 'badge-red' : 'badge-green' ?>"><?= $isVoid ? 'Batal' : 'Aktif' ?></span>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pvmHistory): ?><p class="pvm-hist-foot">Klik nomor dokumen untuk melihat rincian per produk atau membatalkan hitungan.</p><?php endif; ?>
    </div>
</div>

<!-- Pop-up rincian dokumen (pola sama dengan rincian struk dan shift di Admin) -->
<div id="modal-pvm-detail" class="modal-backdrop">
    <div class="modal-dialog pvm-modal" role="dialog" aria-modal="true" aria-labelledby="pvmModalTitle">
        <div class="modal-header">
            <h3 id="pvmModalTitle">Rincian penjualan VM</h3>
            <button type="button" class="modal-close-btn" aria-label="Tutup" onclick="closeModal('modal-pvm-detail')"><?= render_icon('close', '', 16) ?></button>
        </div>
        <div class="modal-body" id="pvmModalBody"></div>
        <div class="modal-footer pvm-modal-foot">
            <?php if ($pvmCanSave): ?>
            <form method="POST" action="gudang.php?action=handle_void_vm_sale" class="pvm-void-form" id="pvmVoidForm" hidden>
                <input type="hidden" name="csrf_token" value="<?= $pvmE($csrfToken ?? '') ?>">
                <input type="hidden" name="id" id="pvmVoidId">
                <label class="lap-field"><span>Alasan pembatalan</span>
                    <input type="text" name="alasan" class="form-control" minlength="5" maxlength="255" required placeholder="Contoh: salah hitung Coca-Cola">
                </label>
                <button type="submit" class="btn btn-outline pvm-void-btn">Batalkan dokumen</button>
            </form>
            <?php endif; ?>
            <button type="button" class="btn btn-outline pvm-modal-close" onclick="closeModal('modal-pvm-detail')">Tutup</button>
        </div>
    </div>
</div>

<?php if ($pvmData['vms']): ?>
<script>
(function () {
    const VMS = <?= json_encode($pvmData['vms'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const TANGGAL = <?= json_encode($pvmTanggal) ?>;
    const CAN_SAVE = <?= $pvmCanSave ? 'true' : 'false' ?>;
    const DRAFT_KEY = 'veloce_pvm_draft_' + TANGGAL;
    const nf = new Intl.NumberFormat('id-ID');
    const rp = n => 'Rp ' + nf.format(Math.round(n));
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const fmtDate = d => { const p = d.split('-'); return +p[2] + ' ' + MONTHS[+p[1] - 1] + ' ' + p[0]; };
    const daysBetween = (a, b) => Math.round((Date.parse(b) - Date.parse(a)) / 86400000);

    // Simpan sebelumnya berhasil (tidak ada pesan error): draf tanggal itu dihapus sebelum dimuat
    try {
        const pending = sessionStorage.getItem('veloce_pvm_pending');
        if (pending) {
            sessionStorage.removeItem('veloce_pvm_pending');
            if (!document.querySelector('.toast-error')) localStorage.removeItem(pending);
        }
    } catch (e) { /* penyimpanan diblokir */ }

    // Draf tersimpan di browser ini saja, supaya pindah VM atau muat ulang tidak menghapus isian
    let draft = {};
    try { draft = JSON.parse(localStorage.getItem(DRAFT_KEY) || '{}') || {}; } catch (e) { draft = {}; }
    VMS.forEach(v => {
        const d = draft[v.id] || {};
        v.sisa = v.items.map(it => (d.sisa && d.sisa[it.product_id] !== undefined) ? d.sisa[it.product_id] : null);
        v.locked = !!v.counted_doc || !v.items.length || (v.last && v.last > TANGGAL);
    });
    function saveDraft() {
        const out = {};
        VMS.forEach(v => {
            if (v.locked) return;
            const sisa = {};
            v.items.forEach((it, i) => { if (v.sisa[i] !== null) sisa[it.product_id] = v.sisa[i]; });
            if (Object.keys(sisa).length) out[v.id] = { sisa };
        });
        try { Object.keys(out).length ? localStorage.setItem(DRAFT_KEY, JSON.stringify(out)) : localStorage.removeItem(DRAFT_KEY); } catch (e) { /* penyimpanan diblokir */ }
    }

    function calc(v) {
        let sold = 0, omzet = 0, bad = false;
        const filled = v.sisa.some(s => s !== null);
        v.sisa.forEach((s, i) => {
            if (s === null) return;
            if (s > v.items[i].stok || s < 0) { bad = true; return; }
            const t = v.items[i].stok - s; sold += t; omzet += t * v.items[i].harga;
        });
        const complete = v.items.length > 0 && v.sisa.every(s => s !== null) && !bad;
        return { sold, omzet, filled, bad, complete, ready: complete };
    }

    let lane = 'all';
    let cur = Math.max(0, VMS.findIndex(v => !v.locked));

    function status(v, c) {
        if (v.counted_doc) return ['is-done', 'Sudah dihitung'];
        if (!v.items.length) return ['is-todo', 'Tidak ada stok'];
        if (v.last && v.last > TANGGAL) return ['is-todo', 'Ada hitungan lebih baru'];
        if (c.bad) return ['is-warn', 'Periksa'];
        if (c.ready) return ['is-ready', 'Siap'];
        if (c.filled) return ['is-todo', 'Sebagian'];
        return ['is-todo', 'Belum diisi'];
    }

    function renderList() {
        const box = document.getElementById('pvmList');
        box.innerHTML = '';
        VMS.forEach((v, i) => {
            if (lane !== 'all' && v.lane !== lane) return;
            const c = calc(v), st = status(v, c);
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'pvm-vm' + (i === cur ? ' is-active' : '');
            b.setAttribute('aria-pressed', i === cur ? 'true' : 'false');
            const lastTxt = v.last ? 'Hitung terakhir ' + fmtDate(v.last) + ' · ' + daysBetween(v.last, TANGGAL) + ' hari' : 'Belum pernah dihitung';
            b.innerHTML = `<b>${esc(v.code)}<span class="pvm-lane is-${v.lane}">${v.lane === 'qris' ? 'QRIS' : 'Tunai'}</span></b><span class="pvm-st ${st[0]}">${st[1]}</span>`
                + `<small>${lastTxt}${c.sold ? ' · ' + c.sold + ' pcs terjual' : ''}</small>`;
            b.addEventListener('click', () => { cur = i; renderForm(); });
            box.appendChild(b);
        });
        const ready = VMS.filter(v => !v.locked && calc(v).ready).length;
        const open = VMS.filter(v => !v.locked).length;
        document.getElementById('pvmDoneCount').textContent = ready + ' dari ' + open + ' siap';
    }

    function renderForm() {
        const v = VMS[cur];
        document.getElementById('pvmTitle').innerHTML = `${esc(v.code)} · ${esc(v.name)}<span class="pvm-lane is-${v.lane}">${v.lane === 'qris' ? 'QRIS' : 'Tunai'}</span>`;
        document.getElementById('pvmSub').textContent = v.lane === 'qris' ? 'VM QRIS · isi sisa barang yang dihitung di mesin' : 'VM Tunai · isi sisa barang yang dihitung di mesin';
        document.getElementById('pvmPeriod').innerHTML = v.last
            ? `Penjualan sejak hitungan terakhir: <strong>${fmtDate(v.last)}</strong> (${daysBetween(v.last, TANGGAL)} hari)`
            : 'Hitungan pertama: <strong>sejak barang dikirim</strong>';
        const body = document.getElementById('pvmBody');
        if (v.counted_doc) {
            document.getElementById('pvmPeriod').innerHTML = 'Sudah dihitung pada <strong>' + fmtDate(TANGGAL) + '</strong>';
            body.innerHTML = `<p class="pvm-empty">${esc(v.code)} sudah dihitung pada tanggal ini (<span class="mono">${esc(v.counted_doc)}</span>). Lihat rinciannya di Riwayat di bawah. Bila salah, batalkan dokumen itu lalu isi ulang.</p>`;
            renderList(); renderBatch(); return;
        }
        if (v.last && v.last > TANGGAL) {
            body.innerHTML = `<p class="pvm-empty">${esc(v.code)} sudah punya hitungan pada ${fmtDate(v.last)}, setelah tanggal ini. Pilih tanggal hitung yang sama atau lebih baru.</p>`;
            renderList(); renderBatch(); return;
        }
        if (!v.items.length) {
            body.innerHTML = `<p class="pvm-empty">${esc(v.code)} tidak punya stok tercatat, jadi tidak ada yang perlu dihitung. Kirim barang lewat menu DO.</p>`;
            renderList(); renderBatch(); return;
        }
        let rows = '';
        v.items.forEach((it, i) => {
            rows += `<tr><td><strong>${esc(it.nama)}</strong></td><td class="numeric">${it.stok}</td>`
                + `<td class="numeric"><input type="number" min="0" max="${it.stok}" step="1" inputmode="numeric" class="pvm-in" data-i="${i}" aria-label="Sisa ${esc(it.nama)}" value="${v.sisa[i] ?? ''}" placeholder="-"${CAN_SAVE ? '' : ' disabled'}></td>`
                + `<td class="numeric pvm-col-price">${rp(it.harga)}</td><td class="numeric pvm-sold"></td><td class="numeric pvm-om"></td></tr>`;
        });
        body.innerHTML = `<div class="table-responsive"><table class="pvm-t">
            <thead><tr><th>Produk</th><th class="numeric">Stok tercatat</th><th class="numeric">Sisa dihitung</th><th class="numeric pvm-col-price">Harga VM</th><th class="numeric">Terjual</th><th class="numeric">Omzet</th></tr></thead>
            <tbody>${rows}</tbody>
            <tfoot><tr><td>Total</td><td class="numeric" id="pvmTotStok"></td><td></td><td class="pvm-col-price"></td><td class="numeric" id="pvmTotSold"></td><td class="numeric" id="pvmTotOmzet"></td></tr></tfoot>
        </table></div>
        <div class="pvm-form-f">
            <span>Barang rusak atau expired yang ditemukan saat menghitung dicatat lewat menu Retur, bukan di sini.</span>
            <button type="button" class="btn btn-outline btn-sm" id="pvmNext">VM berikutnya</button>
        </div>`;
        body.querySelectorAll('.pvm-in').forEach(inp => inp.addEventListener('input', () => {
            const i = +inp.dataset.i;
            v.sisa[i] = inp.value === '' ? null : Math.max(0, parseInt(inp.value, 10) || 0);
            update();
        }));
        // Enter pindah ke isian berikutnya, supaya hitungan bisa diketik cepat
        body.querySelectorAll('.pvm-in').forEach((inp, i, all) => inp.addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); (all[i + 1] || document.getElementById('pvmNext')).focus(); }
        }));
        document.getElementById('pvmNext').addEventListener('click', () => {
            for (let k = 1; k <= VMS.length; k++) {
                const j = (cur + k) % VMS.length;
                if ((lane === 'all' || VMS[j].lane === lane) && !VMS[j].locked) { cur = j; break; }
            }
            renderForm();
            const first = document.querySelector('#pvmBody .pvm-in');
            if (first) first.focus();
        });
        update();
    }

    function update() {
        const v = VMS[cur], c = calc(v);
        document.querySelectorAll('#pvmBody tbody tr').forEach((tr, i) => {
            const s = v.sisa[i], it = v.items[i], inp = tr.querySelector('.pvm-in');
            const bad = s !== null && s > it.stok;
            inp.classList.toggle('is-bad', bad);
            inp.setAttribute('aria-invalid', bad ? 'true' : 'false');
            const t = s === null || bad ? null : it.stok - s;
            const soldTd = tr.querySelector('.pvm-sold');
            soldTd.innerHTML = bad ? '<span class="pvm-err">Lebih dari stok tercatat</span>' : (t === null ? '-' : t + ' pcs');
            soldTd.classList.toggle('is-zero', !t);
            tr.querySelector('.pvm-om').textContent = t ? rp(t * it.harga) : '-';
        });
        document.getElementById('pvmTotStok').textContent = v.items.reduce((a, it) => a + it.stok, 0) + ' pcs';
        document.getElementById('pvmTotSold').textContent = c.sold + ' pcs';
        document.getElementById('pvmTotOmzet').textContent = rp(c.omzet);
        saveDraft();
        renderList(); renderBatch();
    }

    function readyVms() { return VMS.filter(v => !v.locked && calc(v).ready); }

    function renderBatch() {
        const form = document.getElementById('pvmSaveForm');
        if (!form) return;
        let sold = 0, om = 0;
        const ready = readyVms();
        ready.forEach(v => { const c = calc(v); sold += c.sold; om += c.omzet; });
        document.getElementById('bVm').textContent = ready.length + ' dari ' + VMS.filter(v => !v.locked).length;
        document.getElementById('bSold').textContent = nf.format(sold) + ' pcs';
        document.getElementById('bOmzet').textContent = rp(om);
        const btn = document.getElementById('bSave');
        btn.disabled = !ready.length;
        btn.textContent = ready.length ? 'Simpan penjualan ' + ready.length + ' VM' : 'Simpan penjualan VM';
        document.getElementById('pvmPayload').value = JSON.stringify(ready.map(v => ({
            location_id: v.id,
            items: v.items.map((it, i) => ({ product_id: it.product_id, sisa: v.sisa[i] }))
        })));
        form.dataset.confirm = ready.length
            ? 'Simpan penjualan ' + ready.map(v => v.code).join(', ') + ' tanggal ' + fmtDate(TANGGAL) + '? Stok VM dikurangi sesuai jumlah terjual.'
            : '';
    }

    // Payload diisi setiap ada perubahan: konfirmasi (confirm-modal.js) mengirim form tanpa memicu handler submit lain
    const saveBtn = document.getElementById('bSave');
    if (saveBtn) saveBtn.addEventListener('click', () => {
        try { sessionStorage.setItem('veloce_pvm_pending', DRAFT_KEY); } catch (err) { /* penyimpanan diblokir */ }
    });

    document.querySelectorAll('.pvm-filter [data-lane]').forEach(b => b.addEventListener('click', () => {
        lane = b.dataset.lane;
        document.querySelectorAll('.pvm-filter [data-lane]').forEach(x => { x.classList.toggle('is-active', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        if (lane !== 'all' && VMS[cur].lane !== lane) {
            const j = VMS.findIndex(v => v.lane === lane && !v.locked);
            cur = j >= 0 ? j : VMS.findIndex(v => v.lane === lane);
        }
        renderForm();
    }));

    renderForm();
})();
</script>
<?php endif; ?>

<script>
// Rincian dokumen penjualan VM dalam pop-up
(function () {
    const DOCS = <?= json_encode($pvmDocs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const nf = new Intl.NumberFormat('id-ID');
    const rp = n => 'Rp ' + nf.format(Math.round(n));
    const body = document.getElementById('pvmModalBody');
    function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }

    function open(id) {
        const d = DOCS[id];
        if (!d) return;
        document.getElementById('pvmModalTitle').textContent = 'Dokumen ' + d.doc;
        body.textContent = '';

        if (d.status === 'batal') {
            body.appendChild(el('p', 'pvm-alert', 'Dibatalkan oleh ' + d.void_by + ' pada ' + d.void_at + ': ' + d.void_reason + '. Stok sudah dikembalikan dan penjualannya tidak dihitung di laporan.'));
        }
        const meta = el('dl', 'pvm-meta');
        [['VM', d.code + ' · ' + d.name], ['Jenis', d.lane === 'qris' ? 'VM QRIS' : 'VM Tunai'], ['Tanggal hitung', d.tanggal],
         ['Periode', d.periode], ['Dicatat', d.waktu + ' oleh ' + d.oleh], ['Status', d.status === 'batal' ? 'Batal' : 'Aktif'], ['Terjual', nf.format(d.qty) + ' pcs'], ['Omzet', rp(d.expected)]]
            .forEach(p => { const w = el('div'); w.appendChild(el('dt', '', p[0])); w.appendChild(el('dd', '', p[1])); meta.appendChild(w); });
        body.appendChild(meta);


        body.appendChild(el('h4', 'pvm-sec', 'Hitungan per produk (' + d.items.length + ')'));
        const wrap = el('div', 'table-responsive');
        const t = el('table', 'data-table pvm-modal-table');
        const thead = el('thead'); const hr = el('tr');
        [['Produk', ''], ['Tercatat', 'numeric'], ['Sisa', 'numeric'], ['Terjual', 'numeric'], ['Harga', 'numeric'], ['Omzet', 'numeric']]
            .forEach(h => hr.appendChild(el('th', h[1], h[0])));
        thead.appendChild(hr); t.appendChild(thead);
        const tb = el('tbody');
        d.items.forEach(it => {
            const r = el('tr');
            r.appendChild(el('td', '', it.nama));
            r.appendChild(el('td', 'numeric', nf.format(it.tercatat)));
            r.appendChild(el('td', 'numeric', nf.format(it.sisa)));
            const s = el('td', 'numeric'); s.appendChild(el('strong', '', nf.format(it.terjual))); r.appendChild(s);
            r.appendChild(el('td', 'numeric', rp(it.harga)));
            r.appendChild(el('td', 'numeric', it.terjual ? rp(it.subtotal) : '-'));
            tb.appendChild(r);
        });
        t.appendChild(tb);
        const tf = el('tfoot'); const fr = el('tr');
        fr.appendChild(el('td', '', 'Total'));
        fr.appendChild(el('td', 'numeric', nf.format(d.items.reduce((a, i) => a + i.tercatat, 0))));
        fr.appendChild(el('td', 'numeric', nf.format(d.items.reduce((a, i) => a + i.sisa, 0))));
        fr.appendChild(el('td', 'numeric', nf.format(d.qty) + ' pcs'));
        fr.appendChild(el('td', 'numeric', ''));
        fr.appendChild(el('td', 'numeric', rp(d.expected)));
        tf.appendChild(fr); t.appendChild(tf);
        wrap.appendChild(t); body.appendChild(wrap);

        if (d.catatan) body.appendChild(el('p', 'pvm-modal-note', 'Catatan: ' + d.catatan));

        const vf = document.getElementById('pvmVoidForm');
        if (vf) {
            vf.hidden = !d.can_void;
            if (d.can_void) {
                document.getElementById('pvmVoidId').value = d.id;
                vf.querySelector('[name=alasan]').value = '';
                vf.setAttribute('data-confirm', 'Batalkan ' + d.doc + '? Stok ' + d.code + ' dikembalikan dan penjualannya hilang dari laporan.');
            }
        }
        if (d.status === 'aktif' && !d.can_void && vf) {
            body.appendChild(el('p', 'pvm-modal-note', 'Hanya hitungan terakhir ' + d.code + ' yang bisa dibatalkan.'));
        }
        openModal('modal-pvm-detail');
    }

    const tbody = document.getElementById('pvmHistBody');
    if (tbody) tbody.addEventListener('click', e => {
        const row = e.target.closest('tr[data-pvm]');
        if (row) open(+row.dataset.pvm);
    });
})();
</script>

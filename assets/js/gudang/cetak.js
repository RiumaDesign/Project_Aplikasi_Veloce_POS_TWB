/**
 * Portal Gudang. Cetak dokumen: surat jalan, bukti, berita acara.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// 11. Cetak Dokumen Resmi TWB (Surat Jalan, BAST, dll)
const PRINT_SESSION_USER = GUDANG.user;
const PRINT_BLANK_SIGN = '( ............................ )';

const PRINT_DOC_LAYOUTS = {
    rt: {
        labels: { Date: 'Tanggal Pengeluaran', Origin: 'Asal Pengambilan', Dest: 'Lokasi / Tujuan', Officer: 'Petugas Gudang', Driver: 'Penanggung Jawab', Notes: 'Agenda / Keterangan' },
        cols: { Name: 'Produk', C3: 'Tanggal', Qty: 'Qty', Note: 'Keterangan' },
        receiver: 'Penerima / Protokoler Rapat',
        driverSign: false
    },
    do: {
        labels: { Date: 'Tanggal Kirim', Origin: 'Asal Pengiriman', Dest: 'Tujuan Pengiriman', Officer: 'Petugas Gudang', Driver: 'Dikirim oleh', Notes: 'Keterangan' },
        cols: { Name: 'Produk', C3: 'Satuan', Qty: 'Qty', Note: 'Keterangan' },
        receiver: 'Penerima (Outlet / VM)',
        driverSign: true
    },
    dropin: {
        labels: { Date: 'Tanggal Terima', Origin: 'Vendor Pemasok', Dest: 'Gudang Penerima', Officer: 'Petugas Penerima', Driver: 'Perwakilan Vendor', Notes: 'Keterangan' },
        cols: { Name: 'Produk', C3: 'Satuan', Qty: 'Qty', Note: 'Kode lot / expired' },
        receiver: 'Perwakilan Vendor',
        driverSign: false
    },
    opname: {
        labels: { Date: 'Tanggal Opname', Origin: 'Lokasi Opname', Dest: 'Keperluan', Officer: 'Petugas Gudang', Driver: 'Auditor', Notes: 'Catatan' },
        cols: { Name: 'Produk', C3: 'Stok Reguler', Qty: 'Stok QRIS', Note: 'Keterangan' },
        receiver: 'Auditor',
        driverSign: false
    },
    retur: {
        labels: { Date: 'Tanggal Retur', Origin: 'Asal Barang', Dest: 'Tujuan', Officer: 'Petugas Gudang', Driver: 'Penanggung Jawab', Notes: 'Kronologi' },
        cols: { Name: 'Produk', C3: 'Gudang', Qty: 'Qty', Note: 'Keterangan' },
        receiver: 'Penyerah Barang',
        driverSign: false
    }
};

function setPrintText(id, value) {
    const el = document.getElementById(id);
    if (el) el.innerText = (value === undefined || value === null || String(value).trim() === '') ? '-' : String(value);
}

// Atur label, header kolom, dan blok tanda tangan sesuai jenis dokumen; kosongkan data sebelumnya.
function setPrintDocLayout(type) {
    const layout = PRINT_DOC_LAYOUTS[type] || PRINT_DOC_LAYOUTS.do;
    Object.entries(layout.labels).forEach(([key, text]) => {
        const el = document.getElementById('printLbl' + key);
        if (el) el.innerText = text;
    });
    Object.entries(layout.cols).forEach(([key, text]) => {
        const el = document.getElementById('printCol' + key);
        if (el) el.innerText = text;
    });
    ['printDocNumber', 'printDocDate', 'printDocOrigin', 'printDocDest', 'printDocDriver', 'printDocNotes'].forEach(id => setPrintText(id, '-'));
    setPrintText('printDocOfficer', PRINT_SESSION_USER);

    const receiverLabel = document.getElementById('printSignReceiverLabel');
    if (receiverLabel) receiverLabel.innerText = layout.receiver;
    const receiver = document.getElementById('printSignReceiver');
    if (receiver) receiver.innerText = PRINT_BLANK_SIGN;
    const officerSign = document.getElementById('printSignOfficer');
    if (officerSign) officerSign.innerText = PRINT_SESSION_USER || PRINT_BLANK_SIGN;
    const driverBlock = document.getElementById('printSignDriverBlock');
    if (driverBlock) driverBlock.style.display = layout.driverSign ? '' : 'none';
    const driverSign = document.getElementById('printSignDriver');
    if (driverSign) driverSign.innerText = PRINT_BLANK_SIGN;

    const body = document.getElementById('printDocItemsBody');
    if (body) body.innerHTML = '';
}

function showGudangToast(message, type = 'error') {
    let box = document.getElementById('gudangToastBox');
    if (!box) {
        box = document.createElement('div');
        box.id = 'gudangToastBox';
        box.className = 'toast-container';
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');
        document.body.appendChild(box);
    }
    const toast = document.createElement('div');
    toast.className = 'toast-msg toast-' + (type === 'success' ? 'success' : 'error');
    toast.textContent = message;
    box.appendChild(toast);
    setTimeout(() => toast.remove(), 5000);
}

function printFetchFailed(label) {
    const body = document.getElementById('printDocItemsBody');
    if (body) body.innerHTML = '';
    showGudangToast('Gagal memuat rincian ' + label + '. Dokumen tidak dicetak, silakan coba lagi.');
}

function setOfficialDocumentDefaults() {
    ['printDocNumber', 'printDocDate', 'printDocOrigin', 'printDocDest', 'printDocDriver', 'printDocNotes', 'printDocOfficer'].forEach(id => {
        const el = document.getElementById(id);
        if (el && (!el.innerText || !el.innerText.trim())) el.innerText = '-';
    });
}

// Saat cetak, dokumen dipindah jadi anak langsung <body> agar CSS cetak bisa menyembunyikan seluruh
// tampilan aplikasi (form, tabel riwayat, sidebar) dan hanya surat jalan/bukti yang tercetak.
let officialDocHome = null;
function prepareOfficialDocumentPrint() {
    setOfficialDocumentDefaults();
    const container = document.getElementById('printableDocContainer');
    if (container) {
        if (container.parentNode !== document.body) {
            officialDocHome = { parent: container.parentNode, next: container.nextSibling };
            document.body.appendChild(container);
        }
        container.style.display = 'block';
    }
    document.body.classList.add('official-document-print-mode');
}

function restoreOfficialDocumentPrint() {
    const container = document.getElementById('printableDocContainer');
    if (container) {
        container.style.display = 'none';
        if (officialDocHome && officialDocHome.parent) {
            officialDocHome.parent.insertBefore(container, officialDocHome.next);
            officialDocHome = null;
        }
    }
    document.body.classList.remove('official-document-print-mode');
}

function printOfficialDocument() {
    prepareOfficialDocumentPrint();
    setTimeout(() => {
        window.print();
    }, 80);
}

window.addEventListener('afterprint', restoreOfficialDocumentPrint);

function printSuratJalanDO(doId, doNumber, doDate) {
    setPrintDocLayout('do');
    document.getElementById('printDocTitle').innerText = 'SURAT JALAN PENGIRIMAN DELIVERY ORDER (DO)';
    setPrintText('printDocNumber', doNumber);
    setPrintText('printDocDate', doDate);
    setPrintText('printDocOrigin', 'Gudang Sentral Borobudur');

    fetch('gudang.php?action=ajax_get_do_detail&do_id=' + encodeURIComponent(doId))
        .then(res => res.json())
        .then(data => {
            if (!data || !data.status) throw new Error('status');
            setPrintText('printDocDest', data.destination);
            setPrintText('printDocDriver', data.driver);
            setPrintText('printDocNotes', data.notes);
            if (data.driver) setPrintText('printSignDriver', data.driver);

            const items = Array.isArray(data.items) ? data.items : [];
            let html = '';
            items.forEach((it, idx) => {
                html += `<tr>
                    <td style="border:1px solid #000; padding:7px 6px; text-align:center; vertical-align:middle;">${idx + 1}</td>
                    <td style="border:1px solid #000; padding:7px 8px; font-weight:700; vertical-align:middle;">${escapeHtml(it.nama_produk)}</td>
                    <td style="border:1px solid #000; padding:7px 8px; text-align:center; vertical-align:middle;">${escapeHtml(it.satuan || '-')}</td>
                    <td style="border:1px solid #000; padding:7px 8px; text-align:right; font-weight:800; vertical-align:middle;">${escapeHtml(it.qty_sent)} pcs</td>
                    <td style="border:1px solid #000; padding:7px 8px; vertical-align:middle;">${escapeHtml(it.notes || '-')}</td>
                </tr>`;
            });
            if (!html) html = '<tr><td colspan="5" style="border:1px solid #000; padding:12px; text-align:center;">Tidak ada item pada DO ini.</td></tr>';
            document.getElementById('printDocItemsBody').innerHTML = html;
            printOfficialDocument();
        })
        .catch(() => printFetchFailed('surat jalan DO'));
}

function printRumahTanggaDoc(noDoc, tgl, prodName, qty, agenda, pj) {
    setPrintDocLayout('rt');
    document.getElementById('printDocTitle').innerText = 'BUKTI PENGELUARAN BARANG KONSUMSI RAPAT';
    setPrintText('printDocNumber', noDoc);
    setPrintText('printDocDate', tgl);
    setPrintText('printDocOrigin', 'Gudang Sentral Borobudur');
    setPrintText('printDocDest', 'Rumah Tangga / Internal Rapat Direksi PT TWB');
    setPrintText('printDocDriver', pj);
    setPrintText('printDocNotes', agenda);
    if (pj) setPrintText('printSignReceiver', pj);

    document.getElementById('printDocItemsBody').innerHTML = `
        <tr>
            <td style="border:1px solid #000; padding:7px 6px; text-align:center; vertical-align:middle;">1</td>
            <td style="border:1px solid #000; padding:7px 8px; font-weight:700; vertical-align:middle;">${escapeHtml(prodName || '-')}</td>
            <td style="border:1px solid #000; padding:7px 8px; text-align:center; vertical-align:middle;">${escapeHtml(tgl || '-')}</td>
            <td style="border:1px solid #000; padding:7px 8px; text-align:right; font-weight:700; vertical-align:middle;">${escapeHtml(qty)} Pcs</td>
            <td style="border:1px solid #000; padding:7px 8px; vertical-align:middle;">Biaya Operasional RT</td>
        </tr>
        <tr style="font-weight:700;">
            <td colspan="3" style="border:1px solid #000; padding:7px 8px; text-align:center;">TOTAL MINUMAN DIKELUARKAN</td>
            <td style="border:1px solid #000; padding:7px 8px; text-align:right;">${escapeHtml(qty)} Pcs</td>
            <td style="border:1px solid #000; padding:7px 8px;">&nbsp;</td>
        </tr>
    `;
    printOfficialDocument();
}

document.addEventListener('click', function (event) {
    const btn = event.target.closest('.print-rt-btn');
    if (!btn) return;

    event.preventDefault();
    const qty = Number(btn.dataset.qty || 0);
    printRumahTanggaDoc(
        btn.dataset.noDoc || '',
        btn.dataset.tanggal || '',
        btn.dataset.produk || '',
        qty,
        btn.dataset.agenda || '',
        btn.dataset.pj || ''
    );
});

document.addEventListener('click', function (event) {
    const btn = event.target.closest('.print-retur-btn');
    if (!btn) return;

    event.preventDefault();
    printReturDoc(
        btn.dataset.noRetur || '',
        btn.dataset.tanggal || '',
        btn.dataset.origin || '',
        btn.dataset.produk || '',
        Number(btn.dataset.qty || 0),
        btn.dataset.kronologi || '',
        btn.dataset.expired || '-',
        btn.dataset.stockType || 'cash'
    );
});

function printReturDoc(noRetur, tgl, origin, prodName, qty, kronologi, expiredDate = '-', stockType = 'cash') {
    const laneText = (stockType === 'qris') ? 'Gudang QRIS' : 'Gudang Reguler';
    setPrintDocLayout('retur');
    document.getElementById('printDocTitle').innerText = 'BERITA ACARA SERAH TERIMA BARANG CACAT / RETUR';
    setPrintText('printDocNumber', noRetur);
    setPrintText('printDocDate', tgl);
    setPrintText('printDocOrigin', (origin || '-') + ' [' + laneText + ']');
    setPrintText('printDocDest', 'Ruang Isolasi Karantina Gudang Sentral');
    setPrintText('printDocNotes', (kronologi || '-') + ' · Gudang: ' + laneText);

    document.getElementById('printDocItemsBody').innerHTML = `
        <tr>
            <td style="border:1px solid #000; padding:7px 6px; text-align:center; vertical-align:middle;">1</td>
            <td style="border:1px solid #000; padding:7px 8px; font-weight:700; vertical-align:middle;">${escapeHtml(prodName || '-')}</td>
            <td style="border:1px solid #000; padding:7px 8px; text-align:center; vertical-align:middle;">${escapeHtml(laneText)}</td>
            <td style="border:1px solid #000; padding:7px 8px; text-align:right; font-weight:800; vertical-align:middle;">${escapeHtml(qty)} pcs</td>
            <td style="border:1px solid #000; padding:7px 8px; vertical-align:middle;">Exp: ${escapeHtml(expiredDate || '-')} | ${escapeHtml(kronologi || '-')}</td>
        </tr>
    `;
    printOfficialDocument();
}

function printDropInDoc(diId, noDI) {
    setPrintDocLayout('dropin');
    document.getElementById('printDocTitle').innerText = 'BERITA ACARA PENERIMAAN PASOKAN VENDOR (DROP-IN)';
    setPrintText('printDocNumber', noDI);
    setPrintText('printDocDest', 'Gudang Sentral Borobudur');

    fetch('gudang.php?action=ajax_get_dropin_detail&di_id=' + encodeURIComponent(diId))
        .then(res => res.json())
        .then(data => {
            if (!data || !data.status) throw new Error('status');
            setPrintText('printDocDate', data.tanggal);
            setPrintText('printDocOrigin', data.vendor);
            setPrintText('printDocDriver', data.vendor);
            setPrintText('printDocNotes', data.keterangan);
            if (data.petugas && data.petugas !== '-') {
                setPrintText('printDocOfficer', data.petugas);
                setPrintText('printSignOfficer', data.petugas);
            }

            const items = Array.isArray(data.items) ? data.items : [];
            let html = '';
            items.forEach((it, idx) => {
                html += `<tr>
                    <td style="border:1px solid #000; padding:7px 6px; text-align:center; vertical-align:middle;">${idx + 1}</td>
                    <td style="border:1px solid #000; padding:7px 8px; font-weight:700; vertical-align:middle;">${escapeHtml(it.nama_produk)}</td>
                    <td style="border:1px solid #000; padding:7px 8px; text-align:center; vertical-align:middle;">${escapeHtml(it.satuan || '-')}</td>
                    <td style="border:1px solid #000; padding:7px 8px; text-align:right; font-weight:800; vertical-align:middle;">${escapeHtml(it.jumlah)} pcs</td>
                    <td style="border:1px solid #000; padding:7px 8px; vertical-align:middle;">Batch: ${escapeHtml(it.batch_code || '-')} (Exp: ${escapeHtml(it.tanggal_exp || '-')})</td>
                </tr>`;
            });
            if (!html) html = '<tr><td colspan="5" style="border:1px solid #000; padding:12px; text-align:center;">Tidak ada item pada dokumen drop-in ini.</td></tr>';
            document.getElementById('printDocItemsBody').innerHTML = html;
            printOfficialDocument();
        })
        .catch(() => printFetchFailed('drop-in'));
}

function printOpnameDoc(soId, noSO) {
    setPrintDocLayout('opname');
    document.getElementById('printDocTitle').innerText = 'BERITA ACARA REKONSILIASI STOCK OPNAME DUAL-TRACK';
    setPrintText('printDocNumber', noSO);

    fetch('gudang.php?action=ajax_get_opname_detail&so_id=' + encodeURIComponent(soId))
        .then(res => res.json())
        .then(data => {
            if (!data || !data.status) throw new Error('status');
            setPrintText('printDocDate', data.tanggal);
            setPrintText('printDocOrigin', data.lokasi);
            setPrintText('printDocDest', 'Audit Persediaan TWB');
            setPrintText('printDocDriver', data.auditor);
            setPrintText('printDocNotes', data.notes);
            if (data.auditor && data.auditor !== '-') setPrintText('printSignReceiver', data.auditor);

            const items = Array.isArray(data.items) ? data.items : [];
            let html = '';
                items.forEach((it, idx) => {
                    const cPhys = parseInt(it.physical_qty_cash || 0);
                    const cSys  = parseInt(it.system_qty_cash || 0);
                    const cDiff = parseInt(it.difference_qty_cash || 0);
                    const cDiffStr = (cDiff > 0) ? `+${cDiff}` : `${cDiff}`;

                    const qPhys = parseInt(it.physical_qty_qris || 0);
                    const qSys  = parseInt(it.system_qty_qris || 0);
                    const qDiff = parseInt(it.difference_qty_qris || 0);
                    const qDiffStr = (qDiff > 0) ? `+${qDiff}` : `${qDiff}`;

                    const totDiff = parseInt(it.difference_qty || 0);
                    const totDiffStr = (totDiff > 0) ? `+${totDiff}` : `${totDiff}`;

                    html += `<tr>
                        <td style="border:1px solid #000; padding:7px 6px; text-align:center; vertical-align:middle;">${idx + 1}</td>
                        <td style="border:1px solid #000; padding:7px 8px; font-weight:700; vertical-align:middle;">${escapeHtml(it.nama_produk)}</td>
                        <td style="border:1px solid #000; padding:7px 8px; text-align:center; vertical-align:middle;">
                            Fisik: <strong>${cPhys}</strong> (Sist: ${cSys}, Sel: <strong>${cDiffStr}</strong>)
                        </td>
                        <td style="border:1px solid #000; padding:7px 8px; text-align:center; vertical-align:middle;">
                            Fisik: <strong>${qPhys}</strong> (Sist: ${qSys}, Sel: <strong>${qDiffStr}</strong>)
                        </td>
                        <td style="border:1px solid #000; padding:7px 8px; vertical-align:middle;">${escapeHtml(it.reason || (totDiff === 0 ? 'Sesuai Klop (0)' : `Selisih Total: ${totDiffStr} pcs`))}</td>
                    </tr>`;
                });
                if (!html) html = '<tr><td colspan="5" style="border:1px solid #000; padding:12px; text-align:center;">Tidak ada item pada dokumen opname ini.</td></tr>';
                document.getElementById('printDocItemsBody').innerHTML = html;
                printOfficialDocument();
        })
        .catch(() => printFetchFailed('stock opname'));
}

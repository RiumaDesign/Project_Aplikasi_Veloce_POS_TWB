/**
 * Portal Gudang. Tab Laporan: export Excel, posisi stok, buku mutasi, filter cetak.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// 12. Export Excel Handlers
// Buku mutasi: tautan export dibentuk server dari filter aktif (periode, jenis, produk), lihat tab_mutasi.php
function exportMutasiExcel() {
    const btn = document.getElementById('bmExportBtn');
    window.location.href = (btn && btn.dataset.href) || 'gudang.php?action=export_excel&type=mutasi';
}
function exportReturExcel() {
    // Bawa filter tanggal riwayat yang sedang aktif (ret_periode/ret_dari/ret_sampai) ke file Excel
    const cur = new URLSearchParams(window.location.search);
    const qs = new URLSearchParams({ action: 'export_excel', type: 'retur' });
    ['ret_periode', 'ret_dari', 'ret_sampai'].forEach(k => { if (cur.get(k)) qs.set(k, cur.get(k)); });
    window.location.href = 'gudang.php?' + qs.toString();
}
function exportOpnameExcel() {
    alert('Mengekspor rekonsiliasi opname ke format Excel (.xls)...');
    window.location.href = 'gudang.php?action=export_excel&type=opname';
}

// Tab Laporan > Posisi stok: toggle titik/produk kosong (diingat di localStorage), cari produk, drawer detail sel.
const PS_STORE_KEY = 'gd_posisi_show_empty_v1';
let psLastFocus = null;

function psApplyEmpty(show) {
    const wrap = document.getElementById('psWrap');
    if (!wrap) return;
    wrap.classList.toggle('ps-hide-empty', !show);
    wrap.querySelectorAll('th[data-span-all]').forEach(th => {
        th.colSpan = Math.max(1, parseInt(show ? th.dataset.spanAll : th.dataset.spanMin, 10) || 1);
    });
    const notes = document.getElementById('psHiddenNotes');
    if (notes) notes.hidden = show;
    psFilterRows();
}

function psFilterRows() {
    const wrap = document.getElementById('psWrap');
    const input = document.getElementById('psSearch');
    if (!wrap) return;
    const q = input ? input.value.trim().toLowerCase() : '';
    const hideEmpty = wrap.classList.contains('ps-hide-empty');
    let shown = 0, total = 0;
    wrap.querySelectorAll('#psTable tbody tr[data-search]').forEach(tr => {
        total++;
        const ok = !q || tr.dataset.search.includes(q);
        tr.hidden = !ok;
        if (ok && !(hideEmpty && tr.dataset.empty === '1')) shown++;
    });
    const none = document.getElementById('psNoMatch');
    if (none) none.hidden = !(total > 0 && shown === 0);
}

function psDrawerFocusables() {
    const d = document.getElementById('psDrawer');
    return Array.from(d.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'))
        .filter(el => !el.hidden && el.offsetParent !== null);
}

function psCloseDrawer() {
    const d = document.getElementById('psDrawer');
    if (!d || d.hidden) return;
    d.hidden = true;
    document.getElementById('psDrawerBackdrop').hidden = true;
    document.body.classList.remove('mon-drawer-open');
    if (psLastFocus && document.contains(psLastFocus)) psLastFocus.focus();
}

function psRenderDetail(x) {
    const lvlLabel = { habis: 'Habis', kritis: 'Kritis', menipis: 'Menipis', aman: 'Aman' };
    const lvlChip = x.level === 'kritis' ? 'menipis' : x.level;
    document.getElementById('psDrawerCode').textContent = x.loc.code + ' · ' + x.loc.name;
    document.getElementById('psDrawerTitle').textContent = x.product.nama;
    document.getElementById('psDrawerTags').innerHTML =
        `<span class="mon-ichip is-${escapeHtml(lvlChip)}">${escapeHtml(lvlLabel[x.level] || '')}</span>`
        + `<span class="badge badge-gray">${escapeHtml(x.loc.type)}</span>`;
    let html = '<div class="mon-dstats">'
        + `<div><span>Stok di titik</span><strong class="mon-txt-${escapeHtml(lvlChip)}">${monNum(x.qty)} pcs</strong>`
        + ((x.dmg > 0 || x.exp > 0) ? `<small>Rusak ${monNum(x.dmg)}, expired ${monNum(x.exp)}</small>` : '') + '</div>'
        + `<div><span>Terjual 7 hari</span><strong>${monNum(x.sold7)} pcs</strong></div>`
        + `<div><span>DO terakhir</span><strong>${x.last_do ? escapeHtml(monDate(x.last_do.date)) : 'Belum ada'}</strong>`
        + (x.last_do ? `<small>${escapeHtml(x.last_do.no)} · ${monNum(x.last_do.qty)} pcs</small>` : '') + '</div>'
        + '</div>';
    html += `<p class="mon-note">Batas menipis ${monNum(x.thresholds.menipis)} pcs, kritis ${monNum(x.thresholds.kritis)} pcs (Pengaturan).</p>`;
    if (!x.lines.length) {
        html += '<div class="mon-empty"><p>Belum ada DO tercatat untuk produk ini di titik ini.</p></div>';
    } else {
        const today = new Date(); today.setHours(0, 0, 0, 0);
        html += '<table class="mon-dtable"><caption class="mon-sr">Kiriman DO terakhir</caption><thead><tr>'
            + '<th scope="col">Tanggal DO</th><th scope="col">No. DO</th><th scope="col">Qty</th><th scope="col">Kode lot</th><th scope="col">Tanggal expired</th></tr></thead><tbody>';
        x.lines.forEach(l => {
            let exp = '<span class="mon-muted">-</span>';
            if (l.exp) {
                const d = new Date(l.exp + 'T00:00:00');
                const days = Math.round((d - today) / 86400000);
                const cls = days < 0 ? 'mon-txt-habis' : (days <= 30 ? 'mon-txt-menipis' : '');
                exp = `<span class="${cls}">${escapeHtml(monDate(l.exp))}</span><small>${days < 0 ? 'sudah lewat' : escapeHtml(days + ' hari lagi')}</small>`;
            }
            html += '<tr>'
                + `<th scope="row" data-label="Tanggal DO">${escapeHtml(monDate(l.date))}</th>`
                + `<td data-label="No. DO"><span>${escapeHtml(l.do)}</span><small>${escapeHtml(l.jalur)}</small></td>`
                + `<td data-label="Qty"><strong>${monNum(l.qty)}</strong></td>`
                + `<td data-label="Kode lot">${l.lot ? escapeHtml(l.lot) : '<span class="mon-muted">-</span>'}</td>`
                + `<td data-label="Tanggal expired">${exp}</td>`
                + '</tr>';
        });
        html += '</tbody></table><p class="mon-note">Menampilkan sampai 15 baris kiriman terakhir. Satu DO bisa berisi beberapa lot.</p>';
    }
    document.getElementById('psDrawerBody').innerHTML = html;
}

function psOpenDrawer(btn) {
    const d = document.getElementById('psDrawer');
    if (!d) return;
    psLastFocus = btn;
    document.getElementById('psDrawerCode').textContent = '';
    document.getElementById('psDrawerTitle').textContent = 'Detail stok';
    document.getElementById('psDrawerTags').innerHTML = '';
    document.getElementById('psDrawerBody').innerHTML = '<p class="mon-note">Memuat detail...</p>';
    document.getElementById('psDrawerBackdrop').hidden = false;
    d.hidden = false;
    document.body.classList.add('mon-drawer-open');
    document.getElementById('psDrawerClose').focus();
    const qs = new URLSearchParams({ action: 'ajax_get_posisi_detail', loc: btn.dataset.loc, pid: btn.dataset.pid });
    fetch('gudang.php?' + qs.toString(), { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(res => {
            if (d.hidden) return;
            if (!res || !res.status) throw new Error((res && res.message) || 'Data tidak ditemukan.');
            psRenderDetail(res.data);
        })
        .catch(err => {
            document.getElementById('psDrawerBody').innerHTML = '<p class="mon-note mon-txt-habis">Gagal memuat detail: ' + escapeHtml(err.message || err) + '</p>';
        });
}

function psInit() {
    const wrap = document.getElementById('psWrap');
    if (!wrap) return;
    const toggle = document.getElementById('psShowEmpty');
    let show = false;
    try { show = localStorage.getItem(PS_STORE_KEY) === '1'; } catch (e) { /* penyimpanan browser tidak tersedia */ }
    if (toggle) {
        toggle.checked = show;
        toggle.addEventListener('change', () => {
            try { localStorage.setItem(PS_STORE_KEY, toggle.checked ? '1' : '0'); } catch (e) { /* abaikan */ }
            psApplyEmpty(toggle.checked);
        });
    }
    psApplyEmpty(show);
    const search = document.getElementById('psSearch');
    if (search) {
        search.addEventListener('input', psFilterRows);
        // Enter di kolom cari tidak mengirim form filter
        search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    }

    wrap.addEventListener('click', e => {
        const btn = e.target.closest('.ps-cell');
        if (btn) psOpenDrawer(btn);
    });
    const d = document.getElementById('psDrawer');
    document.getElementById('psDrawerClose').addEventListener('click', psCloseDrawer);
    document.getElementById('psDrawerBackdrop').addEventListener('click', psCloseDrawer);
    d.addEventListener('click', e => { if (e.target.closest('[data-ps-close]')) psCloseDrawer(); });
    d.addEventListener('keydown', e => {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); psCloseDrawer(); return; }
        if (e.key !== 'Tab') return;
        const f = psDrawerFocusables();
        if (!f.length) { e.preventDefault(); return; }
        const first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });
}
document.addEventListener('DOMContentLoaded', psInit);

// Tab Laporan > Buku mutasi: ganti produk langsung menampilkan hasil
document.addEventListener('DOMContentLoaded', () => {
    const sel = document.getElementById('bmProdSelect');
    if (sel && sel.form) sel.addEventListener('change', () => sel.form.submit());
});

/* ====================================================================================
   STANDAR FILTER CETAK PDF LAPORAN GUDANG & MATRIKS STOK SILANG
   ==================================================================================== */
function openModalFilterCetak(presetType) {
    if (presetType) {
        const sel = document.getElementById('print_jenis_laporan');
        if (sel) {
            sel.value = presetType;
            handleJenisLaporanChange(presetType);
        }
    }
    openModal('modal-filter-cetak-laporan');
}

function handleJenisLaporanChange(jenis) {
    const radioLandscape = document.getElementById('format_landscape');
    const radioPortrait  = document.getElementById('format_portrait');
    if (jenis === 'matriks_stok') {
        if (radioLandscape) radioLandscape.checked = true;
    } else {
        if (radioPortrait) radioPortrait.checked = true;
    }
}

function applyPrintDatePreset(preset) {
    const now = new Date();
    const formatYmd = (d) => {
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    };

    let start = new Date();
    let end = new Date();

    if (preset === 'today') {
        start = new Date();
        end = new Date();
    } else if (preset === '7days') {
        start = new Date();
        start.setDate(now.getDate() - 6);
        end = new Date();
    } else if (preset === '30days') {
        start = new Date();
        start.setDate(now.getDate() - 29);
        end = new Date();
    } else if (preset === 'thismonth') {
        start = new Date(now.getFullYear(), now.getMonth(), 1);
        end = new Date();
    }

    const elStart = document.getElementById('print_tgl_mulai');
    const elEnd   = document.getElementById('print_tgl_selesai');
    if (elStart) elStart.value = formatYmd(start);
    if (elEnd)   elEnd.value   = formatYmd(end);
}

function togglePrintAllHours(checked) {
    const container = document.getElementById('print_time_inputs_container');
    const startInp  = document.getElementById('print_jam_mulai');
    const endInp    = document.getElementById('print_jam_selesai');
    if (container) {
        if (checked) {
            container.style.opacity = '0.55';
            container.style.pointerEvents = 'none';
            if (startInp) startInp.value = '00:00';
            if (endInp)   endInp.value   = '23:59';
        } else {
            container.style.opacity = '1';
            container.style.pointerEvents = 'auto';
        }
    }
}

let currentLaporanDocFormat = 'landscape';

function handleCetakLaporanSubmit(e) {
    if (e && e.preventDefault) e.preventDefault();
    executePrintDirectlyFromFilter();
}

function fetchLaporanRenderData(onSuccess, onComplete) {
    const jenisLaporan = document.getElementById('print_jenis_laporan')?.value || 'matriks_stok';
    const tglMulai     = document.getElementById('print_tgl_mulai')?.value || '';
    const tglSelesai   = document.getElementById('print_tgl_selesai')?.value || '';
    const isAllHours   = document.getElementById('print_all_hours')?.checked ? '1' : '0';
    const jamMulai     = document.getElementById('print_jam_mulai')?.value || '00:00';
    const jamSelesai   = document.getElementById('print_jam_selesai')?.value || '23:59';
    const lokasiId     = document.getElementById('print_lokasi_id')?.value || 'all';
    const vendorId     = document.getElementById('print_vendor_id')?.value || 'all';
    const productId    = document.getElementById('print_product_id')?.value || '0';
    const stockType    = document.getElementById('print_stock_type')?.value || 'all';
    const petugas      = document.getElementById('print_petugas')?.value || 'all';
    const statusTrx    = document.getElementById('print_status_transaksi')?.value || 'all';
    
    let formatDokumen = 'landscape';
    const rPortrait = document.getElementById('format_portrait');
    if (rPortrait && rPortrait.checked) {
        formatDokumen = 'portrait';
    }
    currentLaporanDocFormat = formatDokumen;

    const params = new URLSearchParams({
        action: 'ajax_get_laporan_data',
        jenis_laporan: jenisLaporan,
        tgl_mulai: tglMulai,
        tgl_selesai: tglSelesai,
        all_hours: isAllHours,
        jam_mulai: jamMulai,
        jam_selesai: jamSelesai,
        lokasi_id: lokasiId,
        vendor_id: vendorId,
        product_id: productId,
        stock_type: stockType,
        petugas: petugas,
        status_transaksi: statusTrx,
        format_dokumen: formatDokumen
    });

    fetch('gudang.php?' + params.toString())
        .then(res => {
            if (!res.ok) throw new Error('Gagal mengambil data laporan dari server.');
            return res.json();
        })
        .then(data => {
            if (!data.status) {
                alert('Gagal menghasilkan dokumen laporan: ' + (data.message || 'Terjadi kesalahan'));
                return;
            }

            // 1. Update Metadata Bar & KOP
            const meta = data.metadata || {};
            if (document.getElementById('printLaporanDocNo')) document.getElementById('printLaporanDocNo').innerText = meta.doc_no || '-';
            if (document.getElementById('printLaporanTglCetak')) document.getElementById('printLaporanTglCetak').innerText = meta.tanggal_cetak || '-';
            if (document.getElementById('printLaporanTitle')) document.getElementById('printLaporanTitle').innerText = data.title || 'LAPORAN DISTRIBUSI LOGISTIK';
            if (document.getElementById('previewModalHeaderTitle')) document.getElementById('previewModalHeaderTitle').innerText = 'Pratinjau: ' + (data.title || 'Laporan');
            
            // Subtitle
            let subtitle = 'Kawasan Terpadu Candi Borobudur · Unit Logistik & Distribusi';
            if (jenisLaporan === 'matriks_stok') {
                subtitle = 'Matriks Sebaran Stok Silang Komprehensif Gudang Sentral, ' + GUDANG.outletCount + ' Outlet & ' + GUDANG.vmCount + ' Vending Machine';
            } else if (jenisLaporan === 'posisi_stok') {
                subtitle = 'Rekapitulasi Saldo Posisi Fisik Stok Tersedia per Kategori Titik Distribusi';
            } else if (jenisLaporan === 'mutasi_stok') {
                subtitle = 'Buku Besar Logistik Inbound Pasokan Vendor, Pengiriman DO & Berita Acara Konsumsi/Retur';
            } else if (jenisLaporan === 'audit_trail') {
                subtitle = 'Audit Trail & Rekam Jejak Aktivitas Operasional Multi-User Sistem Terpadu';
            }
            if (document.getElementById('printLaporanSubtitle')) document.getElementById('printLaporanSubtitle').innerText = subtitle;

            // Chips Metadata
            if (document.getElementById('metaPeriode'))   document.getElementById('metaPeriode').innerText   = meta.periode || '-';
            if (document.getElementById('metaJam'))       document.getElementById('metaJam').innerText       = meta.jam || '24 Jam Penuh';
            if (document.getElementById('metaLokasi'))    document.getElementById('metaLokasi').innerText    = meta.lokasi || '-';
            if (document.getElementById('metaVendor'))    document.getElementById('metaVendor').innerText    = meta.vendor || '-';
            if (document.getElementById('metaProduk'))    document.getElementById('metaProduk').innerText    = meta.produk || '-';
            if (document.getElementById('metaJenisStok')) document.getElementById('metaJenisStok').innerText = meta.jenis_stok || '-';
            if (document.getElementById('metaPetugas'))   document.getElementById('metaPetugas').innerText   = meta.petugas || '-';
            if (document.getElementById('metaStatus'))    document.getElementById('metaStatus').innerText    = meta.status_trx || '-';

            // 2. Inject Konten Tabel
            const tableContainer = document.getElementById('printLaporanTableContent');
            if (tableContainer) {
                tableContainer.innerHTML = data.html || '<p style="text-align:center;">Data kosong.</p>';
            }

            if (typeof onSuccess === 'function') onSuccess(data);
        })
        .catch(err => {
            alert('Terjadi kesalahan saat memproses laporan: ' + err.message);
        })
        .finally(() => {
            if (typeof onComplete === 'function') onComplete();
        });
}

function previewLaporanPdf() {
    const btn = document.getElementById('btnPreviewLaporanModal');
    const origText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Menyiapkan Pratinjau...';
    }

    fetchLaporanRenderData(
        function(data) {
            closeModal('modal-filter-cetak-laporan');
            openModal('modal-preview-pdf-laporan');
        },
        function() {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origText;
            }
        }
    );
}

function backToFilterModal() {
    closeModal('modal-preview-pdf-laporan');
    openModal('modal-filter-cetak-laporan');
}

function executePrintDirectlyFromFilter() {
    const btn = document.getElementById('btnExecutePrintLaporan');
    const origText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Memproses Cetak...';
    }

    fetchLaporanRenderData(
        function(data) {
            closeModal('modal-filter-cetak-laporan');
            openModal('modal-preview-pdf-laporan');
            setTimeout(() => {
                triggerDirectPrintPdf();
            }, 300);
        },
        function() {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origText;
            }
        }
    );
}

function triggerDirectPrintPdf() {
    const canvas = document.getElementById('printLaporanDocumentCanvas');
    if (!canvas) {
        window.print();
        return;
    }

    const htmlContent = canvas.innerHTML;
    const format = currentLaporanDocFormat || 'landscape';

    // Menggunakan iframe tersembunyi yang 100% andal di Chrome tanpa terblokir pop-up
    let printFrame = document.getElementById('laporanPrintHiddenIframe');
    if (!printFrame) {
        printFrame = document.createElement('iframe');
        printFrame.id = 'laporanPrintHiddenIframe';
        printFrame.style.position = 'fixed';
        printFrame.style.right = '0';
        printFrame.style.bottom = '0';
        printFrame.style.width = '0';
        printFrame.style.height = '0';
        printFrame.style.border = '0';
        document.body.appendChild(printFrame);
    }

    const frameDoc = printFrame.contentWindow.document;
    frameDoc.open();
    frameDoc.write(`
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="utf-8">
            <title>Laporan Gudang - PT Taman Wisata Borobudur</title>
            <style>
                @page {
                    size: ${format};
                    margin: 8mm;
                }
                * { box-sizing: border-box; }
                body {
                    margin: 0;
                    padding: 8px 12px;
                    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                    background: #ffffff !important;
                    color: #0f172a !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }
                table {
                    border-collapse: collapse;
                    width: 100%;
                }
                th, td {
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }
                .print-table th, .print-table td {
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }
            </style>
        </head>
        <body>
            <div style="background:#fff; color:#0f172a; width:100%;">
                ${htmlContent}
            </div>
        </body>
        </html>
    `);
    frameDoc.close();

    setTimeout(() => {
        try {
            printFrame.contentWindow.focus();
            printFrame.contentWindow.print();
        } catch (err) {
            console.error('Gagal mencetak lewat iframe, mencoba window.print():', err);
            window.print();
        }
    }, 250);
}

function openPrintInNewTab() {
    const canvas = document.getElementById('printLaporanDocumentCanvas');
    if (!canvas) return;

    const htmlContent = canvas.innerHTML;
    const format = currentLaporanDocFormat || 'landscape';
    const newWin = window.open('', '_blank');
    if (!newWin) {
        alert('Pop-up browser terblokir. Silakan izinkan pop-up untuk situs ini atau gunakan tombol "Cetak / Simpan ke PDF".');
        return;
    }

    newWin.document.open();
    newWin.document.write(`
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="utf-8">
            <title>Laporan Resmi PT TWC Borobudur</title>
            <style>
                @page {
                    size: ${format};
                    margin: 8mm;
                }
                * { box-sizing: border-box; }
                body {
                    margin: 20px auto;
                    max-width: 1080px;
                    padding: 20px;
                    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                    background: #fff;
                    color: #0f172a;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }
                table { border-collapse: collapse; width: 100%; }
                th, td { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            </style>
        </head>
        <body>
            ${htmlContent}
            <script>
                window.onload = function() {
                    setTimeout(function() {
                        window.focus();
                        window.print();
                    }, 350);
                };
            <\/script>
        </body>
        </html>
    `);
    newWin.document.close();
}

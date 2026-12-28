/**
 * Portal Gudang. Tab Stok: stok fisik gudang.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// 3. Tab 1: Stok Fisik Gudang
function switchStokView(viewType) {
    const ringkasanDesktop = document.getElementById('viewStokRingkasan');
    const ringkasanMobile  = document.getElementById('viewStokMobile');
    const batchView        = document.getElementById('viewStokBatch');
    const btnRingkasan     = document.getElementById('btnViewRingkasan');
    const btnBatch         = document.getElementById('btnViewBatch');

    if (viewType === 'ringkasan') {
        if (window.innerWidth > 640) {
            if (ringkasanDesktop) ringkasanDesktop.style.display = 'block';
            if (ringkasanMobile) ringkasanMobile.style.display = 'none';
        } else {
            if (ringkasanDesktop) ringkasanDesktop.style.display = 'none';
            if (ringkasanMobile) ringkasanMobile.style.display = 'block';
        }
        if (batchView) batchView.style.display = 'none';
        btnRingkasan.className = 'btn btn-sm btn-primary';
        btnBatch.className     = 'btn btn-sm btn-outline';
    } else {
        if (ringkasanDesktop) ringkasanDesktop.style.display = 'none';
        if (ringkasanMobile) ringkasanMobile.style.display = 'none';
        if (batchView) batchView.style.display = 'block';
        btnRingkasan.className = 'btn btn-sm btn-outline';
        btnBatch.className     = 'btn btn-sm btn-primary';
    }
}

function filterStokTable() {
    const q = document.getElementById('searchStokInput').value.toLowerCase();
    const rows = document.querySelectorAll('.stok-row');
    rows.forEach(r => {
        const name = r.getAttribute('data-name') || '';
        const vendor = r.getAttribute('data-vendor') || '';
        if (name.includes(q) || vendor.includes(q)) {
            r.style.display = '';
        } else {
            r.style.display = 'none';
        }
    });
}

function openBatchModal(prodId, prodName) {
    document.getElementById('batchModalProdName').innerText = prodName;
    const content = document.getElementById('batchModalContent');
    content.innerHTML = '<div style="text-align:center; padding:20px; color:var(--text-muted);">Memuat data lot FEFO...</div>';
    openModal('modal-batch-detail-gudang');

    // Fetch batches via async call
    fetch('gudang.php?action=ajax_get_batches&prod_id=' + prodId)
        .then(res => res.json())
        .then(data => {
            if (!data.status || data.batches.length === 0) {
                content.innerHTML = '<div style="text-align:center; padding:20px; color:var(--text-muted);">Tidak ada lot aktif untuk produk ini.</div>';
                return;
            }
            let html = '<div class="table-responsive"><table class="data-table"><thead><tr><th>Kode lot</th><th>Gudang</th><th>Tanggal masuk</th><th>Tanggal expired</th><th>Sisa hari</th><th style="text-align:right;">Stok</th></tr></thead><tbody>';
            data.batches.forEach(b => {
                const sBadge = (b.sumber_stok === 'TUNAI') ? '<span class="badge badge-green">Gudang Reguler</span>' : '<span class="badge badge-purple">Gudang QRIS</span>';
                html += `<tr>
                    <td style="font-family:var(--font-mono); font-weight:700;">${escapeHtml(b.batch_code)}</td>
                    <td>${sBadge}</td>
                    <td style="font-family:var(--font-mono);">${escapeHtml(b.tanggal_masuk)}</td>
                    <td style="font-family:var(--font-mono); font-weight:700;">${escapeHtml(b.tanggal_exp)}</td>
                    <td>${escapeHtml(b.sisa_hari)} hari</td>
                    <td style="text-align:right; font-family:var(--font-mono); font-weight:800;">${escapeHtml(b.qty_tersedia)} pcs</td>
                </tr>`;
            });
            html += '</tbody></table></div>';
            content.innerHTML = html;
        })
        .catch(err => {
            content.innerHTML = '<div style="text-align:center; padding:20px; color:var(--accent-rose);">Gagal memuat lot: ' + escapeHtml(err) + '</div>';
        });
}

// Setelah koreksi tanggal kedaluwarsa (?view=batch) langsung tampilkan daftar lot
document.addEventListener('DOMContentLoaded', function () {
    if (new URLSearchParams(window.location.search).get('view') === 'batch' && document.getElementById('viewStokBatch')) {
        switchStokView('batch');
    }
});

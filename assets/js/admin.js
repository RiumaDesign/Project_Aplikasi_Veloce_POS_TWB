/**
 * ADMIN PORTAL — JAVASCRIPT
 * Veloce POS | PT Taman Wisata Borobudur
 */

'use strict';

// ── Modal Utilities ──────────────────────────────
function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
}

// Close modal on overlay click
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal-overlay')) {
        e.target.classList.remove('open');
    }
});

// Close modal, notification drawer, and mobile sidebar on ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay.open').forEach(m => m.classList.remove('open'));
        const nd = document.getElementById('notif-drawer');
        if (nd && nd.classList.contains('open')) toggleNotifDrawer();
        const sb = document.getElementById('sidebar');
        if (sb && sb.classList.contains('open')) setMobileSidebar(false);
    }
});

// ── Toast Notifications ──────────────────────────
function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.setAttribute('role', 'status');
        container.setAttribute('aria-live', 'polite');
        document.body.appendChild(container);
    }

    const svgs = {
        success: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>',
        danger:  '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>',
        warn:    '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>',
        info:    '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>'
    };
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.innerHTML = `<span style="display:inline-flex;align-items:center;flex-shrink:0;">${svgs[type] || svgs.info}</span><span class="toast-msg"></span>`;
    toast.querySelector('.toast-msg').textContent = message;
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(20px)';
        toast.style.transition = 'all .3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 3500);
}

// ── Notification Drawer ──────────────────────────
function toggleNotifDrawer() {
    const drawer   = document.getElementById('notif-drawer');
    const backdrop = document.getElementById('notif-backdrop');
    if (!drawer) return;
    const isOpen = drawer.classList.toggle('open');
    if (backdrop) backdrop.style.display = isOpen ? 'block' : 'none';
    document.getElementById('btn-notif')?.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
}

// ── POST helper: selalu mengembalikan {success, message}, tidak pernah melempar ──
async function adminPost(params) {
    try {
        const r = await fetch('admin.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json'},
            body: new URLSearchParams(params).toString()
        });
        let res = null;
        try { res = await r.json(); } catch (e) { res = null; }
        if (!res || typeof res !== 'object') {
            return { success: false, message: r.ok ? 'Respons server tidak dapat dibaca.' : `Permintaan gagal (HTTP ${r.status}).` };
        }
        if (!r.ok && res.success !== false) res.success = false;
        if (!res.message) res.message = res.success ? 'Berhasil.' : `Permintaan gagal (HTTP ${r.status}).`;
        return res;
    } catch (e) {
        return { success: false, message: 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.' };
    }
}
window.adminPost = adminPost;

async function markAllRead(btn) {
    if (btn) btn.disabled = true;
    const res = await adminPost({ action: 'mark_notif_read' });
    if (btn) btn.disabled = false;
    if (!res.success) {
        showToast(res.message, 'danger');
        return;
    }
    // Remove unread styling
    document.querySelectorAll('.notif-item.unread').forEach(el => el.classList.remove('unread'));
    const badge = document.querySelector('.notif-badge');
    if (badge) badge.remove();
    const navBadge = document.querySelector('.nav-badge');
    if (navBadge) navBadge.remove();
}

// ── Logout ────────────────────────────────────────
// Tombol keluar di sidebar dan menu profil men-submit form POST #admin-logout-form
// (csrf_token + panel=admin) ke logout.php, setelah dikonfirmasi.
(function() {
    const form = document.getElementById('admin-logout-form');
    if (!form) return;
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        customConfirm('Yakin ingin keluar dari portal administrator?', { title: 'Konfirmasi Keluar', type: 'warning', okText: 'Ya, Keluar' }).then(function(ok) {
            if (ok) HTMLFormElement.prototype.submit.call(form);
        });
    });
})();

// ── Table Sort (klik atau Enter/Spasi pada tombol header) ──
// Indikator arah urut hanya visual (aria-hidden); status urut dibaca lewat aria-sort.
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('table.data-table thead tr').forEach(function(headRow) {
        [...headRow.cells].forEach(function(th, idx) {
            const label = (th.textContent || '').trim();
            if (!label || th.colSpan > 1) return;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'th-sort-btn';
            btn.title = 'Urutkan berdasarkan ' + label;
            while (th.firstChild) btn.appendChild(th.firstChild);
            const indicator = document.createElement('span');
            indicator.className = 'sort-indicator';
            indicator.setAttribute('aria-hidden', 'true');
            btn.appendChild(indicator);
            th.appendChild(btn);
            th.setAttribute('aria-sort', 'none');
            th._sortDir = 1;

            btn.addEventListener('click', function() {
                const table = th.closest('table');
                const tbody = table.querySelector('tbody');
                if (!tbody) return;
                const rows  = [...tbody.querySelectorAll('tr')];

                rows.sort(function(a, b) {
                    const aText = (a.cells[idx]?.innerText || '').trim();
                    const bText = (b.cells[idx]?.innerText || '').trim();
                    const aNum  = parseFloat(aText.replace(/[^0-9.-]/g, ''));
                    const bNum  = parseFloat(bText.replace(/[^0-9.-]/g, ''));
                    if (!isNaN(aNum) && !isNaN(bNum)) return (aNum - bNum) * th._sortDir;
                    return aText.localeCompare(bText, 'id') * th._sortDir;
                });

                rows.forEach(r => tbody.appendChild(r));
                const ascending = th._sortDir === 1;
                th._sortDir *= -1;

                table.querySelectorAll('thead th').forEach(h => {
                    if (h.hasAttribute('aria-sort')) h.setAttribute('aria-sort', 'none');
                    const ind = h.querySelector('.sort-indicator');
                    if (ind) ind.textContent = '';
                });
                th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
                indicator.textContent = ascending ? '▲' : '▼';
            });
        });
    });
});

// Teks sel untuk ekspor: tanpa indikator urut
function exportCellText(cell) {
    const clone = cell.cloneNode(true);
    clone.querySelectorAll('.sort-indicator').forEach(el => el.remove());
    return (clone.innerText || clone.textContent || '').replace(/[▲▼]/g, '').replace(/\s+/g, ' ').trim();
}

// ── CSV Export Helper ─────────────────────────────
if (typeof exportCSV === 'undefined') {
    window.exportCSV = function(tableId, filename) {
        const table = document.getElementById(tableId);
        if (!table) return;
        let csv = [];
        for (const row of table.querySelectorAll('tr')) {
            const cells = [...row.querySelectorAll('th,td')].map(c => '"' + exportCellText(c).replace(/"/g, '""') + '"');
            csv.push(cells.join(','));
        }
        const blob = new Blob(['\uFEFF' + csv.join('\n')], {type: 'text/csv;charset=utf-8'});
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename + '_' + new Date().toISOString().slice(0, 10) + '.csv';
        link.click();
    };
}

// ── Professional PDF Export Helper ─────────────────
if (typeof exportPDF === 'undefined') {
    window.exportPDF = async function(tableId, filename, titleOverride) {
        const table = document.getElementById(tableId);
        if (!table) return;

        const ensurePdfLibs = () => {
            if (window.jspdf && (window.jspdf.jsPDF || window.jsPDF)) return Promise.resolve();
            const loadScript = (src) => new Promise((resolve) => {
                const existing = document.querySelector(`script[src="${src}"]`);
                if (existing && existing.dataset.loaded === 'true') {
                    resolve();
                    return;
                }
                if (existing) {
                    existing.addEventListener('load', () => {
                        existing.dataset.loaded = 'true';
                        resolve();
                    }, { once: true });
                    return;
                }
                const script = document.createElement('script');
                script.src = src;
                script.onload = () => {
                    script.dataset.loaded = 'true';
                    resolve();
                };
                script.onerror = resolve;
                document.head.appendChild(script);
            });
            return loadScript('https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js')
                .then(() => loadScript('https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js'));
        };

        await ensurePdfLibs();

        if (!window.jspdf || !(window.jspdf.jsPDF || window.jsPDF)) {
            console.warn('jsPDF library not available.');
            return;
        }

        const { jsPDF } = window.jspdf;
        const rows = [...table.querySelectorAll('tr')];
        const headCells = [...rows[0].querySelectorAll('th')].map(exportCellText);
        const bodyRows = rows.slice(1).map(row => [...row.querySelectorAll('td,th')].map(exportCellText));
        const columnCount = Math.max(headCells.length, 1);
        const orientation = columnCount > 6 ? 'landscape' : 'portrait';
        const doc = new jsPDF({ orientation, unit: 'mm', format: 'a4' });
        const reportTitle = titleOverride || document.querySelector('.page-header h1')?.innerText?.trim() || 'Laporan Data';
        const generatedDate = new Date();
        const printedAt = 'Dicetak: ' + generatedDate.toLocaleString('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        }) + ' WIB';

        if (!headCells.length) return;

        const pageWidth = doc.internal.pageSize.getWidth();
        const pageHeight = doc.internal.pageSize.getHeight();

        doc.setFillColor(245, 245, 245);
        doc.rect(0, 0, pageWidth, 26, 'F');
        doc.setDrawColor(17, 17, 17);
        doc.line(10, 25.5, pageWidth - 10, 25.5);

        doc.setTextColor(17, 17, 17);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(18);
        doc.text(reportTitle, 10, 15);

        doc.setTextColor(51, 51, 51);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(10);
        doc.text(window.VELOCE_COMPANY || 'PT Taman Wisata Borobudur', 10, 21);
        doc.text(printedAt, pageWidth - 10, 21, { align: 'right' });

        const docMetaBoxX = pageWidth - 68;
        doc.setFillColor(17, 17, 17);
        doc.roundedRect(docMetaBoxX, 29, 58, 12, 1.7, 1.7, 'F');
        doc.setTextColor(255, 255, 255);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8);
        doc.text('EXECUTIVE REPORT', docMetaBoxX + 5, 36.5);

        doc.autoTable({
            head: [headCells],
            body: bodyRows.length ? bodyRows : [[]],
            startY: 46,
            styles: {
                fontSize: orientation === 'landscape' ? 6.3 : 7.1,
                cellPadding: orientation === 'landscape' ? 2.1 : 2.6,
                overflow: 'linebreak',
                valign: 'middle',
                textColor: [17, 17, 17],
                lineColor: [17, 17, 17],
                lineWidth: 0.18,
                font: 'helvetica'
            },
            headStyles: {
                fillColor: [17, 17, 17],
                textColor: [255, 255, 255],
                fontStyle: 'bold',
                halign: 'center',
                lineWidth: 0.18,
                lineColor: [17, 17, 17],
                fontSize: orientation === 'landscape' ? 6.6 : 7.2
            },
            bodyStyles: {
                fillColor: [255, 255, 255],
                fontSize: orientation === 'landscape' ? 6.2 : 6.9
            },
            alternateRowStyles: {
                fillColor: [245, 245, 245]
            },
            margin: { left: 8, right: 8 },
            theme: 'grid',
            tableWidth: 'wrap',
            didDrawPage: function(data) {
                doc.setFontSize(8);
                doc.setTextColor(100, 116, 139);
                doc.text((window.VELOCE_COMPANY || 'PT Taman Wisata Borobudur'), data.settings.margin.left, pageHeight - 7);
                doc.text(String(doc.internal.getCurrentPageInfo().pageNumber), pageWidth - 10, pageHeight - 7, { align: 'right' });
            }
        });

        doc.save((filename || 'laporan') + '_' + generatedDate.toISOString().slice(0, 10) + '.pdf');
    };
    window.exportPDFTable = window.exportPDF;
}

// ── Confirm delete helper ─────────────────────────
window.confirmDelete = function(message, callback) {
    customConfirm(message || 'Hapus data ini?', { title: 'Hapus Data', type: 'danger', okText: 'Ya, Hapus' }).then(function(ok) {
        if (ok) callback();
    });
};

// ── Collapsible Sidebar Toggle ────────────────────
// Desktop: sidebar diciutkan (body.sidebar-collapsed). Layar <=1024px (sama dengan Portal Gudang): sidebar overlay (.sidebar.open + backdrop).
const mobileSidebarQuery = window.matchMedia('(max-width: 1024px)');

function syncSidebarToggleState() {
    const btn = document.getElementById('btn-toggle-sidebar');
    if (!btn) return;
    const expanded = mobileSidebarQuery.matches
        ? !!document.getElementById('sidebar')?.classList.contains('open')
        : !document.body.classList.contains('sidebar-collapsed');
    btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
}

function setMobileSidebar(open) {
    const sidebar  = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    if (!sidebar) return;
    sidebar.classList.toggle('open', open);
    if (backdrop) backdrop.hidden = !open;
    syncSidebarToggleState();
    if (open) {
        (sidebar.querySelector('.adm-sb-link.active, .adm-sb-sublink.active') || sidebar.querySelector('.adm-sb-link, .adm-sb-trigger'))?.focus();
    } else {
        document.getElementById('btn-toggle-sidebar')?.focus();
    }
}
window.setMobileSidebar = setMobileSidebar;

window.toggleSidebar = function() {
    if (mobileSidebarQuery.matches) {
        setMobileSidebar(!document.getElementById('sidebar')?.classList.contains('open'));
        return;
    }
    document.body.classList.toggle('sidebar-collapsed');
    const isCollapsed = document.body.classList.contains('sidebar-collapsed');
    try {
        localStorage.setItem('veloce_sidebar_collapsed', isCollapsed ? '1' : '0');
    } catch (e) {}
    syncSidebarToggleState();
};

// Restore saved sidebar collapsed state on initialization
(function() {
    try {
        if (localStorage.getItem('veloce_sidebar_collapsed') === '1') {
            document.body.classList.add('sidebar-collapsed');
        }
    } catch (e) {}

    document.getElementById('sidebar-backdrop')?.addEventListener('click', function() {
        setMobileSidebar(false);
    });
    // Saat kembali ke layar lebar, tutup overlay agar tidak tertinggal
    const onViewportChange = function() {
        if (!mobileSidebarQuery.matches) {
            document.getElementById('sidebar')?.classList.remove('open');
            const backdrop = document.getElementById('sidebar-backdrop');
            if (backdrop) backdrop.hidden = true;
        }
        syncSidebarToggleState();
    };
    if (mobileSidebarQuery.addEventListener) mobileSidebarQuery.addEventListener('change', onViewportChange);
    syncSidebarToggleState();
})();

// Keyboard shortcut: Ctrl+B or Cmd+B to toggle sidebar
document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'b') {
        // Prevent toggle if user is typing in an input or textarea
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
        e.preventDefault();
        window.toggleSidebar();
    }
});

// ── Lencana persetujuan: jumlah permintaan yang menunggu, diperbarui tiap 20 detik ──
// Permintaan baru memunculkan pemberitahuan. Di Approval Center halaman dimuat ulang bila tidak ada dialog yang terbuka.
(function () {
    const badges = document.querySelectorAll('[data-approval-badge]');
    if (!badges.length) return;
    let last = parseInt(badges[0].textContent, 10) || 0;
    const baseTitle = document.title;
    function paint(n) {
        badges.forEach(b => { b.textContent = Math.min(n, 99); b.hidden = n === 0; });
        document.title = n > 0 ? `(${n}) ${baseTitle}` : baseTitle;
    }
    paint(last);
    setInterval(async () => {
        if (document.hidden) return;
        try {
            const r = await fetch('admin.php?poll=approval', { headers: { 'Accept': 'application/json' } });
            if (!r.ok || r.redirected) return;
            const d = await r.json();
            const n = d.count || 0;
            if (n > last) showToast(`Permintaan persetujuan baru: ${d.latest}`, 'warn');
            const onPending = document.querySelector('.apr-actions') || (new URLSearchParams(location.search).get('tab') === 'approval' && !new URLSearchParams(location.search).get('status'));
            if (n !== last && onPending && !document.querySelector('.modal-overlay.open')) { location.reload(); return; }
            last = n;
            paint(n);
        } catch (e) { /* jaringan putus: dicoba lagi pada putaran berikutnya */ }
    }, 20000);
})();

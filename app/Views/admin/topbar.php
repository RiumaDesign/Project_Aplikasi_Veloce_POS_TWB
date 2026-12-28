<?php
/**
 * TOPBAR VIEW — VELOCE POS ENTERPRISE
 * PT Taman Wisata Borobudur
 * Clean Corporate Header with Breadcrumb & System Health Bar
 */
$tab_titles = [
    'dashboard'  => ['Dashboard Eksekutif',            'Ikhtisar operasional & KPI real-time'],
    'monitoring' => ['Monitoring Stok Multi-Titik',     'Pantau persediaan Tunai & QRIS di seluruh kawasan'],
    'fefo'       => ['Monitoring Kedaluwarsa & FEFO',   'Rotasi masa simpan lot batch First-Expired First-Out'],
    'retur'      => ['Monitoring retur',    'Dokumen BAST retur dan stok retur di Gudang Sentral (hanya lihat)'],
    'approval'   => ['Approval Center',                 'Persetujuan koreksi stok & otorisasi dokumen'],
    'audit'      => ['Buku Besar Audit Trail',          'Catatan kronologis seluruh aktivitas & mutasi'],
    'anomaly'    => ['Anomali & Sistem Alert',          'Deteksi otomatis deviasi & stok kritis'],
    'laporan'    => ['Laporan',                         'Rekapitulasi penjualan, stok, dan mutasi'],
    'users'      => ['Manajemen Akun & Akses',          'Pengelolaan personil, role RBAC, dan hak akses'],
    'pengaturan' => ['Pengaturan Sistem',               'Identitas perusahaan, keamanan login, dan ambang stok'],
];
[$page_title, $page_subtitle] = $tab_titles[$tab] ?? ['Portal Admin', ''];
?>
<header class="topbar">
    <div style="display: flex; align-items: center; gap: 8px;">
        <button type="button" class="sidebar-toggle-btn" onclick="toggleSidebar()" id="btn-toggle-sidebar" title="Sembunyikan / Tampilkan Navigasi Sidebar (Ctrl+B)" aria-label="Buka atau tutup navigasi" aria-controls="sidebar" aria-expanded="true">
            <?= render_icon('menu', '', 18) ?>
        </button>

        <div class="topbar-breadcrumb">
            <span class="crumb-root">Taman Wisata Borobudur</span>
            <span class="crumb-sep">/</span>
            <span class="page-title"><?= htmlspecialchars($page_title) ?></span>
            <?php if ($tab === 'laporan' && isset($laporan_subtab_labels[$lap_subtab ?? ''])): ?>
            <span class="crumb-sep">/</span>
            <span class="page-title crumb-sub"><?= htmlspecialchars($laporan_subtab_labels[$lap_subtab][0]) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="topbar-actions">
        <!-- Live Clock -->
        <span class="topbar-time" id="topbar-clock">-- WIB</span>

        <!-- Refresh Button -->
        <button type="button" class="topbar-btn" onclick="location.reload()" title="Refresh data halaman" aria-label="Muat ulang data halaman" id="btn-refresh-page">
            <?= render_icon('refresh', 'topbar-svg', 16) ?>
        </button>

        <!-- Notification Drawer Button -->
        <button type="button" class="topbar-btn" onclick="toggleNotifDrawer()" id="btn-notif" title="Notifikasi sistem" aria-label="Notifikasi sistem" aria-controls="notif-drawer" aria-expanded="false">
            <?= render_icon('bell', 'topbar-svg', 16) ?>
            <?php if ($notif_count > 0): ?>
            <span class="notif-badge"><?= min($notif_count, 99) ?></span>
            <?php endif; ?>
        </button>

        <!-- User Profile Quick Dropdown -->
        <div style="position: relative;">
            <button type="button" class="topbar-btn" onclick="toggleProfileMenu()" id="btn-profile" title="Akun saya" aria-haspopup="true" aria-expanded="false" aria-controls="profile-menu" style="padding: 0 10px; gap: 8px;">
                <span style="font-weight: 700; color: var(--brand-primary);"><?= htmlspecialchars(mb_strtoupper(mb_substr($admin_nama, 0, 1))) ?></span>
                <span class="topbar-username" style="font-size: 12px; font-weight: 500; color: var(--text-secondary);"><?= htmlspecialchars($admin_user) ?></span>
                <?= render_icon('chevron-down', '', 12) ?>
            </button>
            <div id="profile-menu" style="display:none; position:absolute; right:0; top:40px; background:#fff; border:1px solid var(--border-default); border-radius:var(--radius-lg); box-shadow:var(--shadow-dropdown); min-width:210px; z-index:400; overflow:hidden;">
                <div style="padding: 12px 16px; border-bottom: 1px solid var(--border-subtle); background: var(--bg-canvas);">
                    <div style="font-size: 13px; font-weight: 600; color: var(--text-primary);"><?= htmlspecialchars($admin_nama) ?></div>
                    <div style="font-size: 11px; color: var(--text-muted); text-transform: capitalize; margin-top: 2px;">
                        <?= htmlspecialchars(str_replace('_',' ',$admin_role)) ?>
                    </div>
                </div>
                <?php if (can('account.manage')): ?>
                <a href="admin.php?tab=users" style="display: flex; align-items: center; gap: 8px; padding: 10px 16px; font-size: 12.5px; color: var(--text-primary); text-decoration: none;" onmouseover="this.style.background='var(--bg-subtle)'" onmouseout="this.style.background=''">
                    <?= render_icon('user', '', 15) ?>
                    <span>Manajemen Akun</span>
                </a>
                <div style="border-top: 1px solid var(--border-subtle);"></div>
                <?php endif; ?>
                <button type="submit" form="admin-logout-form" style="width: 100%; padding: 10px 16px; font-size: 12.5px; color: var(--status-critical); border: none; background: none; cursor: pointer; text-align: left; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.background='var(--status-critical-bg)'" onmouseout="this.style.background=''">
                    <?= render_icon('logout', '', 15) ?>
                    <span>Keluar Sesi</span>
                </button>
            </div>
        </div>
    </div>
</header>

<script>
// Live Tabular Clock
(function() {
    const el = document.getElementById('topbar-clock');
    if (!el) return;
    function tick() {
        const now = new Date();
        const timeStr = now.toLocaleTimeString('id-ID', { hour:'2-digit', minute:'2-digit', second:'2-digit', timeZone:'Asia/Jakarta' });
        el.textContent = `${timeStr} WIB`;
    }
    tick(); setInterval(tick, 1000);
})();

// Profile Menu Toggle
function setProfileMenu(open) {
    const m = document.getElementById('profile-menu');
    const btn = document.getElementById('btn-profile');
    if (!m) return;
    m.style.display = open ? 'block' : 'none';
    if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
}
function toggleProfileMenu() {
    const m = document.getElementById('profile-menu');
    if (m) setProfileMenu(m.style.display === 'none');
}
document.addEventListener('click', function(e) {
    if (!document.getElementById('btn-profile')?.contains(e.target)) {
        setProfileMenu(false);
    }
});
document.addEventListener('keydown', function(e) {
    const m = document.getElementById('profile-menu');
    if (e.key === 'Escape' && m && m.style.display !== 'none') {
        setProfileMenu(false);
        document.getElementById('btn-profile')?.focus();
    }
});
</script>

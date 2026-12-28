<?php
/**
 * Cashier View: Header, Sidebar & Top Navigation Bar
 * Included by cashier.php
 */
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kasir Penjualan | Taman Wisata Borobudur</title>
    <?= brand_favicon() ?>
    <script>
    /* Tema kasir: dipasang sebelum CSS agar tidak berkedip putih. Kunci terpisah dari portal gudang. */
    (function () {
        var KEY = 'twb_kasir_theme';
        var root = document.documentElement;
        var saved = null;
        try { saved = localStorage.getItem(KEY); } catch (e) { /* storage diblokir */ }
        root.setAttribute('data-theme', saved === 'dark' ? 'dark' : 'light');

        function syncThemeButton() {
            var btn = document.getElementById('themeToggleBtn');
            if (!btn) return;
            var isDark = root.getAttribute('data-theme') === 'dark';
            var moon = document.getElementById('themeIconMoon');
            var sun = document.getElementById('themeIconSun');
            // Mode gelap aktif: tampilkan ikon matahari (aksi berikutnya = mode terang), dan sebaliknya.
            if (moon) moon.hidden = isDark;
            if (sun) sun.hidden = !isDark;
            var label = isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap';
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
            btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        }

        window.toggleTheme = function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem(KEY, next); } catch (e) { /* storage diblokir */ }
            syncThemeButton();
        };
        window.syncThemeButton = syncThemeButton;
        document.addEventListener('DOMContentLoaded', syncThemeButton);
    })();
    </script>
    <link rel="stylesheet" href="assets/css/cashier.css?v=<?= filemtime(APP_ROOT . '/assets/css/cashier.css') ?>">
</head>
<body class="pos-body">

<div class="pos-app-wrapper" id="posAppWrapper">
    <div class="pos-sidebar-backdrop" id="sidebarBackdrop"></div>

    <!-- ════════════ 1. LEFT SIDEBAR (COLLAPSIBLE) ════════════ -->
    <aside class="pos-sidebar" id="posSidebar">
        <div>
            <div class="pos-sidebar-header">
                <!-- Penanda merek sama dengan halaman login (huruf V), bukan ikon peringatan -->
                <?php $brandLogo = brand_logo(36); ?>
                <?php if ($brandLogo): ?>
                <div class="pos-logo-mark has-logo-img"><?= $brandLogo ?></div>
                <?php else: ?>
                <div class="pos-logo-mark" aria-hidden="true" style="font-weight:800; font-size:18px; line-height:1;">V</div>
                <?php endif; ?>
                <?php if (!$brandLogo): ?><div class="pos-logo-text">VELOCE POS</div><?php endif; ?>
            </div>

            <nav class="pos-sidebar-nav">
                <a href="cashier.php" class="pos-nav-item active" title="Terminal Kasir Penjualan">
                    <span class="pos-nav-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                            <line x1="8" y1="21" x2="16" y2="21"></line>
                            <line x1="12" y1="17" x2="12" y2="21"></line>
                        </svg>
                    </span>
                    <span class="pos-nav-text">Kasir</span>
                </a>

                <button type="button" class="pos-nav-item" onclick="openModal(document.getElementById('historyModal'))" title="Riwayat Transaksi">
                    <span class="pos-nav-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="1 4 1 10 7 10"></polyline>
                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                        </svg>
                    </span>
                    <span class="pos-nav-text">Riwayat Transaksi</span>
                </button>

                <button type="button" class="pos-nav-item" onclick="openModal(document.getElementById('stockOutletModal'))" title="Lihat Stok Outlet">
                    <span class="pos-nav-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polygon points="12 2 2 7 12 12 22 7 12 2"></polygon>
                            <polyline points="2 17 12 22 22 17"></polyline>
                            <polyline points="2 12 12 17 22 12"></polyline>
                        </svg>
                    </span>
                    <span class="pos-nav-text">Stok Outlet</span>
                </button>

                <?php if ($userRole === 'super_admin' || $userRole === 'staf_gudang'): ?>
                    <a href="<?= $userRole === 'super_admin' ? 'admin.php?tab=laporan' : 'gudang.php?tab=mutasi' ?>" class="pos-nav-item" title="Laporan Omzet">
                        <span class="pos-nav-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <line x1="18" y1="20" x2="18" y2="10"></line>
                                <line x1="12" y1="20" x2="12" y2="4"></line>
                                <line x1="6" y1="20" x2="6" y2="14"></line>
                            </svg>
                        </span>
                        <span class="pos-nav-text">Laporan</span>
                    </a>
                <?php else: ?>
                    <button type="button" class="pos-nav-item" onclick="openModal(document.getElementById('shiftRecapModal'))" title="Rekap Shift Kasir">
                        <span class="pos-nav-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <line x1="18" y1="20" x2="18" y2="10"></line>
                                <line x1="12" y1="20" x2="12" y2="4"></line>
                                <line x1="6" y1="20" x2="6" y2="14"></line>
                            </svg>
                        </span>
                        <span class="pos-nav-text">Laporan</span>
                    </button>
                <?php endif; ?>

                <button type="button" class="pos-nav-item" onclick="openModal(document.getElementById('switchOutletModal'))" title="Pengaturan & Shift">
                    <span class="pos-nav-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="3"></circle>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                        </svg>
                    </span>
                    <span class="pos-nav-text">Pengaturan</span>
                </button>
            </nav>
        </div>

        <div class="pos-sidebar-footer">
            <button type="button" class="pos-footer-card" onclick="openModal(document.getElementById('switchOutletModal'))" title="Ganti outlet" aria-label="Ganti outlet aktif: <?= htmlspecialchars($currentOutlet['name'] ?? 'Outlet') ?>">
                <span class="pos-footer-card-inner">
                    <span class="pos-card-icon-box">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                            <circle cx="12" cy="10" r="3"></circle>
                        </svg>
                    </span>
                    <span class="pos-footer-card-text">
                        <span class="pos-footer-title">Outlet Aktif</span>
                        <span class="pos-footer-val"><?= htmlspecialchars($currentOutlet['name'] ?? 'Outlet') ?></span>
                    </span>
                </span>
                <span class="pos-footer-chevron">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </span>
            </button>

            <!-- Logout lewat POST + CSRF (kontrak logout.php). Tombol di bawah mengirim form ini setelah konfirmasi. -->
            <form method="POST" action="logout.php" id="posLogoutForm" hidden>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="panel" value="<?= $userRole === 'super_admin' ? 'admin' : ($userRole === 'staf_gudang' ? 'gudang' : 'cashier') ?>">
            </form>
            <button type="button" class="pos-footer-card" onclick="customConfirm('Keluar dari sesi POS kasir?',{title:'Konfirmasi Keluar',type:'warning',okText:'Ya, Keluar'}).then(function(ok){if(ok)document.getElementById('posLogoutForm').submit();});" title="Keluar" aria-label="Keluar dari akun <?= htmlspecialchars($userName) ?>">
                <span class="pos-footer-card-inner">
                    <span class="pos-card-icon-box" style="background:#2563eb; color:#fff;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </span>
                    <span class="pos-footer-card-text">
                        <span class="pos-footer-val" style="font-size:13px;"><?= htmlspecialchars($userName) ?></span>
                        <span class="pos-footer-title"><?= htmlspecialchars(['kasir' => 'Kasir', 'staf_gudang' => 'Staf Gudang', 'super_admin' => 'Super Admin'][$userRole] ?? $userRole) ?></span>
                    </span>
                </span>
                <span class="pos-footer-chevron">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </span>
            </button>
        </div>
    </aside>

    <!-- ════════════ 2. MAIN WORKSPACE AREA ════════════ -->
    <div class="pos-main-container">

        <header class="pos-top-header">
            <div class="pos-header-left">
                <button type="button" class="pos-btn-toggle-sidebar" id="btnToggleSidebar" title="Sembunyikan / Tampilkan Sidebar" aria-label="Sembunyikan atau tampilkan sidebar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <div>
                    <h1 class="pos-welcome-title">Selamat datang, <?= htmlspecialchars($userName) ?></h1>
                    <div class="pos-welcome-sub">Semoga hari ini penuh transaksi yang baik!</div>
                </div>
            </div>

            <div class="pos-header-right">
                <!-- Status jaringan perangkat, diisi dari navigator.onLine oleh cashier.js -->
                <div class="pos-status-online" id="posNetworkStatus" role="status" aria-live="polite" hidden>
                    <span class="pos-status-dot"></span>
                    <span class="pos-status-text"></span>
                </div>
                <div class="pos-clock-display" id="liveClockDisplay">
                    <?= tanggal_id('d M Y') ?> &nbsp;<?= date('H:i') ?>
                </div>
                <button type="button" class="pos-theme-toggle" id="themeToggleBtn" onclick="toggleTheme()" title="Aktifkan mode gelap" aria-label="Aktifkan mode gelap" aria-pressed="false">
                    <span class="pos-theme-icon" id="themeIconMoon"><?= render_icon('moon', '', 16) ?></span>
                    <span class="pos-theme-icon" id="themeIconSun" hidden><?= render_icon('sun', '', 16) ?></span>
                </button>
                <button type="button" class="pos-shift-card-badge" onclick="openModal(document.getElementById('<?= $isShiftOpen ? 'closeShiftModal' : 'openShiftModal' ?>'))" title="Kelola shift kasir" aria-label="<?= $isShiftOpen ? 'Shift aktif ' . htmlspecialchars($activeShift['session_code']) . ', buka form tutup shift' : 'Buka shift kasir' ?>">
                    <span class="pos-shift-badge-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                            <line x1="10" y1="8" x2="18" y2="8"></line>
                            <line x1="10" y1="12" x2="18" y2="12"></line>
                        </svg>
                    </span>
                    <span>
                        <span class="pos-shift-badge-title"><?= $isShiftOpen ? 'Shift Aktif' : 'Buka Shift' ?></span>
                        <span class="pos-shift-badge-hours"><?= $isShiftOpen ? htmlspecialchars($activeShift['session_code']) : 'Klik untuk Buka' ?></span>
                    </span>
                </button>
            </div>
        </header>

        <div class="pos-content-split">
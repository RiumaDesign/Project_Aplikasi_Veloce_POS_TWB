<?php
/**
 * Kerangka halaman Portal Gudang: head, sidebar, topbar, isi tab, dock HP, modal, dan skrip.
 */
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($tabTitles[$activeTab] ?? 'Dashboard Gudang') ?> | Taman Wisata Borobudur</title>
    <link rel="stylesheet" href="assets/css/gudang.css?v=<?= (int)@filemtime(APP_ROOT . "/assets/css/gudang.css") ?>">
    <?= brand_favicon() ?>
</head>
<body>

    <!-- Toast Notifications -->
    <?php if (!empty($_SESSION['flash_msg'])): ?>
        <div class="toast-container" id="toastBox">
            <div class="toast-msg toast-<?= $_SESSION['flash_type'] ?? 'success' ?>">
                <?php $flashIsError = (($_SESSION['flash_type'] ?? '') === 'error'); ?>
                <span style="display: inline-flex; line-height: 0; color: <?= $flashIsError ? 'var(--color-critical)' : 'var(--color-success)' ?>;"><?= render_icon($flashIsError ? 'warning' : 'check-circle', '', 16) ?></span>
                <span><?= htmlspecialchars($_SESSION['flash_msg']) ?></span>
            </div>
        </div>
        <script>
            setTimeout(() => {
                const tb = document.getElementById('toastBox');
                if (tb) tb.style.display = 'none';
            }, 4500);
        </script>
        <?php unset($_SESSION['flash_type'], $_SESSION['flash_msg']); ?>
    <?php endif; ?>

    <!-- ================= GUDANG APP MAIN LAYOUT ================= -->
    <div class="gudang-app-layout" id="gudangAppLayout">
        <div class="gudang-sidebar-backdrop" id="gudangSidebarBackdrop" onclick="toggleGudangSidebar()"></div>

        <!-- ================= 1. LEFT SIDEBAR ================= -->
        <aside class="gudang-sidebar" id="gudangSidebar">
            <div class="gudang-sidebar-top">
                <!-- Brand Logo & Name -->
                <a href="gudang.php?tab=dashboard" class="gudang-brand">
                    <?php $brandLogo = brand_logo(36); ?>
                    <div class="gudang-brand-logo<?= $brandLogo ? ' has-logo-img' : '' ?>">
                        <?php if ($brandLogo): ?><?= $brandLogo ?><?php else: ?>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                        </svg>
                        <?php endif; ?>
                    </div>
                    <?php if (!$brandLogo): ?><div class="gudang-brand-text">VELOCE POS</div><?php endif; ?>
                </a>

                <!-- Navigation List -->
                <nav class="gudang-nav">
                    <!-- 1. Dashboard -->
                    <a href="gudang.php?tab=dashboard" class="gudang-nav-link <?= ($activeTab === 'dashboard') ? 'active' : '' ?>">
                        <span class="icon">
                            <!-- House / Home icon -->
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                                <polyline points="9 22 9 12 15 12 15 22"></polyline>
                            </svg>
                        </span>
                        <span>Dashboard</span>
                    </a>

                    <!-- 2. Gudang (Collapsible Dropdown Group) -->
                    <?php 
                        $gudangTabs = ['stok', 'dropin', 'dropout', 'retur', 'monitoring', 'penjualanvm', 'rumahtangga', 'mutasi', 'opname'];
                        $isGudangOpen = in_array($activeTab, $gudangTabs, true);
                    ?>
                    <div class="gudang-nav-group <?= $isGudangOpen ? 'open' : '' ?>" id="navGroupGudang">
                        <div class="gudang-group-trigger <?= ($isGudangOpen && $activeTab !== 'dashboard') ? 'active-parent' : '' ?>" role="button" tabindex="0" aria-controls="navGroupGudang" aria-expanded="<?= $isGudangOpen ? 'true' : 'false' ?>" onclick="toggleNavGroup('navGroupGudang'); this.setAttribute('aria-expanded', document.getElementById('navGroupGudang').classList.contains('open') ? 'true' : 'false');" onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.click(); }">
                            <div style="display:flex;align-items:center;gap:12px;">
                                <span class="icon">
                                    <!-- Package / Box 3D icon for Gudang -->
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                                    </svg>
                                </span>
                                <span>Gudang</span>
                            </div>
                            <span class="chevron">▼</span>
                        </div>
                        <div class="gudang-submenu">
                            <!-- Barang Masuk (Drop-in) → Download/Inbox arrow -->
                            <a href="gudang.php?tab=dropin" class="gudang-sub-link <?= ($activeTab === 'dropin') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 2v13"></path>
                                        <polyline points="7 11 12 16 17 11"></polyline>
                                        <path d="M3 20h18"></path>
                                    </svg>
                                </span>
                                <span>Barang Masuk</span>
                            </a>
                            <!-- DO (Pengiriman) → Delivery truck -->
                            <a href="gudang.php?tab=dropout" class="gudang-sub-link <?= ($activeTab === 'dropout') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="1" y="3" width="15" height="13"></rect>
                                        <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                                        <circle cx="5.5" cy="18.5" r="2.5"></circle>
                                        <circle cx="18.5" cy="18.5" r="2.5"></circle>
                                    </svg>
                                </span>
                                <span>DO (Pengiriman)</span>
                            </a>
                            <!-- Stok Gudang → Stacked layers -->
                            <a href="gudang.php?tab=stok" class="gudang-sub-link <?= ($activeTab === 'stok') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polygon points="12 2 2 7 12 12 22 7 12 2"></polygon>
                                        <polyline points="2 17 12 22 22 17"></polyline>
                                        <polyline points="2 12 12 17 22 12"></polyline>
                                    </svg>
                                </span>
                                <span>Stok Gudang</span>
                            </a>
                            <!-- Retur → Circular return arrow -->
                            <a href="gudang.php?tab=retur" class="gudang-sub-link <?= ($activeTab === 'retur') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="1 4 1 10 7 10"></polyline>
                                        <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                                    </svg>
                                </span>
                                <span>Retur</span>
                            </a>
                            <!-- Vending Machine → Monitor / screen with stand -->
                            <a href="gudang.php?tab=monitoring" class="gudang-sub-link <?= ($activeTab === 'monitoring') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                                        <line x1="8" y1="21" x2="16" y2="21"></line>
                                        <line x1="12" y1="17" x2="12" y2="21"></line>
                                    </svg>
                                </span>
                                <span>Vending Machine</span>
                            </a>
                            <!-- Penjualan VM → Coin / receipt -->
                            <a href="gudang.php?tab=penjualanvm" class="gudang-sub-link <?= ($activeTab === 'penjualanvm') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M4 2h16v20l-3-2-3 2-2-2-2 2-3-2-3 2z"></path>
                                        <line x1="8" y1="8" x2="16" y2="8"></line>
                                        <line x1="8" y1="12" x2="16" y2="12"></line>
                                        <line x1="8" y1="16" x2="12" y2="16"></line>
                                    </svg>
                                </span>
                                <span>Penjualan VM</span>
                            </a>
                            <!-- Rumah Tangga → Coffee cup -->
                            <a href="gudang.php?tab=rumahtangga" class="gudang-sub-link <?= ($activeTab === 'rumahtangga') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M18 8h1a4 4 0 0 1 0 8h-1"></path>
                                        <path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"></path>
                                        <line x1="6" y1="1" x2="6" y2="4"></line>
                                        <line x1="10" y1="1" x2="10" y2="4"></line>
                                        <line x1="14" y1="1" x2="14" y2="4"></line>
                                    </svg>
                                </span>
                                <span>Rumah Tangga</span>
                            </a>
                            <!-- Laporan → File with lines -->
                            <a href="gudang.php?tab=mutasi" class="gudang-sub-link <?= ($activeTab === 'mutasi') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                        <polyline points="14 2 14 8 20 8"></polyline>
                                        <line x1="16" y1="13" x2="8" y2="13"></line>
                                        <line x1="16" y1="17" x2="8" y2="17"></line>
                                        <polyline points="10 9 9 9 8 9"></polyline>
                                    </svg>
                                </span>
                                <span>Laporan</span>
                            </a>
                            <!-- Stock Opname → Clipboard with checkmark -->
                            <a href="gudang.php?tab=opname" class="gudang-sub-link <?= ($activeTab === 'opname') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path>
                                        <rect x="9" y="3" width="6" height="4" rx="1"></rect>
                                        <path d="M9 12l2 2 4-4"></path>
                                    </svg>
                                </span>
                                <span>Stock Opname</span>
                            </a>
                        </div>
                    </div>

                    <!-- 3. Master (Collapsible): data induk Produk dan Vendor -->
                    <?php
                        $masterTabs   = ['produk', 'vendor'];
                        $isMasterOpen = in_array($activeTab, $masterTabs, true);
                    ?>
                    <div class="gudang-nav-group <?= $isMasterOpen ? 'open' : '' ?>" id="navGroupMaster">
                        <div class="gudang-group-trigger <?= $isMasterOpen ? 'active-parent' : '' ?>" role="button" tabindex="0" aria-controls="navGroupMaster" aria-expanded="<?= $isMasterOpen ? 'true' : 'false' ?>" onclick="toggleNavGroup('navGroupMaster'); this.setAttribute('aria-expanded', document.getElementById('navGroupMaster').classList.contains('open') ? 'true' : 'false');" onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.click(); }">
                            <div style="display:flex;align-items:center;gap:12px;">
                                <span class="icon">
                                    <!-- Database / data induk -->
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <ellipse cx="12" cy="5" rx="9" ry="3"></ellipse>
                                        <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path>
                                        <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path>
                                    </svg>
                                </span>
                                <span>Master</span>
                            </div>
                            <span class="chevron">▼</span>
                        </div>
                        <div class="gudang-submenu">
                            <!-- Produk → Price tag -->
                            <a href="gudang.php?tab=produk" class="gudang-sub-link <?= ($activeTab === 'produk') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path>
                                        <line x1="7" y1="7" x2="7.01" y2="7"></line>
                                    </svg>
                                </span>
                                <span>Produk</span>
                            </a>
                            <!-- Vendor → Building -->
                            <a href="gudang.php?tab=vendor" class="gudang-sub-link <?= ($activeTab === 'vendor') ? 'active' : '' ?>">
                                <span class="sub-icon">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="4" y="2" width="16" height="20" rx="2"></rect>
                                        <line x1="9" y1="6" x2="9.01" y2="6"></line>
                                        <line x1="15" y1="6" x2="15.01" y2="6"></line>
                                        <line x1="9" y1="10" x2="9.01" y2="10"></line>
                                        <line x1="15" y1="10" x2="15.01" y2="10"></line>
                                        <line x1="9" y1="14" x2="9.01" y2="14"></line>
                                        <line x1="15" y1="14" x2="15.01" y2="14"></line>
                                        <path d="M10 22v-4h4v4"></path>
                                    </svg>
                                </span>
                                <span>Vendor</span>
                            </a>
                        </div>
                    </div>

                    <!-- 4. Pengaturan -->
                    <a href="gudang.php?tab=lokasi" class="gudang-nav-link <?= in_array($activeTab, ['lokasi', 'backup'], true) ? 'active' : '' ?>">
                        <span class="icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="3"></circle>
                                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                            </svg>
                        </span>
                        <span>Pengaturan</span>
                    </a>
                </nav>
            </div>

            <!-- Sidebar Bottom Pills (Lokasi Gudang & User Profile) -->
            <?php
            $sidebarWarehouseRow = $db->query("SELECT name FROM locations WHERE type='warehouse' AND status='active' ORDER BY id LIMIT 1")->fetch_assoc();
            $sidebarWarehouseName = $sidebarWarehouseRow['name'] ?? '-';
            ?>
            <div class="gudang-sidebar-bottom">
                <div class="gudang-sidebar-pill">
                    <span class="pill-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                    </span>
                    <div class="pill-info">
                        <span class="sub">Lokasi Gudang</span>
                        <span class="main" title="<?= htmlspecialchars($sidebarWarehouseName) ?>"><?= htmlspecialchars($sidebarWarehouseName) ?></span>
                    </div>
                </div>

                <div class="gudang-sidebar-pill">
                    <div class="pill-icon" style="color:#93c5fd;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                    </div>
                    <div class="pill-info">
                        <span class="main" style="color:#ffffff;"><?= htmlspecialchars($warehouseUsername ?: '-') ?></span>
                        <span class="sub"><?= htmlspecialchars($warehouseRole ?: 'Staf Gudang') ?></span>
                    </div>
                </div>
            </div>
        </aside>

        <!-- ================= 2. MAIN CONTENT VIEWPORT ================= -->
        <div class="gudang-main-viewport">
            <!-- Topbar Header Bar -->
            <header class="gudang-header-bar">
                <div class="gudang-header-left">
                    <button type="button" class="btn-sidebar-toggle" id="btnSidebarToggle" onclick="toggleGudangSidebar()" title="Sembunyikan / Tampilkan Sidebar" aria-label="Toggle Sidebar">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="3" y1="12" x2="21" y2="12"></line>
                            <line x1="3" y1="6" x2="21" y2="6"></line>
                            <line x1="3" y1="18" x2="21" y2="18"></line>
                        </svg>
                    </button>
                    <div class="gudang-title-block">
                        <h1><?= $tabTitles[$activeTab] ?? 'Dashboard Gudang' ?></h1>
                        <p><?= $tabSubtitles[$activeTab] ?? 'Kelola stok, barang masuk, DO, dan pengiriman barang dengan mudah.' ?></p>
                    </div>
                </div>

                <div class="gudang-header-right">
                    <!-- Online Status Pill: mengikuti status jaringan browser (navigator.onLine) -->
                    <div class="gd-status-pill" id="gdNetStatus" role="status" aria-live="polite">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0"></path><path d="M1.42 9a16 16 0 0 1 21.16 0"></path><path d="M8.53 16.11a6 6 0 0 1 6.95 0"></path><line x1="12" y1="20" x2="12.01" y2="20"></line></svg>
                        <span id="gdNetStatusText">Terhubung</span>
                    </div>
                    <script>
                    (function () {
                        var pill = document.getElementById('gdNetStatus');
                        var text = document.getElementById('gdNetStatusText');
                        function sync() {
                            var online = navigator.onLine;
                            text.textContent = online ? 'Terhubung' : 'Offline';
                            pill.style.color = online ? 'var(--color-success)' : 'var(--color-critical)';
                        }
                        window.addEventListener('online', sync);
                        window.addEventListener('offline', sync);
                        sync();
                    })();
                    </script>

                    <!-- Live Date/Time Display -->
                    <div class="gd-date-display" id="gdLiveClock">
                        <?= tanggal_id('d M Y H:i') ?>
                    </div>

                    <!-- User Pill in Header -->
                    <div class="gd-user-pill">
                        <div class="gd-user-avatar">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                        </div>
                        <div class="gd-user-info">
                            <span class="name"><?= htmlspecialchars($warehouseUsername ?: '-') ?></span>
                            <span class="role"><?= htmlspecialchars($warehouseRole ?: 'Staf Gudang') ?></span>
                        </div>
                    </div>

                    <!-- Theme Toggle -->
                    <button type="button" class="gd-header-icon-btn" id="themeToggleBtn" onclick="toggleTheme()" title="Aktifkan mode gelap" aria-label="Aktifkan mode gelap">
                        <span id="themeIconMoon" style="display: inline-flex;"><?= render_icon('moon', '', 16) ?></span>
                        <span id="themeIconSun" style="display: none;"><?= render_icon('sun', '', 16) ?></span>
                    </button>

                    <!-- Logout Button -->
                    <form method="post" action="logout.php" class="gd-logout-form" onsubmit="var f=this;event.preventDefault();customConfirm(<?= htmlspecialchars(json_encode($gudangLogoutPanel === 'gudang' ? 'Keluar dari portal logistik gudang?' : 'Anda membuka Gudang dengan sesi Admin Portal. Keluar dari Admin Portal?'), ENT_QUOTES) ?>,{title:'Konfirmasi Keluar',type:'warning',okText:'Ya, Keluar'}).then(function(ok){if(ok)f.submit();});">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="panel" value="<?= $gudangLogoutPanel ?>">
                        <button type="submit" class="gd-header-icon-btn" title="Keluar" aria-label="Keluar">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                        </button>
                    </form>
                </div>
            </header>

            <!-- Main Content Canvas -->
            <div class="gudang-content-canvas">
                <!-- Warning Banner jika ada stok kritis -->
                <?php if (!empty($criticalProducts)): ?>
                    <div class="critical-banner" style="margin-bottom:20px;">
                        <div class="banner-content">
                            <div class="banner-icon"><?= render_icon('warning', '', 18) ?></div>
                            <div>
                                <div class="banner-title">
                                    Peringatan Persediaan: Terdapat <?= count($criticalProducts) ?> Produk dengan Stok Gudang di Bawah <?= (int)GUDANG_LOW_STOCK_THRESHOLD ?> Unit
                                </div>
                                <div class="banner-desc">
                                    <?php 
                                        $critNames = array_map(function($p) { return htmlspecialchars((string)$p['nama'], ENT_QUOTES, 'UTF-8') . " (" . (int)$p['stok_gudang'] . " unit)"; }, array_slice($criticalProducts, 0, 3));
                                        echo implode(', ', $critNames) . (count($criticalProducts) > 3 ? ' dan produk lainnya.' : '.');
                                    ?>
                                </div>
                            </div>
                        </div>
                        <a href="gudang.php?tab=dropin" class="btn-banner-action">
                            + Pasokan Masuk
                        </a>
                    </div>
                <?php endif; ?>

                <?php if ($gudangReadOnly && !$gudangTabForbidden): ?>
                    <div class="critical-banner gd-readonly-banner" role="status" style="margin-bottom:20px;">
                        <div class="banner-content">
                            <div class="banner-icon"><?= render_icon('lock', '', 18) ?></div>
                            <div>
                                <div class="banner-title">Mode baca saja</div>
                                <div class="banner-desc">Role Admin Portal Anda dapat melihat data Gudang, tetapi tidak dapat menyimpan, mengubah, atau menghapus data. Perubahan memerlukan izin Kelola data master.</div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Sub-view Container -->
                <div class="tab-view-container" style="padding:0;">
                    <?php
                        $tabFile = VIEW_PATH . '/gudang/tab_' . $activeTab . '.php';
                        if ($gudangTabForbidden) {
                            echo '<div class="card-box" role="alert"><h2 style="font-size:16px;margin:0 0 6px;">403: Akses Ditolak</h2>'
                               . '<p style="margin:0;">Menu Backup &amp; Restore memerlukan izin Kelola backup &amp; restore (backup.manage) pada role Admin Portal Anda.</p></div>';
                        } elseif (file_exists($tabFile)) {
                            include $tabFile;
                        } else {
                            echo "<div class='card-box'><p>Modul tampilan untuk tab '$activeTab' belum tersedia.</p></div>";
                        }
                    ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= FIXED BOTTOM NAVIGATION (MOBILE < 640px) ================= -->
    <nav class="mobile-bottom-dock">
        <div class="dock-nav-items">
            <a href="gudang.php?tab=dashboard" class="dock-btn <?= ($activeTab === 'dashboard') ? 'active' : '' ?>">
                <span class="dock-btn-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                </span>
                <span>Dash</span>
            </a>
            <a href="gudang.php?tab=stok" class="dock-btn <?= ($activeTab === 'stok') ? 'active' : '' ?>">
                <span class="dock-btn-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                </span>
                <span>Stok</span>
            </a>
            <a href="gudang.php?tab=monitoring" class="dock-btn <?= ($activeTab === 'monitoring') ? 'active' : '' ?>">
                <span class="dock-btn-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                </span>
                <span>VM</span>
            </a>
            <a href="gudang.php?tab=produk" class="dock-btn <?= ($activeTab === 'produk') ? 'active' : '' ?>">
                <span class="dock-btn-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                </span>
                <span>Produk</span>
            </a>
            <a href="gudang.php?tab=dropin" class="dock-btn <?= ($activeTab === 'dropin') ? 'active' : '' ?>">
                <span class="dock-btn-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v13"></path><polyline points="7 11 12 16 17 11"></polyline><path d="M3 20h18"></path></svg>
                </span>
                <span>Masuk</span>
            </a>
            <a href="gudang.php?tab=dropout" class="dock-btn <?= ($activeTab === 'dropout') ? 'active' : '' ?>">
                <span class="dock-btn-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                </span>
                <span>DO</span>
            </a>
            <a href="gudang.php?tab=rumahtangga" class="dock-btn <?= ($activeTab === 'rumahtangga') ? 'active' : '' ?>">
                <span class="dock-btn-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8h1a4 4 0 0 1 0 8h-1"></path><path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"></path><line x1="6" y1="1" x2="6" y2="4"></line><line x1="10" y1="1" x2="10" y2="4"></line><line x1="14" y1="1" x2="14" y2="4"></line></svg>
                </span>
                <span>Rapat</span>
            </a>
            <a href="gudang.php?tab=opname" class="dock-btn <?= ($activeTab === 'opname') ? 'active' : '' ?>">
                <span class="dock-btn-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path><rect x="9" y="3" width="6" height="4" rx="1"></rect><path d="M9 12l2 2 4-4"></path></svg>
                </span>
                <span>Opname</span>
            </a>
        </div>
    </nav>

    <!-- Include Modals & Print Templates -->
    <?php include VIEW_PATH . '/gudang/modals_and_print.php'; ?>

    <!-- Custom Confirm Modal (Chrome-safe replacement for native confirm()) -->
    <script src="assets/js/confirm-modal.js?v=<?= time() ?>"></script>
    <script>window.APPROVAL_WAIT = { endpoint: 'gudang.php', csrf: <?= json_encode($csrfToken) ?> };</script>
    <script src="assets/js/approval-wait.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/approval-wait.js") ?>"></script>
    <script src="assets/js/table-align.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/table-align.js") ?>"></script>
    <script src="assets/js/table-cards.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/table-cards.js") ?>"></script>

    <!-- Include Interactive Scripts -->
    <?php include VIEW_PATH . '/gudang/scripts.php'; ?>

    <script>
    (function () {
        const token = <?= json_encode($csrfToken) ?>;
        document.querySelectorAll('form[method="POST"], form:not([method])').forEach(function (form) {
            if (!form.querySelector('input[name="csrf_token"]')) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'csrf_token';
                input.value = token;
                form.appendChild(input);
            }
        });

        <?php if ($gudangReadOnly): ?>
        // Mode baca saja (sesi admin tanpa master.manage): tombol simpan form transaksi/master dinonaktifkan dan
        // form hapus disembunyikan. Pemeriksaan sebenarnya tetap di server (gudang.php, $warehouseActions).
        (function () {
            const writeAction = /^handle_(?!cashier_|open_cashier_|close_cashier_|edit_cashier_|restore_sql)/;
            function formAction(f) {
                const field = f.querySelector('input[name="action"]');
                if (field && field.value) return field.value;
                const m = (f.getAttribute('action') || '').match(/[?&]action=([a-z_]+)/);
                return m ? m[1] : '';
            }
            document.querySelectorAll('form').forEach(function (f) {
                const act = formAction(f);
                if (!writeAction.test(act)) return;
                if (act.indexOf('handle_delete_') === 0) { f.style.display = 'none'; return; }
                f.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(function (b) {
                    b.disabled = true;
                    b.title = 'Mode baca saja: perlu izin Kelola data master';
                });
            });
            document.addEventListener('submit', function (e) {
                if (writeAction.test(formAction(e.target))) { e.preventDefault(); e.stopImmediatePropagation(); }
            }, true);
        })();
        <?php endif; ?>

        // Escape menutup drawer sidebar di layar kecil.
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            const sidebar = document.getElementById('gudangSidebar');
            if (sidebar && sidebar.classList.contains('mobile-open') && typeof toggleGudangSidebar === 'function') {
                toggleGudangSidebar();
                const toggleBtn = document.getElementById('btnSidebarToggle');
                if (toggleBtn) toggleBtn.focus();
            }
        });
    })();
    </script>

</body>
</html>

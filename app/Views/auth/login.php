<?php
/**
 * Halaman login terpadu.
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>Login | Taman Wisata Borobudur</title>
    <meta name="description" content="Portal login PT Taman Wisata Borobudur: sistem manajemen pergudangan, persediaan, dan jaringan vending machine PT Taman Wisata Borobudur.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/login_warehouse.css?v=<?= filemtime(APP_ROOT . '/assets/css/login_warehouse.css') ?>">
    <?= brand_favicon() ?>
</head>
<body>

    <div class="login-split-layout">

        <!-- ════════ SISI ILUSTRASI (kiri di layar lebar): gambar vektor buatan sendiri + keterangan portal ════════ -->
        <div class="login-left-panel">
            <svg class="login-illus" viewBox="0 0 520 420" role="img" aria-label="Ilustrasi vending machine, meja kasir, dan dus gudang">
                <!-- lantai -->
                <ellipse class="il-floor" cx="262" cy="388" rx="214" ry="26"/>
                <ellipse class="il-floor-2" cx="262" cy="388" rx="136" ry="15"/>

                <!-- hiasan mengambang -->
                <rect class="il-ghost" x="26" y="150" width="34" height="24" rx="6"/>
                <rect class="il-ghost" x="468" y="176" width="30" height="22" rx="6"/>
                <rect class="il-ghost" x="318" y="54" width="22" height="16" rx="5"/>

                <!-- kartu grafik penjualan -->
                <g class="il-card" transform="translate(52 58)">
                    <rect width="104" height="76" rx="12" fill="#ffffff"/>
                    <rect x="12" y="12" width="34" height="6" rx="3" fill="#cbd5e1"/>
                    <g>
                        <rect x="14" y="46" width="10" height="18" rx="2" fill="#16a34a"/><rect x="14" y="36" width="10" height="10" rx="2" fill="#7c3aed"/>
                        <rect x="30" y="40" width="10" height="24" rx="2" fill="#16a34a"/><rect x="30" y="32" width="10" height="8" rx="2" fill="#7c3aed"/>
                        <rect x="46" y="50" width="10" height="14" rx="2" fill="#16a34a"/><rect x="46" y="38" width="10" height="12" rx="2" fill="#7c3aed"/>
                        <rect x="62" y="36" width="10" height="28" rx="2" fill="#16a34a"/><rect x="62" y="26" width="10" height="10" rx="2" fill="#7c3aed"/>
                        <rect x="78" y="44" width="10" height="20" rx="2" fill="#16a34a"/><rect x="78" y="30" width="10" height="14" rx="2" fill="#7c3aed"/>
                    </g>
                </g>

                <!-- kartu QRIS -->
                <g class="il-card" transform="translate(372 66)">
                    <rect width="84" height="84" rx="12" fill="#ffffff"/>
                    <g fill="#7c3aed">
                        <rect x="14" y="14" width="20" height="20" rx="4"/><rect x="50" y="14" width="20" height="20" rx="4"/><rect x="14" y="50" width="20" height="20" rx="4"/>
                        <rect x="42" y="42" width="8" height="8" rx="2"/><rect x="54" y="42" width="8" height="8" rx="2"/><rect x="62" y="54" width="8" height="8" rx="2"/><rect x="46" y="60" width="10" height="10" rx="2"/>
                    </g>
                    <g fill="#ffffff"><rect x="20" y="20" width="8" height="8" rx="2"/><rect x="56" y="20" width="8" height="8" rx="2"/><rect x="20" y="56" width="8" height="8" rx="2"/></g>
                </g>

                <!-- koin -->
                <g transform="translate(104 196)">
                    <circle r="21" fill="#f59e0b"/><circle r="15" fill="#fbbf24"/>
                    <text y="5" text-anchor="middle" font-size="13" font-weight="700" fill="#92400e" font-family="Inter, sans-serif">Rp</text>
                </g>

                <!-- tanda selesai -->
                <g transform="translate(336 148)">
                    <circle r="15" fill="#16a34a"/>
                    <path d="M-6 0 l4 4 l8 -8" fill="none" stroke="#ffffff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </g>

                <!-- dus gudang -->
                <g>
                    <rect x="88" y="262" width="62" height="52" rx="6" fill="#fde2b0"/>
                    <rect x="113" y="262" width="12" height="52" fill="#f1b55f"/>
                    <rect x="68" y="314" width="90" height="64" rx="6" fill="#f8cf8c"/>
                    <rect x="107" y="314" width="12" height="64" fill="#e9a94a"/>
                    <rect x="78" y="356" width="20" height="5" rx="2" fill="#e9a94a"/>
                </g>

                <!-- vending machine -->
                <g>
                    <rect x="176" y="372" width="14" height="10" rx="2" fill="#1e3a8a"/><rect x="282" y="372" width="14" height="10" rx="2" fill="#1e3a8a"/>
                    <rect x="168" y="104" width="136" height="270" rx="14" fill="#1d4ed8"/>
                    <rect x="180" y="116" width="112" height="20" rx="6" fill="#3b82f6"/>
                    <circle cx="192" cy="126" r="3" fill="#dbeafe"/><rect x="200" y="123" width="40" height="6" rx="3" fill="#dbeafe"/>
                    <!-- kaca dan rak -->
                    <rect x="180" y="144" width="78" height="156" rx="8" fill="#e0ecff"/>
                    <rect x="180" y="192" width="78" height="4" fill="#9cc0fb"/><rect x="180" y="244" width="78" height="4" fill="#9cc0fb"/>
                    <!-- botol -->
                    <g>
                        <rect x="188" y="162" width="11" height="30" rx="4" fill="#16a34a"/><rect x="191" y="156" width="5" height="7" rx="2" fill="#15803d"/>
                        <rect x="205" y="162" width="11" height="30" rx="4" fill="#0ea5e9"/><rect x="208" y="156" width="5" height="7" rx="2" fill="#0284c7"/>
                        <rect x="222" y="162" width="11" height="30" rx="4" fill="#f59e0b"/><rect x="225" y="156" width="5" height="7" rx="2" fill="#d97706"/>
                        <rect x="239" y="162" width="11" height="30" rx="4" fill="#7c3aed"/><rect x="242" y="156" width="5" height="7" rx="2" fill="#6d28d9"/>

                        <rect x="188" y="214" width="11" height="30" rx="4" fill="#f59e0b"/><rect x="191" y="208" width="5" height="7" rx="2" fill="#d97706"/>
                        <rect x="205" y="214" width="11" height="30" rx="4" fill="#16a34a"/><rect x="208" y="208" width="5" height="7" rx="2" fill="#15803d"/>
                        <rect x="222" y="214" width="11" height="30" rx="4" fill="#7c3aed"/><rect x="225" y="208" width="5" height="7" rx="2" fill="#6d28d9"/>
                        <rect x="239" y="214" width="11" height="30" rx="4" fill="#0ea5e9"/><rect x="242" y="208" width="5" height="7" rx="2" fill="#0284c7"/>

                        <rect x="188" y="266" width="11" height="30" rx="4" fill="#0ea5e9"/><rect x="191" y="260" width="5" height="7" rx="2" fill="#0284c7"/>
                        <rect x="205" y="266" width="11" height="30" rx="4" fill="#7c3aed"/><rect x="208" y="260" width="5" height="7" rx="2" fill="#6d28d9"/>
                        <rect x="239" y="266" width="11" height="30" rx="4" fill="#16a34a"/><rect x="242" y="260" width="5" height="7" rx="2" fill="#15803d"/>
                    </g>
                    <!-- panel tombol dan pembaca QRIS -->
                    <rect x="266" y="144" width="28" height="64" rx="5" fill="#1e40af"/>
                    <rect x="270" y="149" width="20" height="11" rx="3" fill="#bfdbfe"/>
                    <g fill="#93c5fd"><circle cx="275" cy="170" r="2.6"/><circle cx="285" cy="170" r="2.6"/><circle cx="275" cy="181" r="2.6"/><circle cx="285" cy="181" r="2.6"/><circle cx="275" cy="192" r="2.6"/><circle cx="285" cy="192" r="2.6"/></g>
                    <rect x="268" y="218" width="24" height="30" rx="5" fill="#7c3aed"/>
                    <g fill="#ffffff"><rect x="273" y="224" width="6" height="6" rx="1.5"/><rect x="282" y="224" width="6" height="6" rx="1.5"/><rect x="273" y="234" width="6" height="6" rx="1.5"/></g>
                    <!-- tempat ambil -->
                    <rect x="180" y="312" width="112" height="38" rx="8" fill="#1e3a8a"/>
                    <rect x="188" y="320" width="96" height="22" rx="5" fill="#172554"/>
                    <rect x="214" y="326" width="32" height="11" rx="5" fill="#16a34a"/><rect x="246" y="328" width="6" height="7" rx="2" fill="#15803d"/>
                </g>

                <!-- meja kasir -->
                <g>
                    <rect x="336" y="330" width="132" height="50" rx="8" fill="#2563eb"/>
                    <rect x="328" y="320" width="148" height="16" rx="7" fill="#1e40af"/>
                    <rect x="396" y="292" width="10" height="30" fill="#1e3a8a"/>
                    <rect x="382" y="314" width="38" height="8" rx="4" fill="#1e3a8a"/>
                    <rect x="352" y="226" width="96" height="68" rx="9" fill="#0f172a"/>
                    <rect x="358" y="232" width="84" height="56" rx="5" fill="#ffffff"/>
                    <rect x="364" y="240" width="34" height="6" rx="3" fill="#cbd5e1"/>
                    <rect x="364" y="252" width="50" height="5" rx="2.5" fill="#e2e8f0"/><rect x="364" y="262" width="42" height="5" rx="2.5" fill="#e2e8f0"/>
                    <rect x="364" y="273" width="72" height="9" rx="4" fill="#1d4ed8"/>
                    <!-- struk -->
                    <rect x="444" y="278" width="28" height="44" rx="3" fill="#ffffff" stroke="#cbd5e1"/>
                    <rect x="449" y="286" width="18" height="3" rx="1.5" fill="#cbd5e1"/><rect x="449" y="294" width="14" height="3" rx="1.5" fill="#cbd5e1"/><rect x="449" y="302" width="18" height="3" rx="1.5" fill="#cbd5e1"/><rect x="449" y="311" width="10" height="3" rx="1.5" fill="#16a34a"/>
                </g>
            </svg>

            <div class="brand-content" aria-live="polite">
                <?php
                // Keterangan di bawah ilustrasi mengikuti portal yang dipilih
                $portalInfo = [
                    'admin'   => ['Portal Administrator', 'Pantau penjualan outlet dan vending machine, stok semua titik, serta jejak audit.'],
                    'gudang'  => ['Portal Gudang', 'Catat barang masuk, kirim DO, lalu hitung penjualan VM dan stock opname.'],
                    'cashier' => ['Portal Kasir', 'Buka shift, layani transaksi tunai dan QRIS, lalu cetak struk.'],
                ];
                foreach ($portalInfo as $pKey => [$pTitle, $pDesc]): ?>
                <div class="portal-info" data-portal="<?= $pKey ?>"<?= $active_panel === $pKey ? '' : ' hidden' ?>>
                    <h2><?= $pTitle ?></h2>
                    <p><?= $pDesc ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ════════ SISI FORM (kanan di layar lebar): logo, sapaan, pilihan portal, form ════════ -->
        <div class="login-right-panel">
            <div class="bg-geometric-accent"></div>
            <div class="login-form-container">

                <div class="login-brand">
                    <?php $brandLogo = brand_logo(40); ?>
                    <?php if ($brandLogo): ?>
                    <div class="brand-badge has-logo-img"><?= $brandLogo ?></div>
                    <?php else: ?>
                    <div class="brand-badge" aria-hidden="true">V</div>
                    <?php endif; ?>
                    <?php if (!$brandLogo): ?><div><strong>Veloce POS</strong><small>PT Taman Wisata Borobudur</small></div><?php endif; ?>
                </div>

                <?php $activePortals = portal_active_list(); ?>
                <?php if ($activePortals): ?>
                    <!-- Portal lain yang masih login di browser ini (ketiga portal boleh login bersamaan) -->
                    <div class="alert-box info" role="status" style="margin-bottom:16px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                        <div>
                            Anda juga masuk di:
                            <?php $portalLinks = []; foreach ($activePortals as $portalKey => $identity) {
                                $who = $identity['nama'] !== '' ? $identity['nama'] : $identity['username'];
                                $portalLinks[] = '<strong>' . htmlspecialchars(PORTAL_LABELS[$portalKey]) . '</strong> ('
                                    . htmlspecialchars($who . ' · ' . ucwords(str_replace('_', ' ', $identity['role']))) . ') · '
                                    . '<a href="' . htmlspecialchars(PORTAL_HOME[$portalKey]) . '" style="color:inherit; font-weight:600; text-decoration:underline;">Buka</a>';
                            } echo implode('<br>', $portalLinks); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="login-card">
                <div class="login-head">
                    <h1>Halo,<br>selamat datang kembali</h1>
                    <p>Pilih portal, lalu masukkan akun Anda.</p>
                </div>

                <!-- Pilihan portal -->
                <span class="switch-label" id="portal-switch-label">Portal</span>
                <div class="role-switcher-card" role="group" aria-labelledby="portal-switch-label">
                    <button type="button" id="tab-btn-admin" onclick="switchPanel('admin')"
                        class="switch-btn <?= $active_panel === 'admin' ? 'active' : '' ?>" aria-pressed="<?= $active_panel === 'admin' ? 'true' : 'false' ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                        </svg>
                        <span>Administrator</span>
                    </button>
                    <button type="button" id="tab-btn-gudang" onclick="switchPanel('gudang')"
                        class="switch-btn <?= $active_panel === 'gudang' ? 'active' : '' ?>" aria-pressed="<?= $active_panel === 'gudang' ? 'true' : 'false' ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                            <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                            <line x1="12" y1="22.08" x2="12" y2="12"/>
                        </svg>
                        <span>Staf Gudang</span>
                    </button>
                    <button type="button" id="tab-btn-cashier" onclick="switchPanel('cashier')"
                        class="switch-btn <?= $active_panel === 'cashier' ? 'active' : '' ?>" aria-pressed="<?= $active_panel === 'cashier' ? 'true' : 'false' ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="4" width="18" height="11" rx="2"/>
                            <circle cx="8" cy="8" r="1" fill="currentColor"/>
                            <circle cx="12" cy="8" r="1" fill="currentColor"/>
                            <circle cx="16" cy="8" r="1" fill="currentColor"/>
                            <path d="M7 11h10"/>
                            <path d="M5 19h14a2 2 0 0 0 2-2v-2H3v2a2 2 0 0 0 2 2z"/>
                        </svg>
                        <span>Kasir</span>
                    </button>
                </div>

                <!-- Auth Box: Administrator -->
                <div id="box-admin" class="auth-box <?= $active_panel === 'admin' ? '' : 'style-hidden' ?>" style="<?= $active_panel === 'admin' ? '' : 'display:none;' ?>">
                    <div class="portal-header-centered">
                        <div class="portal-hero-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                            </svg>
                        </div>
                        <h2>Portal Administrator</h2>
                        <p>Untuk pimpinan dan admin sistem.</p>
                    </div>

                    <?php if ($info_message): ?>
                        <div class="alert-box info" role="status">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                            <div><?= htmlspecialchars($info_message) ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ($error_admin): ?>
                        <div class="alert-box error" role="alert">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <div><?= htmlspecialchars($error_admin) ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php" class="auth-form" autocomplete="on">
                        <input type="hidden" name="panel" value="admin">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($loginCsrfToken) ?>">

                        <div class="form-group">
                            <label for="admin_username">Username</label>
                            <div class="input-field-wrap">
                                <span class="input-icon-left">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                                    </svg>
                                </span>
                                <input type="text" id="admin_username" name="username"
                                       placeholder="Username administrator"
                                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                       required autocomplete="username" autofocus>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="admin_password">Kata sandi</label>
                            <div class="input-field-wrap has-right-icon">
                                <span class="input-icon-left">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                                    </svg>
                                </span>
                                <input type="password" id="admin_password" name="password"
                                       placeholder="Kata sandi"
                                       required autocomplete="current-password">
                                <button type="button" class="input-icon-right interactive" onclick="togglePw('admin_password', this)" title="Tampilkan password" aria-label="Tampilkan password" aria-controls="admin_password" aria-pressed="false">
                                    <!-- Loaded via JS -->
                                </button>
                            </div>
                        </div>

                        <button type="submit" id="btn-login-admin" class="btn-submit-primary">
                            <span class="btn-spinner"></span>
                            <span>Masuk ke Portal Administrator</span>
                            <svg class="btn-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                        </button>
                    </form>
                </div>

                <!-- Auth Box: Staf Gudang -->
                <div id="box-gudang" class="auth-box <?= $active_panel === 'gudang' ? '' : 'style-hidden' ?>" style="<?= $active_panel === 'gudang' ? '' : 'display:none;' ?>">
                    <div class="portal-header-centered">
                        <div class="portal-hero-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                                <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                                <line x1="12" y1="22.08" x2="12" y2="12"/>
                            </svg>
                        </div>
                        <h2>Portal Gudang</h2>
                        <p>Untuk staf Gudang Sentral.</p>
                    </div>

                    <?php if ($info_message): ?>
                        <div class="alert-box info" role="status">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                            <div><?= htmlspecialchars($info_message) ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ($error_gudang): ?>
                        <div class="alert-box error" role="alert">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <div><?= htmlspecialchars($error_gudang) ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php" class="auth-form" autocomplete="on">
                        <input type="hidden" name="panel" value="gudang">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($loginCsrfToken) ?>">

                        <div class="form-group">
                            <label for="gudang_username">Username</label>
                            <div class="input-field-wrap">
                                <span class="input-icon-left">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                                    </svg>
                                </span>
                                <input type="text" id="gudang_username" name="username"
                                       placeholder="Username staf gudang"
                                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                       required autocomplete="username">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="gudang_password">Kata sandi</label>
                            <div class="input-field-wrap has-right-icon">
                                <span class="input-icon-left">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                                    </svg>
                                </span>
                                <input type="password" id="gudang_password" name="password"
                                       placeholder="Kata sandi"
                                       required autocomplete="current-password">
                                <button type="button" class="input-icon-right interactive" onclick="togglePw('gudang_password', this)" title="Tampilkan password" aria-label="Tampilkan password" aria-controls="gudang_password" aria-pressed="false">
                                    <!-- Loaded via JS -->
                                </button>
                            </div>
                        </div>

                        <button type="submit" id="btn-login-gudang" class="btn-submit-primary">
                            <span class="btn-spinner"></span>
                            <span>Masuk ke Portal Gudang</span>
                            <svg class="btn-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                        </button>
                    </form>
                </div>

                <!-- Auth Box: Kasir Outlet (Exact match to reference design) -->
                <div id="box-cashier" class="auth-box <?= $active_panel === 'cashier' ? '' : 'style-hidden' ?>" style="<?= $active_panel === 'cashier' ? '' : 'display:none;' ?>">
                    <div class="portal-header-centered">
                        <div class="portal-hero-icon">
                            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="11" rx="2"/>
                                <circle cx="8" cy="8" r="1" fill="currentColor"/>
                                <circle cx="12" cy="8" r="1" fill="currentColor"/>
                                <circle cx="16" cy="8" r="1" fill="currentColor"/>
                                <path d="M7 11h10"/>
                                <path d="M5 19h14a2 2 0 0 0 2-2v-2H3v2a2 2 0 0 0 2 2z"/>
                            </svg>
                        </div>
                        <h2>Portal Kasir</h2>
                        <p>Untuk kasir di outlet.</p>
                    </div>

                    <?php if ($info_message): ?>
                        <div class="alert-box info" role="status">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                            <div><?= htmlspecialchars($info_message) ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ($error_cashier): ?>
                        <div class="alert-box error" role="alert">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <div><?= htmlspecialchars($error_cashier) ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php" class="auth-form" autocomplete="on">
                        <input type="hidden" name="panel" value="cashier">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($loginCsrfToken) ?>">

                        <div class="form-group">
                            <label for="cashier_username">Username</label>
                            <div class="input-field-wrap">
                                <span class="input-icon-left">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                                    </svg>
                                </span>
                                <input type="text" id="cashier_username" name="username"
                                       placeholder="Username kasir"
                                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                       required autocomplete="username">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="cashier_password">Kata sandi</label>
                            <div class="input-field-wrap has-right-icon">
                                <span class="input-icon-left">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                                    </svg>
                                </span>
                                <input type="password" id="cashier_password" name="password"
                                       placeholder="Kata sandi"
                                       required autocomplete="current-password">
                                <button type="button" class="input-icon-right interactive" onclick="togglePw('cashier_password', this)" title="Tampilkan password" aria-label="Tampilkan password" aria-controls="cashier_password" aria-pressed="false">
                                    <!-- Loaded via JS -->
                                </button>
                            </div>
                        </div>

                        <button type="submit" id="btn-login-cashier" class="btn-submit-primary">
                            <span class="btn-spinner"></span>
                            <span>Masuk ke Portal Kasir</span>
                            <svg class="btn-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                        </button>
                    </form>
                </div>

                </div><!-- /.login-card -->

                <!-- Copyright Footer -->
                <div class="login-copyright">
                    <p>&copy; <?= date('Y') ?> PT Taman Wisata Borobudur</p>
                    <span>Setiap login tercatat di jejak audit.</span>
                </div>

            </div>
        </div>

    </div>

    <!-- Client Script -->
    <script>
        // ─── SVG Icons for toggle password ───
        const EYE_OPEN = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>`;
        const EYE_CLOSE = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
            <line x1="1" y1="1" x2="23" y2="23"/>
        </svg>`;

        // Initialize SVG icons on all password toggle buttons
        document.querySelectorAll('.input-icon-right.interactive').forEach(btn => {
            btn.innerHTML = EYE_OPEN;
        });

        // ─── Tab switch with smooth animation ───
        function switchPanel(panel) {
            const panels = { admin: 'box-admin', gudang: 'box-gudang', cashier: 'box-cashier' };
            const tabs   = { admin: 'tab-btn-admin', gudang: 'tab-btn-gudang', cashier: 'tab-btn-cashier' };
            const focus  = { admin: 'admin_username', gudang: 'gudang_username', cashier: 'cashier_username' };

            Object.keys(panels).forEach(key => {
                const box = document.getElementById(panels[key]);
                const tab = document.getElementById(tabs[key]);
                if (!box || !tab) return;

                if (key === panel) {
                    box.classList.remove('style-hidden');
                    box.style.display = 'block';
                    box.style.animation = 'none';
                    void box.offsetWidth;
                    box.style.animation = '';
                    tab.classList.add('active');
                    tab.setAttribute('aria-pressed', 'true');
                    setTimeout(() => document.getElementById(focus[key])?.focus(), 60);
                } else {
                    box.classList.add('style-hidden');
                    box.style.display = 'none';
                    tab.classList.remove('active');
                    tab.setAttribute('aria-pressed', 'false');
                }
            });
            // Panel kiri mengikuti portal yang dipilih
            document.querySelectorAll('.portal-info').forEach(el => { el.hidden = el.dataset.portal !== panel; });
            history.replaceState(null, '', 'login.php?panel=' + panel);
        }

        // ─── Toggle password visibility ───
        function togglePw(inputId, iconEl) {
            const input = document.getElementById(inputId);
            if (!input) return;
            const show = (input.type === 'password');
            input.type = show ? 'text' : 'password';
            iconEl.innerHTML = show ? EYE_CLOSE : EYE_OPEN;
            iconEl.title = show ? 'Sembunyikan password' : 'Tampilkan password';
            iconEl.setAttribute('aria-label', iconEl.title);
            iconEl.setAttribute('aria-pressed', show ? 'true' : 'false');
        }

        // ─── Loading indicator on form submit ───
        document.querySelectorAll('.auth-form').forEach(form => {
            form.addEventListener('submit', function(e) {
                const uInput = form.querySelector('input[name="username"]');
                const pInput = form.querySelector('input[name="password"]');
                if (!uInput.value.trim() || !pInput.value.trim()) return;

                const btn = form.querySelector('.btn-submit-primary');
                if (btn) {
                    btn.classList.add('loading');
                    btn.disabled = true;
                    setTimeout(() => {
                        btn.classList.remove('loading');
                        btn.disabled = false;
                    }, 8000);
                }
            });
        });
    </script>
</body>
</html>

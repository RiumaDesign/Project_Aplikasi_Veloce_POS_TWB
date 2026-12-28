<?php
/**
 * SIDEBAR ADMIN PORTAL — VELOCE POS
 * Tampilan disamakan dengan sidebar Portal Gudang (gudang.php + assets/css/gudang.css),
 * gaya ada di assets/css/admin.css blok "SIDEBAR ADMIN (.adm-sb-)".
 * Semua menu tetap dibatasi izin role: can()/can_any() + $tab_permissions dari admin.php.
 */
$current_tab    = $tab ?? 'dashboard';
$current_subtab = $current_tab === 'laporan' ? ($lap_subtab ?? '') : '';
$sb_lap_allowed = array_keys(array_filter($laporan_subtab_permissions, 'can'));

$sbLink = static function (string $href, string $icon, string $label, bool $active, string $extra = ''): string {
    return '<a href="' . htmlspecialchars($href) . '" class="adm-sb-link' . ($active ? ' active' : '') . '"'
        . ($active ? ' aria-current="page"' : '') . $extra . '>'
        . '<span class="adm-sb-icon">' . render_icon($icon, '', 18) . '</span>'
        . '<span class="adm-sb-label">' . htmlspecialchars($label) . '</span></a>';
};
// Lencana jumlah permintaan persetujuan; angkanya diperbarui berkala oleh assets/js/admin.js
$sbBadge = static function (?int $count): string {
    return $count === null ? '' : '<span class="adm-sb-badge" data-approval-badge' . ($count > 0 ? '' : ' hidden') . '>' . min($count, 99) . '</span>';
};
$sbSub = static function (string $href, string $icon, string $label, bool $active, ?int $count = null) use ($sbBadge): string {
    return '<a href="' . htmlspecialchars($href) . '" class="adm-sb-sublink' . ($active ? ' active' : '') . '"'
        . ($active ? ' aria-current="page"' : '') . '>'
        . '<span class="adm-sb-subicon">' . render_icon($icon, '', 15) . '</span>'
        . '<span class="adm-sb-label">' . htmlspecialchars($label) . '</span>' . $sbBadge($count) . '</a>';
};
// $items: daftar [href, icon, label, active, jumlah lencana (opsional)]; grup tidak dirender bila kosong
$sbGroup = static function (string $key, string $icon, string $label, array $items) use ($sbSub, $sbBadge): string {
    if (!$items) return '';
    $hasActive = (bool)array_filter($items, static fn($i) => $i[3]);
    $subId = 'adm-sb-sub-' . $key;
    $groupCount = null;
    foreach ($items as $i) if (isset($i[4])) $groupCount = (int)$groupCount + $i[4];
    $html  = '<div class="adm-sb-group' . ($hasActive ? ' open' : '') . '" data-group="' . htmlspecialchars($key) . '"' . ($hasActive ? ' data-has-active="1"' : '') . '>';
    $html .= '<button type="button" class="adm-sb-trigger' . ($hasActive ? ' active-parent' : '') . '" aria-expanded="' . ($hasActive ? 'true' : 'false') . '" aria-controls="' . $subId . '">'
        . '<span class="adm-sb-trigger-main"><span class="adm-sb-icon">' . render_icon($icon, '', 18) . '</span>'
        . '<span class="adm-sb-label">' . htmlspecialchars($label) . '</span></span>'
        . $sbBadge($groupCount)
        . '<span class="adm-sb-chevron">' . render_icon('chevron-down', '', 14) . '</span></button>';
    $html .= '<div class="adm-sb-submenu" id="' . $subId . '">';
    foreach ($items as $i) $html .= $sbSub($i[0], $i[1], $i[2], $i[3], $i[4] ?? null);
    return $html . '</div></div>';
};

$monItems = [];
if (can_any($tab_permissions['monitoring'])) $monItems[] = ['admin.php?tab=monitoring', 'box', 'Stok multi-titik', $current_tab === 'monitoring'];
if (can('stock.view'))                       $monItems[] = ['admin.php?tab=fefo', 'opname', 'Kedaluwarsa & FEFO', $current_tab === 'fefo'];
if (can('report.audit'))                     $monItems[] = ['admin.php?tab=retur', 'retur', 'Monitoring retur', $current_tab === 'retur'];

$auditItems = [];
$sbPending  = can('approval.manage') ? $adminCtrl->getPendingApprovalSummary()['count'] : 0;
if (can('approval.manage')) $auditItems[] = ['admin.php?tab=approval', 'approval', 'Approval center', $current_tab === 'approval', $sbPending];
if (can('audit.view'))      $auditItems[] = ['admin.php?tab=audit', 'audit', 'Buku audit trail', $current_tab === 'audit'];

$lapItems = [];
foreach ($sb_lap_allowed as $key) {
    [$lbl, $ic] = $laporan_subtab_labels[$key];
    $lapItems[] = ['admin.php?tab=laporan&subtab=' . $key, $ic, $lbl, $current_tab === 'laporan' && $current_subtab === $key];
}

$admItems = [];
if (can('account.manage')) $admItems[] = ['admin.php?tab=users', 'users', 'Manajemen akun', $current_tab === 'users'];
if (can('system.manage'))  $admItems[] = ['admin.php?tab=pengaturan', 'settings', 'Pengaturan sistem', $current_tab === 'pengaturan'];
?>
<aside class="sidebar adm-sb" id="sidebar" aria-label="Navigasi utama">
    <div class="adm-sb-top">
        <a href="admin.php" class="adm-sb-brand">
            <?php $brandLogo = brand_logo(36); ?>
            <span class="adm-sb-brand-logo<?= $brandLogo ? ' has-logo-img' : '' ?>"><?= $brandLogo ?: render_icon('bolt', '', 22) ?></span>
            <?php if (!$brandLogo): ?>
            <span class="adm-sb-brand-text">
                <span class="adm-sb-brand-title">VELOCE POS</span>
                <span class="adm-sb-brand-sub">Admin Portal</span>
            </span>
            <?php endif; ?>
        </a>

        <nav class="adm-sb-nav" aria-label="Menu admin">
            <?php if (can('dashboard.view')): ?>
            <?= $sbLink('admin.php?tab=dashboard', 'dashboard', 'Dashboard', $current_tab === 'dashboard') ?>
            <?php endif; ?>

            <?= $sbGroup('monitoring', 'monitoring', 'Monitoring', $monItems) ?>
            <?= $sbGroup('audit', 'audit', 'Audit & kepatuhan', $auditItems) ?>
            <?= $sbGroup('laporan', 'laporan', 'Laporan', $lapItems) ?>

            <?php if (can('master.view')): ?>
            <?= $sbLink('gudang.php', 'warehouse', can('master.manage') ? 'Portal Gudang' : 'Portal Gudang (baca saja)', false) ?>
            <?php endif; ?>

            <?= $sbGroup('administrasi', 'settings', 'Administrasi', $admItems) ?>
        </nav>
    </div>

    <div class="adm-sb-bottom">
        <div class="adm-sb-pill">
            <span class="adm-sb-pill-icon" aria-hidden="true"><?= render_icon('user', '', 18) ?></span>
            <div class="adm-sb-pill-info">
                <span class="adm-sb-pill-main" title="<?= htmlspecialchars($admin_nama) ?>"><?= htmlspecialchars($admin_nama) ?></span>
                <span class="adm-sb-pill-sub"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $admin_role))) ?></span>
            </div>
            <form id="admin-logout-form" method="POST" action="logout.php" class="adm-sb-logout-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="panel" value="admin">
                <button type="submit" class="adm-sb-logout" id="btn-logout" title="Keluar dari sesi" aria-label="Keluar dari sesi">
                    <?= render_icon('logout', '', 17) ?>
                </button>
            </form>
        </div>
    </div>
</aside>
<script>
// Status buka/tutup grup menu: grup yang berisi halaman aktif selalu terbuka, sisanya mengikuti pilihan terakhir.
(function () {
    var KEY = 'veloce_admin_sb_groups';
    var state = {};
    try { state = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { state = {}; }
    document.querySelectorAll('#sidebar .adm-sb-group').forEach(function (group) {
        var key = group.getAttribute('data-group');
        var btn = group.querySelector('.adm-sb-trigger');
        var setOpen = function (open) {
            group.classList.toggle('open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        if (!group.hasAttribute('data-has-active') && typeof state[key] === 'boolean') setOpen(state[key]);
        btn.addEventListener('click', function () {
            var open = !group.classList.contains('open');
            setOpen(open);
            state[key] = open;
            try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
        });
    });
})();
</script>

<?php
/**
 * NOTIFICATION PANEL DRAWER — VELOCE POS ENTERPRISE
 * PT Taman Wisata Borobudur
 */

// Ikon notifikasi ditentukan saat render. Baris lama di DB masih bisa berisi emoji
// pada kolom icon/title; nilai itu tidak dipakai sebagai ikon dan emoji di awal judul dibuang.
$notifTypeIcons = [
    'stok_kritis' => ['warning',  '#d97706'],
    'stok_habis'  => ['x-circle', '#dc2626'],
    'vm_offline'  => ['monitor',  '#dc2626'],
    'expired'     => ['clock',    '#d97706'],
    'approval'    => ['approval', 'var(--brand-primary)'],
    'system'      => ['cog',      'var(--brand-primary)'],
    'info'        => ['info',     'var(--brand-primary)'],
];
$notifIconFor = function (array $n) use ($notifTypeIcons): array {
    return $notifTypeIcons[$n['type'] ?? ''] ?? ['bell', 'var(--brand-primary)'];
};
$notifCleanTitle = function (string $t): string {
    $clean = preg_replace('/^[\x{2190}-\x{2BFF}\x{1F000}-\x{1FAFF}\x{FE0F}\x{200D}\s]+/u', '', $t);
    return ($clean === null || $clean === '') ? $t : $clean;
};
?>
<div class="notif-drawer" id="notif-drawer" role="dialog" aria-labelledby="notif-drawer-title">
    <div class="notif-drawer-header">
        <h3 id="notif-drawer-title" style="display:flex;align-items:center;gap:8px;">
            <?= render_icon('bell', '', 16) ?>
            <span>Notifikasi Sistem</span>
        </h3>
        <div style="display:flex;gap:8px;align-items:center;">
            <button type="button" class="btn btn-ghost btn-sm" onclick="markAllRead(this)" style="font-size:11.5px;">Tandai semua dibaca</button>
            <button type="button" class="btn btn-ghost btn-sm" onclick="toggleNotifDrawer()" style="padding:2px 8px;" title="Tutup" aria-label="Tutup"><?= render_icon('close', '', 15) ?></button>
        </div>
    </div>

    <div class="notif-list">
        <?php if (empty($notifications)): ?>
        <div class="notif-empty" style="text-align:center;padding:40px 20px;color:var(--text-muted);">
            <div style="margin-bottom:8px;opacity:0.5;"><?= render_icon('bell', '', 32) ?></div>
            <p style="font-size:13px;">Tidak ada notifikasi baru</p>
        </div>
        <?php else: ?>
        <?php foreach ($notifications as $n): [$nIcon, $nColor] = $notifIconFor($n); ?>
        <div class="notif-item <?= $n['is_read']?'':'unread' ?>">
            <div class="notif-item-icon" style="color:<?= $nColor ?>;"><?= render_icon($nIcon, '', 16) ?></div>
            <div class="notif-item-content">
                <div class="notif-item-title" style="font-weight:600;font-size:12.5px;"><?= htmlspecialchars($notifCleanTitle((string)$n['title'])) ?></div>
                <div class="notif-item-msg"><?= htmlspecialchars($n['message']) ?></div>
                <div class="notif-item-time"><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?> WIB</div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Overlay backdrop -->
<div id="notif-backdrop" style="display:none;position:fixed;inset:0;z-index:149;background:rgba(15,23,42,0.4);" onclick="toggleNotifDrawer()"></div>

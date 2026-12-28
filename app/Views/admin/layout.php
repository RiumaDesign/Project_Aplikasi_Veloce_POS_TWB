<?php
/**
 * Portal Admin: kerangka halaman (sidebar, topbar, isi tab, skrip).
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Portal | Taman Wisata Borobudur</title>
    <?= brand_favicon() ?>
    <meta name="description" content="Portal Administrator PT Taman Wisata Borobudur">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/admin.css?v=<?= (int)@filemtime(APP_ROOT . "/assets/css/admin.css") ?>">
</head>
<body>

<?php include VIEW_PATH . '/admin/sidebar.php'; ?>
<div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>

<div class="main-wrap">
    <?php include VIEW_PATH . '/admin/topbar.php'; ?>

    <main class="page-content" id="page-content">
        <?php
        switch ($tab) {
            case 'dashboard':  include VIEW_PATH . '/admin/tab_dashboard.php';  break;
            case 'monitoring': include VIEW_PATH . '/admin/tab_monitoring.php'; break;
            case 'fefo':       include VIEW_PATH . '/admin/tab_fefo.php';       break;
            case 'retur':      include VIEW_PATH . '/admin/tab_retur.php';      break;
            case 'approval':   include VIEW_PATH . '/admin/tab_approval.php';   break;
            case 'audit':      include VIEW_PATH . '/admin/tab_audit.php';      break;
            case 'users':      include VIEW_PATH . '/admin/tab_users.php';      break;
            case 'laporan':    include VIEW_PATH . '/admin/tab_laporan.php';    break;
            case 'pengaturan': include VIEW_PATH . '/admin/tab_pengaturan.php'; break;
            case 'no_access': ?>
                <div class="card" style="max-width:560px;margin:48px auto;">
                    <div class="card-body" style="text-align:center;padding:40px 24px;">
                        <div style="color:var(--text-muted);margin-bottom:12px;"><?= render_icon('lock', '', 28) ?></div>
                        <h2 style="font-size:16px;margin:0 0 8px;color:var(--text-primary);">Belum ada menu yang dapat dibuka</h2>
                        <p style="font-size:13px;color:var(--text-secondary);margin:0;">Role Anda belum memiliki izin untuk menu mana pun di Admin Portal. Hubungi Super Admin untuk mengatur hak akses role Anda.</p>
                    </div>
                </div>
            <?php break;
        }
        ?>
    </main>
</div>

<!-- Pop-up rincian bersama (assets/js/admin-doc.js) -->
<div class="modal-overlay" id="modal-adm-doc">
    <div class="modal lap-struk-modal" role="dialog" aria-modal="true" aria-labelledby="modal-adm-doc-title">
        <div class="modal-header">
            <h3 id="modal-adm-doc-title">Rincian</h3>
            <button type="button" class="modal-close" id="modal-adm-doc-close" aria-label="Tutup"><?= render_icon('close', '', 15) ?></button>
        </div>
        <div class="modal-body" id="modal-adm-doc-body"></div>
    </div>
</div>

<!-- Notification Panel -->
<?php include VIEW_PATH . '/admin/notif_panel.php'; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
<script>window.VELOCE_COMPANY = <?= json_encode($company_profile['name'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="assets/js/confirm-modal.js?v=<?= time() ?>"></script>
<script src="assets/js/admin.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/admin.js") ?>"></script>
<script src="assets/js/admin-doc.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/admin-doc.js") ?>"></script>
<script src="assets/js/table-align.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/table-align.js") ?>"></script>
<script src="assets/js/table-cards.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/table-cards.js") ?>"></script>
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

    const nativeFetch = window.fetch;
    window.fetch = function (input, init) {
        init = init || {};
        const method = String(init.method || 'GET').toUpperCase();
        if (method === 'POST' && String(input).includes('admin.php')) {
            const params = new URLSearchParams(init.body instanceof URLSearchParams ? init.body : String(init.body || ''));
            params.set('csrf_token', token);
            init.body = params.toString();
            init.headers = Object.assign({'Content-Type': 'application/x-www-form-urlencoded'}, init.headers || {});
        }
        return nativeFetch.call(this, input, init);
    };
})();
</script>
</body>
</html>

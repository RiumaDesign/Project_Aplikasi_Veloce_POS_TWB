<?php
/**
 * Logout: halaman token tidak sah (HTTP 403).
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keluar Ditolak | Taman Wisata Borobudur</title>
    <?= brand_favicon() ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($loginCss) ?>">
</head>
<body>
    <main class="login-right-panel logout-page">
        <div class="login-form-container">
            <div class="portal-header-centered">
                <h1 style="font-size:24px; font-weight:700; color:#0f172a; margin-bottom:6px;">Permintaan keluar ditolak</h1>
                <p style="font-size:13px; color:#64748b; line-height:1.45;">Token keamanan tidak valid atau sudah kedaluwarsa, jadi sesi Anda tidak diakhiri.</p>
            </div>
            <div class="alert-box error" role="alert">
                <div>Muat ulang halaman konfirmasi keluar, lalu tekan tombol Keluar sekali lagi.</div>
            </div>
            <div class="logout-actions">
                <a href="logout.php<?= ($p = logoutSanitizePanel($_POST['panel'] ?? null)) ? '?panel=' . $p : '' ?>" class="btn-submit-primary" style="text-decoration:none;">Ke halaman konfirmasi keluar</a>
                <a href="index.php" class="btn-secondary-link">Kembali</a>
            </div>
        </div>
    </main>
</body>
</html>

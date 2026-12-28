<?php
/**
 * Logout: halaman konfirmasi keluar.
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keluar dari Sesi | Taman Wisata Borobudur</title>
    <?= brand_favicon() ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($loginCss) ?>">
</head>
<body>
    <main class="login-right-panel logout-page">
        <div class="bg-geometric-accent"></div>
        <div class="login-form-container">
            <div class="portal-header-centered">
                <div class="portal-hero-icon" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        <polyline points="16 17 21 12 16 7"/>
                        <line x1="21" y1="12" x2="9" y2="12"/>
                    </svg>
                </div>
                <h1 style="font-size:24px; font-weight:700; color:#0f172a; letter-spacing:-0.3px; margin-bottom:6px;">Keluar dari sesi?</h1>
                <p>
                    <?php if ($displayName !== ''): ?>
                        Anda masuk sebagai <strong><?= htmlspecialchars($displayName) ?></strong> di <?= htmlspecialchars($portalNames[$sessionPanel]) ?>.
                    <?php else: ?>
                        Anda masuk di <?= htmlspecialchars($portalNames[$sessionPanel]) ?>.
                    <?php endif; ?>
                    Setelah keluar, Anda perlu masuk kembali untuk melanjutkan.
                    <?php if ($otherPortals): ?>
                        Portal lain yang masih login (<?= htmlspecialchars(implode(', ', array_map(static fn($p) => PORTAL_LABELS[$p], array_keys($otherPortals)))) ?>) tidak ikut keluar.
                    <?php endif; ?>
                </p>
            </div>

            <form method="POST" action="logout.php" class="logout-actions">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="panel" value="<?= htmlspecialchars($panel) ?>">
                <button type="submit" class="btn-submit-primary" autofocus>Keluar</button>
                <a href="<?= htmlspecialchars(PORTAL_HOME[$panel]) ?>" class="btn-secondary-link">Batal</a>
            </form>

            <div class="login-copyright">
                <p>&copy; <?= date('Y') ?> PT Taman Wisata Borobudur</p>
            </div>
        </div>
    </main>
</body>
</html>

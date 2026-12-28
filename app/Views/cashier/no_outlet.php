<?php
/**
 * Portal Kasir: halaman untuk akun yang belum ditugaskan ke outlet mana pun.
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kasir Penjualan | Taman Wisata Borobudur</title>
    <?= brand_favicon() ?>
    <link rel="stylesheet" href="assets/css/cashier.css?v=<?= filemtime(APP_ROOT . '/assets/css/cashier.css') ?>">
</head>
<body class="pos-body">
    <main style="max-width:480px; margin:15vh auto 0; padding:0 16px;">
        <div class="pos-flash warning" role="alert">
            Akun <?= htmlspecialchars($userName) ?> belum ditugaskan ke outlet atau vending machine mana pun. Minta admin menambahkan penugasan outlet, lalu masuk kembali.
        </div>
        <form method="POST" action="logout.php" style="margin-top:16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="panel" value="cashier">
            <button type="submit" class="pos-btn-icon pos-btn-text">Keluar</button>
        </form>
    </main>
</body>
</html>

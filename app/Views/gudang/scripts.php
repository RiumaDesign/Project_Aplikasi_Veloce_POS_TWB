<?php
/**
 * Portal Gudang: nilai dari server untuk JavaScript, lalu muat file di assets/js/gudang/.
 * Urutan file penting: core lebih dulu, init paling akhir.
 */
$gudangJsConfig = [
    'user'        => portal_actor_name(),
    'outletCount' => (int)($outletCountModal ?? 0),
    'vmCount'     => (int)($vmCountModal ?? 0),
    'icons'       => [
        'truck'      => render_icon('truck', '', 16),
        'trash'      => render_icon('trash', '', 14),
        'user'       => render_icon('user', '', 12),
        'globe'      => render_icon('globe', '', 12),
        'arrowRight' => render_icon('arrow-right', '', 12),
    ],
];
$gudangJsFiles = [
    'core', 'stok', 'monitoring', 'master', 'barang-masuk', 'rumah-tangga', 'retur',
    'kirim-barang', 'audit', 'opname', 'cetak', 'laporan', 'dokumen', 'init',
];
?>
<script>
window.GUDANG = <?= json_encode($gudangJsConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php foreach ($gudangJsFiles as $jsFile): ?>
<script src="assets/js/gudang/<?= $jsFile ?>.js?v=<?= (int)@filemtime(APP_ROOT . '/assets/js/gudang/' . $jsFile . '.js') ?>"></script>
<?php endforeach; ?>

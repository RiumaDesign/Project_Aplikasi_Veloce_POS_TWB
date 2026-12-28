<?php
/**
 * Portal Admin: controller, pemeriksaan sesi, dan peta izin.
 * Menyediakan $adminCtrl, $csrfToken, can(), can_any().
 */

$adminCtrl = new \App\Controllers\AdminController();
$csrfToken = csrf_token();

// Logout hanya lewat POST ke logout.php (csrf_token + panel=admin), lihat app/Views/admin/sidebar.php
// Polling otomatis laporan struk (GET format=json) dan jumlah persetujuan (GET poll=approval) bukan aktivitas pengguna: waktu aktivitas sesi
// dikembalikan setelah pengecekan login agar batas idle sesi tetap berlaku walau halaman terbuka terus.
$isStrukPoll = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['format'] ?? '') === 'json'
    && ($_GET['tab'] ?? '') === 'laporan' && ($_GET['subtab'] ?? '') === 'struk' && !empty($_GET['poll']);
$isApprovalPoll = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['poll'] ?? '') === 'approval';
$prevLoginAt = $_SESSION['admin_login_at'] ?? null;
$adminCtrl->requireAdminLogin();
if (($isStrukPoll || $isApprovalPoll) && $prevLoginAt !== null) {
    $_SESSION['admin_login_at'] = $prevLoginAt;
}
// Role & izin dibaca ulang dari database setiap request: perubahan izin role langsung berlaku tanpa login ulang
$adminCtrl->refreshSessionPermissions();

// Didefinisikan sebelum routing agar blok POST dan pengambilan data per tab memakai cek izin yang sama dengan view
if (!function_exists('can')) {
    function can(string $p): bool {
        return in_array($p, $_SESSION['admin_permissions'] ?? [], true);
    }
}
if (!function_exists('can_any')) {
    function can_any(array $perms): bool {
        foreach ($perms as $p) {
            if (can($p)) return true;
        }
        return false;
    }
}

// Sub-bagian per tab beserta izinnya (urutan = urutan sub-tab). Sub-bagian tanpa izin tidak ditampilkan
// dan datanya tidak diambil; parameter subtab/subview yang tidak diizinkan diganti sub-bagian pertama yang diizinkan.
// Urutan ini juga urutan sub-menu Laporan di sidebar dan tab di halaman Laporan.
$laporan_subtab_permissions = [
    'penjualan' => 'report.sales',
    'struk'     => 'report.sales',
    'shift'     => 'report.sales',
    'kinerja'   => 'report.performance',
    'eksekutif' => 'report.executive',
    'stok'      => 'report.stock',
    'mutasi'    => 'report.stock',
];
// Label & ikon sub-bagian Laporan (dipakai sidebar, tab halaman, dan judul topbar)
$laporan_subtab_labels = [
    'penjualan' => ['Penjualan', 'cash'],
    'struk'     => ['Transaksi per struk', 'receipt'],
    'shift'     => ['Laporan shift', 'clock'],
    'kinerja'   => ['Kinerja titik', 'chart'],
    'eksekutif' => ['Ringkasan eksekutif', 'document'],
    'stok'      => ['Stok inventaris', 'box'],
    'mutasi'    => ['Arus mutasi', 'truck'],
];
$monitoring_subview_permissions = [
    'multi'  => 'stock.view',
    'global' => 'stock.view',
    'outlet' => 'outlet.view',
    'vm'     => 'vm.view',
];
$pickAllowed = static function (array $map, $requested): array {
    $allowed = array_keys(array_filter($map, 'can'));
    $chosen  = (is_string($requested) && in_array($requested, $allowed, true)) ? $requested : ($allowed[0] ?? '');
    return [$chosen, $allowed];
};

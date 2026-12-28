<?php
/**
 * Portal Admin: tab aktif dan data halaman untuk tab itu.
 */

// ── Determine active tab ──
// Izin per tab (cukup salah satu izin dalam daftar), urutannya sama dengan menu sidebar
$tab_permissions = [
    'dashboard'  => ['dashboard.view'],
    'monitoring' => array_values(array_unique($monitoring_subview_permissions)),
    'fefo'       => ['stock.view'],
    'retur'      => ['report.audit'],
    'approval'   => ['approval.manage'],
    'audit'      => ['audit.view'],
    'laporan'    => array_values(array_unique($laporan_subtab_permissions)),
    'users'      => ['account.manage'],
    'pengaturan' => ['system.manage'],
];
$tab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : '';
if (!isset($tab_permissions[$tab])) {
    // Tanpa tab (atau tab tidak dikenal): buka menu pertama yang diizinkan, bukan langsung 403 di dashboard
    $tab = 'no_access';
    foreach ($tab_permissions as $candidate => $perms) {
        if (can_any($perms)) { $tab = $candidate; break; }
    }
}

// ── Fetch data berdasarkan tab ──
$kpi              = [];
$stok_data        = [];
$approval_data    = [];
$audit_data       = [];
$users_data       = [];
$roles_data       = [];
$permissions_data = [];
$laporan_stok     = [];
$laporan_mutasi   = [];
$sales_stats      = [];
$expired_stock    = [];
$vm_outlet_stock  = [];
$account_overview = [];
$vmo_data         = [];
$retur_monitoring = [];
$location_counts  = ['outlet' => 0, 'vm' => 0, 'warehouse' => 0, 'titik' => 0];
$mon_subview      = '';
$mon_allowed      = [];
$lap_subtab       = '';
$lap_allowed      = [];
$lap_period       = null;
$lap_locations    = [];
$lap_location_id  = 0;
$lap_sales        = [];
$lap_performance  = [];
$lap_executive    = [];
$lap_struk        = [];
$lap_struk_filters = [];
$lap_cashiers     = [];
$lap_shift        = [];
$lap_shift_filters = [];
$stock_thresholds = ['kritis' => 3, 'menipis' => 10];
$settings_values  = [];
$company_profile  = $adminCtrl->getCompanyProfile();

switch ($tab) {
    case 'dashboard':
        $adminCtrl->requirePermission('dashboard.view');
        $location_counts = $adminCtrl->getLocationCounts();
        $kpi = $adminCtrl->getDashboardKPI();
        $sales_stats      = $adminCtrl->getSalesMonitoring($_GET);
        // Data kartu ringkasan hanya diambil bila role boleh membuka tab asalnya (izin sama dengan routing di bawah)
        if (can('stock.view')) {
            $expired_stock   = $adminCtrl->getExpiredStockMonitoring($_GET);
            $vm_outlet_stock = $adminCtrl->getVmOutletBatchStock($_GET);
        }
        if (can('report.audit')) {
            $retur_monitoring = $adminCtrl->getReturMonitoring($_GET);
        }
        if (can('account.manage')) {
            $account_overview = $adminCtrl->getAccountOverview();
        }
        break;
    case 'monitoring':
        $adminCtrl->requireAnyPermission($tab_permissions['monitoring']);
        [$mon_subview, $mon_allowed] = $pickAllowed($monitoring_subview_permissions, $_GET['subview'] ?? null);
        $location_counts = $adminCtrl->getLocationCounts();
        if (can('stock.view')) {
            $stok_data = $adminCtrl->getStokOverview($_GET);
            $vmo_data  = $adminCtrl->getVmOutletBatchStock($_GET);
        } else {
            // Tanpa stock.view hanya sub-tab Outlet/VM yang tampil: ambil lot tanpa filter multi-titik,
            // dan hanya untuk tipe lokasi yang diizinkan
            $onlyType = can('outlet.view') && can('vm.view') ? '' : (can('outlet.view') ? 'outlet' : 'vm');
            $vmo_data = $adminCtrl->getVmOutletBatchStock($onlyType !== '' ? ['vmo_loc_type' => $onlyType] : []);
        }
        break;
    case 'fefo':
        $adminCtrl->requirePermission('stock.view');
        $expired_stock = $adminCtrl->getExpiredStockMonitoring($_GET);
        break;
    case 'retur':
        $adminCtrl->requirePermission('report.audit');
        $retur_monitoring = $adminCtrl->getReturMonitoring($_GET);
        $vm_outlet_stock  = $adminCtrl->getVmOutletBatchStock();
        break;
    case 'approval':
        $adminCtrl->requirePermission('approval.manage');
        $approval_status  = $_GET['status'] ?? 'pending';
        $approval_data    = $adminCtrl->getApprovalList($approval_status);
        break;
    case 'audit':
        $adminCtrl->requirePermission('audit.view');
        $audit_data = $adminCtrl->getAuditLogs($_GET, (int)($_GET['page'] ?? 1));
        $audit_modules = $adminCtrl->getAuditModules();
        break;
    case 'users':
        $adminCtrl->requirePermission('account.manage');
        $users_data = $adminCtrl->getUsers();
        $roles_data = $adminCtrl->getRoles();
        $permissions_data = $adminCtrl->getPermissions();
        break;
    case 'laporan':
        $adminCtrl->requireAnyPermission($tab_permissions['laporan']);
        [$lap_subtab, $lap_allowed] = $pickAllowed($laporan_subtab_permissions, $_GET['subtab'] ?? null);
        $adminCtrl->requirePermission($laporan_subtab_permissions[$lap_subtab]);
        if (($_GET['format'] ?? '') === 'json' && $lap_subtab !== 'mutasi') {
            // Laporan struk dan shift punya endpoint JSON; tanpa report.sales langsung 403 JSON.
            // Arus mutasi juga punya (rincian dokumen), izinnya sudah diperiksa lewat subtab di atas.
            $adminCtrl->requirePermission('report.sales');
            $lap_subtab = ($_GET['subtab'] ?? '') === 'shift' ? 'shift' : 'struk';
        }
        switch ($lap_subtab) {
            case 'stok':
                $laporan_stok     = $adminCtrl->getStokReport();
                $stock_thresholds = $adminCtrl->getStockThresholds();
                break;
            case 'mutasi':
                // Endpoint JSON hanya-baca: rincian satu surat jalan atau DO untuk pop-up
                if (($_GET['format'] ?? '') === 'json') {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-store');
                    try {
                        $detail = $adminCtrl->getMutasiDetail(
                            is_string($_GET['jenis'] ?? null) ? $_GET['jenis'] : '',
                            is_string($_GET['detail'] ?? null) ? $_GET['detail'] : ''
                        );
                        echo json_encode($detail
                            ? ['success' => true, 'dokumen' => $detail]
                            : ['success' => false, 'message' => 'Dokumen tidak ditemukan. Mungkin sudah dihapus dari Gudang.']);
                    } catch (Throwable $e) {
                        error_log('[admin.php] Rincian mutasi gagal: ' . $e->getMessage());
                        http_response_code(500);
                        echo json_encode(['success' => false, 'message' => 'Rincian tidak dapat dimuat. Coba lagi.']);
                    }
                    exit;
                }
                $laporan_mutasi = $adminCtrl->getMutasiReport(
                    is_string($_GET['date_from'] ?? null) ? $_GET['date_from'] : '',
                    is_string($_GET['date_to'] ?? null) ? $_GET['date_to'] : ''
                );
                break;
            case 'penjualan':
                $lap_period    = $adminCtrl->resolveReportPeriod($_GET);
                $lap_locations = $adminCtrl->getReportLocations();
                $reqLoc        = (int)(is_string($_GET['lokasi'] ?? null) ? $_GET['lokasi'] : 0);
                $lap_location_id = in_array($reqLoc, array_column($lap_locations, 'id'), true) ? $reqLoc : 0;
                $lap_sales     = $adminCtrl->getSalesReport($lap_period, $lap_location_id);
                break;
            case 'struk':
                // Default Hari Ini (laporan lain default Bulan Ini)
                $strukQuery = $_GET;
                if (!isset($strukQuery['periode'])) $strukQuery['periode'] = 'hari';
                $lap_period        = $adminCtrl->resolveReportPeriod($strukQuery);
                $lap_locations     = $adminCtrl->getReportLocations();
                $lap_cashiers      = $adminCtrl->getStrukCashiers();
                $lap_struk_filters = $adminCtrl->resolveStrukFilters($_GET, $lap_locations, $lap_cashiers);
                $lap_location_id   = $lap_struk_filters['lokasi'];

                // Endpoint JSON hanya-baca untuk pembaruan live dan rincian struk (GET, izin report.sales)
                if (($_GET['format'] ?? '') === 'json') {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-store');
                    try {
                        if (is_string($_GET['detail'] ?? null)) {
                            $detail = $adminCtrl->getStrukDetail($_GET['detail']);
                            echo json_encode($detail
                                ? ['success' => true, 'struk' => $detail]
                                : ['success' => false, 'message' => 'Struk tidak ditemukan. Struk mungkin sudah dibatalkan (void).']);
                        } else {
                            $report = $adminCtrl->getStrukReport($lap_period, $lap_struk_filters);
                            echo json_encode([
                                'success'     => true,
                                'bills'       => $report['bills'],
                                'has_more'    => $report['has_more'],
                                'summary'     => $report['summary'],
                                'server_time' => date('H:i:s'),
                            ]);
                        }
                    } catch (Throwable $e) {
                        error_log('[admin.php] Laporan struk JSON gagal: ' . $e->getMessage());
                        http_response_code(500);
                        echo json_encode(['success' => false, 'message' => 'Gagal memuat data struk. Coba lagi.']);
                    }
                    exit;
                }
                $lap_struk = $adminCtrl->getStrukReport($lap_period, $lap_struk_filters);
                break;
            case 'shift':
                // Periode berdasarkan waktu buka shift (default Bulan ini); titik hanya outlet kasir
                $lap_period        = $adminCtrl->resolveReportPeriod($_GET);
                $lap_locations     = array_values(array_filter($adminCtrl->getReportLocations(), static fn($l) => $l['type'] === 'outlet'));
                $lap_cashiers      = $adminCtrl->getShiftCashiers();
                $lap_shift_filters = $adminCtrl->resolveShiftFilters($_GET, $lap_locations, $lap_cashiers);
                $lap_location_id   = $lap_shift_filters['lokasi'];

                // Endpoint JSON hanya-baca: rincian shift (detail=KODE) atau daftar (GET, izin report.sales)
                if (($_GET['format'] ?? '') === 'json') {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-store');
                    try {
                        if (is_string($_GET['detail'] ?? null)) {
                            $detail = $adminCtrl->getShiftDetail($_GET['detail']);
                            echo json_encode($detail
                                ? ['success' => true, 'shift' => $detail]
                                : ['success' => false, 'message' => 'Shift tidak ditemukan.']);
                        } else {
                            $report = $adminCtrl->getShiftReport($lap_period, $lap_shift_filters);
                            echo json_encode(['success' => true] + $report + ['server_time' => date('H:i:s')]);
                        }
                    } catch (Throwable $e) {
                        error_log('[admin.php] Laporan shift JSON gagal: ' . $e->getMessage());
                        http_response_code(500);
                        echo json_encode(['success' => false, 'message' => 'Gagal memuat data shift. Coba lagi.']);
                    }
                    exit;
                }
                $lap_shift = $adminCtrl->getShiftReport($lap_period, $lap_shift_filters);
                break;
            case 'kinerja':
                $lap_period      = $adminCtrl->resolveReportPeriod($_GET);
                $lap_performance = $adminCtrl->getPerformanceReport($lap_period);
                break;
            case 'eksekutif':
                $lap_period    = $adminCtrl->resolveReportPeriod($_GET);
                $lap_executive = $adminCtrl->getExecutiveSummary($lap_period);
                break;
        }
        break;
    case 'pengaturan':
        $adminCtrl->requirePermission('system.manage');
        $settings_values = $adminCtrl->getSettingsValues();
        break;
}

$notif_count = $adminCtrl->getUnreadNotifCount((int)$_SESSION['admin_id']);
$notifications = $adminCtrl->getNotifications((int)$_SESSION['admin_id'], true);

$admin_nama = $_SESSION['admin_nama'] ?? 'Administrator';
$admin_role = $_SESSION['admin_role'] ?? '';
$admin_user = $_SESSION['admin_username'] ?? '';

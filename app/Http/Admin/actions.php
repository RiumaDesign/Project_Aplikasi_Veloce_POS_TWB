<?php
/**
 * Portal Admin: aksi POST (AJAX). Setiap aksi dijawab dalam JSON lalu berhenti.
 */

// ── Jumlah permintaan persetujuan yang menunggu (dipakai lencana di menu, lihat assets/js/admin.js) ──
if ($isApprovalPoll) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(can('approval.manage') ? $adminCtrl->getPendingApprovalSummary() : ['count' => 0, 'latest' => '']);
    exit;
}

// ── Routing aksi POST ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? null)) {
        // 403, bukan 419: Apache mengubah kode non-standar 419 menjadi 500
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Token keamanan tidak valid atau sudah kedaluwarsa.']);
        exit;
    }
    $action = $_POST['action'] ?? '';
    header('Content-Type: application/json');

    try {
        switch ($action) {
            case 'approval_action':
                $adminCtrl->requirePermission('approval.manage');
                echo json_encode($adminCtrl->handleApprovalAction($_POST));
                break;
            case 'create_user':
                $adminCtrl->requirePermission('account.manage');
                echo json_encode($adminCtrl->handleCreateUser($_POST));
                break;
            case 'update_user':
                $adminCtrl->requirePermission('account.manage');
                echo json_encode($adminCtrl->handleUpdateUser($_POST));
                break;
            case 'delete_user':
                $adminCtrl->requirePermission('account.manage');
                echo json_encode($adminCtrl->handleDeleteUser((int)($_POST['user_id'] ?? 0)));
                break;
            case 'create_role':
                $adminCtrl->requirePermission('role.manage');
                echo json_encode($adminCtrl->handleCreateRole($_POST));
                break;
            case 'update_role':
                $adminCtrl->requirePermission('role.manage');
                echo json_encode($adminCtrl->handleUpdateRole($_POST));
                break;
            case 'delete_role':
                $adminCtrl->requirePermission('role.manage');
                echo json_encode($adminCtrl->handleDeleteRole((int)($_POST['role_id'] ?? 0)));
                break;
            case 'update_settings':
                $adminCtrl->requirePermission('system.manage');
                echo json_encode($adminCtrl->handleUpdateSettings($_POST));
                break;
            case 'mark_notif_read':
                // Panel notifikasi tampil untuk semua role admin, jadi tidak dikaitkan dengan izin dashboard
                $adminCtrl->markNotificationsRead((int)($_SESSION['admin_id']));
                echo json_encode(['success'=>true]);
                break;
            default:
                echo json_encode(['success'=>false,'message'=>'Aksi tidak dikenali.']);
        }
    } catch (Throwable $e) {
        error_log('[admin.php] Aksi ' . $action . ' gagal: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success'=>false,'message'=>'Terjadi kesalahan server saat memproses aksi. Silakan coba lagi.']);
    }
    exit;
}

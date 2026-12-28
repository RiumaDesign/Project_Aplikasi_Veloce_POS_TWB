<?php
/**
 * Endpoint JSON: rincian satu sel Posisi stok dan perbandingan sebelum/sesudah di jejak audit.
 */

// 16b. AJAX: detail satu sel Posisi stok (produk di titik): stok, penjualan 7 hari, DO terakhir dengan lot dan exp
if ($action === 'ajax_get_posisi_detail') {
    header('Content-Type: application/json; charset=utf-8');
    $thr = ['kritis' => 3, 'menipis' => 10];
    try {
        $thr = (new \App\Controllers\AdminController())->getStockThresholds();
    } catch (Throwable $e) {
        error_log('Detail posisi stok: ambang stok memakai nilai bawaan: ' . $e->getMessage());
    }
    $detail = $gudangCtrl->getPosisiStokDetail((int)($_GET['loc'] ?? 0), (int)($_GET['pid'] ?? 0), (int)$thr['kritis'], (int)$thr['menipis']);
    echo json_encode($detail ? ['status' => true, 'data' => $detail] : ['status' => false, 'message' => 'Data tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 17. AJAX: Ambil Detail Audit Log Diff (Old vs New Value)
if ($action === 'ajax_get_audit_diff') {
    header('Content-Type: application/json');
    $logId = (int)($_GET['log_id'] ?? 0);
    $log = $db->query("SELECT * FROM audit_logs WHERE id = $logId")->fetch_assoc();
    if (!$log) {
        echo json_encode(['status' => false, 'message' => 'Log tidak ditemukan']);
        exit;
    }
    echo json_encode([
        'status'     => true,
        'id'         => $log['id'],
        'waktu'      => $log['waktu'],
        'user'       => $log['user_nama'],
        'modul'      => $log['modul'],
        'aktivitas'  => $log['aktivitas'],
        'data_info'  => $log['data_info'],
        'ip'         => $log['ip_address'],
        'old_value'  => $log['old_value'],
        'new_value'  => $log['new_value']
    ]);
    exit;
}

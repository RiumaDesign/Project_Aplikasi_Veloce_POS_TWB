<?php
/**
 * Portal Gudang: persetujuan transaksi sensitif.
 *
 * 1. approval_poll   (GET, JSON)  status permintaan milik pengguna ini; permintaan yang sudah disetujui dijalankan di sini.
 * 2. approval_cancel (POST)       pemohon membatalkan permintaannya.
 * 3. Aksi yang wajib disetujui (hapus dokumen, batal penjualan VM, opname berselisih) ditahan: dibuat
 *    permintaannya, lalu kembali ke halaman. File aksi sesudah ini tidak dijalankan untuk permintaan itu.
 */

$approvalActor = portal_actor();
$approvalPortal = (string)($approvalActor['portal'] ?? '');
$approvalUserId = (int)($approvalActor['id'] ?? 0);

// Aksi Gudang yang bisa ditahan: jenis, keterangan, tab tujuan, dan cara mencari nomor dokumennya
$approvalGudangActions = [
    'handle_delete_dropin'      => ['hapus_dokumen', 'Hapus barang masuk', 'dropin', "SELECT nomor_dropin FROM drop_ins WHERE id = ?"],
    'handle_delete_do'          => ['hapus_dokumen', 'Hapus delivery order', 'dropout', "SELECT do_number FROM delivery_orders WHERE id = ?"],
    'handle_delete_rumahtangga' => ['hapus_dokumen', 'Hapus pengambilan rumah tangga', 'rumahtangga', "SELECT no_dokumen FROM rumah_tangga WHERE id = ?"],
    'handle_delete_retur'       => ['hapus_dokumen', 'Hapus retur', 'retur', "SELECT return_number FROM returns WHERE id = ?"],
    'handle_delete_opname'      => ['hapus_dokumen', 'Hapus stock opname', 'opname', "SELECT opname_number FROM stock_opname WHERE id = ?"],
    'handle_void_vm_sale'       => ['void_vm', 'Batalkan penjualan VM', 'penjualanvm', "SELECT CONCAT(doc_no, ' (', total_qty, ' pcs, Rp ', FORMAT(expected, 0, 'id_ID'), ')') FROM vm_sales WHERE id = ?"],
    'handle_stock_opname'       => ['opname_selisih', 'Stock opname dengan selisih', 'opname', null],
];

/** Jalankan aksi Gudang yang tersimpan di permintaan. Mengembalikan ['status' => bool, 'message' => string]. */
$approvalRunGudang = function (array $row) use ($gudangCtrl): array {
    $p = json_decode((string)$row['payload'], true) ?: [];
    switch ($row['action']) {
        case 'handle_delete_dropin':      return $gudangCtrl->handleDeleteDropIn((int)($p['id'] ?? 0));
        case 'handle_delete_do':          return $gudangCtrl->handleDeleteDO((int)($p['id'] ?? 0));
        case 'handle_delete_rumahtangga': return $gudangCtrl->handleDeleteRumahTangga((int)($p['id'] ?? 0));
        case 'handle_delete_retur':       return $gudangCtrl->handleDeleteRetur((int)($p['id'] ?? 0));
        case 'handle_delete_opname':      return $gudangCtrl->handleDeleteOpname((int)($p['id'] ?? 0));
        case 'handle_stock_opname':       return $gudangCtrl->handleStockOpname($p, (array)($p['_snapshot'] ?? []));
        case 'handle_void_vm_sale':
            return $gudangCtrl->handleVoidVmSale($p);
    }
    return ['status' => false, 'message' => 'Aksi tidak dikenal.'];
};

// ---------- 1. Status dan eksekusi ----------
if ($action === 'approval_poll') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if ($approvalUserId <= 0) { echo json_encode(['open' => [], 'done' => []]); exit; }
    $done = [];
    foreach (approval_open_for($approvalPortal, $approvalUserId) as $row) {
        if ($row['status'] !== 'approved' || !$gudangCanWrite || !approval_claim((int)$row['id'])) continue;
        try {
            $result = $approvalRunGudang($row);
        } catch (Throwable $e) {
            try { $db->rollback(); } catch (Throwable $ignored) {}
            $result = ['status' => false, 'message' => pesan_galat($e)];
        }
        approval_finish($row, !empty($result['status']), (string)($result['message'] ?? ''));
        $done[] = ['number' => $row['approval_number'], 'description' => $row['description'], 'ok' => !empty($result['status']),
                   'message' => 'Disetujui ' . $row['approved_by_name'] . '. ' . (string)($result['message'] ?? '')];
    }
    foreach (approval_rejected_unseen($approvalPortal, $approvalUserId) as $row) {
        $done[] = ['number' => $row['approval_number'], 'description' => $row['description'], 'ok' => false,
                   'message' => 'Ditolak oleh ' . $row['approved_by_name'] . '. Tidak ada yang diubah.'];
    }
    echo json_encode(['open' => array_map('approval_public', approval_open_for($approvalPortal, $approvalUserId)), 'done' => $done], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- 2. Batalkan permintaan ----------
if ($action === 'approval_cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $ok = $approvalUserId > 0 && approval_cancel((int)($_POST['id'] ?? 0), $approvalPortal, $approvalUserId);
    echo json_encode(['status' => $ok, 'message' => $ok ? 'Permintaan dibatalkan.' : 'Permintaan tidak bisa dibatalkan (sudah diputuskan).']);
    exit;
}

// ---------- 3. Tahan aksi yang wajib disetujui ----------
if (isset($approvalGudangActions[$action]) && $_SERVER['REQUEST_METHOD'] === 'POST' && $gudangCanWrite && $approvalUserId > 0) {
    [$kind, $label, $backTab, $refSql] = $approvalGudangActions[$action];
    if (approval_needed($kind, (string)($approvalActor['role'] ?? ''))) {
        $payload = $_POST;
        unset($payload['csrf_token'], $payload['_snapshot']);
        $reference = ''; $detail = ''; $reason = ''; $hold = true; $error = '';

        if ($action === 'handle_stock_opname') {
            // Opname tanpa selisih langsung disimpan; yang berselisih menunggu persetujuan
            $error = (string)$gudangCtrl->validateStockOpname($payload);
            $diff = $error === '' ? $gudangCtrl->previewOpnameDifferences($payload) : null;
            if ($diff === null) {
                // Isian salah: pesan kesalahan ditampilkan di bawah, permintaan tidak dibuat
            } elseif (!$diff['items']) {
                $hold = false;
            } else {
                $payload['_snapshot'] = $diff['snapshot'];
                $reference = $diff['location'];
                $lines = [];
                foreach (array_slice($diff['items'], 0, 12) as $d) $lines[] = $d['produk'] . ': sistem ' . $d['sistem'] . ', fisik ' . $d['fisik'] . ' (' . ($d['selisih'] > 0 ? '+' : '') . $d['selisih'] . ')';
                if (count($diff['items']) > 12) $lines[] = 'dan ' . (count($diff['items']) - 12) . ' produk lainnya';
                $detail = implode("\n", $lines);
                $reason = trim((string)($payload['notes'] ?? ''));
            }
        } else {
            $refId = (int)($payload['id'] ?? 0);
            $stmt = $db->prepare($refSql);
            $stmt->bind_param('i', $refId);
            $stmt->execute();
            $refRow = $stmt->get_result()->fetch_row();
            $stmt->close();
            if (!$refRow) $error = 'Dokumen tidak ditemukan.';
            $reference = (string)($refRow[0] ?? '');
            if ($action === 'handle_void_vm_sale') {
                $reason = mb_substr(trim((string)($payload['alasan'] ?? '')), 0, 255);
                if (mb_strlen($reason) < 5) $error = 'Tulis alasan pembatalan (minimal 5 huruf).';
            }
        }

        if ($hold) {
            if ($error === '') {
                $already = array_filter(approval_open_for($approvalPortal, $approvalUserId), fn($r) => $r['action'] === $action && $r['payload'] === json_encode($payload, JSON_UNESCAPED_UNICODE));
                if ($already) $error = 'Permintaan yang sama masih menunggu persetujuan.';
            }
            if ($error !== '') {
                $_SESSION['flash_type'] = 'error';
                $_SESSION['flash_msg']  = $error;
            } else {
                $req = approval_create([
                    'kind' => $kind, 'action' => $action, 'portal' => $approvalPortal,
                    'description' => trim($label . ' ' . $reference), 'detail' => $detail, 'reason' => $reason, 'reference' => $reference,
                    'payload' => $payload, 'user_id' => $approvalUserId, 'user_name' => portal_actor_name('Staf gudang'),
                ]);
                $_SESSION['flash_type'] = 'success';
                $_SESSION['flash_msg']  = "Permintaan {$req['approval_number']} menunggu persetujuan admin. \"$label\" dijalankan otomatis setelah disetujui; biarkan halaman ini terbuka.";
            }
            header('Location: gudang.php?tab=' . $backTab . ($action === 'handle_stock_opname' ? '&audit_location_id=' . (int)($payload['location_id'] ?? 1) : ''));
            exit;
        }
    }
}

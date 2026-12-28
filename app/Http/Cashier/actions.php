<?php
/**
 * Portal Kasir: aksi AJAX dan form (checkout, struk, void, buka dan tutup shift).
 */

// ═══════════════════════════════════════════════════════
// API / AJAX & FORM ACTION HANDLERS
// ═══════════════════════════════════════════════════════
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// 1. Checkout Penjualan (AJAX)
if ($action === 'checkout_sale' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawInput = file_get_contents('php://input');
    $jsonData = json_decode($rawInput, true);
    $data     = $jsonData ?: $_POST;

    if (!hash_equals($_SESSION['csrf_token'] ?? '', $data['csrf_token'] ?? '')) {
        header('Content-Type: application/json');
        echo json_encode(['status' => false, 'message' => 'Token keamanan (CSRF) tidak valid. Silakan muat ulang halaman.']);
        exit;
    }

    $data['user_id']          = $userId;
    $data['user_role']        = $userRole;
    $data['created_by_name']  = $userName;
    try {
        $result = $cashierCtrl->processSale($data);
    } catch (Throwable $e) {
        $result = ['status' => false, 'message' => 'Transaksi gagal diproses: ' . pesan_galat($e)];
    }

    header('Content-Type: application/json');
    echo json_encode($result);
    exit;
}

// 2. Ambil Data Struk untuk Reprint (GET AJAX)
if ($action === 'get_receipt' && isset($_GET['invoice_no'])) {
    $invoiceNo = trim($_GET['invoice_no']);
    try {
        $receipt = $cashierCtrl->getReceiptByInvoice($invoiceNo);
        $result  = $receipt
            ? ['status' => true, 'receipt' => $receipt]
            : ['status' => false, 'message' => 'Struk tidak ditemukan untuk nomor invoice tersebut.'];
    } catch (Throwable $e) {
        $result = ['status' => false, 'message' => 'Gagal memuat struk: ' . pesan_galat($e)];
    }

    header('Content-Type: application/json');
    echo json_encode($result);
    exit;
}

// 2b. Persetujuan: status permintaan milik kasir ini; yang sudah disetujui dijalankan di sini
if ($action === 'approval_poll') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $done = [];
    foreach (approval_open_for('cashier', $userId) as $row) {
        if ($row['status'] !== 'approved' || $row['action'] !== 'void_invoice' || !approval_claim((int)$row['id'])) continue;
        $p = json_decode((string)$row['payload'], true) ?: [];
        try {
            $result = $cashierCtrl->voidInvoice((string)($p['invoice_no'] ?? ''), (string)($p['reason'] ?? ''), $userId, $userName, $userRole);
        } catch (Throwable $e) {
            $result = ['status' => false, 'message' => pesan_galat($e)];
        }
        approval_finish($row, !empty($result['status']), (string)($result['message'] ?? ''));
        $done[] = ['number' => $row['approval_number'], 'description' => $row['description'], 'ok' => !empty($result['status']),
                   'message' => 'Disetujui ' . $row['approved_by_name'] . '. ' . (string)($result['message'] ?? '')];
    }
    foreach (approval_rejected_unseen('cashier', $userId) as $row) {
        $done[] = ['number' => $row['approval_number'], 'description' => $row['description'], 'ok' => false,
                   'message' => 'Ditolak oleh ' . $row['approved_by_name'] . '. Transaksi tidak dibatalkan.'];
    }
    echo json_encode(['open' => array_map('approval_public', approval_open_for('cashier', $userId)), 'done' => $done], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($action === 'approval_cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $ok = hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '') && approval_cancel((int)($_POST['id'] ?? 0), 'cashier', $userId);
    echo json_encode(['status' => $ok, 'message' => $ok ? 'Permintaan dibatalkan.' : 'Permintaan tidak bisa dibatalkan (sudah diputuskan).']);
    exit;
}

// 3. Batalkan / Void Transaksi (POST AJAX)
if ($action === 'void_invoice' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        header('Content-Type: application/json');
        echo json_encode(['status' => false, 'message' => 'Token keamanan (CSRF) tidak valid.']);
        exit;
    }

    $invoiceNo = trim($_POST['invoice_no'] ?? '');
    $reason    = trim($_POST['reason'] ?? '');

    // Void yang wajib disetujui: permintaan masuk ke Approval Center, void dijalankan setelah disetujui (lihat approval_poll)
    if (approval_needed('void_kasir', $userRole)) {
        header('Content-Type: application/json');
        $voidReceipt = $invoiceNo !== '' ? $cashierCtrl->getReceiptByInvoice($invoiceNo) : null;
        $sameOpen = array_filter(approval_open_for('cashier', $userId), fn($r) => $r['reference_id'] === $invoiceNo);
        if (!$voidReceipt) {
            echo json_encode(['status' => false, 'message' => 'Struk tidak ditemukan untuk nomor invoice tersebut.']);
        } elseif (mb_strlen($reason) < 5) {
            echo json_encode(['status' => false, 'message' => 'Alasan pembatalan minimal 5 karakter.']);
        } elseif ($sameOpen) {
            echo json_encode(['status' => false, 'message' => 'Void untuk struk ini masih menunggu persetujuan.']);
        } else {
            $lines = [];
            foreach (($voidReceipt['items'] ?? []) as $it) $lines[] = $it['product_name'] . ': ' . (int)$it['qty'] . ' x ' . number_format((float)$it['unit_price'], 0, ',', '.');
            $lines[] = 'Total Rp' . number_format((float)($voidReceipt['total'] ?? 0), 0, ',', '.') . ' · ' . ($voidReceipt['outlet_name'] ?? '-');
            $req = approval_create([
                'kind' => 'void_kasir', 'action' => 'void_invoice', 'portal' => 'cashier',
                'description' => 'Void transaksi ' . $invoiceNo, 'detail' => implode("\n", $lines), 'reason' => $reason, 'reference' => $invoiceNo,
                'payload' => ['invoice_no' => $invoiceNo, 'reason' => $reason], 'user_id' => $userId, 'user_name' => $userName,
            ]);
            echo json_encode([
                'status' => true, 'pending' => true,
                'message' => "Permintaan void {$req['approval_number']} menunggu persetujuan admin. Void dijalankan otomatis setelah disetujui.",
            ]);
        }
        exit;
    }

    try {
        $result = $cashierCtrl->voidInvoice($invoiceNo, $reason, $userId, $userName, $userRole);
    } catch (Throwable $e) {
        $result = ['status' => false, 'message' => 'Gagal membatalkan transaksi: ' . pesan_galat($e)];
    }

    header('Content-Type: application/json');
    echo json_encode($result);
    exit;
}

// 4. Buka Shift Kasir
if ($action === 'open_shift' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg']  = 'Token CSRF tidak valid.';
        header('Location: cashier.php');
        exit;
    }

    $outletId    = (int)($_POST['outlet_id'] ?? 0);
    $openingCash = (float)($_POST['opening_cash'] ?? 0);
    $openingQris = (float)($_POST['opening_qris'] ?? 0);
    $notes       = trim($_POST['notes'] ?? '');

    try {
        if (!$cashierCtrl->isOutletAssigned($userId, $userRole, $outletId)) {
            $result = ['status' => false, 'message' => 'Outlet ini tidak ditugaskan ke akun Anda. Pilih outlet dari daftar atau hubungi admin.'];
        } else {
            $result = $cashierCtrl->openShift($userId, $outletId, $openingCash, $openingQris, $notes, $userName);
        }
    } catch (Throwable $e) {
        $result = ['status' => false, 'message' => 'Gagal membuka shift: ' . pesan_galat($e)];
    }
    $_SESSION['cashier_flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['cashier_flash_msg']  = $result['message'];

    header('Location: cashier.php?outlet_id=' . $outletId);
    exit;
}

// 5. Tutup Shift Kasir
if ($action === 'close_shift' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg']  = 'Token CSRF tidak valid.';
        header('Location: cashier.php');
        exit;
    }

    $sessionId   = (int)($_POST['session_id'] ?? 0);
    $closingCash = (float)($_POST['closing_cash'] ?? 0);
    $closingQris = (float)($_POST['closing_qris'] ?? 0);
    $notes       = trim($_POST['notes'] ?? '');

    try {
        $result = $cashierCtrl->closeShift($sessionId, $userId, $closingCash, $closingQris, $notes, $userName);
    } catch (Throwable $e) {
        $result = ['status' => false, 'message' => 'Gagal menutup shift: ' . pesan_galat($e)];
    }
    $_SESSION['cashier_flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['cashier_flash_msg']  = $result['message'];

    $outletId = (int)($_POST['outlet_id'] ?? 0);
    header('Location: cashier.php?outlet_id=' . $outletId);
    exit;
}

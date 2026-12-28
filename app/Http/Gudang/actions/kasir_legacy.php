<?php
/**
 * Aksi kasir lama yang masih dikirim ke gudang.php (penjualan, buka/tutup shift, koreksi setelah tutup).
 * Halaman kasir baru memakai cashier.php; blok ini dipertahankan untuk form lama.
 */

// 10a. Penjualan Kasir Outlet
if ($action === 'handle_cashier_sale' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int)($posActor['id'] ?? 0);
    $role   = ($posActor['role'] ?? '');
    if (!$userId || !in_array($role, ['kasir', 'staf_gudang'], true)) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Akses kasir tidak valid untuk mencatat penjualan.';
        header('Location: cashier.php');
        exit;
    }

    $productId = (int)($_POST['product_id'] ?? 0);
    $paymentMethod = in_array($_POST['payment_method'] ?? '', ['cash', 'qris'], true) ? $_POST['payment_method'] : 'cash';
    $quantity = max(1, (int)($_POST['quantity'] ?? 1));
    $locationId = (int)($_POST['location_id'] ?? 0);
    if ($posActorIsKasir) {
        if (!in_array($locationId, $cashierAssignedOutletIds, true)) $locationId = (int)($cashierAssignedOutletIds[0] ?? 0);
        $_SESSION['cashier_outlet_id'] = $locationId;
    }
    $notes = trim((string)($_POST['notes'] ?? ''));

    if (!$locationId) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Outlet penjualan wajib dipilih.';
        header('Location: cashier.php');
        exit;
    }

    $product = $db->query("SELECT * FROM produk WHERE id = $productId")->fetch_assoc();
    if (!$product) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Produk yang dipilih tidak ditemukan.';
        header('Location: cashier.php');
        exit;
    }

    // Harga = Harga Jual di Master Produk (bukan dari browser), sama untuk Tunai maupun QRIS
    $unitPrice = (float)produk_harga_jual($product);

    $sessionRes = $db->query("SELECT * FROM cashier_sessions WHERE user_id = $userId AND status IN ('open', 'reopened') ORDER BY opened_at DESC LIMIT 1");
    $session = $sessionRes ? $sessionRes->fetch_assoc() : null;
    if (!$session) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Sesi kasir belum dibuka. Buka shift terlebih dahulu sebelum mencatat penjualan.';
        header('Location: cashier.php');
        exit;
    }

    $sessionId = (int)$session['id'];
    $db->begin_transaction();
    $stockRes = $db->query("SELECT quantity FROM stok_lokasi WHERE location_id = $locationId AND product_id = $productId FOR UPDATE");
    $available = $stockRes ? (int)($stockRes->fetch_assoc()['quantity'] ?? 0) : 0;
    if ($available < $quantity) {
        $db->rollback();
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Stok outlet produk ini tidak mencukupi untuk qty ' . $quantity . '. Available: ' . $available;
        header('Location: cashier.php');
        exit;
    }

    $totalAmount = round($unitPrice * $quantity, 2);
    $refCode = 'TRX-' . date('ymdHis') . '-' . $userId;
    $saleStmt = $db->prepare("INSERT INTO cashier_sales (session_id, user_id, outlet_id, product_id, payment_method, quantity, unit_price, total_amount, sale_date, sold_at, notes, reference_code, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), NOW(), ?, ?, ?)");
    if (!$saleStmt) {
        $db->rollback();
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Gagal menyiapkan transaksi kasir: ' . $db->error;
        header('Location: cashier.php');
        exit;
    }
    $createdBy = (($posActor['username'] ?? '') ?: 'kasir');
    $saleStmt->bind_param('iiiisiddsss', $sessionId, $userId, $locationId, $productId, $paymentMethod, $quantity, $unitPrice, $totalAmount, $notes, $refCode, $createdBy);
    if (!$saleStmt->execute()) {
        $saleError = $saleStmt->error;
        $saleStmt->close();
        $db->rollback();
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Gagal mencatat transaksi kasir: ' . $saleError;
        header('Location: cashier.php');
        exit;
    }
    $saleStmt->close();

    $db->query("UPDATE stok_lokasi SET quantity = quantity - $quantity WHERE location_id = $locationId AND product_id = $productId");
    $mutationNotes = 'Penjualan kasir ' . $refCode . ' di lokasi ' . $locationId;
    $stockType = $paymentMethod;
    $mutationStmt = $db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) VALUES (?, ?, NULL, ?, 'sale', 'cashier_sale', ?, ?, ?, CURDATE(), ?)");
    if (!$mutationStmt) {
        $db->rollback();
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Gagal menyiapkan mutasi stok kasir: ' . $db->error;
        header('Location: cashier.php');
        exit;
    }
    $mutationStmt->bind_param('iiissss', $productId, $locationId, $quantity, $refCode, $mutationNotes, $createdBy, $stockType);
    if (!$mutationStmt->execute()) {
        $mutationError = $mutationStmt->error;
        $mutationStmt->close();
        $db->rollback();
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Gagal mencatat mutasi stok kasir: ' . $mutationError;
        header('Location: cashier.php');
        exit;
    }
    $mutationStmt->close();

    $cashField = $paymentMethod === 'cash' ? 'total_cash_sales' : 'total_qris_sales';
    $db->query("UPDATE cashier_sessions SET $cashField = $cashField + $totalAmount, total_sales = total_sales + $totalAmount, closing_cash = opening_cash + total_cash_sales, closing_qris = opening_qris + total_qris_sales WHERE id = $sessionId");
    $db->commit();

    $_SESSION['cashier_flash_type'] = 'success';
    $_SESSION['cashier_flash_msg'] = 'Transaksi kasir berhasil dicatat untuk ' . htmlspecialchars($product['nama']) . ' (' . $quantity . ' unit, ' . strtoupper($paymentMethod) . ').';
    header('Location: cashier.php');
    exit;
}

// 10a1. Buka Sesi Kasir
if ($action === 'handle_open_cashier_shift' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int)($posActor['id'] ?? 0);
    $role   = ($posActor['role'] ?? '');
    if (!$userId || !in_array($role, ['kasir', 'staf_gudang'], true)) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Akses kasir tidak valid untuk membuka shift.';
        header('Location: cashier.php');
        exit;
    }

    $openSession = $db->query("SELECT * FROM cashier_sessions WHERE user_id = $userId AND status IN ('open', 'reopened') ORDER BY opened_at DESC LIMIT 1");
    $existingSession = $openSession ? $openSession->fetch_assoc() : null;
    if ($existingSession) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Shift kasir masih aktif: ' . htmlspecialchars($existingSession['session_code']) . '. Tutup sesi terlebih dahulu.';
        header('Location: cashier.php');
        exit;
    }

    $locationId = (int)($_POST['location_id'] ?? 0);
    if ($posActorIsKasir) {
        if (!in_array($locationId, $cashierAssignedOutletIds, true)) $locationId = (int)($cashierAssignedOutletIds[0] ?? 0);
        $_SESSION['cashier_outlet_id'] = $locationId;
    }
    $openingCash = (float)($_POST['opening_cash'] ?? 0);
    $openingQris = (float)($_POST['opening_qris'] ?? 0);
    $notes = trim((string)($_POST['notes'] ?? ''));

    $sessionCode = 'CS-' . date('ymd') . '-' . $userId . '-' . nomor_acak();
    $openedBy = (($posActor['nama'] ?? '') ?: 'Kasir');
    $stmt = $db->prepare("INSERT INTO cashier_sessions (user_id, outlet_id, session_code, shift_date, opening_cash, opening_qris, total_cash_sales, total_qris_sales, total_sales, closing_cash, closing_qris, status, opened_by, opened_at, notes) VALUES (?, ?, ?, CURDATE(), ?, ?, 0, 0, 0, 0, 0, 'open', ?, NOW(), ?)");
    if ($stmt) {
        $stmt->bind_param('iisddss', $userId, $locationId, $sessionCode, $openingCash, $openingQris, $openedBy, $notes);
        $stmt->execute();
        $stmt->close();
        $_SESSION['cashier_flash_type'] = 'success';
        $_SESSION['cashier_flash_msg'] = 'Shift kasir berhasil dibuka untuk ' . htmlspecialchars($sessionCode) . '. Saldo awal tersimpan.';
    } else {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Gagal membuka shift kasir: ' . $db->error;
    }
    header('Location: cashier.php');
    exit;
}

// 10a2. Tutup Sesi Kasir
if ($action === 'handle_close_cashier_shift' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int)($posActor['id'] ?? 0);
    $role   = ($posActor['role'] ?? '');
    if (!$userId || !in_array($role, ['kasir', 'staf_gudang'], true)) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Akses kasir tidak valid untuk menutup shift.';
        header('Location: cashier.php');
        exit;
    }

    $db->begin_transaction();
    try {
        $sessionRes = $db->query("SELECT * FROM cashier_sessions WHERE user_id = $userId AND status IN ('open', 'reopened') ORDER BY opened_at DESC LIMIT 1 FOR UPDATE");
        $session = $sessionRes ? $sessionRes->fetch_assoc() : null;
        if (!$session) {
            $db->rollback();
            $_SESSION['cashier_flash_type'] = 'error';
            $_SESSION['cashier_flash_msg'] = 'Tidak ada sesi kasir aktif yang bisa ditutup.';
            header('Location: cashier.php');
            exit;
        }

        $sessionId       = (int)$session['id'];
        $sessionOutletId = (int)($session['outlet_id'] ?? 0);
        $openingCash     = (float)$session['opening_cash'];
        $cashSalesTotal  = (float)$session['total_cash_sales'];
        $qrisSalesTotal  = (float)$session['total_qris_sales'];
        $totalSales      = (float)$session['total_sales'];
        $expectedCashClose = $openingCash + $cashSalesTotal;
        $expectedQrisClose = (float)$session['opening_qris'] + $qrisSalesTotal;
        $closingCash = (float)($_POST['closing_cash'] ?? $expectedCashClose);
        $closingQris = (float)($_POST['closing_qris'] ?? $expectedQrisClose);
        $notes = trim((string)($_POST['notes'] ?? ''));
        $closingBy = (($posActor['nama'] ?? '') ?: 'Kasir');
        $difference = round(($closingCash + $closingQris) - ($expectedCashClose + $expectedQrisClose), 2);

        $closeStmt = $db->prepare("UPDATE cashier_sessions SET closing_cash = ?, closing_qris = ?, status = 'closed', closed_by = ?, closed_at = NOW(), notes = ? WHERE id = ?");
        $closeStmt->bind_param('ddssi', $closingCash, $closingQris, $closingBy, $notes, $sessionId);
        $closeStmt->execute();
        $closeStmt->close();

        $closureStmt = $db->prepare("INSERT INTO cashier_shift_closures (session_id, user_id, outlet_id, opening_cash, closing_cash, cash_sales_total, qris_sales_total, total_sales, difference, notes, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', NOW())");
        $closureStmt->bind_param('iiidddddds', $sessionId, $userId, $sessionOutletId, $openingCash, $closingCash, $cashSalesTotal, $qrisSalesTotal, $totalSales, $difference, $notes);
        $closureStmt->execute();
        $closureStmt->close();

        $auditReason = 'Penutupan sesi kasir ' . $session['session_code'] . ' dengan saldo akhir cash ' . number_format($closingCash, 2, '.', '') . ' dan qris ' . number_format($closingQris, 2, '.', '') . '.';
        $auditIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $auditAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
        $auditStmt = $db->prepare("INSERT INTO cashier_audit_logs (session_id, user_id, action, reason, old_value, new_value, ip_address, user_agent, created_at) VALUES (?, ?, 'shift_close', ?, NULL, NULL, ?, ?, NOW())");
        $auditStmt->bind_param('iisss', $sessionId, $userId, $auditReason, $auditIp, $auditAgent);
        $auditStmt->execute();
        $auditStmt->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Gagal menutup shift kasir: ' . pesan_galat($e);
        header('Location: cashier.php');
        exit;
    }

    $_SESSION['cashier_flash_type'] = 'success';
    $_SESSION['cashier_flash_msg'] = 'Shift kasir berhasil ditutup. Saldo akhir tersinkron otomatis: Rp ' . number_format($closingCash, 0, ',', '.') . ' tunai dan Rp ' . number_format($closingQris, 0, ',', '.') . ' QRIS.';
    header('Location: cashier.php');
    exit;
}

// 10a3. Edit Data Kasir Setelah Tutup dengan Alasan
if ($action === 'handle_edit_cashier_sale_after_close' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int)($posActor['id'] ?? 0);
    $role   = ($posActor['role'] ?? '');
    if (!$userId || !in_array($role, ['kasir', 'staf_gudang'], true)) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Akses kasir tidak valid untuk mengedit transaksi.';
        header('Location: cashier.php');
        exit;
    }

    $saleId = (int)($_POST['sale_id'] ?? 0);
    $newQty = max(1, (int)($_POST['quantity'] ?? 1));
    $newUnitPrice = (float)($_POST['unit_price'] ?? 0);
    $newMethod = in_array($_POST['payment_method'] ?? '', ['cash', 'qris'], true) ? $_POST['payment_method'] : 'cash';
    $reason = trim((string)($_POST['edit_reason'] ?? ''));
    if (!$saleId || !$reason) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Data transaksi dan alasan edit wajib diisi.';
        header('Location: cashier.php');
        exit;
    }

    if ($newUnitPrice <= 0) {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Harga satuan baru wajib lebih dari 0.';
        header('Location: cashier.php');
        exit;
    }

    // Hanya transaksi milik user ini, dari sesi miliknya sendiri yang sudah ditutup/dibuka ulang,
    // dan (untuk kasir) dari outlet yang ditugaskan kepadanya.
    $saleRes = $db->query("SELECT cs.*, ses.user_id AS session_user_id, ses.status AS session_status
                               FROM cashier_sales cs
                               JOIN cashier_sessions ses ON ses.id = cs.session_id
                               WHERE cs.id = $saleId LIMIT 1");
    $sale = $saleRes ? $saleRes->fetch_assoc() : null;
    $saleDenied = '';
    if (!$sale) {
        $saleDenied = 'Transaksi kasir tidak ditemukan.';
    } elseif ((int)$sale['user_id'] !== $userId || (int)$sale['session_user_id'] !== $userId) {
        $saleDenied = 'Transaksi ini bukan milik akun Anda, jadi tidak bisa diedit.';
    } elseif (!in_array($sale['session_status'], ['closed', 'reopened'], true)) {
        $saleDenied = 'Edit pasca tutup hanya untuk transaksi dari sesi yang sudah ditutup.';
    } elseif ($posActorIsKasir && !in_array((int)$sale['outlet_id'], $cashierAssignedOutletIds, true)) {
        $saleDenied = 'Transaksi ini berasal dari outlet yang tidak ditugaskan kepada Anda.';
    }
    if ($saleDenied !== '') {
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = $saleDenied;
        header('Location: cashier.php');
        exit;
    }

    $oldMethod = $sale['payment_method'];
    $oldQty = (int)$sale['quantity'];
    $oldTotal = (float)$sale['total_amount'];
    $newTotal = round($newUnitPrice * $newQty, 2);
    $oldCashImpact = ($oldMethod === 'cash') ? $oldTotal : 0;
    $oldQrisImpact = ($oldMethod === 'qris') ? $oldTotal : 0;
    $newCashImpact = ($newMethod === 'cash') ? $newTotal : 0;
    $newQrisImpact = ($newMethod === 'qris') ? $newTotal : 0;
    $qtyDelta = $newQty - $oldQty;
    $saleOutletId  = (int)$sale['outlet_id'];
    $saleProductId = (int)$sale['product_id'];
    $saleSessionId = (int)$sale['session_id'];
    $db->begin_transaction();
    try {
        if ($qtyDelta > 0) {
            $stockRes = $db->query("SELECT quantity FROM stok_lokasi WHERE location_id = $saleOutletId AND product_id = $saleProductId FOR UPDATE");
            $stockRow = $stockRes ? $stockRes->fetch_assoc() : null;
            $available = (int)($stockRow['quantity'] ?? 0);
            if ($available < $qtyDelta) {
                $db->rollback();
                $_SESSION['cashier_flash_type'] = 'error';
                $_SESSION['cashier_flash_msg'] = 'Stok outlet tidak cukup untuk menambah qty transaksi. Tersedia: ' . $available;
                header('Location: cashier.php');
                exit;
            }
        }

        $saleNotes = (string)($_POST['notes'] ?? '');
        $updSale = $db->prepare("UPDATE cashier_sales SET quantity = ?, unit_price = ?, total_amount = ?, payment_method = ?, notes = ? WHERE id = ?");
        $updSale->bind_param('iddssi', $newQty, $newUnitPrice, $newTotal, $newMethod, $saleNotes, $saleId);
        $updSale->execute();
        $updSale->close();
        $db->query("UPDATE cashier_sessions SET total_cash_sales = total_cash_sales - $oldCashImpact + $newCashImpact, total_qris_sales = total_qris_sales - $oldQrisImpact + $newQrisImpact, total_sales = total_sales - $oldTotal + $newTotal, closing_cash = opening_cash + total_cash_sales, closing_qris = opening_qris + total_qris_sales WHERE id = $saleSessionId");
        if ($qtyDelta > 0) {
            $db->query("UPDATE stok_lokasi SET quantity = quantity - $qtyDelta WHERE location_id = $saleOutletId AND product_id = $saleProductId");
        } elseif ($qtyDelta < 0) {
            $db->query("UPDATE stok_lokasi SET quantity = quantity + " . abs($qtyDelta) . " WHERE location_id = $saleOutletId AND product_id = $saleProductId");
        }

        if ($qtyDelta !== 0) {
            $editMutationRef = 'SALE-EDIT-' . $saleId . '-' . date('ymdHis');
            $editMutationNotes = 'Koreksi qty transaksi kasir #' . $saleId . ': ' . $reason;
            $editSource = $qtyDelta > 0 ? $saleOutletId : null;
            $editDestination = $qtyDelta < 0 ? $saleOutletId : null;
            $editQuantity = abs($qtyDelta);
            $editCreatedBy = (($posActor['username'] ?? '') ?: 'kasir');
            $editMutation = $db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) VALUES (?, ?, ?, ?, 'adjustment', 'cashier_sale_edit', ?, ?, ?, CURDATE(), 'cash')");
            $editMutation->bind_param('iiiisss', $saleProductId, $editSource, $editDestination, $editQuantity, $editMutationRef, $editMutationNotes, $editCreatedBy);
            $editMutation->execute();
            $editMutation->close();
        }

        $oldJson = json_encode(['old_method' => $oldMethod, 'old_qty' => $oldQty, 'old_total' => $oldTotal]);
        $newJson = json_encode(['new_method' => $newMethod, 'new_qty' => $newQty, 'new_total' => $newTotal]);
        $auditIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $auditAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
        $auditStmt = $db->prepare("INSERT INTO cashier_audit_logs (session_id, user_id, action, reason, old_value, new_value, ip_address, user_agent, created_at) VALUES (?, ?, 'sale_edit', ?, ?, ?, ?, ?, NOW())");
        $auditStmt->bind_param('iisssss', $saleSessionId, $userId, $reason, $oldJson, $newJson, $auditIp, $auditAgent);
        $auditStmt->execute();
        $auditStmt->close();
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        $_SESSION['cashier_flash_type'] = 'error';
        $_SESSION['cashier_flash_msg'] = 'Gagal memperbarui transaksi kasir: ' . pesan_galat($e);
        header('Location: cashier.php');
        exit;
    }

    $_SESSION['cashier_flash_type'] = 'success';
    $_SESSION['cashier_flash_msg'] = 'Transaksi kasir berhasil diperbarui dengan alasan edit yang tercatat.';
    header('Location: cashier.php');
    exit;
}

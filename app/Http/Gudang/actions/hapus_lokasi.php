<?php
/**
 * Aksi hapus dokumen dan data master, serta kelola titik (outlet dan VM).
 */

// 10-del-p. Hapus Produk
if ($action === 'handle_delete_product') {
    $prodId = (int)($_POST['id'] ?? 0);
    $result = $gudangCtrl->handleDeleteProduct($prodId);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=produk');
    exit;
}

// 10-del-v. Hapus Vendor
if ($action === 'handle_delete_vendor') {
    $vendorId = (int)($_POST['id'] ?? 0);
    $result = $gudangCtrl->handleDeleteVendor($vendorId);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=vendor');
    exit;
}

// 10-del-di. Hapus Dokumen Drop-In
if ($action === 'handle_delete_dropin') {
    $diId = (int)($_POST['id'] ?? 0);
    $result = $gudangCtrl->handleDeleteDropIn($diId);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=dropin');
    exit;
}

// 10-del-do. Hapus Surat Jalan DO
if ($action === 'handle_delete_do') {
    $doId = (int)($_POST['id'] ?? 0);
    $result = $gudangCtrl->handleDeleteDO($doId);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=dropout');
    exit;
}

// 11a. Tambah Lokasi Baru
if ($action === 'handle_add_lokasi' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code    = strtoupper(trim((string)($_POST['code'] ?? '')));
    $name    = trim((string)($_POST['name'] ?? ''));
    $type    = in_array($_POST['type'] ?? '', ['outlet','vm']) ? $_POST['type'] : 'outlet';
    $payment = in_array($_POST['payment_method'] ?? '', ['cash','qris']) ? $_POST['payment_method'] : (($type === 'vm') ? 'qris' : 'cash');
    $desc    = trim((string)($_POST['description'] ?? ''));
    $cap     = (int)($_POST['capacity'] ?? 0);
    $status  = 'active';

    if ($code && $name) {
        $stmt = $db->prepare("INSERT INTO locations (code, name, type, payment_method, description, capacity, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param('sssssis', $code, $name, $type, $payment, $desc, $cap, $status);
            $ok = $stmt->execute();
            $stmt->close();
        } else {
            $ok = false;
        }
        $_SESSION['flash_type'] = $ok ? 'success' : 'error';
        $_SESSION['flash_msg']  = $ok ? "Lokasi $code - $name berhasil ditambahkan dengan alokasi $payment." : 'Gagal menambah lokasi: ' . $db->error;
    } else {
        $_SESSION['flash_type'] = 'error';
        $_SESSION['flash_msg']  = 'Kode dan nama lokasi wajib diisi.';
    }
    header('Location: gudang.php?tab=lokasi'); exit;
}

// 11b. Edit Lokasi
if ($action === 'handle_edit_lokasi' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id      = (int)($_POST['id'] ?? 0);
    $code    = strtoupper(trim((string)($_POST['code'] ?? '')));
    $name    = trim((string)($_POST['name'] ?? ''));
    $type    = in_array($_POST['type'] ?? '', ['outlet','vm']) ? $_POST['type'] : 'outlet';
    $payment = in_array($_POST['payment_method'] ?? '', ['cash','qris']) ? $_POST['payment_method'] : (($type === 'vm') ? 'qris' : 'cash');
    $desc    = trim((string)($_POST['description'] ?? ''));
    $cap     = (int)($_POST['capacity'] ?? 0);
    $rawStatus = (string)($_POST['status'] ?? $_POST['is_active'] ?? 'active');
    $status = in_array($rawStatus, ['active', 'inactive', 'maintenance'], true) ? $rawStatus : (((int)$rawStatus === 0) ? 'inactive' : 'active');

    if ($id && $code && $name) {
        $stmt = $db->prepare("UPDATE locations SET code = ?, name = ?, type = ?, payment_method = ?, description = ?, capacity = ?, status = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param('sssssisi', $code, $name, $type, $payment, $desc, $cap, $status, $id);
            $ok = $stmt->execute();
            $stmt->close();
        } else {
            $ok = false;
        }
        $_SESSION['flash_type'] = $ok ? 'success' : 'error';
        $_SESSION['flash_msg']  = $ok ? "Lokasi $code berhasil diperbarui dengan alokasi $payment." : 'Gagal edit lokasi: ' . $db->error;
    } else {
        $_SESSION['flash_type'] = 'error';
        $_SESSION['flash_msg']  = 'Data tidak lengkap.';
    }
    header('Location: gudang.php?tab=lokasi'); exit;
}

// 11c. Toggle Status Lokasi
if ($action === 'handle_toggle_lokasi') {
    $id = (int)($_POST['id'] ?? 0);
    $rawStatus = (string)($_POST['status'] ?? $_POST['is_active'] ?? 'active');
    $status = in_array($rawStatus, ['active', 'inactive', 'maintenance'], true) ? $rawStatus : (((int)$rawStatus === 0) ? 'inactive' : 'active');
    if ($id) {
        $stmt = $db->prepare("UPDATE locations SET status = ? WHERE id = ?");
        $stmt->bind_param('si', $status, $id);
        $stmt->execute();
        $stmt->close();
        $label = $status === 'active' ? 'diaktifkan' : ($status === 'maintenance' ? 'diubah ke perawatan' : 'dinonaktifkan');
        $_SESSION['flash_type'] = 'success';
        $_SESSION['flash_msg']  = "Status lokasi berhasil $label.";
    } else {
        $_SESSION['flash_type'] = 'error';
        $_SESSION['flash_msg']  = 'Lokasi yang akan diubah statusnya tidak dikenali.';
    }
    header('Location: gudang.php?tab=lokasi'); exit;
}

// 11d. Hapus Lokasi (hanya yang belum punya riwayat/stok/kasir; Gudang Sentral tidak bisa)
if ($action === 'handle_delete_lokasi') {
    $result = $gudangCtrl->handleDeleteLokasi((int)($_POST['id'] ?? 0));
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=lokasi'); exit;
}

// 10-del-rt. Hapus Konsumsi Rumah Tangga
if ($action === 'handle_delete_rumahtangga') {
    $rtId = (int)($_POST['id'] ?? 0);
    $result = $gudangCtrl->handleDeleteRumahTangga($rtId);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=rumahtangga');
    exit;
}

// 10-del-ret. Hapus Dokumen Retur
if ($action === 'handle_delete_retur') {
    $retId = (int)($_POST['id'] ?? 0);
    $result = $gudangCtrl->handleDeleteRetur($retId);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=retur');
    exit;
}

// 10-del-op. Hapus Dokumen Stock Opname
if ($action === 'handle_delete_opname') {
    $opId = (int)($_POST['id'] ?? 0);
    $result = $gudangCtrl->handleDeleteOpname($opId);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=opname');
    exit;
}

<?php
/**
 * Persetujuan (approval) transaksi sensitif.
 *
 * Aksi tertentu tidak langsung dijalankan: permintaannya disimpan di approval_requests dan diputuskan dari
 * Admin > Approval Center. Setelah disetujui, aksi dijalankan oleh pemohonnya sendiri (lewat halaman yang
 * sedang dibukanya), sehingga pelaku yang tercatat di audit tetap orang yang meminta.
 *
 * Jenis yang bisa diwajibkan, masing-masing punya saklar di Admin > Pengaturan sistem:
 *   void_kasir      void transaksi kasir
 *   void_vm         pembatalan dokumen penjualan VM
 *   hapus_dokumen   hapus dokumen Gudang (barang masuk, DO, rumah tangga, retur, stock opname)
 *   opname_selisih  stock opname yang jumlah fisiknya berbeda dari stok sistem
 */

const APPROVAL_KINDS = ['void_kasir', 'void_vm', 'hapus_dokumen', 'opname_selisih'];

/** Apakah aksi jenis ini harus menunggu persetujuan. Super admin tidak perlu persetujuan. */
function approval_needed(string $kind, string $role = ''): bool {
    if (!in_array($kind, APPROVAL_KINDS, true) || $role === 'super_admin') return false;
    $stmt = getDbConnection()->prepare("SELECT value FROM settings WHERE key_name = ? LIMIT 1");
    $key = 'approval_' . $kind;
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return $row === null || (string)$row[0] !== '0';   // bawaan: wajib disetujui
}

function approval_portal_label(string $portal): string {
    return ['gudang' => 'Gudang', 'cashier' => 'Kasir', 'admin' => 'Admin'][$portal] ?? ucfirst($portal);
}

/**
 * Simpan satu permintaan berstatus pending.
 * $r: kind, action, portal, description, detail (teks rincian), reason, reference, payload (array), user_id, user_name
 */
function approval_create(array $r): array {
    $db = getDbConnection();
    $number  = 'APR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $payload = json_encode($r['payload'] ?? [], JSON_UNESCAPED_UNICODE);
    $detail  = (string)($r['detail'] ?? '');
    $reason  = (string)($r['reason'] ?? '');
    $ref     = (string)($r['reference'] ?? '');
    $userId  = (int)$r['user_id'];
    $stmt = $db->prepare("INSERT INTO approval_requests
        (approval_number, type, reference_id, reference_type, description, old_value, alasan, requested_by, requested_by_name, requested_at, status, action, portal, payload)
        VALUES (?, 'custom', ?, ?, ?, ?, ?, ?, ?, NOW(), 'pending', ?, ?, ?)");
    $stmt->bind_param('ssssssissss', $number, $ref, $r['kind'], $r['description'], $detail, $reason, $userId, $r['user_name'], $r['action'], $r['portal'], $payload);
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();
    return $db->query("SELECT * FROM approval_requests WHERE id = $id")->fetch_assoc();
}

/**
 * Catat keputusan. Hanya permintaan yang masih menunggu yang bisa diputuskan.
 * Mengembalikan baris terbaru bila berhasil, null bila sudah diputuskan sebelumnya atau tidak ada.
 */
function approval_decide(int $id, bool $approve, string $byName, int $byId, string $notes = ''): ?array {
    $db = getDbConnection();
    $status = $approve ? 'approved' : 'rejected';
    $stmt = $db->prepare("UPDATE approval_requests SET status = ?, approved_by = ?, approved_by_name = ?, approved_at = NOW(), notes_admin = ?, decided_via = 'admin'
                          WHERE id = ? AND status = 'pending'");
    $stmt->bind_param('sissi', $status, $byId, $byName, $notes, $id);
    $stmt->execute();
    $changed = $stmt->affected_rows === 1;
    $stmt->close();
    return $changed ? $db->query("SELECT * FROM approval_requests WHERE id = $id")->fetch_assoc() : null;
}

/** Permintaan milik pengguna ini yang masih berjalan: menunggu, atau sudah disetujui tetapi belum dijalankan. */
function approval_open_for(string $portal, int $userId): array {
    $stmt = getDbConnection()->prepare("SELECT * FROM approval_requests
        WHERE portal = ? AND requested_by = ? AND (status = 'pending' OR (status = 'approved' AND exec_status IS NULL))
        ORDER BY id ASC");
    $stmt->bind_param('si', $portal, $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Permintaan milik pengguna ini yang baru saja ditolak dan belum diberitahukan ke pemohonnya. */
function approval_rejected_unseen(string $portal, int $userId): array {
    $db = getDbConnection();
    $stmt = $db->prepare("SELECT * FROM approval_requests WHERE portal = ? AND requested_by = ? AND status = 'rejected' AND exec_status IS NULL ORDER BY id ASC");
    $stmt->bind_param('si', $portal, $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as $r) $db->query("UPDATE approval_requests SET exec_status = 'seen' WHERE id = " . (int)$r['id']);
    return $rows;
}

/** Ambil hak menjalankan satu permintaan yang sudah disetujui. Benar hanya untuk satu pemanggil. */
function approval_claim(int $id): bool {
    $db = getDbConnection();
    $db->query("UPDATE approval_requests SET exec_status = 'running' WHERE id = $id AND status = 'approved' AND exec_status IS NULL");
    return $db->affected_rows === 1;
}

function approval_finish(array $row, bool $ok, string $message): void {
    $db = getDbConnection();
    $state = $ok ? 'ok' : 'failed';
    $stmt = $db->prepare("UPDATE approval_requests SET exec_status = ?, exec_message = ?, executed_at = NOW() WHERE id = ?");
    $id = (int)$row['id'];
    $stmt->bind_param('ssi', $state, $message, $id);
    $stmt->execute();
    $stmt->close();
}

/** Pemohon membatalkan permintaannya sendiri selama masih menunggu. */
function approval_cancel(int $id, string $portal, int $userId): bool {
    $db = getDbConnection();
    $stmt = $db->prepare("UPDATE approval_requests SET status = 'cancelled', approved_at = NOW() WHERE id = ? AND portal = ? AND requested_by = ? AND status = 'pending'");
    $stmt->bind_param('isi', $id, $portal, $userId);
    $stmt->execute();
    $ok = $stmt->affected_rows === 1;
    $stmt->close();
    return $ok;
}

/** Bentuk ringkas satu permintaan untuk dikirim ke browser pemohon. */
function approval_public(array $row): array {
    return [
        'id' => (int)$row['id'], 'number' => $row['approval_number'], 'description' => $row['description'],
        'status' => $row['status'], 'requested_at' => date('d/m/Y H:i', strtotime((string)$row['requested_at'])),
    ];
}

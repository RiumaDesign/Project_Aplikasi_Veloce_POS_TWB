<?php

namespace App\Controllers\Cashier\Concerns;

use DateTime;
use DateTimeImmutable;
use DomainException;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use mysqli;
use mysqli_result;
use mysqli_sql_exception;
use mysqli_stmt;

/**
 * Shift kasir: buka, tutup, shift aktif, dan riwayat.
 *
 * Bagian dari CashierController; method di sini memakai properti dan helper kelas itu.
 */
trait Shifts
{
    /**
     * Dapatkan sesi shift kasir yang sedang aktif (open/reopened)
     */
    public function getActiveShift(int $userId, int $outletId = 0): ?array
    {
        $userId = (int)$userId;
        $sql = "SELECT cs.*, l.name as outlet_name, l.code as outlet_code, u.nama as cashier_name
                FROM cashier_sessions cs
                LEFT JOIN locations l ON l.id = cs.outlet_id
                LEFT JOIN users u ON u.id = cs.user_id
                WHERE cs.user_id = $userId AND cs.status IN ('open', 'reopened')";
        if ($outletId > 0) {
            $sql .= " AND cs.outlet_id = $outletId";
        }
        $sql .= " ORDER BY cs.opened_at DESC LIMIT 1";

        $res = $this->db->query($sql);
        if ($res && $res->num_rows > 0) {
            $shift = $res->fetch_assoc();
            $sessionId = (int)$shift['id'];
            $trxCountRes = $this->db->query("SELECT COUNT(DISTINCT reference_code) FROM cashier_sales WHERE session_id = $sessionId");
            $shift['trx_count'] = $trxCountRes ? (int)$trxCountRes->fetch_row()[0] : 0;
            return $shift;
        }

        // Tidak ada fallback ke outlet lain: pemanggil yang butuh "shift aktif di mana pun"
        // memanggil dengan $outletId = 0.
        return null;
    }

    /**
     * Buka Shift Kasir Baru
     */
    public function openShift(int $userId, int $outletId, float $openingCash, float $openingQris, string $notes, string $openedBy): array
    {
        $userId = (int)$userId;
        $outletId = (int)$outletId;

        // Cek jika sudah ada shift aktif
        $active = $this->getActiveShift($userId);
        if ($active) {
            return [
                'status' => false,
                'message' => 'Anda masih memiliki shift aktif: ' . htmlspecialchars($active['session_code']) . '. Tutup shift terlebih dahulu sebelum membuka yang baru.'
            ];
        }

        if ($outletId <= 0) {
            return ['status' => false, 'message' => 'Outlet/Lokasi penjualan wajib dipilih.'];
        }

        $sessionCode = 'CS-' . date('ymd') . '-' . $userId . '-' . nomor_acak();

        $this->db->begin_transaction();
        try {
            $stmt = $this->db->prepare("INSERT INTO cashier_sessions
                (user_id, outlet_id, session_code, shift_date, opening_cash, opening_qris, total_cash_sales, total_qris_sales, total_sales, closing_cash, closing_qris, status, opened_by, opened_at, notes)
                VALUES (?, ?, ?, CURDATE(), ?, ?, 0, 0, 0, ?, ?, 'open', ?, NOW(), ?)");
            if (!$stmt) {
                throw new RuntimeException('Gagal mempersiapkan query: ' . $this->db->error);
            }

            $stmt->bind_param('iisddddss', $userId, $outletId, $sessionCode, $openingCash, $openingQris, $openingCash, $openingQris, $openedBy, $notes);
            if (!$stmt->execute()) {
                throw new RuntimeException('Gagal membuka shift: ' . $stmt->error);
            }
            $newId = $stmt->insert_id;
            $stmt->close();

            // Audit log
            $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $auditReason = "Buka shift kasir $sessionCode dengan modal tunai Rp " . number_format($openingCash, 0, ',', '.');
            $this->db->query("INSERT INTO cashier_audit_logs (session_id, user_id, action, reason, ip_address, user_agent, created_at)
                VALUES ($newId, $userId, 'shift_open', '" . $this->db->real_escape_string($auditReason) . "', '" . $this->db->real_escape_string($ip) . "', '" . $this->db->real_escape_string($ua) . "', NOW())");

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Gagal membuka shift: ' . pesan_galat($e)];
        }

        return [
            'status' => true,
            'message' => "Shift kasir berhasil dibuka dengan kode $sessionCode.",
            'session_id' => $newId,
            'session_code' => $sessionCode
        ];
    }

    /**
     * Tutup Shift Kasir & Rekonsiliasi Kas
     */
    public function closeShift(int $sessionId, int $userId, float $closingCash, float $closingQris, string $notes, string $closedBy): array
    {
        $sessionId = (int)$sessionId;
        $userId = (int)$userId;

        if ($sessionId <= 0 || $userId <= 0) {
            return ['status' => false, 'message' => 'Sesi shift tidak valid.'];
        }

        $notesSafe = $this->db->real_escape_string($notes);
        $closedBySafe = $this->db->real_escape_string($closedBy);

        $this->db->begin_transaction();
        try {
            // Kasir hanya boleh menutup shift miliknya sendiri. Baris dikunci agar total tidak berubah saat ditutup.
            $res = $this->db->query("SELECT * FROM cashier_sessions
                                     WHERE id = $sessionId AND user_id = $userId AND status IN ('open', 'reopened')
                                     FOR UPDATE");
            $session = $res ? $res->fetch_assoc() : null;
            if (!$session) {
                $this->db->rollback();
                return ['status' => false, 'message' => 'Sesi shift tidak ditemukan, bukan milik Anda, atau sudah ditutup.'];
            }

            $openingCash = (float)$session['opening_cash'];
            $openingQris = (float)$session['opening_qris'];
            $cashSales = (float)$session['total_cash_sales'];
            $qrisSales = (float)$session['total_qris_sales'];
            $totalSales = (float)$session['total_sales'];

            $expectedCash = $openingCash + $cashSales;
            $expectedQris = $openingQris + $qrisSales;
            $difference = round(($closingCash + $closingQris) - ($expectedCash + $expectedQris), 2);

            $updateSql = "UPDATE cashier_sessions
                          SET closing_cash = $closingCash,
                              closing_qris = $closingQris,
                              status = 'closed',
                              closed_by = '$closedBySafe',
                              closed_at = NOW(),
                              notes = CONCAT(COALESCE(notes,''), ' | Tutup: ', '$notesSafe')
                          WHERE id = $sessionId AND user_id = $userId";
            if (!$this->db->query($updateSql)) {
                throw new RuntimeException('Gagal memperbarui status shift: ' . $this->db->error);
            }

            // Catat ke cashier_shift_closures
            $outletId = (int)($session['outlet_id'] ?? 0);
            $closureStmt = $this->db->prepare("INSERT INTO cashier_shift_closures
                (session_id, user_id, outlet_id, opening_cash, closing_cash, cash_sales_total, qris_sales_total, total_sales, difference, notes, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', NOW())");
            if (!$closureStmt) {
                throw new RuntimeException('Gagal mempersiapkan data penutupan shift: ' . $this->db->error);
            }
            $closureStmt->bind_param('iiidddddds', $sessionId, $userId, $outletId, $openingCash, $closingCash, $cashSales, $qrisSales, $totalSales, $difference, $notes);
            if (!$closureStmt->execute()) {
                throw new RuntimeException('Gagal menyimpan data penutupan shift: ' . $closureStmt->error);
            }
            $closureStmt->close();

            // Audit log
            $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $auditReason = "Tutup shift {$session['session_code']}. Fisik Kas: Rp " . number_format($closingCash, 0, ',', '.') . ", QRIS: Rp " . number_format($closingQris, 0, ',', '.') . ", Selisih: Rp " . number_format($difference, 0, ',', '.');
            $this->db->query("INSERT INTO cashier_audit_logs (session_id, user_id, action, reason, ip_address, user_agent, created_at)
                VALUES ($sessionId, $userId, 'shift_close', '" . $this->db->real_escape_string($auditReason) . "', '" . $this->db->real_escape_string($ip) . "', '" . $this->db->real_escape_string($ua) . "', NOW())");

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Gagal menutup shift: ' . pesan_galat($e)];
        }

        return [
            'status' => true,
            'message' => "Shift kasir {$session['session_code']} berhasil ditutup. Rekonsiliasi kas tercatat.",
            'session_code' => $session['session_code'],
            'expected_cash' => $expectedCash,
            'closing_cash' => $closingCash,
            'difference' => $difference,
            'total_sales' => $totalSales,
            // rincian untuk notifikasi tutup shift
            'outlet_id' => (int)($session['outlet_id'] ?? 0),
            'opening_cash' => $openingCash,
            'opening_qris' => $openingQris,
            'cash_sales' => $cashSales,
            'qris_sales' => $qrisSales,
            'closing_qris' => $closingQris
        ];
    }

    /**
     * Riwayat shift kasir milik user (untuk modal Laporan Shift)
     */
    public function getShiftHistory(int $userId, int $limit = 10): array
    {
        $userId = (int)$userId;
        $limit  = max(1, min(50, (int)$limit));

        $sql = "SELECT cs.id, cs.session_code, cs.status, cs.opened_at, cs.closed_at,
                       cs.opening_cash, cs.total_cash_sales, cs.total_qris_sales, cs.total_sales,
                       cs.closing_cash, cs.closing_qris, l.name AS outlet_name
                FROM cashier_sessions cs
                LEFT JOIN locations l ON l.id = cs.outlet_id
                WHERE cs.user_id = $userId
                ORDER BY cs.opened_at DESC
                LIMIT $limit";

        $rows = [];
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException('Gagal memuat riwayat shift: ' . $this->db->error);
        }
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    }
}

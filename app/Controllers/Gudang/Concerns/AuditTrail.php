<?php

namespace App\Controllers\Gudang\Concerns;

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
 * Jejak audit Portal Gudang: pencatatan aktivitas dan pembacaan log.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait AuditTrail
{
    /**
     * =========================================================================
     * 1. AUDIT TRAIL LOGGING TERPUSAT
     * =========================================================================
     */
    public function logActivity($modul, $aktivitas, $dataInfo, $oldValue = null, $newValue = null, $userId = null, $userName = null) {
        if ($userId === null) $userId = $this->currentUserId();
        if ($userName === null) $userName = $this->currentUserName();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        // Token keamanan form tidak ikut dicatat di audit
        if (is_array($oldValue)) unset($oldValue['csrf_token'], $oldValue['action']);
        if (is_array($newValue)) unset($newValue['csrf_token'], $newValue['action']);
        $oldJson = is_array($oldValue) ? json_encode($oldValue, JSON_UNESCAPED_UNICODE) : (string)$oldValue;
        $newJson = is_array($newValue) ? json_encode($newValue, JSON_UNESCAPED_UNICODE) : (string)$newValue;
        if ($oldValue === null) $oldJson = null;
        if ($newValue === null) $newJson = null;

        $stmt = $this->db->prepare("INSERT INTO audit_logs (waktu, user_id, user_nama, modul, aktivitas, data_info, old_value, new_value, ip_address) VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("isssssss", $userId, $userName, $modul, $aktivitas, $dataInfo, $oldJson, $newJson, $ip);
            $stmt->execute();
            $stmt->close();
        }
    }

    public function getAuditTrail($filters = []) {
        $where = ["1=1"];
        $params = [];
        $types = "";

        if (!empty($filters['modul']) && $filters['modul'] !== 'all') {
            $where[] = "modul = ?";
            $params[] = $filters['modul'];
            $types .= "s";
        }
        if (!empty($filters['aktivitas']) && $filters['aktivitas'] !== 'all') {
            $where[] = "aktivitas = ?";
            $params[] = $filters['aktivitas'];
            $types .= "s";
        }
        if (!empty($filters['q'])) {
            $where[] = "(data_info LIKE ? OR user_nama LIKE ?)";
            $qLike = "%" . $filters['q'] . "%";
            $params[] = $qLike;
            $params[] = $qLike;
            $types .= "ss";
        }
        // Rentang tanggal (Y-m-d, sudah divalidasi riwayat_periode); batas 500 saat difilter, 200 tanpa filter
        $limit = 200;
        if (!empty($filters['from']) && !empty($filters['to'])) {
            $where[] = "waktu >= ? AND waktu < DATE_ADD(?, INTERVAL 1 DAY)";
            $params[] = $filters['from'];
            $params[] = $filters['to'];
            $types .= "ss";
            $limit = 500;
        }

        $whereClause = implode(" AND ", $where);
        $sql = "SELECT * FROM audit_logs WHERE $whereClause ORDER BY id DESC LIMIT $limit";

        if (!empty($params)) {
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
        } else {
            $res = $this->db->query($sql);
        }

        $logs = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $logs[] = $r;
            }
        }
        return $logs;
    }

    public function getAuditSummaryKpis() {
        $qTotal = $this->db->query("SELECT COUNT(*) as cnt FROM audit_logs");
        $total = (int)($qTotal ? $qTotal->fetch_assoc()['cnt'] : 0);

        $qToday = $this->db->query("SELECT COUNT(*) as cnt FROM audit_logs WHERE DATE(waktu) = CURDATE()");
        $today = (int)($qToday ? $qToday->fetch_assoc()['cnt'] : 0);

        $qUpdates = $this->db->query("SELECT COUNT(*) as cnt FROM audit_logs WHERE aktivitas = 'UPDATE'");
        $updates = (int)($qUpdates ? $qUpdates->fetch_assoc()['cnt'] : 0);

        $qCritical = $this->db->query("SELECT COUNT(*) as cnt FROM audit_logs WHERE aktivitas IN ('DELETE', 'RETUR')");
        $critical = (int)($qCritical ? $qCritical->fetch_assoc()['cnt'] : 0);

        return [
            'total'    => $total,
            'today'    => $today,
            'updates'  => $updates,
            'critical' => $critical
        ];
    }
}

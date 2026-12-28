<?php

namespace App\Controllers\Admin\Concerns;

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
 * Pembacaan audit trail Admin.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait AuditLogs
{
    // ====================================================================
    // AUDIT TRAIL
    // ====================================================================

    /**
     * Tiga catatan digabung menjadi satu buku audit:
     * activity_logs (login dan aksi Admin), audit_logs (transaksi dan master data Gudang),
     * cashier_audit_logs (buka/tutup shift dan void Kasir). Kolom disamakan dengan activity_logs.
     */
    private const AUDIT_UNION = "(
        SELECT CONCAT('S-', al.id) AS id, al.username, al.role, al.module, al.action, al.description,
               al.old_value, al.new_value, al.ip_address, al.user_agent, al.status, al.created_at, 'Sistem' AS sumber
        FROM activity_logs al
        UNION ALL
        SELECT CONCAT('G-', g.id), COALESCE(NULLIF(g.user_nama, ''), u.username, '-'), COALESCE(r.name, 'gudang'), g.modul, g.aktivitas, g.data_info,
               g.old_value, g.new_value, g.ip_address, '', IF(g.aktivitas = 'FAILED', 'failed', 'success'), g.waktu, 'Gudang'
        FROM audit_logs g LEFT JOIN users u ON u.id = g.user_id LEFT JOIN roles r ON r.id = u.role_id
        UNION ALL
        SELECT CONCAT('K-', c.id), COALESCE(u.username, '-'), COALESCE(r.name, 'kasir'), 'Kasir', c.action, c.reason,
               c.old_value, c.new_value, c.ip_address, c.user_agent, 'success', c.created_at, 'Kasir'
        FROM cashier_audit_logs c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN roles r ON r.id = u.role_id
    ) t";

    public function getAuditLogs(array $filters = [], int $page = 1, int $per_page = 50): array
    {
        $str = fn($k) => is_string($filters[$k] ?? null) ? trim($filters[$k]) : '';
        $where = "WHERE 1=1";
        if ($str('module') !== '') {
            $m = $this->db->real_escape_string($str('module'));
            $where .= " AND t.module = '$m'";
        }
        if ($str('username') !== '') {
            $u = $this->db->real_escape_string($str('username'));
            $where .= " AND t.username LIKE '%$u%'";
        }
        if ($str('date_from') !== '') {
            $df = $this->db->real_escape_string($str('date_from'));
            $where .= " AND DATE(t.created_at) >= '$df'";
        }
        if ($str('date_to') !== '') {
            $dt = $this->db->real_escape_string($str('date_to'));
            $where .= " AND DATE(t.created_at) <= '$dt'";
        }
        if ($str('status') !== '') {
            $st = $this->db->real_escape_string($str('status'));
            $where .= " AND t.status = '$st'";
        }

        $page   = max(1, $page);
        $offset = ($page - 1) * $per_page;
        $total  = (int)($this->db->query("SELECT COUNT(*) FROM " . self::AUDIT_UNION . " $where")->fetch_row()[0] ?? 0);
        $res    = $this->db->query("SELECT * FROM " . self::AUDIT_UNION . " $where ORDER BY t.created_at DESC, t.id DESC LIMIT $per_page OFFSET $offset");
        $rows   = [];
        if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;

        return ['data' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $per_page,
                'total_pages' => ceil($total / $per_page)];
    }

    /** Daftar modul yang benar-benar punya catatan, untuk pilihan filter. */
    public function getAuditModules(): array
    {
        $res = $this->db->query("SELECT DISTINCT t.module FROM " . self::AUDIT_UNION . " WHERE t.module IS NOT NULL AND t.module <> '' ORDER BY t.module");
        $out = [];
        if ($res) while ($r = $res->fetch_row()) $out[] = (string)$r[0];
        return $out;
    }
}

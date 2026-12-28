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
 * Deteksi anomali stok (tidak ditampilkan di menu, dipertahankan untuk data lama).
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait Anomalies
{
    // ====================================================================
    // ANOMALY DETECTION
    // ====================================================================

    /**
     * Scan & generate anomali baru secara otomatis
     */
    public function scanAnomalies(): int
    {
        $generated = 0;
        $db        = $this->db;

        // 1. Stok kritis
        $threshold = (int)$this->getSetting('stok_kritis_threshold', 3);
        $res = $db->query(
            "SELECT p.id, p.nama AS nama_produk,
             COALESCE(SUM(sb.qty_tersedia),0) AS total_stok
             FROM produk p
             LEFT JOIN stok_batches sb ON sb.produk_id=p.id AND sb.status='available'
             WHERE p.status='active'
             GROUP BY p.id HAVING total_stok <= $threshold AND total_stok > 0"
        );
        if ($res) while ($r = $res->fetch_assoc()) {
            $pid = (int)$r['id'];
            $chk = $db->query("SELECT id FROM anomaly_logs WHERE type='stok_kritis' AND product_id=$pid AND status='open'");
            if ($chk && $chk->num_rows === 0) {
                $desc = $db->real_escape_string("Stok kritis: {$r['nama_produk']}, sisa {$r['total_stok']} unit");
                $data = $db->real_escape_string(json_encode($r));
                $db->query("INSERT INTO anomaly_logs (type,severity,product_id,description,data_json) VALUES ('stok_kritis','high',$pid,'$desc','$data')");
                $db->query("INSERT INTO notifications (user_id,type,title,message,icon,link) VALUES (0,'stok_kritis','Stok Kritis','$desc','warning','admin.php?tab=monitoring')");
                $generated++;
            }
        }

        // 2. Stok habis
        $res = $db->query(
            "SELECT p.id, p.nama AS nama_produk
             FROM produk p WHERE p.status='active'
             AND COALESCE((SELECT SUM(sb.qty_tersedia) FROM stok_batches sb WHERE sb.produk_id=p.id AND sb.status='available'),0) = 0"
        );
        if ($res) while ($r = $res->fetch_assoc()) {
            $pid = (int)$r['id'];
            $chk = $db->query("SELECT id FROM anomaly_logs WHERE type='stok_habis' AND product_id=$pid AND status='open'");
            if ($chk && $chk->num_rows === 0) {
                $desc = $db->real_escape_string("Stok habis: {$r['nama_produk']}");
                $db->query("INSERT INTO anomaly_logs (type,severity,product_id,description) VALUES ('stok_habis','critical',$pid,'$desc')");
                $db->query("INSERT INTO notifications (user_id,type,title,message,icon,link) VALUES (0,'stok_habis','Stok Habis','$desc','x-circle','admin.php?tab=monitoring')");
                $generated++;
            }
        }

        // 3. Near-expired
        $exp_days = (int)$this->getSetting('exp_warning_days', 30);
        $res = $db->query(
            "SELECT sb.id, sb.tanggal_exp AS expired_date, sb.qty_tersedia,
             sb.sumber_stok, p.nama AS nama_produk, p.id AS pid
             FROM stok_batches sb
             JOIN produk p ON p.id = sb.produk_id
             WHERE sb.tanggal_exp BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $exp_days DAY)
               AND sb.qty_tersedia > 0 AND sb.status='available'"
        );
        if ($res) while ($r = $res->fetch_assoc()) {
            $pid = (int)$r['pid'];
            $chk = $db->query("SELECT id FROM anomaly_logs WHERE type='expired_dekat' AND product_id=$pid AND status='open'");
            if ($chk && $chk->num_rows === 0) {
                $desc = $db->real_escape_string("Expired dekat: {$r['nama_produk']}, exp {$r['expired_date']} sisa {$r['qty_tersedia']} unit ({$r['sumber_stok']})");
                $db->query("INSERT INTO anomaly_logs (type,severity,product_id,description) VALUES ('expired_dekat','medium',$pid,'$desc')");
                $generated++;
            }
        }

        return $generated;
    }

    public function getAnomalies(string $status = 'open', int $limit = 50): array
    {
        $s   = $this->db->real_escape_string($status);
        $res = $this->db->query(
            "SELECT al.*, p.nama AS nama_produk, '' AS kode_produk
             FROM anomaly_logs al
             LEFT JOIN produk p ON p.id = al.product_id
             WHERE al.status='$s' ORDER BY al.created_at DESC LIMIT $limit"
        );
        $rows = [];
        if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
        return $rows;
    }

    public function resolveAnomaly(int $id): array
    {
        $admin_id = (int)($_SESSION['admin_id'] ?? 0);
        if ($id <= 0) return ['success'=>false,'message'=>'ID anomali tidak valid.'];
        $this->db->query("UPDATE anomaly_logs SET status='resolved', resolved_by=$admin_id, resolved_at=NOW() WHERE id=$id AND status <> 'resolved'");
        if ($this->db->affected_rows < 1) {
            return ['success'=>false,'message'=>'Anomali tidak ditemukan atau sudah ditandai selesai.'];
        }
        $this->log($admin_id, $_SESSION['admin_username']??'', $_SESSION['admin_role']??'', 'anomaly', 'resolve', "Resolve anomaly ID $id");
        return ['success'=>true,'message'=>'Anomali telah ditandai selesai.'];
    }
}

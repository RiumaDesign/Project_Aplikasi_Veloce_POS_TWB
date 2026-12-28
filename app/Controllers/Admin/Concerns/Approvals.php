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
 * Approval center.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait Approvals
{
    // ====================================================================
    // APPROVAL CENTER
    // ====================================================================

    public function getApprovalList(string $status = 'pending', int $limit = 50): array
    {
        $status = $this->db->real_escape_string($status);
        $sql = "SELECT * FROM approval_requests WHERE status='$status' ORDER BY requested_at DESC LIMIT $limit";
        $res = $this->db->query($sql);
        $rows = [];
        if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
        return $rows;
    }

    /** Jumlah permintaan yang menunggu dan keterangan permintaan terbarunya. */
    public function getPendingApprovalSummary(): array
    {
        $count  = (int)$this->db->query("SELECT COUNT(*) FROM approval_requests WHERE status='pending'")->fetch_row()[0];
        $latest = $count ? $this->db->query("SELECT description FROM approval_requests WHERE status='pending' ORDER BY id DESC LIMIT 1")->fetch_row()[0] : '';
        return ['count' => $count, 'latest' => (string)$latest];
    }

    public function handleApprovalAction(array $post): array
    {
        $id       = (int)($post['approval_id'] ?? 0);
        $action   = $post['action_type'] ?? ''; // 'approve' or 'reject' ('action' dipakai router admin.php)
        $notes    = trim($post['notes_admin'] ?? '');
        $admin_id = (int)($_SESSION['admin_id'] ?? 0);
        $admin_nm = $_SESSION['admin_nama'] ?? 'Administrator';

        if (!in_array($action, ['approve','reject'])) return ['success'=>false,'message'=>'Aksi tidak valid.'];
        if ($id <= 0) return ['success'=>false,'message'=>'ID approval tidak valid.'];

        $row = $this->db->query("SELECT * FROM approval_requests WHERE id=$id AND status='pending'")->fetch_assoc();
        if (!$row) return ['success'=>false,'message'=>'Permintaan approval tidak ditemukan atau sudah diproses.'];

        // Pemisahan wewenang: pemohon tidak boleh memutuskan permintaannya sendiri
        if ((int)$row['requested_by'] === $admin_id) return ['success'=>false,'message'=>'Permintaan Anda sendiri harus diputuskan oleh orang lain.'];

        if (!approval_decide($id, $action === 'approve', $admin_nm, $admin_id, $notes))
            return ['success'=>false,'message'=>'Permintaan sudah diputuskan oleh orang lain.'];

        $verb = ($action === 'approve') ? 'Disetujui' : 'Ditolak';
        $this->log($admin_id, $_SESSION['admin_username'] ?? '', $_SESSION['admin_role'] ?? '', 'approval', $action,
            "$verb approval #{$row['approval_number']}: {$row['description']}");

        return ['success'=>true, 'message'=>"Approval berhasil $verb."];
    }
}

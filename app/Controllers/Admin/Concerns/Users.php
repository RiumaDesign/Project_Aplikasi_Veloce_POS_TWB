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
 * Manajemen akun pengguna dan penugasan outlet kasir.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait Users
{
    // ====================================================================
    // USER MANAGEMENT
    // ====================================================================

    public function getUsers(): array
    {
        // Kolom eksplisit: password_hash, IP login, dan catatan internal tidak pernah dikirim ke view
        $res  = $this->db->query("SELECT u.id, u.nama, u.username, u.email, u.role_id, u.status, u.last_login, u.login_attempts, u.created_at,
            r.name as role_name, r.description as role_desc,
            (SELECT GROUP_CONCAT(cuo.outlet_id ORDER BY cuo.outlet_id) FROM cashier_user_outlets cuo WHERE cuo.user_id=u.id) AS outlet_ids
            FROM users u JOIN roles r ON r.id=u.role_id ORDER BY u.id ASC");
        $rows = [];
        if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
        return $rows;
    }

    public function getRoles(): array
    {
        $res  = $this->db->query("SELECT r.*,
                (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS perm_count,
                (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count,
                (SELECT GROUP_CONCAT(rp.permission_id ORDER BY rp.permission_id) FROM role_permissions rp WHERE rp.role_id = r.id) AS permission_ids
            FROM roles r ORDER BY r.is_system DESC, r.id ASC");
        $rows = [];
        if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
        return $rows;
    }

    /** Role ber-hak istimewa: super_admin atau role apa pun yang memegang role.manage. */
    private function isPrivilegedRole(int $role_id): bool
    {
        $stmt = $this->db->prepare(
            "SELECT r.name = 'super_admin'
                    OR EXISTS (SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
                               WHERE rp.role_id = r.id AND p.code = 'role.manage')
             FROM roles r WHERE r.id = ?"
        );
        $stmt->bind_param('i', $role_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();
        return (bool)($row[0] ?? false);
    }

    private function roleExists(int $role_id): bool
    {
        return $this->safeQueryInt("SELECT COUNT(*) FROM roles WHERE id=" . (int)$role_id) > 0;
    }

    private function countActiveSuperAdmins(int $excludeUserId = 0): int
    {
        return $this->safeQueryInt(
            "SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id
             WHERE r.name='super_admin' AND u.status='active' AND u.id <> " . (int)$excludeUserId
        );
    }

    public function handleCreateUser(array $post): array
    {
        $nama     = trim($post['nama'] ?? '');
        $username = trim($post['username'] ?? '');
        $email    = trim($post['email'] ?? '');
        $password = trim($post['password'] ?? '');
        $role_id  = (int)($post['role_id'] ?? 0);
        $status   = $post['status'] ?? 'active';
        $outletIds = $this->parseOutletIds($post['outlet_ids'] ?? '');

        if (!$nama || !$username || !$password || !$role_id)
            return ['success'=>false,'message'=>'Nama, username, password, dan role wajib diisi.'];

        if (!in_array($status, self::USER_STATUSES, true))
            return ['success'=>false,'message'=>'Status akun tidak valid.'];
        if (!$this->roleExists($role_id))
            return ['success'=>false,'message'=>'Role tidak ditemukan.'];
        if ($this->isPrivilegedRole($role_id) && !$this->can('role.manage'))
            return ['success'=>false,'message'=>'Hanya pemegang izin kelola role yang dapat membuat akun Super Admin atau role setara.'];

        if (!$this->validateCashierOutlets($role_id, $outletIds)) {
            return ['success'=>false,'message'=>'Akun kasir wajib memiliki minimal satu outlet atau VM aktif.'];
        }

        // Cek duplikat
        $check = $this->db->prepare("SELECT id FROM users WHERE username=?");
        $check->bind_param('s', $username); $check->execute();
        if ($check->get_result()->num_rows > 0) return ['success'=>false,'message'=>"Username '$username' sudah digunakan."];
        $check->close();

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $stmt = $this->db->prepare("INSERT INTO users (nama,username,email,password_hash,role_id,status) VALUES (?,?,?,?,?,?)");
        $stmt->bind_param('ssssis', $nama, $username, $email, $hash, $role_id, $status);
        if ($stmt->execute()) {
            $new_id = $stmt->insert_id; $stmt->close();
            $this->saveCashierOutlets($new_id, $role_id, $outletIds);
            $this->log($_SESSION['admin_id']??0, $_SESSION['admin_username']??'', $_SESSION['admin_role']??'', 'user', 'create', "Buat user: $username (role_id: $role_id)");
            return ['success'=>true,'message'=>"User '$username' berhasil dibuat.",'id'=>$new_id];
        }
        $stmt->close();
        return ['success'=>false,'message'=>'Gagal menyimpan: '.$this->db->error];
    }

    public function handleUpdateUser(array $post): array
    {
        $id       = (int)($post['user_id'] ?? 0);
        $nama     = trim($post['nama'] ?? '');
        $email    = trim($post['email'] ?? '');
        $role_id  = (int)($post['role_id'] ?? 0);
        $status   = $post['status'] ?? 'active';
        $password = trim($post['password'] ?? '');
        $outletIds = $this->parseOutletIds($post['outlet_ids'] ?? '');

        if (!$id || !$nama || !$role_id) return ['success'=>false,'message'=>'Data tidak lengkap.'];

        if (!in_array($status, self::USER_STATUSES, true))
            return ['success'=>false,'message'=>'Status akun tidak valid.'];
        if (!$this->roleExists($role_id))
            return ['success'=>false,'message'=>'Role tidak ditemukan.'];

        $cur = $this->db->query("SELECT u.role_id, u.status, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=$id")->fetch_assoc();
        if (!$cur) return ['success'=>false,'message'=>'User tidak ditemukan.'];

        $roleChanged   = (int)$cur['role_id'] !== $role_id;
        $statusChanged = $cur['status'] !== $status;

        // Akun ber-hak istimewa (sekarang atau sesudah diubah) hanya boleh disentuh pemegang role.manage
        if (($this->isPrivilegedRole((int)$cur['role_id']) || $this->isPrivilegedRole($role_id)) && !$this->can('role.manage'))
            return ['success'=>false,'message'=>'Hanya pemegang izin kelola role yang dapat mengubah akun Super Admin atau role setara.'];

        if ($id === (int)($_SESSION['admin_id'] ?? -1) && ($roleChanged || $statusChanged))
            return ['success'=>false,'message'=>'Tidak dapat mengubah role atau status akun sendiri.'];

        $newRoleName = $roleChanged
            ? ($this->db->query("SELECT name FROM roles WHERE id=$role_id")->fetch_row()[0] ?? '')
            : $cur['role_name'];
        if ($cur['role_name'] === 'super_admin' && $cur['status'] === 'active'
            && ($newRoleName !== 'super_admin' || $status !== 'active')
            && $this->countActiveSuperAdmins($id) === 0) {
            return ['success'=>false,'message'=>'Tidak dapat menurunkan atau menonaktifkan satu-satunya Super Admin aktif.'];
        }

        if (!$this->validateCashierOutlets($role_id, $outletIds)) {
            return ['success'=>false,'message'=>'Akun kasir wajib memiliki minimal satu outlet atau VM aktif.'];
        }

        if ($password) {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost'=>12]);
            $stmt = $this->db->prepare("UPDATE users SET nama=?,email=?,role_id=?,status=?,password_hash=?,updated_at=NOW() WHERE id=?");
            $stmt->bind_param('ssissi', $nama,$email,$role_id,$status,$hash,$id);
        } else {
            $stmt = $this->db->prepare("UPDATE users SET nama=?,email=?,role_id=?,status=?,updated_at=NOW() WHERE id=?");
            $stmt->bind_param('ssisi', $nama,$email,$role_id,$status,$id);
        }
        if ($stmt->execute()) {
            $stmt->close();
            $this->saveCashierOutlets($id, $role_id, $outletIds);
            $this->log($_SESSION['admin_id']??0,$_SESSION['admin_username']??'',$_SESSION['admin_role']??'','user','update',"Update user ID $id");
            return ['success'=>true,'message'=>'User berhasil diperbarui.'];
        }
        $stmt->close();
        return ['success'=>false,'message'=>'Gagal update: '.$this->db->error];
    }

    private function parseOutletIds($raw): array
    {
        $values = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (!is_array($values)) $values = [];
        $values = array_map('intval', $values);
        $values = array_values(array_unique(array_filter($values, static fn($value) => $value > 0)));
        return $values;
    }

    private function validateCashierOutlets(int $roleId, array $outletIds): bool
    {
        $roleStmt = $this->db->prepare("SELECT name FROM roles WHERE id=?");
        if (!$roleStmt) return false;
        $roleStmt->bind_param('i', $roleId);
        $roleStmt->execute();
        $role = $roleStmt->get_result()->fetch_assoc()['name'] ?? '';
        $roleStmt->close();
        if ($role !== 'kasir') return count($outletIds) === 0;
        if (!$outletIds) return false;

        $placeholders = implode(',', array_fill(0, count($outletIds), '?'));
        $types = str_repeat('i', count($outletIds));
        $outletStmt = $this->db->prepare("SELECT COUNT(*) AS total FROM locations WHERE id IN ($placeholders) AND type IN ('outlet','vm') AND COALESCE(status,'active')='active'");
        if (!$outletStmt) return false;
        $outletStmt->bind_param($types, ...$outletIds);
        $outletStmt->execute();
        $valid = (int)$outletStmt->get_result()->fetch_assoc()['total'] === count($outletIds);
        $outletStmt->close();
        return $valid;
    }

    private function saveCashierOutlets(int $userId, int $roleId, array $outletIds): void
    {
        $this->db->query("DELETE FROM cashier_user_outlets WHERE user_id=" . (int)$userId);
        foreach ($outletIds as $outletId) {
            $stmt = $this->db->prepare("INSERT INTO cashier_user_outlets (user_id, outlet_id) VALUES (?, ?)");
            if ($stmt) {
                $stmt->bind_param('ii', $userId, $outletId);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    public function handleDeleteUser(int $id): array
    {
        // Cegah hapus diri sendiri
        if ($id === (int)($_SESSION['admin_id'] ?? -1))
            return ['success'=>false,'message'=>'Tidak dapat menghapus akun sendiri.'];
        // Cegah hapus super_admin terakhir
        $row = $this->db->query("SELECT u.username, u.role_id, r.name as rname FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=$id")->fetch_assoc();
        if (!$row) return ['success'=>false,'message'=>'User tidak ditemukan.'];
        if ($this->isPrivilegedRole((int)$row['role_id']) && !$this->can('role.manage'))
            return ['success'=>false,'message'=>'Hanya pemegang izin kelola role yang dapat menghapus akun Super Admin atau role setara.'];
        if ($row['rname'] === 'super_admin') {
            $cnt = (int)($this->db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='super_admin' AND u.status='active'")->fetch_row()[0] ?? 0);
            if ($cnt <= 1) return ['success'=>false,'message'=>'Tidak dapat menghapus satu-satunya Super Admin aktif.'];
        }
        // Penugasan outlet kasir dan status baca notifikasi tidak punya FK ke users,
        // jadi dihapus bersama user dalam satu transaksi.
        // DDL pembuatan tabel dijalankan sebelum transaksi karena DDL melakukan commit implisit.
        $this->ensureNotificationReadsTable();
        $this->db->begin_transaction();
        try {
            $this->db->query("DELETE FROM cashier_user_outlets WHERE user_id=$id");
            $this->db->query("DELETE FROM notification_reads WHERE user_id=$id");
            $this->db->query("DELETE FROM users WHERE id=$id");
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        $this->log($_SESSION['admin_id']??0,$_SESSION['admin_username']??'',$_SESSION['admin_role']??'','user','delete',"Hapus user: {$row['username']}");
        return ['success'=>true,'message'=>"User '{$row['username']}' berhasil dihapus."];
    }
}

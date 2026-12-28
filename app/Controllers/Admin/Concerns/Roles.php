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
 * Role dan izin: sinkronisasi sesi, daftar izin, tambah, ubah, hapus role.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait Roles
{
    /**
     * Muat ulang role & izin admin yang sedang login dari database di setiap request,
     * sehingga perubahan izin role langsung berlaku tanpa login ulang.
     * Akun yang dihapus, dinonaktifkan, dikunci, atau dipindah ke role operasional dikeluarkan dari Admin Portal.
     */
    public function refreshSessionPermissions(): void
    {
        if (!$this->syncAdminSession()) {
            $this->abortJsonIfAjax(401, 'Akses Admin Portal untuk akun ini sudah tidak berlaku. Silakan masuk kembali.');
            header('Location: login.php?panel=admin&reason=not_logged_in'); exit;
        }
    }

    /**
     * Inti refreshSessionPermissions tanpa redirect, dipakai juga oleh gudang.php.
     * Mengembalikan false (dan menghapus semua kunci sesi admin_*) bila akun admin sudah tidak berlaku.
     */
    public function syncAdminSession(): bool
    {
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        $stmt = $this->db->prepare("SELECT u.status, u.role_id, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?");
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || $row['status'] !== 'active' || in_array($row['role_name'], self::OPERATIONAL_ROLES, true)) {
            foreach (array_keys($_SESSION) as $key) {
                if (str_starts_with((string)$key, 'admin_')) unset($_SESSION[$key]);
            }
            return false;
        }

        $_SESSION['admin_role']        = $row['role_name'];
        $_SESSION['admin_role_id']     = (int)$row['role_id'];
        $_SESSION['admin_permissions'] = $this->getRolePermissionCodes((int)$row['role_id']);
        return true;
    }

    /** Daftar kode izin milik sebuah role. */
    public function getRolePermissionCodes(int $roleId): array
    {
        $stmt = $this->db->prepare("SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? ORDER BY p.id");
        $stmt->bind_param('i', $roleId);
        $stmt->execute();
        $res = $stmt->get_result();
        $codes = [];
        while ($r = $res->fetch_row()) $codes[] = $r[0];
        $stmt->close();
        return $codes;
    }

    /** Seluruh izin, diurutkan per modul sesuai urutan kemunculan modul. */
    public function getPermissions(): array
    {
        $res = $this->db->query("SELECT id, code, module, description FROM permissions ORDER BY id ASC");
        $rows = [];
        if ($res) while ($r = $res->fetch_assoc()) { $r['id'] = (int)$r['id']; $rows[] = $r; }
        return $rows;
    }

    /** id => code untuk semua izin. */
    private function permissionCodeMap(): array
    {
        $map = [];
        foreach ($this->getPermissions() as $p) $map[$p['id']] = $p['code'];
        return $map;
    }

    private function parsePermissionIds($raw): array
    {
        $values = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (!is_array($values)) return [];
        $ids = [];
        foreach ($values as $v) {
            if (is_int($v) || (is_string($v) && ctype_digit($v))) $ids[] = (int)$v;
            else $ids[] = -1; // nilai bukan angka dianggap izin tidak dikenal
        }
        $ids = array_values(array_unique($ids));
        sort($ids);
        return $ids;
    }

    /** Validasi nama & deskripsi. Mengembalikan pesan error atau ''. */
    private function validateRoleFields(string $name, string $description): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]{2,39}$/', $name))
            return 'Nama role harus 3 sampai 40 karakter, diawali huruf kecil, dan hanya berisi huruf kecil, angka, atau garis bawah (contoh: kepala_outlet).';
        if ($description === '')
            return 'Deskripsi role wajib diisi.';
        if (mb_strlen($description) > 255)
            return 'Deskripsi role maksimal 255 karakter.';
        return '';
    }

    private function roleNameTaken(string $name, int $excludeId = 0): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM roles WHERE name = ? AND id <> ?");
        $stmt->bind_param('si', $name, $excludeId);
        $stmt->execute();
        $taken = (int)$stmt->get_result()->fetch_row()[0] > 0;
        $stmt->close();
        return $taken;
    }

    /** Role milik admin yang sedang login, dibaca langsung dari tabel users. */
    private function currentAdminRoleId(): int
    {
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        $stmt = $this->db->prepare("SELECT role_id FROM users WHERE id = ?");
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();
        return (int)($row[0] ?? 0);
    }

    /**
     * Izin yang baru ditambahkan harus dimiliki admin yang menambahkannya,
     * agar pemegang role.manage tidak bisa memberi izin yang tidak ia punya.
     */
    private function ungrantableCodes(array $addedIds, array $codeMap): array
    {
        $own = $_SESSION['admin_permissions'] ?? [];
        $bad = [];
        foreach ($addedIds as $id) {
            if (!in_array($codeMap[$id], $own, true)) $bad[] = $codeMap[$id];
        }
        return $bad;
    }

    private function writeRolePermissions(int $roleId, array $permissionIds): void
    {
        $del = $this->db->prepare("DELETE FROM role_permissions WHERE role_id = ?");
        $del->bind_param('i', $roleId);
        $del->execute();
        $del->close();
        if (!$permissionIds) return;
        $ins = $this->db->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
        foreach ($permissionIds as $pid) {
            $ins->bind_param('ii', $roleId, $pid);
            $ins->execute();
        }
        $ins->close();
    }

    private function logRoleChange(string $action, string $desc, ?array $old, ?array $new): void
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $this->log(
            (int)($_SESSION['admin_id'] ?? 0), $_SESSION['admin_username'] ?? '', $_SESSION['admin_role'] ?? '',
            'role', $action, $desc,
            $old === null ? '' : json_encode($old, $flags),
            $new === null ? '' : json_encode($new, $flags)
        );
    }

    private function codesFor(array $ids, array $codeMap): array
    {
        $codes = [];
        foreach ($ids as $id) if (isset($codeMap[$id])) $codes[] = $codeMap[$id];
        return $codes;
    }

    public function handleCreateRole(array $post): array
    {
        if (!$this->can('role.manage'))
            return ['success'=>false,'message'=>'Anda tidak memiliki izin untuk mengelola role.'];

        $name        = trim((string)($post['name'] ?? ''));
        $description = trim((string)($post['description'] ?? ''));
        $permIds     = $this->parsePermissionIds($post['permission_ids'] ?? '[]');

        if ($err = $this->validateRoleFields($name, $description))
            return ['success'=>false,'message'=>$err];

        $codeMap = $this->permissionCodeMap();
        if (array_diff($permIds, array_keys($codeMap)))
            return ['success'=>false,'message'=>'Ada izin yang tidak dikenal. Muat ulang halaman lalu coba lagi.'];
        if (!$permIds)
            return ['success'=>false,'message'=>'Pilih minimal satu izin untuk role baru.'];
        if ($bad = $this->ungrantableCodes($permIds, $codeMap))
            return ['success'=>false,'message'=>'Anda hanya dapat memberikan izin yang Anda miliki sendiri: ' . implode(', ', $bad) . '.'];
        if ($this->roleNameTaken($name))
            return ['success'=>false,'message'=>"Nama role '$name' sudah digunakan."];

        $this->db->begin_transaction();
        try {
            $stmt = $this->db->prepare("INSERT INTO roles (name, description, is_system) VALUES (?, ?, 0)");
            $stmt->bind_param('ss', $name, $description);
            $stmt->execute();
            $roleId = (int)$stmt->insert_id;
            $stmt->close();
            $this->writeRolePermissions($roleId, $permIds);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            if ((int)$e->getCode() === 1062) return ['success'=>false,'message'=>"Nama role '$name' sudah digunakan."];
            throw $e;
        }

        $codes = $this->codesFor($permIds, $codeMap);
        $this->logRoleChange('create', "Buat role: $name (" . count($codes) . " izin)", null,
            ['name'=>$name, 'description'=>$description, 'permissions'=>$codes]);
        return ['success'=>true,'message'=>"Role '" . str_replace('_', ' ', $name) . "' berhasil dibuat.",'id'=>$roleId];
    }

    public function handleUpdateRole(array $post): array
    {
        if (!$this->can('role.manage'))
            return ['success'=>false,'message'=>'Anda tidak memiliki izin untuk mengelola role.'];

        $roleId      = (int)($post['role_id'] ?? 0);
        $name        = trim((string)($post['name'] ?? ''));
        $description = trim((string)($post['description'] ?? ''));
        $permIds     = $this->parsePermissionIds($post['permission_ids'] ?? '[]');

        $stmt = $this->db->prepare("SELECT id, name, description, is_system FROM roles WHERE id = ?");
        $stmt->bind_param('i', $roleId);
        $stmt->execute();
        $role = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$role) return ['success'=>false,'message'=>'Role tidak ditemukan.'];

        $isSystem = (int)$role['is_system'] === 1;
        if ($isSystem && $name !== $role['name'])
            return ['success'=>false,'message'=>'Nama role sistem tidak dapat diubah.'];
        if ($err = $this->validateRoleFields($isSystem ? 'valid_name' : $name, $description))
            return ['success'=>false,'message'=>$err];

        $codeMap = $this->permissionCodeMap();
        if (array_diff($permIds, array_keys($codeMap)))
            return ['success'=>false,'message'=>'Ada izin yang tidak dikenal. Muat ulang halaman lalu coba lagi.'];

        if ($role['name'] === self::FULL_ACCESS_ROLE) {
            if (array_diff(array_keys($codeMap), $permIds))
                return ['success'=>false,'message'=>'Role super admin wajib memiliki seluruh izin. Izinnya tidak dapat dikurangi.'];
            $permIds = array_keys($codeMap);
            sort($permIds);
        }
        if (!$isSystem && !$permIds)
            return ['success'=>false,'message'=>'Pilih minimal satu izin untuk role ini.'];

        $oldIds = array_map('intval', array_column(
            $this->db->query("SELECT permission_id FROM role_permissions WHERE role_id = " . $roleId)->fetch_all(MYSQLI_ASSOC),
            'permission_id'
        ));
        sort($oldIds);
        $added   = array_values(array_diff($permIds, $oldIds));
        $removed = array_values(array_diff($oldIds, $permIds));

        if ($bad = $this->ungrantableCodes($added, $codeMap))
            return ['success'=>false,'message'=>'Anda hanya dapat memberikan izin yang Anda miliki sendiri: ' . implode(', ', $bad) . '.'];

        $ownRole = $roleId === $this->currentAdminRoleId();
        if ($ownRole) {
            $lost = array_intersect(self::SELF_LOCKOUT_PERMISSIONS, $this->codesFor($removed, $codeMap));
            if ($lost)
                return ['success'=>false,'message'=>'Izin ' . implode(' dan ', $lost) . ' tidak dapat dicabut dari role yang sedang Anda pakai, agar Anda tidak kehilangan akses pengelolaan.'];
        }

        if (!$isSystem && $this->roleNameTaken($name, $roleId))
            return ['success'=>false,'message'=>"Nama role '$name' sudah digunakan."];
        $newName = $isSystem ? $role['name'] : $name;

        $this->db->begin_transaction();
        try {
            $stmt = $this->db->prepare("UPDATE roles SET name = ?, description = ? WHERE id = ?");
            $stmt->bind_param('ssi', $newName, $description, $roleId);
            $stmt->execute();
            $stmt->close();
            $this->writeRolePermissions($roleId, $permIds);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            if ((int)$e->getCode() === 1062) return ['success'=>false,'message'=>"Nama role '$name' sudah digunakan."];
            throw $e;
        }

        if ($ownRole) {
            $_SESSION['admin_role']        = $newName;
            $_SESSION['admin_permissions'] = $this->getRolePermissionCodes($roleId);
        }

        $addedCodes   = $this->codesFor($added, $codeMap);
        $removedCodes = $this->codesFor($removed, $codeMap);
        $summary = [];
        if ($newName !== $role['name'])           $summary[] = "nama {$role['name']} menjadi $newName";
        if ($description !== $role['description']) $summary[] = 'deskripsi diubah';
        if ($addedCodes)   $summary[] = 'tambah izin: ' . implode(', ', $addedCodes);
        if ($removedCodes) $summary[] = 'cabut izin: ' . implode(', ', $removedCodes);
        $this->logRoleChange('update', "Ubah role: {$role['name']}" . ($summary ? ' (' . implode('; ', $summary) . ')' : ' (tanpa perubahan)'),
            ['name'=>$role['name'], 'description'=>$role['description'], 'permissions'=>$this->codesFor($oldIds, $codeMap)],
            ['name'=>$newName, 'description'=>$description, 'permissions'=>$this->codesFor($permIds, $codeMap)]);

        return ['success'=>true,'message'=>"Role '" . str_replace('_', ' ', $newName) . "' berhasil diperbarui."];
    }

    public function handleDeleteRole(int $roleId): array
    {
        if (!$this->can('role.manage'))
            return ['success'=>false,'message'=>'Anda tidak memiliki izin untuk mengelola role.'];

        $stmt = $this->db->prepare("SELECT id, name, description, is_system FROM roles WHERE id = ?");
        $stmt->bind_param('i', $roleId);
        $stmt->execute();
        $role = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$role) return ['success'=>false,'message'=>'Role tidak ditemukan.'];
        if ((int)$role['is_system'] === 1)
            return ['success'=>false,'message'=>'Role sistem tidak dapat dihapus.'];

        $codes = $this->getRolePermissionCodes($roleId);

        $this->db->begin_transaction();
        try {
            // Kunci baris role agar tidak ada akun yang dipindah ke role ini di tengah proses
            $this->db->query("SELECT id FROM roles WHERE id = $roleId FOR UPDATE");
            $users = (int)$this->db->query("SELECT COUNT(*) FROM users WHERE role_id = $roleId")->fetch_row()[0];
            if ($users > 0) {
                $this->db->rollback();
                return ['success'=>false,'message'=>"Role '" . str_replace('_', ' ', $role['name']) . "' masih dipakai oleh $users akun. Pindahkan akun tersebut ke role lain terlebih dahulu."];
            }
            $del = $this->db->prepare("DELETE FROM role_permissions WHERE role_id = ?");
            $del->bind_param('i', $roleId);
            $del->execute();
            $del->close();
            $del = $this->db->prepare("DELETE FROM roles WHERE id = ? AND is_system = 0");
            $del->bind_param('i', $roleId);
            $del->execute();
            $del->close();
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            if ((int)$e->getCode() === 1451) return ['success'=>false,'message'=>'Role masih dipakai oleh akun lain sehingga tidak dapat dihapus.'];
            throw $e;
        }

        $this->logRoleChange('delete', "Hapus role: {$role['name']}",
            ['name'=>$role['name'], 'description'=>$role['description'], 'permissions'=>$codes], null);
        return ['success'=>true,'message'=>"Role '" . str_replace('_', ' ', $role['name']) . "' berhasil dihapus."];
    }
}

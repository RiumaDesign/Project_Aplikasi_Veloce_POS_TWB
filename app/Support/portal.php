<?php
/**
 * Identitas login per portal (Admin, Gudang, Kasir) di dalam satu sesi.
 */

// ----------------------------------------------------------------
// SESI PER PORTAL
// Satu cookie sesi untuk ketiga portal, tetapi kunci sesi dipisah per portal sehingga
// Admin Portal, Portal Gudang, dan Kasir bisa login bersamaan di satu browser:
//   admin_*   : Admin Portal (admin.php), diisi login tab Administrator
//   gudang_*  : Portal Gudang (gudang.php), hanya akun staf_gudang
//   cashier_* : Portal Kasir (cashier.php), hanya akun kasir
// Logout dan timeout satu portal hanya menghapus kunci portal itu (portal_clear).
// ----------------------------------------------------------------
if (!function_exists('portal_identity')) {
    define('PORTAL_SESSION_PREFIX', ['admin' => 'admin_', 'gudang' => 'gudang_', 'cashier' => 'cashier_']);
    define('PORTAL_LABELS', ['admin' => 'Admin Portal', 'gudang' => 'Portal Gudang', 'cashier' => 'Portal Kasir']);
    define('PORTAL_HOME', ['admin' => 'admin.php', 'gudang' => 'gudang.php', 'cashier' => 'cashier.php']);

    /**
     * Identitas user yang login di satu portal, atau null bila portal itu belum login.
     * Bentuk: ['portal', 'id', 'username', 'nama', 'role'].
     */
    function portal_identity(string $portal): ?array {
        if ($portal === 'admin') {
            if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_role'])) return null;
            $id = (int)$_SESSION['admin_id'];
            $role = (string)$_SESSION['admin_role'];
        } elseif ($portal === 'gudang') {
            if (empty($_SESSION['gudang_logged_in']) || empty($_SESSION['gudang_user_id'])) return null;
            $id = (int)$_SESSION['gudang_user_id'];
            $role = (string)($_SESSION['gudang_role'] ?? '');
            if ($role !== 'staf_gudang') return null;
        } elseif ($portal === 'cashier') {
            if (empty($_SESSION['cashier_logged_in']) || empty($_SESSION['cashier_user_id'])) return null;
            $id = (int)$_SESSION['cashier_user_id'];
            $role = (string)($_SESSION['cashier_role'] ?? '');
            if ($role !== 'kasir') return null;
        } else {
            return null;
        }
        $prefix = PORTAL_SESSION_PREFIX[$portal];
        return [
            'portal'   => $portal,
            'id'       => $id,
            'username' => (string)($_SESSION[$prefix . 'username'] ?? ''),
            'nama'     => (string)($_SESSION[$prefix . 'nama'] ?? ''),
            'role'     => $role,
        ];
    }

    /** Portal yang sedang login di browser ini, urut admin, gudang, cashier. */
    function portal_active_list(): array {
        $list = [];
        foreach (array_keys(PORTAL_SESSION_PREFIX) as $portal) {
            $identity = portal_identity($portal);
            if ($identity) $list[$portal] = $identity;
        }
        return $list;
    }

    /** Hapus semua kunci sesi milik satu portal; portal lain tidak tersentuh. */
    function portal_clear(string $portal): void {
        $prefix = PORTAL_SESSION_PREFIX[$portal] ?? null;
        if ($prefix === null || !isset($_SESSION) || !is_array($_SESSION)) return;
        foreach (array_keys($_SESSION) as $key) {
            if (str_starts_with((string)$key, $prefix)) unset($_SESSION[$key]);
        }
    }

    /**
     * Portal yang menjadi "pelaku" request ini. Diset oleh entry script (gudang.php, cashier.php)
     * sehingga log audit, "Dicatat oleh", dsb. memakai user portal yang sedang menangani request,
     * bukan user portal lain yang kebetulan juga login di browser yang sama.
     */
    function portal_actor_portal(?string $portal = null): ?string {
        static $current = null;
        if ($portal !== null) {
            $current = isset(PORTAL_SESSION_PREFIX[$portal]) ? $portal : null;
        }
        return $current;
    }

    function portal_actor(): ?array {
        $portal = portal_actor_portal();
        return $portal ? portal_identity($portal) : null;
    }

    /** Nama tampilan pelaku request ini (nama, atau username bila nama kosong). */
    function portal_actor_name(string $fallback = ''): string {
        $actor = portal_actor();
        if (!$actor) return $fallback;
        return $actor['nama'] !== '' ? $actor['nama'] : ($actor['username'] !== '' ? $actor['username'] : $fallback);
    }
}

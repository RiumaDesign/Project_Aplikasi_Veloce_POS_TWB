<?php
/**
 * ADMIN CONTROLLER — VELOCE POS EXECUTIVE CONTROL CENTER
 * PT Taman Wisata Borobudur
 * Versi: 2.0
 *
 * Prinsip: Read-Only Default | Approval-Based Control | RBAC | Audit Trail
 */


namespace App\Controllers;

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

class AdminController
{
    use \App\Controllers\Admin\Concerns\Dashboard;
    use \App\Controllers\Admin\Concerns\StockMonitoring;
    use \App\Controllers\Admin\Concerns\Approvals;
    use \App\Controllers\Admin\Concerns\AuditLogs;
    use \App\Controllers\Admin\Concerns\Notifications;
    use \App\Controllers\Admin\Concerns\Users;
    use \App\Controllers\Admin\Concerns\Roles;
    use \App\Controllers\Admin\Concerns\Anomalies;
    use \App\Controllers\Admin\Concerns\Reports;
    use \App\Controllers\Admin\Concerns\StrukReport;
    use \App\Controllers\Admin\Concerns\ShiftReport;
    use \App\Controllers\Admin\Concerns\Settings;

    private $db;

    public function __construct()
    {
        $this->db = getDbConnection();
    }

    // ====================================================================
    // AUTH MIDDLEWARE
    // ====================================================================

    /**
     * Cek apakah user sudah login sebagai admin
     */
    public function requireAdminLogin(): void
    {
        if (empty($_SESSION['admin_id'])) {
            $this->abortJsonIfAjax(401, 'Sesi berakhir. Silakan masuk kembali.');
            header('Location: login.php?panel=admin&reason=not_logged_in'); exit;
        }
        // Timeout sesi
        $timeout_min = (int)$this->getSetting('session_timeout_minutes', 120);
        $idle_sec = time() - ($_SESSION['admin_login_at'] ?? 0);
        if ($idle_sec > ($timeout_min * 60)) {
            // Hanya sesi Admin Portal yang berakhir; login Gudang/Kasir di browser yang sama tetap aktif.
            portal_clear('admin');
            $this->abortJsonIfAjax(401, 'Sesi berakhir. Silakan masuk kembali.');
            header('Location: login.php?panel=admin&reason=timeout'); exit;
        }
        // Perbarui waktu aktivitas
        $_SESSION['admin_login_at'] = time();
    }

    /**
     * Cek apakah admin memiliki permission tertentu
     */
    public function can(string $permission_code): bool
    {
        $perms = $_SESSION['admin_permissions'] ?? [];
        return in_array($permission_code, $perms);
    }

    /**
     * Require permission atau redirect/abort
     */
    public function requirePermission(string $permission_code): void
    {
        if (!$this->can($permission_code)) {
            $this->abortJsonIfAjax(403, 'Anda tidak memiliki izin untuk aksi ini.');
            http_response_code(403);
            die('<div style="padding:40px;font-family:sans-serif;color:#991b1b;">
                <h2>403: Akses Ditolak</h2>
                <p>Anda tidak memiliki izin untuk mengakses fitur ini.</p>
                <a href="admin.php" style="color:#1e6fe3">Kembali ke Admin Portal</a>
            </div>');
        }
    }

    /** Lolos bila admin memiliki minimal satu izin dari daftar; selain itu 403 seperti requirePermission. */
    public function requireAnyPermission(array $permission_codes): void
    {
        foreach ($permission_codes as $code) {
            if ($this->can($code)) return;
        }
        $this->requirePermission((string)($permission_codes[0] ?? ''));
    }

    /**
     * POST/AJAX menerima JSON agar fetch() di halaman admin bisa membaca pesan error.
     */
    private function abortJsonIfAjax(int $code, string $message): void
    {
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        if (!$isPost && !$isAjax) return;

        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }

    // ====================================================================
    // HELPER — safe query returning a single int
    // ====================================================================

    private function safeQueryInt(string $sql): int
    {
        $res = $this->db->query($sql);
        if (!$res) return 0;
        $row = $res->fetch_row();
        return (int)($row[0] ?? 0);
    }

    private function safeQueryFloat(string $sql): float
    {
        $res = $this->db->query($sql);
        if (!$res) return 0.0;
        $row = $res->fetch_row();
        return (float)($row[0] ?? 0);
    }

    private function tableExists(string $table): bool
    {
        $t   = $this->db->real_escape_string($table);
        $res = $this->db->query("SHOW TABLES LIKE '$t'");
        return $res && $res->num_rows > 0;
    }

    private const USER_STATUSES = ['active', 'inactive', 'locked'];

    // ====================================================================
    // ROLE & PERMISSION MANAGEMENT
    // ====================================================================

    /** Role yang wajib selalu memegang seluruh izin. */
    private const FULL_ACCESS_ROLE = 'super_admin';
    /** Izin yang tidak boleh dicabut dari role milik admin yang sedang login (mencegah terkunci sendiri). */
    private const SELF_LOCKOUT_PERMISSIONS = ['role.manage', 'account.manage'];
    /** Role yang masuk lewat portal Gudang/Kasir dan ditolak di login Admin Portal (login.php). */
    public const OPERATIONAL_ROLES = ['staf_gudang', 'kasir'];

    // ====================================================================
    // SETTINGS
    // ====================================================================

    public function getSetting(string $key, $default = null)
    {
        $k   = $this->db->real_escape_string($key);
        $res = $this->db->query("SELECT value FROM settings WHERE key_name='$k'");
        if ($res && $row = $res->fetch_row()) return $row[0];
        return $default;
    }

    // ====================================================================
    // HELPER: Log Activity
    // ====================================================================

    public function log(int $user_id, string $username, string $role, string $module, string $action, string $desc, string $old_val = '', string $new_val = '', string $status = 'success'): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 499);
        $stmt = $this->db->prepare("INSERT INTO activity_logs (user_id,username,role,module,action,description,old_value,new_value,ip_address,user_agent,status) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        if ($stmt) {
            $stmt->bind_param('issssssssss', $user_id,$username,$role,$module,$action,$desc,$old_val,$new_val,$ip,$ua,$status);
            $stmt->execute(); $stmt->close();
        }
    }

    // ====================================================================
    // LAPORAN PENJUALAN, KINERJA TITIK & RINGKASAN EKSEKUTIF
    // Periode dibaca dari ?periode=hari|minggu|bulan|custom&dari=Y-m-d&sampai=Y-m-d
    // ====================================================================

    public const REPORT_MAX_DAYS = 366;

    private function fetchAllPrepared(string $sql, string $types = '', array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        if ($types !== '') $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    // ====================================================================
    // LAPORAN: TRANSAKSI PER STRUK (izin report.sales)
    // Satu struk = satu invoice_no di `penjualan` (baris per produk). Kasir dan shift diambil dari
    // `cashier_sales` (reference_code = invoice_no). Struk yang di-void dihapus dari kedua tabel oleh
    // CashierController::voidInvoice dan hanya tersisa di cashier_audit_logs (action invoice_void),
    // jadi struk void tidak pernah muncul di daftar; jumlahnya ditampilkan terpisah.
    // ====================================================================

    public const STRUK_PAGE = 50;  // 50 struk terbaru per halaman, "Muat lebih banyak" menambah 50
    public const STRUK_MAX  = 2000;

    // ====================================================================
    // LAPORAN: SHIFT KASIR (izin report.sales)
    // Satu baris = satu cashier_sessions. Rumus rekonsiliasi sama dengan CashierController::closeShift:
    //   kas seharusnya  = opening_cash + penjualan tunai
    //   QRIS seharusnya = opening_qris + penjualan QRIS
    //   selisih kas = closing_cash - kas seharusnya, selisih QRIS = closing_qris - QRIS seharusnya
    // Shift ditutup memakai total yang tersimpan di sesi (nilai saat tutup, ikut berkurang bila ada void).
    // Shift terbuka memakai total berjalan dari cashier_sales sesi itu; kas fisik & selisih belum ada.
    // ====================================================================

    public const SHIFT_PAGE        = 50;  // 50 shift terbaru per halaman
    public const SHIFT_MAX         = 2000;
    public const SHIFT_STALE_HOURS = 12;

    // ====================================================================
    // PENGATURAN SISTEM (izin system.manage)
    // Hanya kunci yang benar-benar dibaca kode. schema_version tidak pernah ditampilkan atau diubah dari sini.
    // ====================================================================

    public const SETTINGS_FORM = [
        'company_name'            => ['group' => 'company',  'label' => 'Nama Perusahaan',            'kind' => 'text',  'max' => 150, 'required' => true],
        'company_address'         => ['group' => 'company',  'label' => 'Alamat',                     'kind' => 'text',  'max' => 255, 'required' => true],
        'company_phone'           => ['group' => 'company',  'label' => 'Telepon',                    'kind' => 'phone', 'max' => 40,  'required' => false],
        'company_email'           => ['group' => 'company',  'label' => 'Email',                      'kind' => 'email', 'max' => 150, 'required' => false],
        'session_timeout_minutes' => ['group' => 'security', 'label' => 'Batas Sesi Tidak Aktif',     'kind' => 'int',   'min' => 5,   'max' => 1440,   'unit' => 'menit'],
        'max_login_attempts'      => ['group' => 'security', 'label' => 'Batas Percobaan Login Gagal', 'kind' => 'int',  'min' => 3,   'max' => 20,     'unit' => 'kali'],
        'stok_kritis_threshold'   => ['group' => 'stock',    'label' => 'Batas Stok Kritis',          'kind' => 'int',   'min' => 0,   'max' => 10000,  'unit' => 'pcs'],
        'stok_menipis_threshold'  => ['group' => 'stock',    'label' => 'Batas Stok Menipis',         'kind' => 'int',   'min' => 1,   'max' => 100000, 'unit' => 'pcs'],
        'approval_void_kasir'     => ['group' => 'approval', 'label' => 'Void transaksi kasir',       'kind' => 'bool'],
        'approval_void_vm'        => ['group' => 'approval', 'label' => 'Batal penjualan VM',         'kind' => 'bool'],
        'approval_hapus_dokumen'  => ['group' => 'approval', 'label' => 'Hapus dokumen Gudang',       'kind' => 'bool'],
        'approval_opname_selisih' => ['group' => 'approval', 'label' => 'Stock opname berselisih',    'kind' => 'bool'],
    ];

    private const SETTINGS_DEFAULTS = [
        'company_name' => 'PT Taman Wisata Borobudur', 'company_address' => '', 'company_phone' => '', 'company_email' => '',
        'session_timeout_minutes' => '120', 'max_login_attempts' => '5', 'stok_kritis_threshold' => '3', 'stok_menipis_threshold' => '10',
        'approval_void_kasir' => '1', 'approval_void_vm' => '1', 'approval_hapus_dokumen' => '1', 'approval_opname_selisih' => '1',
    ];

    private const SETTINGS_CATEGORY = ['company' => ['company', 'string'], 'security' => ['security', 'integer'], 'stock' => ['stock', 'integer'], 'approval' => ['notification', 'boolean']];
}

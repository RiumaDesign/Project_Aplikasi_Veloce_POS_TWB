<?php
/**
 * Controller: GudangController
 * Pusat Logika Bisnis & Tata Kelola Gudang Sentral Borobudur
 * Veloce POS - PT Taman Wisata Borobudur
 * 
 * Fitur Utama:
 * 1. Isolasi Dual-Track Persediaan (TUNAI vs QRIS)
 * 2. Logika Dependent Cascading Kirim DO (Tujuan -> Jenis Stok -> Vendor -> Produk -> Batch/FEFO)
 * 3. Manajemen Master Produk (Upload Foto, Multi-Vendor, Satuan, Harga Tunai & QRIS)
 * 4. Audit Trail Terpusat (CRUD Log, Perubahan Old vs New Value)
 * 5. Algoritma Pengurangan FEFO (First Expired, First Out)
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

class GudangController {
    use \App\Controllers\Gudang\Concerns\AuditTrail;
    use \App\Controllers\Gudang\Concerns\Dashboard;
    use \App\Controllers\Gudang\Concerns\StokGudang;
    use \App\Controllers\Gudang\Concerns\Monitoring;
    use \App\Controllers\Gudang\Concerns\MasterData;
    use \App\Controllers\Gudang\Concerns\Lokasi;
    use \App\Controllers\Gudang\Concerns\BarangMasuk;
    use \App\Controllers\Gudang\Concerns\DeliveryOrder;
    use \App\Controllers\Gudang\Concerns\RumahTangga;
    use \App\Controllers\Gudang\Concerns\Retur;
    use \App\Controllers\Gudang\Concerns\StockOpname;
    use \App\Controllers\Gudang\Concerns\Laporan;
    use \App\Controllers\Gudang\Concerns\Backup;
    use \App\Controllers\Gudang\Concerns\PenjualanVm;

    // reference_type di stock_mutations per jenis dokumen; insert dan hapus wajib memakai nilai yang sama.
    const REF_DROPIN      = 'supplier';
    const REF_PRODUK_INIT = 'drop_in';
    const REF_DO          = 'delivery_order';
    const REF_VM_REFILL   = 'vm_refill';
    const REF_RT          = 'rumah_tangga';
    const REF_RETUR       = 'returns';
    const REF_OPNAME      = 'stock_opname';

    private $db;

    public function __construct() {
        $this->db = getDbConnection();
    }

    /**
     * ID pelaku request ini, null bila tidak ada. Pelaku ditentukan oleh entry script lewat
     * portal_actor_portal() (gudang.php: staf gudang, atau sesi Admin Portal bila tidak ada staf gudang),
     * jadi user portal lain yang juga login di browser yang sama tidak ikut tercatat.
     */
    private function currentUserId(): ?int {
        $actor = portal_actor();
        return $actor ? $actor['id'] : null;
    }

    /**
     * Nama pelaku request ini untuk kolom created_by/user_nama.
     * Public agar form Kirim Barang menampilkan nama yang sama dengan yang disimpan sebagai "Dikirim oleh".
     */
    public function currentUserName(): string {
        return portal_actor_name('-');
    }

    /**
     * rumah_tangga.id_petugas ber-FK ke tabel kasir, bukan users: cari baris kasir milik user yang login.
     */
    private function resolveKasirPetugasId(): ?int {
        $actor = portal_actor();
        $usernames = ($actor && $actor['username'] !== '') ? [$actor['username']] : [];
        $stmt = $this->db->prepare("SELECT id FROM kasir WHERE nama = ? LIMIT 1");
        foreach ($usernames as $uname) {
            $stmt->bind_param("s", $uname);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if ($row) {
                $stmt->close();
                return (int)$row['id'];
            }
        }
        $stmt->close();

        // Akun staf gudang yang belum ada di tabel kasir (tabel lama, dipakai FK rumah_tangga.id_petugas)
        // didaftarkan otomatis. Kolom password tidak dipakai untuk login: diisi hash acak, bukan teks biasa.
        $uname = $usernames[0] ?? '';
        // Hak simpan sudah diperiksa di app/Http/Gudang/access.php sebelum aksi ini dijalankan.
        if ($uname === '') {
            return null;
        }
        try {
            $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            $ins = $this->db->prepare("INSERT INTO kasir (nama, password, role, outlet_id) VALUES (?, ?, 'gudang', 1)");
            $ins->bind_param("ss", $uname, $hash);
            $ins->execute();
            $newId = (int)$ins->insert_id;
            $ins->close();
            return $newId > 0 ? $newId : null;
        } catch (Throwable $e) {
            error_log('Daftar petugas kasir otomatis gagal: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * =========================================================================
     * RUMAH TANGGA (konsumsi rapat & tamu): selalu diambil dari Gudang Reguler
     * =========================================================================
     * Stok yang bisa diambil per produk = nilai terkecil dari jumlah batch TUNAI berstatus available,
     * produk.stok_gudang_cash, dan stok_lokasi Gudang Sentral (lokasi 1). Angka yang sama dipakai
     * form (tab_rumahtangga.php) dan validasi server di handleRumahTanggaMeeting.
     */
    const RT_MAX_PIC     = 150;   // rumah_tangga.penanggung_jawab varchar(150)
    const RT_MAX_DIVISI  = 100;   // rumah_tangga.divisi varchar(100)
    const RT_MAX_AGENDA  = 255;   // rumah_tangga.keperluan varchar(255)
    const RT_MAX_QTY     = 999999;

    /**
     * =========================================================================
     * RETUR KE KARANTINA: satu dokumen bisa berisi beberapa produk dari satu asal barang.
     * Tabel returns satu baris per produk; tiap baris = satu dokumen (nomor dasar, atau nomor dasar + "-1", "-2", ...).
     * Asal Gudang Sentral (lokasi 1): stok diambil dari Gudang Reguler atau Gudang QRIS yang dipilih,
     * batch dengan kedaluwarsa terdekat lebih dulu. Asal outlet/VM: stok_lokasi, gudang mengikuti cara bayar lokasi.
     * =========================================================================
     */
    const RET_MAX_ALASAN = 1000;   // returns.reason TEXT; dibatasi agar catatan mutasi dan audit tetap ringkas
    const RET_MAX_QTY    = 999999;
    const RET_CONDITIONS = ['rusak', 'expired'];

    /**
     * =========================================================================
     * 10. BUKU BESAR MUTASI STOK
     * =========================================================================
    /** Kondisi SQL per jenis di Buku mutasi. "masuk" = barang masuk dari vendor + retur dari outlet/VM. */
    private const BUKU_MUTASI_JENIS_SQL = [
        'masuk'  => "(sm.mutation_type = 'inbound' OR (sm.mutation_type = 'return' AND COALESCE(sm.source_location_id, 0) <> 1))",
        'do'     => "sm.mutation_type = 'transfer_do'",
        'rt'     => "sm.mutation_type = 'rumah_tangga'",
        'retur'  => "sm.mutation_type = 'return'",
        'opname' => "sm.mutation_type = 'adjustment'",
        'jual'   => "sm.mutation_type = 'sale'",
    ];

    const RESTORE_MAX_BYTES  = 52428800; // 50 MB
    const DUMP_HEADER_MARKER = '-- VELOCE POS GUDANG SENTRAL BOROBUDUR - DATABASE BACKUP';
    // Tabel inti gudang yang ada di semua dump buatan generateSqlDump(), termasuk dump lama sebelum tabel users ada.
    const DUMP_REQUIRED_TABLES = ['produk', 'locations', 'stok_lokasi', 'stok_batches', 'stock_mutations', 'audit_logs'];

    /**
     * =========================================================================
     * PENJUALAN VM (hitung sisa)
     * VM tidak terhubung ke aplikasi. Staf menghitung sisa barang di mesin setiap beberapa hari;
     * terjual = stok tercatat (stok_lokasi) - sisa dihitung. Satu dokumen vm_sales per VM per tanggal hitung,
     * dan semua VM yang diisi dalam satu kali simpan memakai batch_no yang sama.
     * Terjual dicatat ke penjualan (laporan Admin) dan stock_mutations (buku mutasi), stok VM dikurangi.
     * =========================================================================
     */
    const REF_VM_SALE = 'vm_sale';
}

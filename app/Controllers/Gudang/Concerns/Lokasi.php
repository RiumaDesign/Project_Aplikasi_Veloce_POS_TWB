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
 * Titik jual (outlet dan vending machine).
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait Lokasi
{
    /**
     * Hapus outlet/VM. Hanya boleh jika lokasi belum punya riwayat, stok, atau kasir yang ditugaskan;
     * selain itu pengguna diarahkan untuk menonaktifkan agar laporan lama tetap utuh.
     */
    public function handleDeleteLokasi($id) {
        $id = (int)$id;
        $stmt = $this->db->prepare("SELECT id, code, name, type FROM locations WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $loc = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$loc) return ['status' => false, 'message' => 'Lokasi tidak ditemukan.'];
        if ($id === 1 || $loc['type'] === 'warehouse') {
            return ['status' => false, 'message' => 'Gudang Sentral tidak bisa dihapus.'];
        }
        $label = "{$loc['code']} - {$loc['name']}";

        $hitung = function (string $sql) use ($id) {
            $s = $this->db->prepare($sql);
            if (!$s) return 0;
            $params = array_fill(0, substr_count($sql, '?'), $id);
            $s->bind_param(str_repeat('i', count($params)), ...$params);
            $s->execute();
            $n = (int)($s->get_result()->fetch_row()[0] ?? 0);
            $s->close();
            return $n;
        };
        $adaTabel = function (string $t) {
            $r = $this->db->query("SHOW TABLES LIKE '" . $this->db->real_escape_string($t) . "'");
            return $r && $r->num_rows > 0;
        };

        $stok = $hitung("SELECT COALESCE(SUM(quantity + stock_damaged + stock_expired), 0) FROM stok_lokasi WHERE location_id = ?");
        if ($stok > 0) {
            return ['status' => false, 'message' => "Lokasi $label masih punya stok $stok pcs. Kosongkan stoknya dulu, atau pilih Nonaktif."];
        }

        $kasir = 0;
        if ($adaTabel('cashier_user_outlets')) $kasir += $hitung("SELECT COUNT(*) FROM cashier_user_outlets WHERE outlet_id = ?");
        if ($adaTabel('kasir'))                $kasir += $hitung("SELECT COUNT(*) FROM kasir WHERE outlet_id = ?");
        if ($kasir > 0) {
            return ['status' => false, 'message' => "Lokasi $label masih dipakai $kasir penugasan kasir. Pindahkan kasirnya ke outlet lain di menu Admin, atau pilih Nonaktif."];
        }

        $riwayat = [
            'penjualan'              => ['penjualan', "SELECT COUNT(*) FROM penjualan WHERE location_id = ?"],
            'penjualan VM'           => ['vm_sales', "SELECT COUNT(*) FROM vm_sales WHERE location_id = ?"],
            'penjualan kasir'        => ['cashier_sales', "SELECT COUNT(*) FROM cashier_sales WHERE outlet_id = ?"],
            'shift kasir'            => ['cashier_sessions', "SELECT COUNT(*) FROM cashier_sessions WHERE outlet_id = ?"],
            'tutup shift'            => ['cashier_shift_closures', "SELECT COUNT(*) FROM cashier_shift_closures WHERE outlet_id = ?"],
            'surat jalan DO'         => ['delivery_orders', "SELECT COUNT(*) FROM delivery_orders WHERE source_location_id = ? OR destination_location_id = ?"],
            'retur'                  => ['returns', "SELECT COUNT(*) FROM returns WHERE source_location_id = ? OR destination_location_id = ?"],
            'mutasi stok'            => ['stock_mutations', "SELECT COUNT(*) FROM stock_mutations WHERE source_location_id = ? OR destination_location_id = ?"],
            'stock opname'           => ['stock_opname', "SELECT COUNT(*) FROM stock_opname WHERE location_id = ?"],
            'pemindahan barang rusak'=> ['damaged_goods_transfers', "SELECT COUNT(*) FROM damaged_goods_transfers WHERE source_location_id = ? OR destination_location_id = ?"],
            'permintaan approval'    => ['approval_requests', "SELECT COUNT(*) FROM approval_requests WHERE location_id = ?"],
        ];
        $ditemukan = [];
        foreach ($riwayat as $nama => [$tabel, $sql]) {
            if (!$adaTabel($tabel)) continue;
            $n = $hitung($sql);
            if ($n > 0) $ditemukan[] = "$n $nama";
        }
        if ($ditemukan) {
            return ['status' => false, 'message' => "Lokasi $label tidak bisa dihapus karena sudah punya riwayat (" . implode(', ', $ditemukan) . "). Pilih Nonaktif agar laporan lama tetap utuh."];
        }

        $this->db->begin_transaction();
        try {
            // stok_lokasi & product_outlets ikut terhapus lewat ON DELETE CASCADE; slot VM dan peringatan otomatis dibersihkan manual.
            if ($adaTabel('anomaly_logs')) {
                $s = $this->db->prepare("DELETE FROM anomaly_logs WHERE location_id = ?");
                $s->bind_param('i', $id);
                $s->execute();
                $s->close();
            }
            if ($adaTabel('vm_display_slots')) {
                $s = $this->db->prepare("DELETE FROM vm_display_slots WHERE vm_id = ?");
                $s->bind_param('i', $id);
                $s->execute();
                $s->close();
            }
            $s = $this->db->prepare("DELETE FROM locations WHERE id = ?");
            $s->bind_param('i', $id);
            $s->execute();
            $s->close();
            $this->logActivity('Lokasi', 'DELETE', "Lokasi '$label' dihapus", $loc, null);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => "Gagal menghapus lokasi $label. Coba lagi atau pilih Nonaktif."];
        }
        return ['status' => true, 'message' => "Lokasi $label berhasil dihapus."];
    }

    public function getAllLocations() {
        $locations = [];
        $res = $this->db->query("SELECT * FROM locations ORDER BY id ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $locations[] = $r;
            }
        }
        return $locations;
    }
}

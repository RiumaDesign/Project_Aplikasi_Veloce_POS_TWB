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
 * Stok fisik Gudang Sentral per produk dan lot FEFO.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait StokGudang
{
    /**
     * =========================================================================
     * 3. TAB 1: DATA STOK FISIK GUDANG & LOT FEFO
     * =========================================================================
     */
    public function getStokGudangData($filterJalur = 'all') {
        $where = "1=1";
        if ($filterJalur === 'cash' || $filterJalur === 'TUNAI') {
            $where = "p.stok_gudang_cash > 0";
        } elseif ($filterJalur === 'qris' || $filterJalur === 'QRIS') {
            $where = "p.stok_gudang_qris > 0";
        }

        $query = "SELECT p.*, 
                         COALESCE(sl.quantity, 0) as qty_gudang_lokasi,
                         COALESCE(sl.stock_damaged, 0) as qty_rusak,
                         COALESCE(sl.stock_expired, 0) as qty_exp,
                         (SELECT MIN(sb.tanggal_exp) FROM stok_batches sb WHERE sb.produk_id = p.id AND sb.status = 'available' AND sb.qty_tersedia > 0) as exp_terdekat
                  FROM produk p
                  LEFT JOIN stok_lokasi sl ON sl.product_id = p.id AND sl.location_id = 1
                  WHERE $where
                  ORDER BY p.nama ASC";
        
        $products = [];
        $res = $this->db->query($query);
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $expDate = $r['exp_terdekat'];
                $sisaHari = null;
                $statusExp = 'aman';
                if (!empty($expDate) && $expDate !== '0000-00-00') {
                    $diff = (strtotime($expDate) - strtotime(date('Y-m-d'))) / 86400;
                    $sisaHari = (int)$diff;
                    if ($sisaHari <= 30) {
                        $statusExp = 'kritis';
                    } elseif ($sisaHari <= 60) {
                        $statusExp = 'peringatan';
                    } else {
                        $statusExp = 'aman';
                    }
                }
                $r['sisa_hari_exp'] = $sisaHari;
                $r['status_exp_fefo'] = $statusExp;
                $products[] = $r;
            }
        }

        // Ambil Data Rincian Batch Persediaan Aktif (Mode FEFO)
        $batchWhere = "sb.status = 'available' AND sb.qty_tersedia > 0";
        if ($filterJalur === 'cash' || $filterJalur === 'TUNAI') {
            $batchWhere .= " AND sb.sumber_stok = 'TUNAI'";
        } elseif ($filterJalur === 'qris' || $filterJalur === 'QRIS') {
            $batchWhere .= " AND sb.sumber_stok = 'QRIS'";
        }

        $batchQuery = "SELECT sb.*, p.nama as nama_produk, p.gambar, v.nama_vendor
                       FROM stok_batches sb
                       JOIN produk p ON p.id = sb.produk_id
                       LEFT JOIN vendors v ON v.id = sb.vendor_id
                       WHERE $batchWhere
                       ORDER BY sb.tanggal_exp ASC, sb.id ASC";
        $batches = [];
        $resBatch = $this->db->query($batchQuery);
        if ($resBatch) {
            while ($b = $resBatch->fetch_assoc()) {
                $diff = (strtotime($b['tanggal_exp']) - strtotime(date('Y-m-d'))) / 86400;
                $b['sisa_hari'] = (int)$diff;
                if ($b['sisa_hari'] <= 30) {
                    $b['status_badge'] = 'kritis';
                } elseif ($b['sisa_hari'] <= 60) {
                    $b['status_badge'] = 'perhatian';
                } else {
                    $b['status_badge'] = 'aman';
                }
                $batches[] = $b;
            }
        }

        return [
            'products' => $products,
            'batches'  => $batches
        ];
    }

    /**
     * Koreksi tanggal kedaluwarsa satu lot (mis. lot stok awal yang dulu diisi otomatis +180 hari).
     * Jumlah stok tidak berubah; perubahan dicatat di audit trail.
     */
    public function handleEditBatchExp($post) {
        $batchId = (int)($post['batch_id'] ?? 0);
        $exp     = trim((string)($post['tanggal_exp'] ?? ''));
        $dt = DateTime::createFromFormat('!Y-m-d', $exp);
        if ($batchId <= 0) {
            return ['status' => false, 'message' => 'Lot tidak valid. Muat ulang halaman lalu coba lagi.'];
        }
        if (!$dt || $dt->format('Y-m-d') !== $exp) {
            return ['status' => false, 'message' => 'Tanggal kedaluwarsa tidak valid. Pilih tanggal dari kalender.'];
        }
        $stmt = $this->db->prepare("SELECT sb.*, p.nama FROM stok_batches sb JOIN produk p ON p.id = sb.produk_id WHERE sb.id = ?");
        $stmt->bind_param("i", $batchId);
        $stmt->execute();
        $lot = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$lot) {
            return ['status' => false, 'message' => 'Lot tidak ditemukan.'];
        }
        if ($exp <= $lot['tanggal_masuk']) {
            return ['status' => false, 'message' => 'Tanggal kedaluwarsa harus sesudah tanggal masuk lot (' . date('d/m/Y', strtotime($lot['tanggal_masuk'])) . ').'];
        }
        if ($exp === $lot['tanggal_exp']) {
            return ['status' => true, 'message' => "Tanggal kedaluwarsa lot {$lot['batch_code']} tidak berubah."];
        }

        $stmt = $this->db->prepare("UPDATE stok_batches SET tanggal_exp = ? WHERE id = ?");
        $stmt->bind_param("si", $exp, $batchId);
        $stmt->execute();
        $stmt->close();

        // Peringatan "expired dekat" lama untuk produk ini dihitung ulang dari tanggal baru
        $pid = (int)$lot['produk_id'];
        $this->db->query("DELETE FROM anomaly_logs WHERE type = 'expired_dekat' AND product_id = $pid AND status = 'open'");

        $this->logActivity('Stok', 'UPDATE',
            "Koreksi tanggal kedaluwarsa lot {$lot['batch_code']} ({$lot['nama']}): " . date('d/m/Y', strtotime($lot['tanggal_exp'])) . ' menjadi ' . date('d/m/Y', strtotime($exp)),
            ['batch_id' => $batchId, 'tanggal_exp' => $lot['tanggal_exp']],
            ['batch_id' => $batchId, 'tanggal_exp' => $exp]);

        return ['status' => true, 'message' => "Tanggal kedaluwarsa lot {$lot['batch_code']} ({$lot['nama']}) diubah menjadi " . date('d/m/Y', strtotime($exp)) . '.'];
    }
}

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
 * Angka ringkasan Dashboard Gudang.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait Dashboard
{
    /**
     * =========================================================================
     * 2. EXECUTIVE DASHBOARD & KPI
     * =========================================================================
     */
    public function getExecutiveKpis() {
        // 1. Total Stok Gudang Sentral (location_id: 1)
        $qTotal = $this->db->query("SELECT COALESCE(SUM(quantity), 0) as total FROM stok_lokasi WHERE location_id = 1");
        $totalGudang = (int)($qTotal ? $qTotal->fetch_assoc()['total'] : 0);

        // 2. Stok Tunai (Cash)
        $qCash = $this->db->query("SELECT COALESCE(SUM(qty_tersedia), 0) as total FROM stok_batches WHERE sumber_stok = 'TUNAI' AND status = 'available'");
        $stokCash = (int)($qCash ? $qCash->fetch_assoc()['total'] : 0);

        // 3. Stok QRIS
        $qQris = $this->db->query("SELECT COALESCE(SUM(qty_tersedia), 0) as total FROM stok_batches WHERE sumber_stok = 'QRIS' AND status = 'available'");
        $stokQris = (int)($qQris ? $qQris->fetch_assoc()['total'] : 0);

        // 4. Rusak & Expired di Karantina Gudang Sentral
        $qQuarantine = $this->db->query("SELECT COALESCE(SUM(stock_damaged + stock_expired), 0) as total FROM stok_lokasi WHERE location_id = 1");
        $rusakExpired = (int)($qQuarantine ? $qQuarantine->fetch_assoc()['total'] : 0);

        return [
            'total_gudang'   => $totalGudang,
            'stok_cash'      => $stokCash,
            'stok_qris'      => $stokQris,
            'rusak_expired'  => $rusakExpired
        ];
    }

    public function getCriticalStockProducts($threshold = 50) {
        $products = [];
        $res = $this->db->query("SELECT p.id, p.nama, p.vendor, p.stok_gudang, p.stok_gudang_cash, p.stok_gudang_qris, p.gambar
                                 FROM produk p
                                 WHERE p.stok_gudang < $threshold AND p.status = 'active'
                                 ORDER BY p.stok_gudang ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $products[] = $r;
            }
        }
        return $products;
    }
}

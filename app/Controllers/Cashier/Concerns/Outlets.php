<?php

namespace App\Controllers\Cashier\Concerns;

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
 * Outlet yang ditugaskan ke kasir dan katalog produk per outlet.
 *
 * Bagian dari CashierController; method di sini memakai properti dan helper kelas itu.
 */
trait Outlets
{
    /**
     * Dapatkan daftar outlet yang ditugaskan ke kasir (atau seluruh outlet ritel & VM bila admin)
     */
    public function getAssignedOutlets(int $userId, string $role): array
    {
        $outlets = [];
        $userId = (int)$userId;

        if (in_array($role, ['super_admin', 'staf_gudang'], true)) {
            $sql = "SELECT id, code, name, type, payment_method 
                    FROM locations 
                    WHERE type IN ('outlet', 'vm') AND COALESCE(status, 'active') = 'active' 
                    ORDER BY (CASE WHEN type = 'outlet' THEN 1 ELSE 2 END), id ASC";
            $res = $this->db->query($sql);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $row['id'] = (int)$row['id'];
                    $outlets[] = $row;
                }
            }
            return $outlets;
        }

        $sql = "SELECT l.id, l.code, l.name, l.type, l.payment_method 
                FROM cashier_user_outlets cuo 
                JOIN locations l ON l.id = cuo.outlet_id 
                WHERE cuo.user_id = $userId 
                  AND l.type IN ('outlet', 'vm') 
                  AND COALESCE(l.status, 'active') = 'active' 
                ORDER BY (CASE WHEN l.type = 'outlet' THEN 1 ELSE 2 END), l.id ASC";
        $res = $this->db->query($sql);
        // Kasir hanya mendapat outlet dari cashier_user_outlets. Tanpa penugasan = tanpa outlet.
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['id'] = (int)$row['id'];
                $outlets[] = $row;
            }
        }

        return $outlets;
    }

    /**
     * Apakah outlet termasuk daftar outlet yang boleh dipakai user ini.
     */
    public function isOutletAssigned(int $userId, string $role, int $outletId): bool
    {
        if ($outletId <= 0) {
            return false;
        }
        foreach ($this->getAssignedOutlets($userId, $role) as $o) {
            if ((int)$o['id'] === $outletId) {
                return true;
            }
        }
        return false;
    }

    /**
     * Alokasi stok untuk penjualan kasir di sebuah lokasi.
     * Outlet fisik mengambil alokasi tunai ('cash'); VM 1 s/d VM 6 (id 6 s/d 11) mengambil alokasi 'qris'.
     */
    private function stockAllocationFor(int $outletId, string $outletCode): string
    {
        $isVmQris = in_array($outletId, [6, 7, 8, 9, 10, 11], true)
                    || (stripos($outletCode, 'VM-01') !== false || stripos($outletCode, 'VM-02') !== false
                        || stripos($outletCode, 'VM-03') !== false || stripos($outletCode, 'VM-04') !== false
                        || stripos($outletCode, 'VM-05') !== false || stripos($outletCode, 'VM-06') !== false);
        return $isVmQris ? 'qris' : 'cash';
    }

    /**
     * Aturan khusus Outlet Teras Adem (OUT-TERAS-ADEM): hanya Aqua 600ml yang boleh dijual di sana.
     * Dipakai oleh katalog (getOutletProducts) dan validasi server (processSale) agar keduanya selalu sama.
     */
    private function isTerasAdemOutlet(string $outletCode): bool
    {
        return $outletCode === 'OUT-TERAS-ADEM';
    }

    private function isRestrictedInOutlet(bool $isTerasAdem, string $productName): bool
    {
        if (!$isTerasAdem) {
            return false;
        }
        $isAqua600 = (stripos($productName, 'AQUA') !== false && stripos($productName, '600') !== false);
        return !$isAqua600;
    }

    /**
     * Dapatkan produk aktif berserta stok real-time di outlet tertentu
     */
    public function getOutletProducts(int $outletId): array
    {
        $outletId = (int)$outletId;
        $products = [];

        // Periksa apakah lokasi adalah OUT-TERAS-ADEM (khusus regulasi Aqua 600ml)
        $isTerasAdem = false;
        $locCheck = $this->db->query("SELECT code FROM locations WHERE id = $outletId LIMIT 1");
        if ($locCheck && $locRow = $locCheck->fetch_assoc()) {
            $isTerasAdem = $this->isTerasAdemOutlet((string)$locRow['code']);
        }

        $sql = "SELECT p.id, p.nama, p.vendor, p.sub_kategori, p.satuan, p.ukuran,
                       p.harga, p.harga_tunai, p.gambar, p.payment_type,
                       COALESCE(sl.quantity, 0) AS stock_outlet,
                       COALESCE(sl.min_stock, 5) AS min_stock
                FROM produk p
                LEFT JOIN stok_lokasi sl ON sl.product_id = p.id AND sl.location_id = $outletId
                WHERE p.status = 'active'
                ORDER BY p.sub_kategori ASC, p.nama ASC";

        $res = $this->db->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                // Harga Jual dari Master Produk (satu sumber, lihat produk_harga_jual di config/database.php)
                $row['harga_jual']   = produk_harga_jual($row);
                $row['stock_outlet'] = (int)$row['stock_outlet'];

                // Flag aturan khusus Teras Adem (ditegakkan juga di processSale)
                $row['restricted_in_outlet'] = $this->isRestrictedInOutlet($isTerasAdem, (string)$row['nama']);

                $products[] = $row;
            }
        }

        return [
            'products' => $products,
            'is_teras_adem' => $isTerasAdem
        ];
    }
}

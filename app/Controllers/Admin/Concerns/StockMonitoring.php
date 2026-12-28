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
 * Monitoring stok semua titik, kedaluwarsa (FEFO), lot per titik, dan retur.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait StockMonitoring
{
    // ====================================================================
    // MONITORING STOK
    // ====================================================================

    public function getStokOverview(array $filters = []): array
    {
        $where = "WHERE p.status='active'";
        if (!empty($filters['search'])) {
            $s = $this->db->real_escape_string($filters['search']);
            $where .= " AND (p.nama LIKE '%$s%' OR p.sub_kategori LIKE '%$s%' OR p.vendor LIKE '%$s%')";
        }
        if (!empty($filters['kategori'])) {
            $k = $this->db->real_escape_string($filters['kategori']);
            $where .= " AND p.sub_kategori = '$k'";
        }

        // Cek apakah kolom min_stok ada
        $hasMinStok = false;
        $colCheck = $this->db->query("SHOW COLUMNS FROM produk LIKE 'min_stok'");
        if ($colCheck && $colCheck->num_rows > 0) $hasMinStok = true;
        $minStokExpr = $hasMinStok ? "COALESCE(p.min_stok, 0)" : "5"; // default minimum 5 jika kolom tidak ada
        $minStokGroup = $hasMinStok ? ", p.min_stok" : "";

        // Stok Outlet/VM diambil dari stok_lokasi per tipe lokasi (stok_batches hanya punya sumber TUNAI/QRIS)
        $locQtyOutlet = "COALESCE((SELECT SUM(sl.quantity) FROM stok_lokasi sl JOIN locations lo ON lo.id = sl.location_id
                            WHERE sl.product_id = p.id AND lo.type = 'outlet'), 0)";
        $locQtyVm     = "COALESCE((SELECT SUM(sl.quantity) FROM stok_lokasi sl JOIN locations lo ON lo.id = sl.location_id
                            WHERE sl.product_id = p.id AND lo.type = 'vm'), 0)";

        $sql = "SELECT
                    p.id,
                    CONCAT('PRD-', LPAD(p.id, 4, '0'))          AS kode,
                    p.nama                                        AS nama,
                    COALESCE(p.sub_kategori, '-')                AS kategori,
                    COALESCE(p.vendor, '')                        AS vendor,
                    p.harga_tunai,
                    p.harga_qris,
                    $minStokExpr                                  AS min_stock,
                    COALESCE(p.stok_gudang, 0)                   AS stok_gudang,
                    $locQtyOutlet                                 AS stok_outlet,
                    $locQtyVm                                     AS stok_vm,
                    COALESCE(p.stok_gudang, 0) + $locQtyOutlet + $locQtyVm AS total_stok,
                    COALESCE(p.stok_gudang_cash, p.stok_gudang, 0) AS stok_tunai,
                    COALESCE(p.stok_gudang_qris, 0)              AS stok_qris,
                    MIN(CASE WHEN sb.tanggal_exp IS NOT NULL AND sb.qty_tersedia > 0 THEN sb.tanggal_exp END) AS nearest_exp,
                    DATEDIFF(
                        MIN(CASE WHEN sb.tanggal_exp IS NOT NULL AND sb.qty_tersedia > 0 THEN sb.tanggal_exp END),
                        CURDATE()
                    )                                             AS nearest_exp_days
                FROM produk p
                LEFT JOIN stok_batches sb
                    ON sb.produk_id = p.id AND sb.status = 'available' AND sb.qty_tersedia > 0
                $where
                GROUP BY p.id, p.nama, p.sub_kategori, p.vendor, p.harga_tunai, p.harga_qris,
                         p.stok_gudang, p.stok_gudang_cash, p.stok_gudang_qris $minStokGroup
                ORDER BY total_stok ASC";

        $res  = $this->db->query($sql);
        $rows = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) $rows[] = $r;
        }
        return $rows;
    }

    /**
     * Jumlah titik lokasi aktif per tipe (outlet, vm, warehouse) dari tabel locations.
     */
    public function getLocationCounts(): array
    {
        $counts = ['outlet' => 0, 'vm' => 0, 'warehouse' => 0];
        $res = $this->db->query(
            "SELECT type, COUNT(*) AS total FROM locations
             WHERE COALESCE(status, 'active') = 'active'
             GROUP BY type"
        );
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                if (isset($counts[$r['type']])) $counts[$r['type']] = (int)$r['total'];
            }
        }
        $counts['titik'] = $counts['outlet'] + $counts['vm'];
        return $counts;
    }

    // ====================================================================
    // MONITORING STOK EXPIRED (FEFO SUPERVISION)
    // ====================================================================

    public function getExpiredStockMonitoring(array $filters = []): array
    {
        $db = $this->db;

        // KPI Counts
        $kpi = [
            'expired'  => $this->safeQueryInt("SELECT COUNT(*) FROM stok_batches WHERE tanggal_exp < CURDATE() AND qty_tersedia > 0"),
            'critical' => $this->safeQueryInt("SELECT COUNT(*) FROM stok_batches WHERE tanggal_exp BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND qty_tersedia > 0"),
            'warning'  => $this->safeQueryInt("SELECT COUNT(*) FROM stok_batches WHERE tanggal_exp BETWEEN DATE_ADD(CURDATE(), INTERVAL 31 DAY) AND DATE_ADD(CURDATE(), INTERVAL 60 DAY) AND qty_tersedia > 0"),
            'safe'     => $this->safeQueryInt("SELECT COUNT(*) FROM stok_batches WHERE tanggal_exp > DATE_ADD(CURDATE(), INTERVAL 60 DAY) AND qty_tersedia > 0"),
            'total_qty_at_risk' => $this->safeQueryInt("SELECT COALESCE(SUM(qty_tersedia), 0) FROM stok_batches WHERE tanggal_exp <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND qty_tersedia > 0"),
        ];

        $where = "WHERE sb.qty_tersedia > 0";
        if (!empty($filters['exp_status'])) {
            $st = $filters['exp_status'];
            if ($st === 'expired') {
                $where .= " AND sb.tanggal_exp < CURDATE()";
            } elseif ($st === 'critical') {
                $where .= " AND sb.tanggal_exp BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
            } elseif ($st === 'warning') {
                $where .= " AND sb.tanggal_exp BETWEEN DATE_ADD(CURDATE(), INTERVAL 31 DAY) AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)";
            } elseif ($st === 'safe') {
                $where .= " AND sb.tanggal_exp > DATE_ADD(CURDATE(), INTERVAL 60 DAY)";
            }
        }

        if (!empty($filters['sumber_stok']) && in_array(strtoupper($filters['sumber_stok']), ['TUNAI', 'QRIS'])) {
            $s = strtoupper($this->db->real_escape_string($filters['sumber_stok']));
            $where .= " AND sb.sumber_stok = '$s'";
        }

        if (!empty($filters['search'])) {
            $s = $this->db->real_escape_string($filters['search']);
            $where .= " AND (sb.batch_code LIKE '%$s%' OR p.nama LIKE '%$s%' OR v.nama_vendor LIKE '%$s%')";
        }

        $sql = "SELECT sb.*, p.nama AS nama_produk, CONCAT('PRD-', LPAD(p.id, 4, '0')) AS kode_produk,
                v.nama_vendor,
                DATEDIFF(sb.tanggal_exp, CURDATE()) AS days_left
                FROM stok_batches sb
                JOIN produk p ON p.id = sb.produk_id
                LEFT JOIN vendors v ON v.id = sb.vendor_id
                $where
                ORDER BY sb.tanggal_exp ASC, sb.id ASC";

        $res = $db->query($sql);
        $batches = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $dl = (int)$r['days_left'];
                if ($dl < 0) {
                    $r['urgency']     = 'EXPIRED';
                    $r['badge_class'] = 'badge-danger';
                    $r['action_text'] = 'Karantina & Tarik Segera';
                } elseif ($dl <= 30) {
                    $r['urgency']     = 'KRITIS (<30 Hari)';
                    $r['badge_class'] = 'badge-danger';
                    $r['action_text'] = 'Prioritaskan Distribusi (FEFO)';
                } elseif ($dl <= 60) {
                    $r['urgency']     = 'WASPADA (<60 Hari)';
                    $r['badge_class'] = 'badge-warn';
                    $r['action_text'] = 'Pantau Laju Penjualan';
                } else {
                    $r['urgency']     = 'AMAN (>60 Hari)';
                    $r['badge_class'] = 'badge-success';
                    $r['action_text'] = 'Stok Normal Optimal';
                }
                $batches[] = $r;
            }
        }

        return [
            'kpi'     => $kpi,
            'batches' => $batches,
            'filters' => $filters
        ];
    }

    // ====================================================================
    // MONITORING PRODUK STOK VM & OUTLET (LOT BATCH & EXPIRED DATE)
    // ====================================================================

    public function getVmOutletBatchStock(array $filters = []): array
    {
        $db = $this->db;

        // Build list of location options for filter
        $locSql = "SELECT id, name, code, type, payment_method FROM locations WHERE type IN ('outlet', 'vm') ORDER BY type ASC, id ASC";
        $locRes = $db->query($locSql);
        $allLocations = [];
        if ($locRes) {
            while ($l = $locRes->fetch_assoc()) {
                $allLocations[] = $l;
            }
        }

        $where = "WHERE l.type IN ('outlet', 'vm') AND sl.quantity > 0";

        // Location type filter (vmo_loc_type or loc_type)
        $locType = $filters['vmo_loc_type'] ?? $filters['loc_type'] ?? '';
        if (!empty($locType) && in_array($locType, ['outlet', 'vm'])) {
            $lt = $this->db->real_escape_string($locType);
            $where .= " AND l.type = '$lt'";
        }

        // Specific location id filter (vmo_loc_id or loc_id)
        $locId = (int)($filters['vmo_loc_id'] ?? $filters['loc_id'] ?? 0);
        if ($locId > 0) {
            $where .= " AND l.id = $locId";
        }

        // Search filter
        $search = trim($filters['vmo_search'] ?? $filters['search'] ?? '');
        if (!empty($search)) {
            $s = $this->db->real_escape_string($search);
            $where .= " AND (p.nama LIKE '%$s%' OR l.name LIKE '%$s%' OR l.code LIKE '%$s%' OR p.vendor LIKE '%$s%' OR p.sub_kategori LIKE '%$s%')";
        }

        // Batch per titik diambil dari item DO terakhir yang diterima di titik tersebut (satu baris per lokasi+produk,
        // aman untuk ONLY_FULL_GROUP_BY). Tanpa DO: batch FEFO tersedia produk; tanpa data sama sekali: NULL.
        $sql = "SELECT l.id AS location_id, l.name AS location_name, l.code AS location_code, l.type AS location_type,
                l.payment_method AS loc_payment,
                p.id AS product_id, p.nama AS product_name, CONCAT('PRD-', LPAD(p.id, 4, '0')) AS product_code,
                p.vendor, p.sub_kategori, p.satuan, p.ukuran, p.harga, p.harga_tunai, p.harga_qris, p.payment_type,
                sl.quantity,
                COALESCE(doi.batch_id, (SELECT id FROM stok_batches WHERE produk_id=p.id AND status='available' ORDER BY tanggal_exp ASC LIMIT 1)) AS batch_id,
                COALESCE(sb.batch_code, (SELECT batch_code FROM stok_batches WHERE produk_id=p.id AND status='available' ORDER BY tanggal_exp ASC LIMIT 1)) AS batch_code,
                COALESCE(doi.expired_date, sb.tanggal_exp, (SELECT tanggal_exp FROM stok_batches WHERE produk_id=p.id AND status='available' ORDER BY tanggal_exp ASC LIMIT 1)) AS expired_date,
                sb.tanggal_masuk AS tanggal_masuk,
                DATEDIFF(COALESCE(doi.expired_date, sb.tanggal_exp, (SELECT tanggal_exp FROM stok_batches WHERE produk_id=p.id AND status='available' ORDER BY tanggal_exp ASC LIMIT 1)), CURDATE()) AS days_left,
                COALESCE(doi.stock_type, LOWER(sb.sumber_stok), (CASE WHEN l.payment_method='qris' THEN 'qris' ELSE 'cash' END)) AS stock_type
                FROM stok_lokasi sl
                JOIN locations l ON l.id = sl.location_id
                JOIN produk p ON p.id = sl.product_id
                LEFT JOIN (
                    SELECT dh.destination_location_id AS location_id, di.product_id, MAX(di.id) AS last_item_id
                    FROM delivery_orders dh
                    JOIN delivery_order_items di ON di.do_id = dh.id
                    WHERE dh.status = 'received'
                    GROUP BY dh.destination_location_id, di.product_id
                ) last_do ON last_do.location_id = l.id AND last_do.product_id = p.id
                LEFT JOIN delivery_order_items doi ON doi.id = last_do.last_item_id
                LEFT JOIN stok_batches sb ON sb.id = doi.batch_id
                $where
                ORDER BY l.type ASC, l.id ASC, p.id ASC";

        $res = $db->query($sql);
        $items = [];
        $totalQty = 0;
        $totalNearExp = 0;
        $totalInvValue = 0;

        $dateFrom = $filters['vmo_date_from'] ?? $filters['date_from'] ?? '';
        $dateTo   = $filters['vmo_date_to'] ?? $filters['date_to'] ?? '';

        $ef = $filters['vmo_exp_status'] ?? $filters['exp_filter'] ?? '';

        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $hasExp = !empty($r['expired_date']);

                // Apply date filter on expired_date if provided
                if (!empty($dateFrom) && (!$hasExp || $r['expired_date'] < $dateFrom)) continue;
                if (!empty($dateTo) && (!$hasExp || $r['expired_date'] > $dateTo)) continue;

                $days = $hasExp ? (int)$r['days_left'] : null;
                $r['days_left'] = $days;

                // Filter by exp_filter if provided (baris tanpa tanggal expired tidak ikut filter status)
                if (!empty($ef) && $ef !== 'all') {
                    if ($days === null) continue;
                    if ($ef === 'urgent' && $days > 30) continue;
                    if ($ef === 'expired' && $days >= 0) continue;
                    if ($ef === 'warning' && ($days <= 30 || $days > 60)) continue;
                    if ($ef === 'safe' && $days <= 60) continue;
                }

                $unitPrice = $r['harga'] > 0 ? (float)$r['harga'] : ($r['harga_tunai'] > 0 ? (float)$r['harga_tunai'] : null);
                $r['unit_price'] = $unitPrice;
                $r['subtotal_value'] = $unitPrice !== null ? (int)$r['quantity'] * $unitPrice : null;

                $totalQty += (int)$r['quantity'];
                $totalInvValue += (float)($r['subtotal_value'] ?? 0);

                if ($days === null) {
                    $r['status_exp']  = 'Tidak ada data';
                    $r['badge_class'] = 'badge-neutral';
                } elseif ($days < 0) {
                    $r['status_exp']  = 'EXPIRED';
                    $r['badge_class'] = 'badge-danger';
                    $totalNearExp++;
                } elseif ($days <= 30) {
                    $r['status_exp']  = 'KRITIS (<30 Hari)';
                    $r['badge_class'] = 'badge-danger';
                    $totalNearExp++;
                } elseif ($days <= 60) {
                    $r['status_exp']  = 'WASPADA (<60 Hari)';
                    $r['badge_class'] = 'badge-warn';
                } else {
                    $r['status_exp']  = 'AMAN';
                    $r['badge_class'] = 'badge-success';
                }

                $items[] = $r;
            }
        }

        return [
            'summary' => [
                'total_records'   => count($items),
                'total_qty'       => $totalQty,
                'total_urgent'    => $totalNearExp,
                'total_locations' => count($allLocations),
                'total_val_rugi'  => $totalInvValue
            ],
            'locations' => $allLocations,
            'items'     => $items,
            'filters'   => $filters
        ];
    }

    // ====================================================================
    // MONITORING BARANG RETUR & KARANTINA (READ-ONLY FOR ADMIN)
    // Hak Akses Mutasi & Eksekusi Retur Tetap Berada di Staf Gudang
    // ====================================================================

    public function getReturMonitoring(array $filters = []): array
    {
        $db = $this->db;
        $where = "WHERE 1=1";

        if (!empty($filters['retur_type']) && $filters['retur_type'] !== 'all') {
            $rt = $db->real_escape_string($filters['retur_type']);
            $where .= " AND r.return_type = '$rt'";
        }

        if (!empty($filters['retur_loc_id']) && (int)$filters['retur_loc_id'] > 0) {
            $lid = (int)$filters['retur_loc_id'];
            $where .= " AND r.source_location_id = $lid";
        }

        if (!empty($filters['retur_date_from'])) {
            $df = $db->real_escape_string($filters['retur_date_from']);
            $where .= " AND r.return_date >= '$df'";
        }

        if (!empty($filters['retur_date_to'])) {
            $dt = $db->real_escape_string($filters['retur_date_to']);
            $where .= " AND r.return_date <= '$dt'";
        }

        if (!empty($filters['retur_search'])) {
            $s = $db->real_escape_string($filters['retur_search']);
            $where .= " AND (r.return_number LIKE '%$s%' OR p.nama LIKE '%$s%' OR l.name LIKE '%$s%' OR r.reason LIKE '%$s%')";
        }

        $sql = "SELECT r.*,
                       l.name AS source_name, l.code AS source_code, l.type AS source_type,
                       p.nama AS product_name, CONCAT('PRD-', LPAD(p.id, 4, '0')) AS product_code,
                       p.vendor, p.harga, p.satuan,
                       COALESCE((SELECT MIN(sb.tanggal_exp)
                                 FROM stok_batches sb
                                 WHERE sb.produk_id = r.product_id
                                   AND sb.status = 'available'
                                   AND sb.qty_tersedia > 0
                                 ORDER BY sb.tanggal_exp ASC, sb.id ASC
                                 LIMIT 1), '-') AS expired_date,
                       (r.qty * p.harga) AS subtotal_rugi
                FROM returns r
                JOIN locations l ON l.id = r.source_location_id
                JOIN produk p ON p.id = r.product_id
                $where
                ORDER BY r.return_date DESC, r.id DESC";

        $res = $db->query($sql);
        $records = [];
        $totalQty = 0;
        $totalRugi = 0;
        $totalRusak = 0;
        $totalExp = 0;

        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $totalQty += (int)$row['qty'];
                $totalRugi += (float)$row['subtotal_rugi'];
                if ($row['return_type'] === 'expired') {
                    $totalExp += (int)$row['qty'];
                } else {
                    $totalRusak += (int)$row['qty'];
                }
                $records[] = $row;
            }
        }

        // Ambil data karantina fisik di gudang (locations.type = 'warehouse')
        $qKarantina = $db->query("SELECT p.id, p.nama, p.vendor, p.harga, p.satuan, sl.stock_damaged, sl.stock_expired,
                                         ((sl.stock_damaged + sl.stock_expired) * p.harga) AS total_val_rugi
                                  FROM stok_lokasi sl
                                  JOIN locations wl ON wl.id = sl.location_id AND wl.type = 'warehouse'
                                  JOIN produk p ON p.id = sl.product_id
                                  WHERE (sl.stock_damaged > 0 OR sl.stock_expired > 0)
                                  ORDER BY (sl.stock_damaged + sl.stock_expired) DESC");
        $karantinaList = [];
        $karantinaTotalDamaged = 0;
        $karantinaTotalExpired = 0;
        $karantinaTotalVal = 0;

        if ($qKarantina) {
            while ($k = $qKarantina->fetch_assoc()) {
                $karantinaTotalDamaged += (int)$k['stock_damaged'];
                $karantinaTotalExpired += (int)$k['stock_expired'];
                $karantinaTotalVal += (float)$k['total_val_rugi'];
                $karantinaList[] = $k;
            }
        }

        return [
            'summary' => [
                'total_docs'        => count($records),
                'total_qty'         => $totalQty,
                'total_loss'        => $totalRugi,
                'total_damaged'     => $totalRusak,
                'total_expired'     => $totalExp,
                'karantina_damaged' => $karantinaTotalDamaged,
                'karantina_expired' => $karantinaTotalExpired,
                'karantina_loss'    => $karantinaTotalVal,
                'karantina_skus'    => count($karantinaList)
            ],
            'records'        => $records,
            'karantina_items'=> $karantinaList
        ];
    }
}

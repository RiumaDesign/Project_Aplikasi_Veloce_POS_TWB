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
 * Dashboard eksekutif: KPI, monitoring penjualan, dan ringkasan akun.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait Dashboard
{
    // ====================================================================
    // DASHBOARD & KPI
    // ====================================================================

    /**
     * Ambil semua KPI eksekutif untuk dashboard
     */
    public function getDashboardKPI(): array
    {
        $db = $this->db;

        // ── Stok & Produk ──
        // Tabel: produk (status='active'), stok_batches (qty_tersedia, sumber_stok, status='available')
        $total_produk = $this->safeQueryInt("SELECT COUNT(*) FROM produk WHERE status='active'");

        // Nilai stok total
        $nilai_stok = $this->safeQueryFloat(
            "SELECT COALESCE(SUM(sb.qty_tersedia * p.harga_tunai), 0)
             FROM stok_batches sb
             JOIN produk p ON p.id = sb.produk_id
             WHERE sb.status='available' AND sb.qty_tersedia > 0"
        );

        // ── Transaksi Hari Ini ──
        $omzet_hari       = 0;
        $qty_terjual_hari = 0;
        if ($this->tableExists('penjualan')) {
            $res = $db->query("SELECT COALESCE(SUM(total_harga),0), COALESCE(SUM(qty),0) FROM penjualan WHERE DATE(created_at)=CURDATE()");
            if ($res) { $row_s = $res->fetch_row(); $omzet_hari = (float)($row_s[0]??0); $qty_terjual_hari = (int)($row_s[1]??0); }
        }

        // ── Drop-In & DO Hari Ini ──
        $dropin_hari = $this->safeQueryInt("SELECT COUNT(*) FROM drop_ins WHERE DATE(tanggal_dropin)=CURDATE()");
        $do_hari     = $this->safeQueryInt("SELECT COUNT(*) FROM delivery_orders WHERE DATE(do_date)=CURDATE()");

        // ── Anomali terbuka ──
        $anomali_open = $this->safeQueryInt("SELECT COUNT(*) FROM anomaly_logs WHERE status='open'");

        // Hanya kunci yang dibaca app/Views/admin/tab_dashboard.php
        return compact(
            'total_produk','nilai_stok',
            'omzet_hari','qty_terjual_hari','dropin_hari','do_hari',
            'anomali_open'
        );
    }

    /**
     * Ambil data statistik dan monitoring penjualan terperinci
     * Filter: date_from, date_to, location_id, location_type (outlet / vm), payment_method (tunai / qris)
     */
    public function getSalesMonitoring(array $filters = []): array
    {
        $db = $this->db;

        $preset = $filters['preset'] ?? '';
        if ($preset === 'today') {
            $date_from = date('Y-m-d');
            $date_to   = date('Y-m-d');
        } elseif ($preset === '7d') {
            $date_from = date('Y-m-d', strtotime('-6 days'));
            $date_to   = date('Y-m-d');
        } elseif ($preset === '14d') {
            $date_from = date('Y-m-d', strtotime('-13 days'));
            $date_to   = date('Y-m-d');
        } elseif ($preset === '30d') {
            $date_from = date('Y-m-d', strtotime('-29 days'));
            $date_to   = date('Y-m-d');
        } elseif ($preset === 'month') {
            $date_from = date('Y-m-01');
            $date_to   = date('Y-m-d');
        } else {
            $date_from = $filters['date_from'] ?? date('Y-m-d', strtotime('-13 days'));
            $date_to   = $filters['date_to']   ?? date('Y-m-d');
            if (empty($date_from)) $date_from = date('Y-m-d', strtotime('-13 days'));
            if (empty($date_to))   $date_to   = date('Y-m-d');
        }

        $df = $db->real_escape_string($date_from);
        $dt = $db->real_escape_string($date_to);

        $loc_id     = (int)($filters['location_id'] ?? 0);
        $loc_type   = $filters['location_type'] ?? 'all';
        $pay_method = $filters['payment_method'] ?? 'all';

        $whereP = ["DATE(p.created_at) BETWEEN '$df' AND '$dt'"];
        // Titik penjualan = outlet & VM aktif (sama dengan getLocationCounts); gudang tidak berjualan
        $whereL = ["l.type IN ('outlet', 'vm')", "COALESCE(l.status, 'active') = 'active'"];

        if ($loc_id > 0) {
            $whereP[] = "p.location_id = $loc_id";
            $whereL[] = "l.id = $loc_id";
        }
        if ($loc_type === 'outlet') {
            $whereL[] = "l.type = 'outlet'";
        } elseif ($loc_type === 'vm') {
            $whereL[] = "l.type = 'vm'";
        }
        if ($pay_method === 'tunai' || $pay_method === 'qris') {
            $pm = $db->real_escape_string($pay_method);
            $whereP[] = "p.payment_method = '$pm'";
        }

        $allWhere   = array_merge($whereP, $whereL);
        $whereSql   = implode(' AND ', $allWhere);
        $wherePSql  = implode(' AND ', $whereP);
        $whereLSql  = implode(' AND ', $whereL);

        // 1. Ringkasan Eksekutif Penjualan
        $sqlSum = "SELECT 
            COALESCE(SUM(p.total_harga), 0) AS total_omzet,
            COALESCE(SUM(p.qty), 0) AS total_qty,
            COUNT(p.id) AS total_trx,
            COALESCE(SUM(CASE WHEN l.type = 'vm' THEN p.total_harga END), 0) AS omzet_vm
            FROM penjualan p
            JOIN locations l ON l.id = p.location_id
            WHERE $whereSql";
        $summary = $db->query($sqlSum)->fetch_assoc() ?? ['total_omzet'=>0,'total_qty'=>0,'total_trx'=>0];
        $total_omzet = (float)$summary['total_omzet'];
        $total_qty   = (int)$summary['total_qty'];
        $total_trx   = (int)$summary['total_trx'];
        $aov         = $total_trx > 0 ? round($total_omzet / $total_trx) : 0;

        // 2. Breakdown per Lokasi (Outlet & Vending Machine)
        $sqlLoc = "SELECT l.id, l.code, l.name, l.type,
                   COALESCE(SUM(p.qty), 0) AS qty,
                   COALESCE(SUM(p.total_harga), 0) AS omzet,
                   COUNT(p.id) AS trx
                   FROM locations l
                   LEFT JOIN penjualan p ON p.location_id = l.id AND $wherePSql
                   WHERE $whereLSql
                   GROUP BY l.id, l.code, l.name, l.type
                   ORDER BY omzet DESC, qty DESC";
        $resLoc = $db->query($sqlLoc);
        $by_location = [];
        $top_location = '-';
        if ($resLoc) {
            while ($r = $resLoc->fetch_assoc()) {
                $r['omzet'] = (float)$r['omzet'];
                $r['qty']   = (int)$r['qty'];
                $r['trx']   = (int)$r['trx'];
                $r['share'] = $total_omzet > 0 ? round(($r['omzet'] / $total_omzet) * 100, 1) : 0;
                $by_location[] = $r;
            }
        }
        if (!empty($by_location[0]) && $by_location[0]['omzet'] > 0) {
            $top_location = $by_location[0]['name'] . ' (' . $by_location[0]['code'] . ')';
        }

        // 3. Trend Penjualan Harian
        $sqlDaily = "SELECT DATE(p.created_at) AS tgl,
                     COALESCE(SUM(p.qty), 0) AS qty,
                     COALESCE(SUM(p.total_harga), 0) AS omzet,
                     COUNT(p.id) AS trx
                     FROM penjualan p
                     JOIN locations l ON l.id = p.location_id
                     WHERE $whereSql
                     GROUP BY DATE(p.created_at)
                     ORDER BY tgl ASC";
        $resDaily = $db->query($sqlDaily);
        $daily_trend = [];
        if ($resDaily) {
            while ($r = $resDaily->fetch_assoc()) {
                $r['omzet'] = (float)$r['omzet'];
                $r['qty']   = (int)$r['qty'];
                $r['trx']   = (int)$r['trx'];
                $r['tgl_label'] = tanggal_id('d M', (int)strtotime($r['tgl']));
                $daily_trend[] = $r;
            }
        }

        // 4. Breakdown Metode Pembayaran (Tunai vs QRIS)
        $sqlPay = "SELECT p.payment_method,
                   COALESCE(SUM(p.qty), 0) AS qty,
                   COALESCE(SUM(p.total_harga), 0) AS omzet,
                   COUNT(p.id) AS trx
                   FROM penjualan p
                   JOIN locations l ON l.id = p.location_id
                   WHERE $whereSql
                   GROUP BY p.payment_method";
        $resPay = $db->query($sqlPay);
        $payment_split = ['tunai' => ['qty'=>0,'omzet'=>0,'trx'=>0], 'qris' => ['qty'=>0,'omzet'=>0,'trx'=>0]];
        if ($resPay) {
            while ($r = $resPay->fetch_assoc()) {
                $pm = strtolower($r['payment_method']);
                if (isset($payment_split[$pm])) {
                    $payment_split[$pm] = [
                        'qty'   => (int)$r['qty'],
                        'omzet' => (float)$r['omzet'],
                        'trx'   => (int)$r['trx']
                    ];
                }
            }
        }

        // 5. Top 5 Produk Terlaris
        $sqlProd = "SELECT p.product_id, pr.nama AS nama_produk,
                    COALESCE(SUM(p.qty), 0) AS total_qty,
                    COALESCE(SUM(p.total_harga), 0) AS total_omzet
                    FROM penjualan p
                    JOIN produk pr ON pr.id = p.product_id
                    JOIN locations l ON l.id = p.location_id
                    WHERE $whereSql
                    GROUP BY p.product_id, pr.nama
                    ORDER BY total_qty DESC, total_omzet DESC
                    LIMIT 5";
        $resProd = $db->query($sqlProd);
        $top_products = [];
        if ($resProd) {
            while ($r = $resProd->fetch_assoc()) {
                $top_products[] = $r;
            }
        }

        // 6. Daftar Semua Titik untuk Filter Dropdown
        $all_locations = [];
        $resAllLoc = $db->query("SELECT id, code, name, type FROM locations WHERE type IN ('outlet', 'vm') AND COALESCE(status, 'active') = 'active' ORDER BY type ASC, id ASC");
        if ($resAllLoc) {
            while ($r = $resAllLoc->fetch_assoc()) {
                $all_locations[] = $r;
            }
        }

        return [
            'filters'       => [
                'preset'         => $preset,
                'date_from'      => $date_from,
                'date_to'        => $date_to,
                'location_id'    => $loc_id,
                'location_type'  => $loc_type,
                'payment_method' => $pay_method
            ],
            'summary'       => [
                'total_omzet' => $total_omzet,
                'total_qty'   => $total_qty,
                'total_trx'   => $total_trx,
                'aov'         => $aov,
                'omzet_vm'    => (float)($summary['omzet_vm'] ?? 0),
                'omzet_outlet'=> $total_omzet - (float)($summary['omzet_vm'] ?? 0),
                'top_location'=> $top_location
            ],
            'by_location'   => $by_location,
            'daily_trend'   => $daily_trend,
            'payment_split' => $payment_split,
            'top_products'  => $top_products,
            'all_locations' => $all_locations
        ];
    }

    // ====================================================================
    // EXECUTIVE USER ACCOUNT OVERVIEW
    // ====================================================================

    public function getAccountOverview(): array
    {
        $users = $this->getUsers();
        $counts = [
            'total'   => count($users),
            'active'  => 0,
            'roles'   => []
        ];

        foreach ($users as $u) {
            if ($u['status'] === 'active') $counts['active']++;
            // Key memakai nama role mentah (super_admin, staf_gudang, kasir, ...) agar cocok dengan view
            $rn = $u['role_name'] ?: 'tanpa_role';
            $counts['roles'][$rn] = ($counts['roles'][$rn] ?? 0) + 1;
        }

        return [
            'summary' => $counts,
            'users'   => $users
        ];
    }
}

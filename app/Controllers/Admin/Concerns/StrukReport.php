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
 * Laporan transaksi per struk kasir.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait StrukReport
{
    /** Kasir yang pernah mencatat penjualan, ditambah akun ber-role kasir. */
    public function getStrukCashiers(): array
    {
        $rows = [];
        $res = $this->db->query(
            "SELECT u.id, u.nama, u.username
             FROM users u
             WHERE u.id IN (SELECT DISTINCT cs.user_id FROM cashier_sales cs)
                OR u.role_id IN (SELECT r.id FROM roles r WHERE r.name = 'kasir')
             ORDER BY u.nama ASC");
        if ($res) while ($r = $res->fetch_assoc()) { $r['id'] = (int)$r['id']; $rows[] = $r; }
        return $rows;
    }

    /**
     * Filter laporan struk yang sudah divalidasi terhadap daftar titik dan kasir yang sah.
     * Nilai yang tidak dikenal diabaikan (kembali ke "semua").
     */
    public function resolveStrukFilters(array $q, array $locations, array $cashiers): array
    {
        $str = static fn($k): string => is_string($q[$k] ?? null) ? trim($q[$k]) : '';
        $lokasi = (int)$str('lokasi');
        $kasir  = (int)$str('kasir');
        $metode = $str('metode');
        $cari   = mb_substr(preg_replace('/[^A-Za-z0-9\-]/', '', $str('cari')), 0, 40);
        $batas  = (int)$str('batas');
        return [
            'lokasi' => in_array($lokasi, array_column($locations, 'id'), true) ? $lokasi : 0,
            'kasir'  => in_array($kasir, array_column($cashiers, 'id'), true) ? $kasir : 0,
            'metode' => in_array($metode, ['tunai', 'qris'], true) ? $metode : '',
            'cari'   => $cari,
            'batas'  => max(self::STRUK_PAGE, min(self::STRUK_MAX, $batas > 0 ? (int)(ceil($batas / self::STRUK_PAGE) * self::STRUK_PAGE) : self::STRUK_PAGE)),
        ];
    }

    /**
     * Daftar struk (terbaru dulu, maksimal $f['batas']) + ringkasan seluruh struk yang cocok dengan filter.
     */
    public function getStrukReport(array $period, array $f): array
    {
        $from = $period['from'];
        $to   = $period['to'];
        // cashier_sales.sale_date ber-index; jendela dilebarkan 1 hari agar transaksi tepat tengah malam tetap tertangkap
        $types  = 'ssss';
        $params = [$from, $to, $from, $to];
        // Hanya struk kasir: penjualan VM (hitung sisa) tidak punya struk dan tercatat di Gudang > Penjualan VM
        $where  = "p.created_at >= ? AND p.created_at < DATE_ADD(?, INTERVAL 1 DAY) AND COALESCE(l.type, 'outlet') <> 'vm'";
        if ($f['lokasi'] > 0) { $where .= " AND p.location_id = ?"; $types .= 'i'; $params[] = $f['lokasi']; }
        if ($f['metode'] !== '') { $where .= " AND p.payment_method = ?"; $types .= 's'; $params[] = $f['metode']; }
        if ($f['kasir'] > 0) { $where .= " AND cs.user_id = ?"; $types .= 'i'; $params[] = $f['kasir']; }
        if ($f['cari'] !== '') {
            $where .= " AND p.invoice_no LIKE ?";
            $types .= 's';
            $params[] = '%' . addcslashes($f['cari'], '%_\\') . '%';
        }

        $grouped = "SELECT p.invoice_no, MIN(p.id) AS first_id, MIN(p.created_at) AS waktu,
                           p.location_id, p.payment_method AS metode,
                           COUNT(*) AS jml_item, COALESCE(SUM(p.qty), 0) AS qty, COALESCE(SUM(p.total_harga), 0) AS total,
                           l.code AS lokasi_kode, l.name AS lokasi_nama,
                           cs.user_id AS kasir_id, COALESCE(NULLIF(u.nama, ''), NULLIF(cs.created_by, ''), '-') AS kasir,
                           COALESCE(s.session_code, '-') AS shift
                    FROM penjualan p
                    LEFT JOIN locations l ON l.id = p.location_id
                    LEFT JOIN (
                        SELECT c.reference_code, MIN(c.user_id) AS user_id, MIN(c.created_by) AS created_by, MIN(c.session_id) AS session_id
                        FROM cashier_sales c
                        WHERE c.sale_date BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND DATE_ADD(?, INTERVAL 1 DAY)
                        GROUP BY c.reference_code
                    ) cs ON cs.reference_code = p.invoice_no
                    LEFT JOIN users u ON u.id = cs.user_id
                    LEFT JOIN cashier_sessions s ON s.id = cs.session_id
                    WHERE $where
                    GROUP BY p.invoice_no, p.location_id, p.payment_method, l.code, l.name, cs.user_id, u.nama, cs.created_by, s.session_code";

        $limit = (int)$f['batas'];
        $rows  = $this->fetchAllPrepared("$grouped ORDER BY waktu DESC, first_id DESC LIMIT " . ($limit + 1), $types, $params);
        $hasMore = count($rows) > $limit;
        if ($hasMore) array_pop($rows);

        $bills = [];
        foreach ($rows as $r) {
            $bills[] = [
                'invoice'  => (string)$r['invoice_no'],
                'id'       => (int)$r['first_id'],
                'waktu'    => (string)$r['waktu'],
                'metode'   => $r['metode'] === 'qris' ? 'qris' : 'tunai',
                'jml_item' => (int)$r['jml_item'],
                'qty'      => (int)$r['qty'],
                'total'    => (float)$r['total'],
                'lokasi'   => trim(($r['lokasi_kode'] ?? '') . ' · ' . ($r['lokasi_nama'] ?? ''), ' ·') ?: '-',
                'kasir'    => (string)$r['kasir'],
                'shift'    => (string)$r['shift'],
            ];
        }

        $sum = $this->fetchAllPrepared(
            "SELECT COUNT(*) AS struk, COALESCE(SUM(x.total), 0) AS omzet, COALESCE(SUM(x.qty), 0) AS qty,
                    COALESCE(SUM(x.metode = 'tunai'), 0) AS struk_tunai, COALESCE(SUM(CASE WHEN x.metode = 'tunai' THEN x.total END), 0) AS omzet_tunai,
                    COALESCE(SUM(x.metode = 'qris'), 0) AS struk_qris, COALESCE(SUM(CASE WHEN x.metode = 'qris' THEN x.total END), 0) AS omzet_qris
             FROM ($grouped) x", $types, $params)[0];

        // Struk void pada periode (per titik bila difilter, lewat outlet shift kasir)
        $vTypes = 'ss';
        $vParams = [$from, $to];
        $vSql = "SELECT COUNT(*) AS n FROM cashier_audit_logs a
                 LEFT JOIN cashier_sessions s ON s.id = a.session_id
                 WHERE a.action = 'invoice_void' AND a.created_at >= ? AND a.created_at < DATE_ADD(?, INTERVAL 1 DAY)";
        if ($f['lokasi'] > 0) { $vSql .= " AND s.outlet_id = ?"; $vTypes .= 'i'; $vParams[] = $f['lokasi']; }
        $voids = (int)($this->fetchAllPrepared($vSql, $vTypes, $vParams)[0]['n'] ?? 0);

        return [
            'bills'    => $bills,
            'has_more' => $hasMore,
            'summary'  => [
                'struk'       => (int)$sum['struk'],
                'omzet'       => (float)$sum['omzet'],
                'qty'         => (int)$sum['qty'],
                'struk_tunai' => (int)$sum['struk_tunai'],
                'omzet_tunai' => (float)$sum['omzet_tunai'],
                'struk_qris'  => (int)$sum['struk_qris'],
                'omzet_qris'  => (float)$sum['omzet_qris'],
                'void'        => $voids,
            ],
        ];
    }

    /** Rincian satu struk: baris produk + shift. null bila struk tidak ada (atau sudah di-void). */
    public function getStrukDetail(string $invoiceNo): ?array
    {
        $invoiceNo = mb_substr(trim($invoiceNo), 0, 80);
        if ($invoiceNo === '') return null;
        $items = $this->fetchAllPrepared(
            "SELECT p.product_id, COALESCE(pr.nama, CONCAT('Produk #', p.product_id)) AS produk,
                    p.qty, p.harga_satuan, p.total_harga, p.created_at, p.payment_method, l.code AS lokasi_kode, l.name AS lokasi_nama
             FROM penjualan p
             LEFT JOIN produk pr ON pr.id = p.product_id
             LEFT JOIN locations l ON l.id = p.location_id
             WHERE p.invoice_no = ?
             ORDER BY p.id ASC", 's', [$invoiceNo]);
        if (!$items) return null;

        $meta = $this->fetchAllPrepared(
            "SELECT COALESCE(NULLIF(u.nama, ''), NULLIF(c.created_by, ''), '-') AS kasir, COALESCE(s.session_code, '-') AS shift
             FROM cashier_sales c
             LEFT JOIN users u ON u.id = c.user_id
             LEFT JOIN cashier_sessions s ON s.id = c.session_id
             WHERE c.reference_code = ?
             ORDER BY c.id ASC LIMIT 1", 's', [$invoiceNo])[0] ?? ['kasir' => '-', 'shift' => '-'];

        $first = $items[0];
        $out = [
            'invoice' => $invoiceNo,
            'waktu'   => (string)$first['created_at'],
            'metode'  => $first['payment_method'] === 'qris' ? 'qris' : 'tunai',
            'lokasi'  => trim(($first['lokasi_kode'] ?? '') . ' · ' . ($first['lokasi_nama'] ?? ''), ' ·') ?: '-',
            'kasir'   => (string)$meta['kasir'],
            'shift'   => (string)$meta['shift'],
            'items'   => [],
            'total'   => 0.0,
        ];
        foreach ($items as $it) {
            $out['items'][] = [
                'produk'   => (string)$it['produk'],
                'qty'      => (int)$it['qty'],
                'harga'    => (float)$it['harga_satuan'],
                'subtotal' => (float)$it['total_harga'],
            ];
            $out['total'] += (float)$it['total_harga'];
        }
        return $out;
    }
}

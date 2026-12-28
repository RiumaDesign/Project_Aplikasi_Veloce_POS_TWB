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
 * Laporan stok, arus mutasi, penjualan, kinerja titik, dan ringkasan eksekutif.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait Reports
{
    // ====================================================================
    // REPORTS — Ringkasan Data
    // ====================================================================

    /**
     * Laporan Stok Ringkas per Produk
     */
    public function getStokReport(array $filters = []): array
    {
        $sql = "SELECT p.id, CONCAT('PRD-', LPAD(p.id, 4, '0')) AS kode_produk, p.nama AS nama_produk,
            p.sub_kategori AS kategori, p.harga_tunai, p.harga_qris,
            COALESCE(SUM(CASE WHEN sb.sumber_stok='TUNAI' THEN sb.qty_tersedia ELSE 0 END),0) AS stok_tunai,
            COALESCE(SUM(CASE WHEN sb.sumber_stok='QRIS'  THEN sb.qty_tersedia ELSE 0 END),0) AS stok_qris,
            COALESCE(SUM(sb.qty_tersedia),0) AS stok_total,
            COALESCE(MIN(CASE WHEN sb.tanggal_exp IS NOT NULL AND sb.qty_tersedia>0 THEN sb.tanggal_exp END),'') AS nearest_exp,
            COALESCE(SUM(sb.qty_tersedia * p.harga_tunai),0) AS nilai_stok
            FROM produk p
            LEFT JOIN stok_batches sb ON sb.produk_id=p.id AND sb.status='available'
            WHERE p.status='active'
            GROUP BY p.id, p.nama, p.sub_kategori, p.harga_tunai, p.harga_qris ORDER BY p.nama ASC";
        $res  = $this->db->query($sql);
        $rows = [];
        if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
        return $rows;
    }

    public function getMutasiReport(string $date_from = '', string $date_to = ''): array
    {
        if (empty($date_from)) $date_from = date('Y-m-01');
        if (empty($date_to))   $date_to   = date('Y-m-d');

        // Tanggal tidak valid kembali ke bawaan (awal bulan s.d. hari ini) sebelum dipakai di query
        $valid = static fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
        if (!$valid($date_from)) $date_from = date('Y-m-01');
        if (!$valid($date_to))   $date_to   = date('Y-m-d');

        $dropin = [];
        $stmt = $this->db->prepare(
            "SELECT di.nomor_dropin AS no_dokumen, di.tanggal_dropin AS tanggal_masuk,
                    v.nama_vendor, di.total_qty, di.total_item, COALESCE(di.stock_type, 'TUNAI') AS gudang
             FROM drop_ins di
             LEFT JOIN vendors v ON v.id = di.vendor_id
             WHERE di.tanggal_dropin BETWEEN ? AND ?
             ORDER BY di.tanggal_dropin DESC, di.id DESC"
        );
        $stmt->bind_param('ss', $date_from, $date_to);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $dropin[] = $r;
        $stmt->close();

        // Volume DO = jumlah qty_sent semua item (DO multi produk menyimpan 0 di kolom qty header); DO lama satu produk memakai qty header
        $do_list = [];
        $stmt = $this->db->prepare(
            "SELECT do_h.do_number AS no_do, do_h.do_date AS tanggal_do, do_h.status,
                    COALESCE(NULLIF(it.items_qty, 0), do_h.qty, 0) AS qty, COALESCE(it.items_n, 0) AS items_n,
                    l.code AS tujuan_kode, l.name AS tujuan_nama, do_h.stock_type
             FROM delivery_orders do_h
             LEFT JOIN (SELECT do_id, SUM(qty_sent) AS items_qty, COUNT(*) AS items_n FROM delivery_order_items GROUP BY do_id) it ON it.do_id = do_h.id
             LEFT JOIN locations l ON l.id = do_h.destination_location_id
             WHERE do_h.do_date BETWEEN ? AND ?
             ORDER BY do_h.do_date DESC, do_h.id DESC"
        );
        $stmt->bind_param('ss', $date_from, $date_to);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $do_list[] = $r;
        $stmt->close();

        return compact('dropin', 'do_list');
    }

    /**
     * Rincian satu dokumen arus mutasi untuk pop-up Laporan > Arus mutasi.
     * $jenis: 'masuk' (surat jalan barang masuk) atau 'do' (delivery order). Null bila tidak ditemukan.
     */
    public function getMutasiDetail(string $jenis, string $nomor): ?array
    {
        $nomor = trim($nomor);
        if ($nomor === '' || mb_strlen($nomor) > 60) return null;

        if ($jenis === 'masuk') {
            $head = $this->fetchAllPrepared(
                "SELECT di.id, di.nomor_dropin, di.tanggal_dropin, COALESCE(di.stock_type, 'TUNAI') AS gudang, di.petugas_nama, di.keterangan, v.nama_vendor
                 FROM drop_ins di LEFT JOIN vendors v ON v.id = di.vendor_id WHERE di.nomor_dropin = ? LIMIT 1", 's', [$nomor])[0] ?? null;
            if (!$head) return null;
            $items = $this->fetchAllPrepared(
                "SELECT p.nama AS produk, d.tanggal_exp AS expired, sb.batch_code AS lot, d.jumlah AS qty
                 FROM drop_in_details d JOIN produk p ON p.id = d.produk_id LEFT JOIN stok_batches sb ON sb.id = d.batch_id
                 WHERE d.dropin_id = ? ORDER BY d.id", 'i', [(int)$head['id']]);
            return [
                'jenis' => 'masuk', 'nomor' => $head['nomor_dropin'], 'tanggal' => $head['tanggal_dropin'],
                'vendor' => $head['nama_vendor'] ?: '-', 'gudang' => strtoupper((string)$head['gudang']) === 'QRIS' ? 'Gudang QRIS' : 'Gudang Reguler',
                'petugas' => $head['petugas_nama'] ?: '-', 'catatan' => (string)($head['keterangan'] ?? ''),
                'items' => array_map(fn($r) => ['produk' => $r['produk'], 'lot' => $r['lot'] ?: '-', 'expired' => $r['expired'], 'qty' => (int)$r['qty']], $items),
                'total' => array_sum(array_map(fn($r) => (int)$r['qty'], $items)),
            ];
        }

        if ($jenis === 'do') {
            $head = $this->fetchAllPrepared(
                "SELECT h.id, h.do_number, h.do_date, h.status, h.stock_type, h.driver_name, h.notes, h.created_by, h.product_id, h.qty,
                        l.code AS tujuan_kode, l.name AS tujuan_nama
                 FROM delivery_orders h LEFT JOIN locations l ON l.id = h.destination_location_id WHERE h.do_number = ? LIMIT 1", 's', [$nomor])[0] ?? null;
            if (!$head) return null;
            $items = $this->fetchAllPrepared(
                "SELECT p.nama AS produk, sb.batch_code AS lot, i.expired_date AS expired, i.qty_sent AS qty
                 FROM delivery_order_items i JOIN produk p ON p.id = i.product_id LEFT JOIN stok_batches sb ON sb.id = i.batch_id
                 WHERE i.do_id = ? ORDER BY p.nama, i.id", 'i', [(int)$head['id']]);
            // DO lama satu produk: tidak punya baris item, datanya ada di kepala dokumen
            if (!$items && (int)$head['product_id'] > 0) {
                $items = $this->fetchAllPrepared("SELECT nama AS produk, NULL AS lot, NULL AS expired, ? AS qty FROM produk WHERE id = ?", 'ii', [(int)$head['qty'], (int)$head['product_id']]);
            }
            return [
                'jenis' => 'do', 'nomor' => $head['do_number'], 'tanggal' => $head['do_date'], 'status' => (string)$head['status'],
                'tujuan' => trim((string)($head['tujuan_kode'] ?? '') . ' · ' . (string)($head['tujuan_nama'] ?? '-'), ' ·'),
                'gudang' => strtoupper((string)$head['stock_type']) === 'QRIS' ? 'Gudang QRIS' : 'Gudang Reguler',
                'pengirim' => ($head['driver_name'] ?? '') !== '' ? $head['driver_name'] : '-', 'catatan' => (string)($head['notes'] ?? ''),
                'items' => array_map(fn($r) => ['produk' => $r['produk'], 'lot' => $r['lot'] ?: '-', 'expired' => $r['expired'], 'qty' => (int)$r['qty']], $items),
                'total' => array_sum(array_map(fn($r) => (int)$r['qty'], $items)),
            ];
        }
        return null;
    }

    /**
     * Periode laporan yang sudah divalidasi. Input tidak valid tidak pernah sampai ke SQL:
     * periode kembali ke "Bulan Ini" dan pesan kesalahannya dikembalikan di 'error'.
     */
    public function resolveReportPeriod(array $q): array
    {
        $today  = date('Y-m-d');
        $preset = is_string($q['periode'] ?? null) ? $q['periode'] : 'bulan';
        if (!in_array($preset, ['hari', 'minggu', 'bulan', 'custom'], true)) $preset = 'bulan';

        $isDate = static function ($v): bool {
            if (!is_string($v)) return false;
            $d = DateTime::createFromFormat('!Y-m-d', $v);
            return $d && $d->format('Y-m-d') === $v;
        };

        $error = '';
        $from = $to = $today;
        if ($preset === 'custom') {
            $from = $q['dari'] ?? '';
            $to   = $q['sampai'] ?? '';
            if (!$isDate($from) || !$isDate($to)) {
                $error = 'Tanggal periode tidak valid. Pilih tanggal awal dan akhir dari kalender.';
            } elseif ($from > $to) {
                $error = 'Tanggal awal tidak boleh setelah tanggal akhir.';
            } elseif ((new DateTime($from))->diff(new DateTime($to))->days + 1 > self::REPORT_MAX_DAYS) {
                $error = 'Rentang periode maksimal 1 tahun (' . self::REPORT_MAX_DAYS . ' hari).';
            }
            if ($error !== '') $preset = 'bulan';
        }
        if ($preset === 'hari') {
            $from = $to = $today;
        } elseif ($preset === 'minggu') {
            $from = date('Y-m-d', strtotime('monday this week'));
            $to   = $today;
        } elseif ($preset === 'bulan') {
            $from = date('Y-m-01');
            $to   = $today;
        }

        $days     = (new DateTime($from))->diff(new DateTime($to))->days + 1;
        $prevTo   = date('Y-m-d', strtotime($from . ' -1 day'));
        $prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($days - 1) . ' day'));
        $fmt = static fn(string $d): string => tanggal_id('d M Y', (int)strtotime($d));

        return [
            'preset'     => $preset,
            'from'       => $from,
            'to'         => $to,
            'days'       => $days,
            'prev_from'  => $prevFrom,
            'prev_to'    => $prevTo,
            'label'      => $from === $to ? $fmt($from) : $fmt($from) . ' s/d ' . $fmt($to),
            'prev_label' => $prevFrom === $prevTo ? $fmt($prevFrom) : $fmt($prevFrom) . ' s/d ' . $fmt($prevTo),
            'error'      => $error,
        ];
    }

    /** Outlet & VM (aktif maupun tidak) untuk filter laporan. */
    public function getReportLocations(): array
    {
        $rows = [];
        $res = $this->db->query("SELECT id, code, name, type, COALESCE(status, 'active') AS status FROM locations WHERE type IN ('outlet', 'vm') ORDER BY type ASC, code ASC");
        if ($res) while ($r = $res->fetch_assoc()) { $r['id'] = (int)$r['id']; $rows[] = $r; }
        return $rows;
    }

    /** Omzet, transaksi (invoice unik), qty, dan pembagian Tunai/QRIS untuk satu periode. */
    private function salesSummary(string $from, string $to, int $locationId = 0): array
    {
        $sql = "SELECT COALESCE(SUM(p.total_harga), 0) AS omzet,
                       COUNT(DISTINCT p.invoice_no) AS trx,
                       COALESCE(SUM(p.qty), 0) AS qty,
                       COALESCE(SUM(CASE WHEN p.payment_method = 'tunai' THEN p.total_harga END), 0) AS omzet_tunai,
                       COALESCE(SUM(CASE WHEN p.payment_method = 'qris'  THEN p.total_harga END), 0) AS omzet_qris,
                       COUNT(DISTINCT CASE WHEN p.payment_method = 'tunai' THEN p.invoice_no END) AS trx_tunai,
                       COUNT(DISTINCT CASE WHEN p.payment_method = 'qris'  THEN p.invoice_no END) AS trx_qris,
                       COALESCE(SUM(CASE WHEN l.type = 'vm' THEN p.total_harga END), 0) AS omzet_vm,
                       COALESCE(SUM(CASE WHEN l.type = 'vm' THEN p.qty END), 0) AS qty_vm,
                       COUNT(DISTINCT CASE WHEN l.type = 'vm' THEN p.invoice_no END) AS trx_vm
                FROM penjualan p
                LEFT JOIN locations l ON l.id = p.location_id
                WHERE p.created_at >= ? AND p.created_at < DATE_ADD(?, INTERVAL 1 DAY)"
             . ($locationId > 0 ? " AND p.location_id = ?" : '');
        $row = $locationId > 0
            ? $this->fetchAllPrepared($sql, 'ssi', [$from, $to, $locationId])[0]
            : $this->fetchAllPrepared($sql, 'ss', [$from, $to])[0];
        $out = [
            'omzet' => (float)$row['omzet'], 'trx' => (int)$row['trx'], 'qty' => (int)$row['qty'],
            'omzet_tunai' => (float)$row['omzet_tunai'], 'omzet_qris' => (float)$row['omzet_qris'],
            'trx_tunai' => (int)$row['trx_tunai'], 'trx_qris' => (int)$row['trx_qris'],
            // Outlet = kasir (per struk), VM = penjualan hasil hitung sisa (satu dokumen per VM per hitungan)
            'omzet_vm' => (float)$row['omzet_vm'], 'qty_vm' => (int)$row['qty_vm'], 'trx_vm' => (int)$row['trx_vm'],
        ];
        $out['omzet_outlet'] = $out['omzet'] - $out['omzet_vm'];
        $out['qty_outlet']   = $out['qty'] - $out['qty_vm'];
        $out['trx_outlet']   = $out['trx'] - $out['trx_vm'];
        $out['avg'] = $out['trx'] > 0 ? $out['omzet'] / $out['trx'] : 0;
        return $out;
    }

    /** Laporan Penjualan: ringkasan, per titik, per produk, per hari. */
    public function getSalesReport(array $period, int $locationId = 0): array
    {
        $from = $period['from'];
        $to   = $period['to'];
        $where  = "p.created_at >= ? AND p.created_at < DATE_ADD(?, INTERVAL 1 DAY)";
        $types  = 'ss';
        $params = [$from, $to];
        if ($locationId > 0) {
            $where   .= " AND p.location_id = ?";
            $types   .= 'i';
            $params[] = $locationId;
        }

        $summary = $this->salesSummary($from, $to, $locationId);
        $total   = $summary['omzet'];

        $byLocation = $this->fetchAllPrepared(
            "SELECT l.id, l.code, l.name, l.type,
                    COUNT(DISTINCT p.invoice_no) AS trx, COALESCE(SUM(p.qty), 0) AS qty, COALESCE(SUM(p.total_harga), 0) AS omzet,
                    COALESCE(SUM(CASE WHEN p.payment_method = 'tunai' THEN p.total_harga END), 0) AS omzet_tunai,
                    COALESCE(SUM(CASE WHEN p.payment_method = 'qris'  THEN p.total_harga END), 0) AS omzet_qris
             FROM penjualan p
             JOIN locations l ON l.id = p.location_id
             WHERE $where
             GROUP BY l.id, l.code, l.name, l.type
             ORDER BY omzet DESC, l.code ASC", $types, $params);
        foreach ($byLocation as &$r) {
            $r['share'] = $total > 0 ? round((float)$r['omzet'] / $total * 100, 1) : 0;
        }
        unset($r);

        $byProduct = $this->fetchAllPrepared(
            "SELECT p.product_id, CONCAT('PRD-', LPAD(p.product_id, 4, '0')) AS kode,
                    COALESCE(MAX(pr.nama), CONCAT('Produk #', p.product_id)) AS nama,
                    COUNT(DISTINCT p.invoice_no) AS trx, COALESCE(SUM(p.qty), 0) AS qty, COALESCE(SUM(p.total_harga), 0) AS omzet
             FROM penjualan p
             LEFT JOIN produk pr ON pr.id = p.product_id
             WHERE $where
             GROUP BY p.product_id
             ORDER BY omzet DESC, qty DESC", $types, $params);
        foreach ($byProduct as &$r) {
            $r['share'] = $total > 0 ? round((float)$r['omzet'] / $total * 100, 1) : 0;
        }
        unset($r);

        $byDay = $this->fetchAllPrepared(
            "SELECT DATE(p.created_at) AS tgl,
                    COUNT(DISTINCT p.invoice_no) AS trx, COALESCE(SUM(p.qty), 0) AS qty, COALESCE(SUM(p.total_harga), 0) AS omzet,
                    COALESCE(SUM(CASE WHEN p.payment_method = 'tunai' THEN p.total_harga END), 0) AS omzet_tunai,
                    COALESCE(SUM(CASE WHEN p.payment_method = 'qris'  THEN p.total_harga END), 0) AS omzet_qris
             FROM penjualan p
             WHERE $where
             GROUP BY DATE(p.created_at)
             ORDER BY tgl ASC", $types, $params);

        // Pembanding: periode sebelumnya dengan panjang hari yang sama, berakhir sehari sebelum tanggal awal
        $days     = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
        $prevTo   = date('Y-m-d', strtotime($from . ' -1 day'));
        $prevFrom = date('Y-m-d', strtotime($from . ' -' . $days . ' days'));
        $prev     = $this->salesSummary($prevFrom, $prevTo, $locationId);
        $previous = ['from' => $prevFrom, 'to' => $prevTo, 'days' => $days, 'omzet' => (float)$prev['omzet'], 'trx' => (int)$prev['trx']];

        return ['summary' => $summary, 'by_location' => $byLocation, 'by_product' => $byProduct, 'by_day' => $byDay, 'previous' => $previous];
    }

    /**
     * Kinerja per outlet/VM: penjualan periode, stok di lokasi saat ini, dan DO yang diterima (status received) pada periode.
     * Lokasi nonaktif tetap tampil bila punya penjualan atau DO pada periode.
     */
    public function getPerformanceReport(array $period): array
    {
        $from = $period['from'];
        $to   = $period['to'];
        $rows = $this->fetchAllPrepared(
            "SELECT l.id, l.code, l.name, l.type, COALESCE(l.status, 'active') AS status,
                    COALESCE(s.omzet, 0) AS omzet, COALESCE(s.trx, 0) AS trx, COALESCE(s.qty, 0) AS qty,
                    COALESCE(st.stok, 0) AS stok, COALESCE(d.do_qty, 0) AS do_qty, COALESCE(d.do_docs, 0) AS do_docs
             FROM locations l
             LEFT JOIN (
                 SELECT location_id, SUM(total_harga) AS omzet, COUNT(DISTINCT invoice_no) AS trx, SUM(qty) AS qty
                 FROM penjualan
                 WHERE created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
                 GROUP BY location_id
             ) s ON s.location_id = l.id
             LEFT JOIN (
                 SELECT location_id, SUM(quantity) AS stok FROM stok_lokasi GROUP BY location_id
             ) st ON st.location_id = l.id
             LEFT JOIN (
                 SELECT x.loc, SUM(x.qty) AS do_qty, COUNT(*) AS do_docs
                 FROM (
                     SELECT dh.destination_location_id AS loc,
                            COALESCE((SELECT SUM(di.qty_sent) FROM delivery_order_items di WHERE di.do_id = dh.id), dh.qty, 0) AS qty
                     FROM delivery_orders dh
                     WHERE dh.status = 'received' AND dh.do_date BETWEEN ? AND ?
                 ) x
                 GROUP BY x.loc
             ) d ON d.loc = l.id
             WHERE l.type IN ('outlet', 'vm')
               AND (COALESCE(l.status, 'active') = 'active' OR s.location_id IS NOT NULL OR d.loc IS NOT NULL)
             ORDER BY omzet DESC, l.type ASC, l.code ASC",
            'ssss', [$from, $to, $from, $to]);

        $total = 0.0;
        foreach ($rows as $r) $total += (float)$r['omzet'];
        $totals = ['omzet' => $total, 'trx' => 0, 'qty' => 0, 'stok' => 0, 'do_qty' => 0, 'do_docs' => 0];
        foreach ($rows as &$r) {
            $r['omzet'] = (float)$r['omzet'];
            foreach (['trx', 'qty', 'stok', 'do_qty', 'do_docs'] as $k) {
                $r[$k] = (int)$r[$k];
                $totals[$k] += $r[$k];
            }
            $r['avg']   = $r['trx'] > 0 ? $r['omzet'] / $r['trx'] : 0;
            $r['share'] = $total > 0 ? round($r['omzet'] / $total * 100, 1) : 0;
        }
        unset($r);
        $totals['avg'] = $totals['trx'] > 0 ? $totals['omzet'] / $totals['trx'] : 0;
        return ['rows' => $rows, 'totals' => $totals];
    }

    /** Ringkasan Eksekutif satu halaman untuk periode terpilih, dibandingkan periode sebelumnya dengan panjang sama. */
    public function getExecutiveSummary(array $period): array
    {
        $from = $period['from'];
        $to   = $period['to'];
        $cur  = $this->salesSummary($from, $to);
        $prev = $this->salesSummary($period['prev_from'], $period['prev_to']);
        $pct  = static fn(float $now, float $before): ?float => $before > 0 ? round(($now - $before) / $before * 100, 1) : null;

        $topProducts = $this->fetchAllPrepared(
            "SELECT COALESCE(MAX(pr.nama), CONCAT('Produk #', p.product_id)) AS nama,
                    COALESCE(SUM(p.qty), 0) AS qty, COALESCE(SUM(p.total_harga), 0) AS omzet
             FROM penjualan p
             LEFT JOIN produk pr ON pr.id = p.product_id
             WHERE p.created_at >= ? AND p.created_at < DATE_ADD(?, INTERVAL 1 DAY)
             GROUP BY p.product_id
             ORDER BY omzet DESC, qty DESC
             LIMIT 5", 'ss', [$from, $to]);

        $topLocations = $this->fetchAllPrepared(
            "SELECT l.code, l.name, l.type, COUNT(DISTINCT p.invoice_no) AS trx, COALESCE(SUM(p.total_harga), 0) AS omzet
             FROM penjualan p
             JOIN locations l ON l.id = p.location_id
             WHERE p.created_at >= ? AND p.created_at < DATE_ADD(?, INTERVAL 1 DAY)
             GROUP BY l.id, l.code, l.name, l.type
             ORDER BY omzet DESC
             LIMIT 5", 'ss', [$from, $to]);

        $stock = $this->db->query(
            "SELECT COALESCE(SUM(CASE WHEN sumber_stok = 'TUNAI' THEN qty_tersedia ELSE 0 END), 0) AS tunai,
                    COALESCE(SUM(CASE WHEN sumber_stok = 'QRIS'  THEN qty_tersedia ELSE 0 END), 0) AS qris
             FROM stok_batches WHERE status = 'available'"
        )->fetch_assoc();

        $dropin = $this->fetchAllPrepared(
            "SELECT COUNT(*) AS docs, COALESCE(SUM(total_qty), 0) AS qty FROM drop_ins WHERE tanggal_dropin BETWEEN ? AND ?",
            'ss', [$from, $to])[0];
        $do = $this->fetchAllPrepared(
            "SELECT COUNT(*) AS docs,
                    COALESCE(SUM(COALESCE((SELECT SUM(di.qty_sent) FROM delivery_order_items di WHERE di.do_id = dh.id), dh.qty, 0)), 0) AS qty
             FROM delivery_orders dh
             WHERE dh.status <> 'cancelled' AND dh.do_date BETWEEN ? AND ?",
            'ss', [$from, $to])[0];
        $retur = $this->fetchAllPrepared(
            "SELECT COUNT(*) AS docs, COALESCE(SUM(qty), 0) AS qty FROM returns WHERE return_date BETWEEN ? AND ?",
            'ss', [$from, $to])[0];

        return [
            'current'       => $cur,
            'previous'      => $prev,
            'change_omzet'  => $pct($cur['omzet'], $prev['omzet']),
            'change_trx'    => $pct((float)$cur['trx'], (float)$prev['trx']),
            'top_products'  => $topProducts,
            'top_locations' => $topLocations,
            'stock'         => ['tunai' => (int)$stock['tunai'], 'qris' => (int)$stock['qris']],
            'dropin'        => ['docs' => (int)$dropin['docs'], 'qty' => (int)$dropin['qty']],
            'do'            => ['docs' => (int)$do['docs'], 'qty' => (int)$do['qty']],
            'retur'         => ['docs' => (int)$retur['docs'], 'qty' => (int)$retur['qty']],
        ];
    }
}

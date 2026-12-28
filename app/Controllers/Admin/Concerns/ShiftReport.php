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
 * Laporan shift kasir dan rekonsiliasinya.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait ShiftReport
{
    /** Kasir yang pernah membuka shift, ditambah akun ber-role kasir. */
    public function getShiftCashiers(): array
    {
        $rows = [];
        $res = $this->db->query(
            "SELECT u.id, u.nama, u.username
             FROM users u
             WHERE u.id IN (SELECT DISTINCT s.user_id FROM cashier_sessions s)
                OR u.role_id IN (SELECT r.id FROM roles r WHERE r.name = 'kasir')
             ORDER BY u.nama ASC");
        if ($res) while ($r = $res->fetch_assoc()) { $r['id'] = (int)$r['id']; $rows[] = $r; }
        return $rows;
    }

    /** Filter laporan shift yang sudah divalidasi; nilai tidak dikenal kembali ke "semua". */
    public function resolveShiftFilters(array $q, array $locations, array $cashiers): array
    {
        $str = static fn($k): string => is_string($q[$k] ?? null) ? trim($q[$k]) : '';
        $lokasi = (int)$str('lokasi');
        $kasir  = (int)$str('kasir');
        $status = $str('status');
        $batas  = (int)$str('batas');
        return [
            'lokasi' => in_array($lokasi, array_column($locations, 'id'), true) ? $lokasi : 0,
            'kasir'  => in_array($kasir, array_column($cashiers, 'id'), true) ? $kasir : 0,
            'status' => in_array($status, ['terbuka', 'ditutup'], true) ? $status : '',
            'batas'  => max(self::SHIFT_PAGE, min(self::SHIFT_MAX, $batas > 0 ? (int)(ceil($batas / self::SHIFT_PAGE) * self::SHIFT_PAGE) : self::SHIFT_PAGE)),
        ];
    }

    /** "5 jam 12 menit" / "2 hari 3 jam" / "8 menit". */
    public static function formatDurasi(int $seconds): string
    {
        $m = intdiv(max(0, $seconds), 60);
        $d = intdiv($m, 1440);
        $h = intdiv($m % 1440, 60);
        $i = $m % 60;
        if ($d > 0) return $d . ' hari' . ($h > 0 ? ' ' . $h . ' jam' : '');
        if ($h > 0) return $h . ' jam' . ($i > 0 ? ' ' . $i . ' menit' : '');
        return $i . ' menit';
    }

    /** SELECT sesi + total berjalan cashier_sales + jumlah void. $where memakai alias s. */
    private function shiftQuery(string $where): string
    {
        return "SELECT s.id, s.session_code, s.user_id, s.outlet_id, s.opening_cash, s.opening_qris,
                       s.total_cash_sales, s.total_qris_sales, s.closing_cash, s.closing_qris, s.status,
                       s.opened_by, s.closed_by, s.opened_at, s.closed_at, s.notes,
                       l.code AS lokasi_kode, l.name AS lokasi_nama,
                       COALESCE(NULLIF(u.nama, ''), NULLIF(s.opened_by, ''), u.username, '-') AS kasir,
                       COALESCE(cs.cash_live, 0) AS cash_live, COALESCE(cs.qris_live, 0) AS qris_live,
                       COALESCE(cs.trx, 0) AS trx, COALESCE(v.n, 0) AS voids
                FROM cashier_sessions s
                LEFT JOIN locations l ON l.id = s.outlet_id
                LEFT JOIN users u ON u.id = s.user_id
                LEFT JOIN (
                    SELECT c.session_id,
                           SUM(CASE WHEN c.payment_method = 'qris' THEN 0 ELSE c.total_amount END) AS cash_live,
                           SUM(CASE WHEN c.payment_method = 'qris' THEN c.total_amount ELSE 0 END) AS qris_live,
                           COUNT(DISTINCT c.reference_code) AS trx
                    FROM cashier_sales c
                    JOIN cashier_sessions s ON s.id = c.session_id
                    WHERE $where
                    GROUP BY c.session_id
                ) cs ON cs.session_id = s.id
                LEFT JOIN (
                    SELECT a.session_id, COUNT(*) AS n
                    FROM cashier_audit_logs a
                    JOIN cashier_sessions s ON s.id = a.session_id
                    WHERE a.action = 'invoice_void' AND $where
                    GROUP BY a.session_id
                ) v ON v.session_id = s.id
                WHERE $where";
    }

    /** Hitung rekonsiliasi satu sesi (rumus sama dengan closeShift). */
    private function shiftRow(array $r, int $now): array
    {
        $isOpen  = in_array($r['status'], ['open', 'reopened'], true);
        $opened  = (int)strtotime((string)$r['opened_at']);
        $closed  = $r['closed_at'] ? (int)strtotime((string)$r['closed_at']) : 0;
        $cash    = $isOpen ? (float)$r['cash_live'] : (float)$r['total_cash_sales'];
        $qris    = $isOpen ? (float)$r['qris_live'] : (float)$r['total_qris_sales'];
        $expCash = (float)$r['opening_cash'] + $cash;
        $expQris = (float)$r['opening_qris'] + $qris;
        $durSec  = ($isOpen ? $now : ($closed ?: $now)) - $opened;
        $stale   = $isOpen && $durSec > self::SHIFT_STALE_HOURS * 3600;

        $notes = (string)($r['notes'] ?? '');
        $parts = explode(' | Tutup: ', $notes, 2);

        return [
            'id'           => (int)$r['id'],
            'kode'         => (string)$r['session_code'],
            'lokasi'       => trim(($r['lokasi_kode'] ?? '') . ' · ' . ($r['lokasi_nama'] ?? ''), ' ·') ?: '-',
            'kasir'        => (string)$r['kasir'],
            'dibuka'       => (string)$r['opened_at'],
            'ditutup'      => $isOpen ? null : ($r['closed_at'] ? (string)$r['closed_at'] : null),
            'dibuka_oleh'  => (string)$r['opened_by'],
            'ditutup_oleh' => (string)$r['closed_by'],
            'durasi'       => self::formatDurasi($durSec),
            'status'       => $isOpen ? ($stale ? 'perlu_ditutup' : 'terbuka') : 'ditutup',
            'terbuka'      => $isOpen,
            'modal_kas'    => (float)$r['opening_cash'],
            'modal_qris'   => (float)$r['opening_qris'],
            'tunai'        => $cash,
            'qris'         => $qris,
            'total'        => $cash + $qris,
            'kas_seharusnya'  => $expCash,
            'qris_seharusnya' => $expQris,
            'kas_fisik'    => $isOpen ? null : (float)$r['closing_cash'],
            'qris_fisik'   => $isOpen ? null : (float)$r['closing_qris'],
            'selisih_kas'  => $isOpen ? null : round((float)$r['closing_cash'] - $expCash, 2),
            'selisih_qris' => $isOpen ? null : round((float)$r['closing_qris'] - $expQris, 2),
            'trx'          => (int)$r['trx'],
            'void'         => (int)$r['voids'],
            'catatan_buka'  => trim($parts[0]),
            'catatan_tutup' => trim($parts[1] ?? ''),
            // Total cashier_sales sesi (untuk mendeteksi selisih dengan total tersimpan pada shift ditutup)
            'tercatat'     => (float)$r['cash_live'] + (float)$r['qris_live'],
        ];
    }

    /**
     * Daftar shift (dibuka pada periode, terbaru dulu, maksimal $f['batas']) + ringkasan seluruh shift yang cocok.
     */
    public function getShiftReport(array $period, array $f): array
    {
        $where  = "s.opened_at >= ? AND s.opened_at < DATE_ADD(?, INTERVAL 1 DAY)";
        $types  = 'ss';
        $params = [$period['from'], $period['to']];
        if ($f['lokasi'] > 0) { $where .= " AND s.outlet_id = ?"; $types .= 'i'; $params[] = $f['lokasi']; }
        if ($f['kasir'] > 0)  { $where .= " AND s.user_id = ?";   $types .= 'i'; $params[] = $f['kasir']; }
        if ($f['status'] === 'terbuka') $where .= " AND s.status IN ('open', 'reopened')";
        if ($f['status'] === 'ditutup') $where .= " AND s.status = 'closed'";

        // Klausa WHERE dipakai 3 kali (dua subquery + utama), parameternya diulang sesuai urutan
        $rows = $this->fetchAllPrepared(
            $this->shiftQuery($where) . " ORDER BY s.opened_at DESC, s.id DESC",
            str_repeat($types, 3), array_merge($params, $params, $params));

        $now = time();
        $sum = ['shift' => 0, 'terbuka' => 0, 'perlu_ditutup' => 0, 'total' => 0.0, 'tunai' => 0.0, 'qris' => 0.0,
                'selisih_kas' => 0.0, 'shift_selisih' => 0, 'trx' => 0, 'void' => 0];
        $list = [];
        foreach ($rows as $r) {
            $row = $this->shiftRow($r, $now);
            $sum['shift']++;
            if ($row['terbuka']) $sum['terbuka']++;
            if ($row['status'] === 'perlu_ditutup') $sum['perlu_ditutup']++;
            $sum['total'] += $row['total'];
            $sum['tunai'] += $row['tunai'];
            $sum['qris']  += $row['qris'];
            $sum['trx']   += $row['trx'];
            $sum['void']  += $row['void'];
            if (!$row['terbuka']) {
                $sum['selisih_kas'] += $row['selisih_kas'];
                if (abs($row['selisih_kas']) >= 0.01 || abs($row['selisih_qris']) >= 0.01) $sum['shift_selisih']++;
            }
            if (count($list) < $f['batas']) $list[] = $row;
        }
        $sum['selisih_kas'] = round($sum['selisih_kas'], 2);

        return ['shifts' => $list, 'has_more' => count($rows) > count($list), 'summary' => $sum];
    }

    /** Rincian satu shift: rekonsiliasi, transaksi, ringkasan produk, void. null bila kode tidak ada. */
    public function getShiftDetail(string $code): ?array
    {
        $code = mb_substr(trim($code), 0, 50);
        if ($code === '') return null;
        $rows = $this->fetchAllPrepared($this->shiftQuery("s.session_code = ?"), 'sss', [$code, $code, $code]);
        if (!$rows) return null;
        $shift = $this->shiftRow($rows[0], time());
        $sid   = $shift['id'];

        $trx = $this->fetchAllPrepared(
            "SELECT c.reference_code AS invoice, MIN(c.sold_at) AS waktu, MIN(c.payment_method) AS metode,
                    COALESCE(SUM(c.quantity), 0) AS qty, COALESCE(SUM(c.total_amount), 0) AS total
             FROM cashier_sales c
             WHERE c.session_id = ?
             GROUP BY c.reference_code
             ORDER BY waktu ASC, invoice ASC", 'i', [$sid]);
        $shift['transaksi'] = array_map(static fn($t): array => [
            'invoice' => (string)$t['invoice'],
            'waktu'   => (string)$t['waktu'],
            'metode'  => $t['metode'] === 'qris' ? 'qris' : 'tunai',
            'qty'     => (int)$t['qty'],
            'total'   => (float)$t['total'],
        ], $trx);

        $prod = $this->fetchAllPrepared(
            "SELECT c.product_id, COALESCE(MAX(pr.nama), CONCAT('Produk #', c.product_id)) AS produk,
                    COALESCE(SUM(c.quantity), 0) AS qty, COALESCE(SUM(c.total_amount), 0) AS omzet
             FROM cashier_sales c
             LEFT JOIN produk pr ON pr.id = c.product_id
             WHERE c.session_id = ?
             GROUP BY c.product_id
             ORDER BY omzet DESC, qty DESC", 'i', [$sid]);
        $shift['produk'] = array_map(static fn($p): array => [
            'produk' => (string)$p['produk'],
            'qty'    => (int)$p['qty'],
            'omzet'  => (float)$p['omzet'],
        ], $prod);

        $voids = $this->fetchAllPrepared(
            "SELECT a.created_at, a.reason FROM cashier_audit_logs a
             WHERE a.session_id = ? AND a.action = 'invoice_void'
             ORDER BY a.created_at ASC, a.id ASC", 'i', [$sid]);
        $shift['void_list'] = array_map(static fn($v): array => [
            'waktu'  => (string)$v['created_at'],
            'alasan' => (string)$v['reason'],
        ], $voids);

        return $shift;
    }
}

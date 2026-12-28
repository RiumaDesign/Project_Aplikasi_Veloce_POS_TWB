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
 * Laporan Gudang: buku mutasi, posisi stok, dan matriks stok.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait Laporan
{
    /** Versi PHP dari BUKU_MUTASI_JENIS_SQL (dipakai saat menelusuri saldo satu produk). */
    public static function bukuMutasiJenisCocok(array $r, string $jenis): bool {
        $t = (string)$r['mutation_type'];
        switch ($jenis) {
            case 'masuk':  return $t === 'inbound' || ($t === 'return' && (int)($r['source_location_id'] ?? 0) !== 1);
            case 'do':     return $t === 'transfer_do';
            case 'rt':     return $t === 'rumah_tangga';
            case 'retur':  return $t === 'return';
            case 'opname': return $t === 'adjustment';
            case 'jual':   return $t === 'sale';
            default:       return true;
        }
    }

    /**
     * Pengaruh satu baris mutasi terhadap stok jual Gudang Sentral (produk.stok_gudang_cash + stok_gudang_qris):
     *   masuk ke lokasi 1 (barang masuk, opname plus) = +qty; keluar dari lokasi 1 (DO, rumah tangga, opname minus) = -qty;
     *   retur dari titik ke lokasi 1 = 0 (masuk ruang karantina, bukan stok jual);
     *   retur dari Gudang Sentral sendiri (asal = tujuan = 1) = -qty (stok jual pindah ke karantina);
     *   mutasi yang tidak menyentuh lokasi 1 (penjualan, opname di titik) = 0.
     */
    public static function mutasiEfekGudang(array $r): int {
        $q   = (int)$r['quantity'];
        $src = $r['source_location_id'] === null ? null : (int)$r['source_location_id'];
        $dst = $r['destination_location_id'] === null ? null : (int)$r['destination_location_id'];
        if ($src === 1 && $dst === 1) return -$q;
        if ($dst === 1) return $r['mutation_type'] === 'return' ? 0 : $q;
        if ($src === 1) return -$q;
        return 0;
    }

    /** Arah baris untuk tanda +/-: dilihat dari Gudang Sentral bila gudang terlibat, selain itu dari titik yang bersangkutan. */
    public static function mutasiArah(array $r): string {
        $src = $r['source_location_id'] === null ? null : (int)$r['source_location_id'];
        $dst = $r['destination_location_id'] === null ? null : (int)$r['destination_location_id'];
        if ($src === 1) return 'out';
        if ($dst === 1) return 'in';
        return $dst !== null ? 'in' : 'out';
    }

    /**
     * Buku mutasi (tab Laporan > Buku mutasi dan export .xls).
     * $f: from, to (Y-m-d atau null = semua), jenis (semua|masuk|do|rt|retur|opname|jual), product_id, limit (0 = tanpa batas).
     * Urutan: tanggal mutasi (atau tanggal input), lalu jam input, lalu id; terbaru dulu.
     *
     * Saldo (hanya bila product_id dipilih) = stok jual Gudang Sentral setelah baris itu.
     * Metode: mulai dari stok saat ini (produk.stok_gudang_cash + stok_gudang_qris), telusuri SEMUA mutasi produk itu
     * dari yang terbaru ke yang terlama dan kurangi efeknya (mutasiEfekGudang). Saldo sebuah baris = nilai berjalan
     * sebelum efek baris itu dikurangkan. Mutasi setelah akhir periode ikut dikurangkan, sehingga baris terakhir
     * pada periode yang berakhir hari ini sama dengan stok saat ini. Saldo awal = nilai berjalan setelah melewati
     * baris tertua yang ditampilkan (periode tanggal: awal hari pertama periode). Mutasi yang disembunyikan oleh filter
     * jenis tetap dihitung dalam saldo.
     */
    public function getBukuMutasi(array $f): array {
        $from   = $f['from'] ?? null;
        $to     = $f['to'] ?? null;
        $jenis  = isset(self::BUKU_MUTASI_JENIS_SQL[$f['jenis'] ?? '']) ? $f['jenis'] : 'semua';
        $pid    = max(0, (int)($f['product_id'] ?? 0));
        $limit  = max(0, (int)($f['limit'] ?? 200));
        $tglSql = "COALESCE(sm.mutation_date, DATE(sm.created_at))";

        $select = "SELECT sm.id, sm.product_id, sm.vendor_id, sm.source_location_id, sm.destination_location_id, sm.quantity,
                          sm.mutation_type, sm.reference_type, sm.reference_id, sm.notes, sm.created_by, sm.stock_type,
                          sm.created_at, sm.entry_time, $tglSql AS tgl,
                          p.nama AS nama_produk,
                          ls.code AS kode_asal, ls.name AS nama_asal, ld.code AS kode_tujuan, ld.name AS nama_tujuan,
                          v.nama_vendor, sb.batch_code
                   FROM stock_mutations sm
                   JOIN produk p ON p.id = sm.product_id
                   LEFT JOIN locations ls ON ls.id = sm.source_location_id
                   LEFT JOIN locations ld ON ld.id = sm.destination_location_id
                   LEFT JOIN vendors v ON v.id = sm.vendor_id
                   LEFT JOIN stok_batches sb ON sb.id = sm.batch_id";
        $order = " ORDER BY tgl DESC, sm.created_at DESC, sm.id DESC";

        if ($pid === 0) {
            $where = [];
            $params = [];
            if ($from !== null && $to !== null) {
                $where[] = "$tglSql BETWEEN ? AND ?";
                $params[] = $from;
                $params[] = $to;
            }
            if ($jenis !== 'semua') $where[] = self::BUKU_MUTASI_JENIS_SQL[$jenis];
            $sql = $select . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . $order . ($limit ? ' LIMIT ' . ($limit + 1) : '');
            $stmt = $this->db->prepare($sql);
            if ($params) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $truncated = $limit > 0 && count($rows) > $limit;
            if ($truncated) array_pop($rows);
            return ['rows' => $rows, 'product' => null, 'opening' => null, 'closing' => null, 'truncated' => $truncated, 'limit' => $limit];
        }

        $stmt = $this->db->prepare("SELECT id, nama, COALESCE(stok_gudang_cash, 0) + COALESCE(stok_gudang_qris, 0) AS cur FROM produk WHERE id = ?");
        $stmt->bind_param('i', $pid);
        $stmt->execute();
        $prod = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$prod) {
            return ['rows' => [], 'product' => null, 'opening' => null, 'closing' => null, 'truncated' => false, 'limit' => $limit];
        }

        $stmt = $this->db->prepare($select . ' WHERE sm.product_id = ?' . $order);
        $stmt->bind_param('i', $pid);
        $stmt->execute();
        $res = $stmt->get_result();

        $running   = (int)$prod['cur'];
        $rows      = [];
        $truncated = false;
        $closing   = null; // saldo pada akhir periode (sebelum mutasi sesudah tanggal "sampai")
        while ($r = $res->fetch_assoc()) {
            if ($closing === null && ($to === null || $r['tgl'] <= $to)) $closing = $running;
            if ($from !== null && $r['tgl'] < $from) break;
            $inPeriod = $from === null || $r['tgl'] <= $to;
            if ($inPeriod && self::bukuMutasiJenisCocok($r, $jenis)) {
                if ($limit > 0 && count($rows) >= $limit) {
                    $truncated = true;
                    if ($from === null) break;
                } else {
                    $r['saldo'] = $running;
                    $rows[] = $r;
                }
            }
            $running -= self::mutasiEfekGudang($r);
        }
        $stmt->close();

        return [
            'rows'      => $rows,
            'product'   => ['id' => (int)$prod['id'], 'nama' => (string)$prod['nama'], 'current' => (int)$prod['cur']],
            'opening'   => $running,
            'closing'   => $closing ?? $running,
            'truncated' => $truncated,
            'limit'     => $limit,
        ];
    }

    /**
     * Posisi stok (tab Laporan > Posisi stok): produk aktif x (Gudang Sentral Tunai/QRIS + outlet + VM).
     * $filters: vendor_id ('all'|id), location ('all'|'outlets'|'vms'|'1'), stock_type ('all'|'cash'|'qris').
     * Status sel titik (hanya bila pernah diisi, lihat everStockedPairs): habis (0), menipis (<= ambang menipis;
     * level 'kritis' bila <= ambang kritis), aman (di atasnya). Belum pernah diisi = 'none' (tanpa warna).
     * Sel gudang: angka; 0 merah bila produk pernah masuk ke bucket itu (batch atau mutasi masuk), selain itu 'none'.
     * Kolom titik "kosong" = titik yang belum pernah diisi produk apa pun. Baris "kosong" = stok gudang 0 dan belum
     * pernah dikirim ke titik mana pun yang tampil. Keduanya disembunyikan di layar kecuali toggle dinyalakan.
     */
    public function getPosisiStok(array $filters, int $kritis = 3, int $menipis = 10): array {
        $kritis  = max(0, $kritis);
        $menipis = max($kritis + 1, $menipis);
        $locF    = in_array($filters['location'] ?? '', ['outlets', 'vms', '1'], true) ? $filters['location'] : 'all';
        $typeF   = in_array($filters['stock_type'] ?? '', ['cash', 'qris'], true) ? $filters['stock_type'] : 'all';
        $vendorF = (isset($filters['vendor_id']) && $filters['vendor_id'] !== 'all') ? (int)$filters['vendor_id'] : 0;

        $showGudang = in_array($locF, ['all', '1'], true);
        $buckets = $typeF === 'cash' ? ['tunai'] : ($typeF === 'qris' ? ['qris'] : ['tunai', 'qris']);
        if (!$showGudang) $buckets = [];

        // Titik jual (tidak termasuk yang nonaktif)
        $outlets = [];
        $vms = [];
        if ($locF !== '1') {
            $res = $this->db->query("SELECT id, code, name, type, payment_method FROM locations
                                     WHERE id <> 1 AND type IN ('outlet', 'vm') AND COALESCE(status, 'active') <> 'inactive'
                                     ORDER BY code ASC, id ASC");
            while ($res && $l = $res->fetch_assoc()) {
                $isQris = strtolower((string)$l['payment_method']) === 'qris';
                if ($typeF === 'cash' && $isQris) continue;
                if ($typeF === 'qris' && !$isQris) continue;
                $short = preg_replace('/^(outlet|vending machine)\s+/i', '', trim((string)$l['name']));
                $col = ['id' => (int)$l['id'], 'code' => (string)$l['code'], 'name' => (string)$l['name'],
                        'short' => $short !== '' ? $short : (string)$l['code'], 'pay' => $isQris ? 'qris' : 'tunai', 'empty' => true];
                if ($l['type'] === 'vm') {
                    if ($locF !== 'outlets') $vms[] = $col;
                } elseif ($locF !== 'vms') {
                    $outlets[] = $col;
                }
            }
        }

        // Produk aktif
        $where = ["p.status = 'active'"];
        if ($vendorF > 0) $where[] = "p.vendor_id = $vendorF";
        if ($typeF === 'cash') $where[] = "p.payment_type IN ('cash', 'all')";
        if ($typeF === 'qris') $where[] = "p.payment_type IN ('qris', 'all')";
        $products = [];
        $res = $this->db->query("SELECT p.id, p.nama, p.vendor, COALESCE(p.stok_gudang_cash, 0) AS g_tunai, COALESCE(p.stok_gudang_qris, 0) AS g_qris,
                                        v.nama_vendor
                                 FROM produk p LEFT JOIN vendors v ON v.id = p.vendor_id
                                 WHERE " . implode(' AND ', $where) . " ORDER BY p.nama ASC, p.id ASC");
        while ($res && $p = $res->fetch_assoc()) $products[(int)$p['id']] = $p;

        // Pernah masuk Gudang Sentral per bucket
        $gEver = [];
        $res = $this->db->query("SELECT produk_id, LOWER(sumber_stok) FROM stok_batches GROUP BY produk_id, sumber_stok
                                 UNION SELECT product_id, IF(stock_type = 'qris', 'qris', 'tunai') FROM stock_mutations
                                     WHERE destination_location_id = 1 AND quantity > 0 AND stock_type IN ('cash', 'qris')");
        while ($res && $r = $res->fetch_row()) $gEver[(int)$r[0]][$r[1] === 'qris' ? 'qris' : 'tunai'] = true;

        $ever = $this->everStockedPairs();
        $stock = [];
        $res = $this->db->query("SELECT location_id, product_id, quantity, stock_damaged, stock_expired FROM stok_lokasi WHERE location_id <> 1");
        while ($res && $r = $res->fetch_assoc()) {
            $q = max(0, (int)$r['quantity']);
            $stock[(int)$r['location_id']][(int)$r['product_id']] = $q;
            if ($q + max(0, (int)$r['stock_damaged']) + max(0, (int)$r['stock_expired']) > 0) {
                $ever[(int)$r['location_id']][(int)$r['product_id']] = true;
            }
        }
        foreach ($outlets as &$c) $c['empty'] = empty($ever[$c['id']]);
        unset($c);
        foreach ($vms as &$c) $c['empty'] = empty($ever[$c['id']]);
        unset($c);
        $cols = array_merge($outlets, $vms);

        $colTotals = array_fill_keys(array_column($cols, 'id'), 0);
        $gTotals = ['tunai' => 0, 'qris' => 0];
        $summary = ['gudang' => 0, 'titik' => 0, 'habis' => 0, 'menipis' => 0];
        $rows = [];
        $hiddenRows = 0;
        foreach ($products as $pid => $p) {
            $g = [];
            $gSum = 0;
            foreach ($buckets as $b) {
                $q = max(0, (int)$p['g_' . $b]);
                $g[$b] = ['qty' => $q, 'state' => $q > 0 ? 'num' : (!empty($gEver[$pid][$b]) ? 'zero' : 'none')];
                $gSum += $q;
                $gTotals[$b] += $q;
            }
            $cells = [];
            $tSum = 0;
            $anyEver = false;
            foreach ($cols as $c) {
                $lid = $c['id'];
                if (empty($ever[$lid][$pid])) {
                    $cells[$lid] = ['qty' => 0, 'state' => 'none', 'level' => null];
                    continue;
                }
                $anyEver = true;
                $q = $stock[$lid][$pid] ?? 0;
                $level = $q <= 0 ? 'habis' : ($q <= $kritis ? 'kritis' : ($q <= $menipis ? 'menipis' : 'aman'));
                $state = $level === 'kritis' ? 'menipis' : $level;
                $cells[$lid] = ['qty' => $q, 'state' => $state, 'level' => $level];
                $tSum += $q;
                $colTotals[$lid] += $q;
                if ($state === 'habis' || $state === 'menipis') $summary[$state]++;
            }
            $empty = $gSum === 0 && !$anyEver;
            if ($empty) $hiddenRows++;
            $summary['gudang'] += $gSum;
            $summary['titik'] += $tSum;
            $rows[] = [
                'id'     => $pid,
                'nama'   => (string)$p['nama'],
                'vendor' => (string)($p['nama_vendor'] ?: $p['vendor']),
                'gudang' => $g,
                'cells'  => $cells,
                'total'  => $gSum + $tSum,
                'empty'  => $empty,
            ];
        }

        return [
            'buckets'     => $buckets,
            'outlets'     => $outlets,
            'vms'         => $vms,
            'rows'        => $rows,
            'col_totals'  => $colTotals,
            'g_totals'    => $gTotals,
            'grand_total' => $summary['gudang'] + $summary['titik'],
            'summary'     => $summary,
            'hidden'      => [
                'outlet' => count(array_filter($outlets, fn($c) => $c['empty'])),
                'vm'     => count(array_filter($vms, fn($c) => $c['empty'])),
                'rows'   => $hiddenRows,
            ],
            'thresholds'  => ['kritis' => $kritis, 'menipis' => $menipis],
        ];
    }

    /** Detail satu sel Posisi stok: stok produk di titik, penjualan 7 hari, dan kiriman DO terakhir (lot + exp). */
    public function getPosisiStokDetail(int $locId, int $pid, int $kritis = 3, int $menipis = 10): ?array {
        $stmt = $this->db->prepare("SELECT l.id, l.code, l.name, l.type, l.payment_method, p.nama
                                    FROM locations l JOIN produk p ON p.id = ? WHERE l.id = ? AND l.id <> 1");
        $stmt->bind_param('ii', $pid, $locId);
        $stmt->execute();
        $base = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$base) return null;

        $stmt = $this->db->prepare("SELECT quantity, stock_damaged, stock_expired FROM stok_lokasi WHERE location_id = ? AND product_id = ?");
        $stmt->bind_param('ii', $locId, $pid);
        $stmt->execute();
        $sl = $stmt->get_result()->fetch_assoc() ?: ['quantity' => 0, 'stock_damaged' => 0, 'stock_expired' => 0];
        $stmt->close();

        $stmt = $this->db->prepare("SELECT COALESCE(SUM(qty), 0) FROM penjualan
                                    WHERE location_id = ? AND product_id = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)");
        $stmt->bind_param('ii', $locId, $pid);
        $stmt->execute();
        $sold7 = (int)$stmt->get_result()->fetch_row()[0];
        $stmt->close();

        // Baris DO multi-produk (delivery_order_items) + DO lama satu produk (delivery_orders.product_id tanpa item)
        $stmt = $this->db->prepare("SELECT * FROM (
                SELECT d.id AS do_id, d.do_number, d.do_date, i.id AS line_id, i.qty_sent AS qty, i.stock_type,
                       COALESCE(i.expired_date, sb.tanggal_exp) AS exp, sb.batch_code
                FROM delivery_orders d
                JOIN delivery_order_items i ON i.do_id = d.id
                LEFT JOIN stok_batches sb ON sb.id = i.batch_id
                WHERE d.destination_location_id = ? AND i.product_id = ? AND d.status <> 'cancelled'
                UNION ALL
                SELECT d.id, d.do_number, d.do_date, 0, d.qty, d.stock_type, NULL, NULL
                FROM delivery_orders d
                WHERE d.destination_location_id = ? AND d.product_id = ? AND d.status <> 'cancelled'
                  AND NOT EXISTS (SELECT 1 FROM delivery_order_items x WHERE x.do_id = d.id)
            ) t ORDER BY do_date DESC, do_id DESC, line_id ASC LIMIT 15");
        $stmt->bind_param('iiii', $locId, $pid, $locId, $pid);
        $stmt->execute();
        $lines = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $exp = (string)($r['exp'] ?? '');
            $lines[] = [
                'do'    => (string)$r['do_number'],
                'date'  => (string)$r['do_date'],
                'qty'   => (int)$r['qty'],
                'lot'   => (string)($r['batch_code'] ?? ''),
                'exp'   => ($exp !== '' && $exp !== '0000-00-00') ? $exp : null,
                'jalur' => $r['stock_type'] === 'qris' ? 'QRIS' : 'Reguler',
            ];
        }
        $stmt->close();

        $lastDo = null;
        foreach ($lines as $ln) {
            if ($lastDo === null) $lastDo = ['no' => $ln['do'], 'date' => $ln['date'], 'qty' => 0];
            if ($ln['do'] === $lastDo['no']) $lastDo['qty'] += $ln['qty'];
        }

        $kritis  = max(0, $kritis);
        $menipis = max($kritis + 1, $menipis);
        $q = max(0, (int)$sl['quantity']);
        $level = $q <= 0 ? 'habis' : ($q <= $kritis ? 'kritis' : ($q <= $menipis ? 'menipis' : 'aman'));
        $isQris = strtolower((string)$base['payment_method']) === 'qris';

        return [
            'loc'     => ['id' => (int)$base['id'], 'code' => (string)$base['code'], 'name' => (string)$base['name'],
                          'type' => $base['type'] === 'vm' ? ($isQris ? 'VM QRIS' : 'VM Tunai') : 'Outlet kasir'],
            'product' => ['id' => $pid, 'nama' => (string)$base['nama']],
            'qty'     => $q,
            'dmg'     => max(0, (int)$sl['stock_damaged']),
            'exp'     => max(0, (int)$sl['stock_expired']),
            'level'   => $level,
            'sold7'   => $sold7,
            'last_do' => $lastDo,
            'lines'   => $lines,
            'thresholds' => ['kritis' => $kritis, 'menipis' => $menipis],
        ];
    }

    /**
     * =========================================================================
     * 10B. LAPORAN MATRIKS STOK SILANG & POSISI STOK KAWASAN
     * =========================================================================
     */
    public function getLaporanMatriksStok($filters = []) {
        // 1. Lokasi
        $locWhere = ["status = 'active'"];
        if (!empty($filters['location_id']) && $filters['location_id'] !== 'all') {
            if ($filters['location_id'] === 'outlets') {
                $locWhere[] = "type = 'outlet'";
            } elseif ($filters['location_id'] === 'vms') {
                $locWhere[] = "type = 'vm'";
            } else {
                $lid = (int)$filters['location_id'];
                $locWhere[] = "id = $lid";
            }
        }
        $locSql = implode(' AND ', $locWhere);
        $locRes = $this->db->query("SELECT * FROM locations WHERE $locSql ORDER BY FIELD(type, 'warehouse', 'outlet', 'vm'), code ASC, id ASC");
        $locations = [];
        $includeWarehouse = !isset($filters['include_warehouse']) || $filters['include_warehouse'] == true || $filters['include_warehouse'] === '1';
        if ($locRes) {
            while ($l = $locRes->fetch_assoc()) {
                if ((int)$l['id'] === 1) {
                    if ($includeWarehouse) $locations[] = $l;
                } else {
                    $locations[] = $l;
                }
            }
        }

        // 2. Produk
        $prodWhere = ["p.status = 'active'"];
        if (!empty($filters['vendor_id']) && $filters['vendor_id'] !== 'all') {
            $vid = (int)$filters['vendor_id'];
            $prodWhere[] = "p.vendor_id = $vid";
        }
        if (!empty($filters['product_id']) && (int)$filters['product_id'] > 0) {
            $pid = (int)$filters['product_id'];
            $prodWhere[] = "p.id = $pid";
        }
        if (!empty($filters['stock_type']) && $filters['stock_type'] !== 'all') {
            if ($filters['stock_type'] === 'TUNAI' || $filters['stock_type'] === 'cash') {
                $prodWhere[] = "p.payment_type IN ('cash', 'all')";
            } elseif ($filters['stock_type'] === 'QRIS' || $filters['stock_type'] === 'qris') {
                $prodWhere[] = "p.payment_type IN ('qris', 'all')";
            }
        }
        $prodSql = implode(' AND ', $prodWhere);
        $prodRes = $this->db->query("SELECT p.id, p.nama, p.vendor, p.vendor_id, p.payment_type, p.harga, p.stok_gudang, p.stok_gudang_cash, p.stok_gudang_qris, p.gambar, v.nama_vendor, v.kode_vendor 
                                     FROM produk p 
                                     LEFT JOIN vendors v ON v.id = p.vendor_id 
                                     WHERE $prodSql 
                                     ORDER BY p.vendor_id ASC, p.nama ASC");
        $products = [];
        if ($prodRes) {
            while ($p = $prodRes->fetch_assoc()) {
                $products[$p['id']] = $p;
            }
        }

        // 3. Matriks Stok
        $matrix = [];
        $locTotals = [];
        foreach ($locations as $l) {
            $locTotals[$l['id']] = 0;
        }
        $grandTotalTitik = 0;
        $grandTotalGudang = 0;
        $grandTotalSemua = 0;

        if (!empty($products) && !empty($locations)) {
            $pids = implode(',', array_keys($products));
            $lids = implode(',', array_map(fn($l) => (int)$l['id'], $locations));
            $sRes = $this->db->query("SELECT product_id, location_id, quantity FROM stok_lokasi WHERE product_id IN ($pids) AND location_id IN ($lids)");
            $stockMap = [];
            if ($sRes) {
                while ($st = $sRes->fetch_assoc()) {
                    $stockMap[$st['product_id']][$st['location_id']] = (int)$st['quantity'];
                }
            }

            foreach ($products as $pId => $p) {
                $rowStocks = [];
                $rowTitik = 0;
                $rowWh = $stockMap[$pId][1] ?? (int)$p['stok_gudang'];

                foreach ($locations as $l) {
                    $lid = (int)$l['id'];
                    $qty = $stockMap[$pId][$lid] ?? 0;
                    $rowStocks[$lid] = $qty;
                    $locTotals[$lid] += $qty;
                    if ($lid !== 1) {
                        $rowTitik += $qty;
                    }
                }

                $rowSemua = $rowWh + $rowTitik;
                $grandTotalTitik += $rowTitik;
                $grandTotalGudang += $rowWh;
                $grandTotalSemua += $rowSemua;

                $matrix[$pId] = [
                    'id'           => $p['id'],
                    'nama'         => $p['nama'],
                    'vendor'       => $p['nama_vendor'] ?: $p['vendor'],
                    'kode_vendor'  => $p['kode_vendor'] ?? '',
                    'payment_type' => $p['payment_type'],
                    'gambar'       => $p['gambar'],
                    'stocks'       => $rowStocks,
                    'total_titik'  => $rowTitik,
                    'wh_stock'     => $rowWh,
                    'total_semua'  => $rowSemua
                ];
            }
        }

        return [
            'locations'          => $locations,
            'matrix'             => $matrix,
            'loc_totals'         => $locTotals,
            'grand_total_titik'  => $grandTotalTitik,
            'grand_total_gudang' => $grandTotalGudang,
            'grand_total_semua'  => $grandTotalSemua,
            'total_sku'          => count($matrix),
            'total_titik'        => count(array_filter($locations, fn($l) => (int)$l['id'] !== 1))
        ];
    }
}

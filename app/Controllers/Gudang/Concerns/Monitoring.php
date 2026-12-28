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
 * Monitoring stok outlet dan vending machine (status, perkiraan habis, saran kirim).
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait Monitoring
{
    /**
     * =========================================================================
     * 4. TAB 2: MONITORING MULTI-TITIK KAWASAN BOROBUDUR
     * =========================================================================
     */
    /**
     * Data tab Monitoring Multi-Titik. Semua query agregat (jumlah query tetap, tidak per kartu).
     *
     * Produk dihitung di satu titik hanya bila PERNAH diisi ke titik itu:
     *   ada mutasi stok masuk ke titik itu, ada DO (tidak dibatalkan) ke titik itu, ada penjualan kasir di titik itu,
     *   atau quantity + rusak + expired di stok_lokasi > 0. Baris stok_lokasi bernilai 0 untuk produk yang belum pernah
     *   dikirim (sisa reset data) diabaikan. Produk nonaktif dengan stok 0 juga diabaikan.
     * Status produk: habis (0), kritis (1..$kritis), menipis (..$menipis), aman (di atasnya).
     * Status titik: 'perlu' bila ada produk habis/kritis, lalu 'menipis', lalu 'aman';
     *   titik yang belum pernah menerima produk apa pun = 'kosong' (Belum diisi).
     * Estimasi habis: stok / rata-rata terjual per hari selama 7 hari terakhir (cashier_sales, ditulis oleh semua jalur kasir).
     * Kapasitas: locations.capacity ("Kapasitas Slot" di Kelola Lokasi) dianggap jumlah unit maksimum titik; 0/null = tanpa bar.
     * Saran qty kiriman (hanya produk habis/kritis/menipis):
     *   - kapasitas diketahui: isi tiap produk sampai bagian rata kapasitas (kapasitas / jumlah produk di titik itu),
     *     dan total saran tidak melebihi sisa kapasitas (dibagi mulai produk paling mendesak);
     *   - kapasitas kosong: isi sampai max(ambang menipis x 3, kebutuhan 7 hari penjualan).
     *   Form Kirim DO membatasi lagi ke stok gudang (Tunai/QRIS) yang tersedia.
     */
    /**
     * Pasangan [location_id][product_id] => true yang PERNAH diisi: mutasi stok masuk ke lokasi itu, DO (tidak dibatalkan)
     * ke lokasi itu, atau penjualan kasir di lokasi itu. Dipakai tab Monitoring dan tab Laporan (Posisi stok).
     * Pemanggil tetap menganggap stok_lokasi (quantity + rusak + expired) > 0 sebagai pernah diisi.
     */
    private function everStockedPairs(): array {
        $ever = [];
        $res = $this->db->query("SELECT destination_location_id AS loc, product_id AS pid FROM stock_mutations
                                     WHERE destination_location_id IS NOT NULL AND product_id IS NOT NULL AND quantity > 0
                                 UNION SELECT d.destination_location_id, i.product_id FROM delivery_order_items i
                                     JOIN delivery_orders d ON d.id = i.do_id WHERE d.status <> 'cancelled'
                                 UNION SELECT destination_location_id, product_id FROM delivery_orders
                                     WHERE product_id IS NOT NULL AND status <> 'cancelled'
                                 UNION SELECT outlet_id, product_id FROM cashier_sales WHERE outlet_id IS NOT NULL");
        while ($res && $r = $res->fetch_row()) {
            $ever[(int)$r[0]][(int)$r[1]] = true;
        }
        return $ever;
    }

    public function getMonitoringData(int $kritis = 3, int $menipis = 10): array {
        $kritis  = max(0, $kritis);
        $menipis = max($kritis + 1, $menipis);
        $parNoCap = $menipis * 3;
        $today = strtotime(date('Y-m-d'));

        // 1. Titik jual (tanpa gudang); titik nonaktif tidak dipantau
        $locations = [];
        $inactiveCount = 0;
        $res = $this->db->query("SELECT id, code, name, type, payment_method, capacity, status FROM locations
                                 WHERE id <> 1 AND type <> 'warehouse' ORDER BY code ASC");
        while ($res && $r = $res->fetch_assoc()) {
            $status = (string)($r['status'] ?? 'active');
            if ($status === 'inactive') { $inactiveCount++; continue; }
            $isVm = ($r['type'] === 'vm');
            $isQris = strtolower((string)$r['payment_method']) === 'qris';
            $locations[(int)$r['id']] = [
                'id'       => (int)$r['id'],
                'code'     => (string)$r['code'],
                'name'     => (string)$r['name'],
                'type'     => $isVm ? ($isQris ? 'vm_qris' : 'vm_tunai') : 'outlet',
                'pay'      => $isQris ? 'qris' : 'tunai',
                'status'   => $status,
                'capacity' => max(0, (int)($r['capacity'] ?? 0)),
                'items'    => [],
            ];
        }

        // 2. Master produk + stok gudang Reguler/QRIS (batch available, sama dengan form Kirim DO)
        $products = [];
        $res = $this->db->query("SELECT p.id, p.nama, p.ukuran, p.status,
                                        COALESCE(SUM(CASE WHEN sb.sumber_stok = 'TUNAI' THEN sb.qty_tersedia END), 0) AS g_tunai,
                                        COALESCE(SUM(CASE WHEN sb.sumber_stok = 'QRIS' THEN sb.qty_tersedia END), 0) AS g_qris
                                 FROM produk p
                                 LEFT JOIN stok_batches sb ON sb.produk_id = p.id AND sb.status = 'available' AND sb.qty_tersedia > 0
                                 GROUP BY p.id, p.nama, p.ukuran, p.status
                                 ORDER BY p.nama ASC");
        while ($res && $r = $res->fetch_assoc()) {
            $products[(int)$r['id']] = [
                'id'     => (int)$r['id'],
                'nama'   => (string)$r['nama'],
                'ukuran' => (string)($r['ukuran'] ?? ''),
                'active' => ($r['status'] ?? 'active') === 'active',
                'tunai'  => (int)$r['g_tunai'],
                'qris'   => (int)$r['g_qris'],
            ];
        }

        // 3. Pasangan titik-produk yang pernah diisi
        $ever = $this->everStockedPairs();

        // 4. Stok di titik
        $stock = [];
        $res = $this->db->query("SELECT location_id, product_id, quantity, stock_damaged, stock_expired FROM stok_lokasi WHERE location_id <> 1");
        while ($res && $r = $res->fetch_assoc()) {
            $stock[(int)$r['location_id']][(int)$r['product_id']] = [
                max(0, (int)$r['quantity']), max(0, (int)$r['stock_damaged']), max(0, (int)$r['stock_expired'])
            ];
        }

        // 5. Terjual 7 hari terakhir (hari ini + 6 hari sebelumnya)
        $sold = [];
        // Dari tabel penjualan: kasir outlet dan penjualan VM hasil hitung sisa
        $res = $this->db->query("SELECT location_id AS outlet_id, product_id, SUM(qty) AS q FROM penjualan
                                 WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                                 GROUP BY location_id, product_id");
        while ($res && $r = $res->fetch_assoc()) {
            $sold[(int)$r['outlet_id']][(int)$r['product_id']] = max(0, (int)$r['q']);
        }

        // 6. DO terakhir per titik-produk (180 hari) dan exp terdekat dari kiriman 90 hari terakhir.
        //    Satu DO bisa berisi beberapa baris per produk (FEFO beda batch), qty dijumlah per DO.
        $lastDoItem = [];
        $nearExp = [];
        $expCut = date('Y-m-d', strtotime('-90 days'));
        $res = $this->db->query("SELECT d.id, d.do_number, d.do_date, d.destination_location_id AS loc, i.product_id AS pid,
                                        i.qty_sent, COALESCE(i.expired_date, sb.tanggal_exp) AS exp
                                 FROM delivery_orders d
                                 JOIN delivery_order_items i ON i.do_id = d.id
                                 LEFT JOIN stok_batches sb ON sb.id = i.batch_id
                                 WHERE d.status <> 'cancelled' AND d.do_date >= DATE_SUB(CURDATE(), INTERVAL 180 DAY)
                                 ORDER BY d.do_date DESC, d.id DESC");
        while ($res && $r = $res->fetch_assoc()) {
            $l = (int)$r['loc']; $p = (int)$r['pid']; $doId = (int)$r['id'];
            if (!isset($lastDoItem[$l][$p])) {
                $lastDoItem[$l][$p] = ['id' => $doId, 'no' => (string)$r['do_number'], 'date' => (string)$r['do_date'], 'qty' => 0];
            }
            if ($lastDoItem[$l][$p]['id'] === $doId) $lastDoItem[$l][$p]['qty'] += (int)$r['qty_sent'];
            $exp = (string)($r['exp'] ?? '');
            if ($exp !== '' && $exp !== '0000-00-00' && $r['do_date'] >= $expCut
                && (!isset($nearExp[$l][$p]) || $exp < $nearExp[$l][$p])) {
                $nearExp[$l][$p] = $exp;
            }
        }

        // 7. DO terakhir per titik (semua produk)
        $lastDo = [];
        $res = $this->db->query("SELECT d.destination_location_id AS loc, d.do_number, d.do_date,
                                        (SELECT COALESCE(SUM(x.qty_sent), 0) FROM delivery_order_items x WHERE x.do_id = d.id) AS qty
                                 FROM delivery_orders d
                                 JOIN (SELECT destination_location_id, MAX(id) AS mid FROM delivery_orders
                                       WHERE status <> 'cancelled' GROUP BY destination_location_id) m ON m.mid = d.id");
        while ($res && $r = $res->fetch_assoc()) {
            $lastDo[(int)$r['loc']] = ['no' => (string)$r['do_number'], 'date' => (string)$r['do_date'], 'qty' => (int)$r['qty']];
        }

        $stateRank = ['habis' => 0, 'kritis' => 1, 'menipis' => 2, 'aman' => 3];
        $locRank   = ['perlu' => 0, 'menipis' => 1, 'aman' => 2, 'kosong' => 3];
        $summary = ['perlu' => 0, 'menipis' => 0, 'aman' => 0, 'kosong' => 0, 'units' => 0, 'need_items' => 0];

        foreach ($locations as $lid => &$loc) {
            $pids = array_unique(array_merge(array_keys($ever[$lid] ?? []), array_keys($stock[$lid] ?? [])));
            $items = [];
            foreach ($pids as $pid) {
                if (!isset($products[$pid])) continue;
                [$qty, $dmg, $exp] = $stock[$lid][$pid] ?? [0, 0, 0];
                $stocked = !empty($ever[$lid][$pid]) || ($qty + $dmg + $exp) > 0;
                if (!$stocked) continue;
                if (!$products[$pid]['active'] && ($qty + $dmg + $exp) === 0) continue;

                $state = $qty <= 0 ? 'habis' : ($qty <= $kritis ? 'kritis' : ($qty <= $menipis ? 'menipis' : 'aman'));
                $sold7 = $sold[$lid][$pid] ?? 0;
                $avg   = $sold7 / 7;
                $days  = ($avg > 0 && $qty > 0) ? (int)floor($qty / $avg) : null;
                $expNear = $nearExp[$lid][$pid] ?? null;
                $items[] = [
                    'pid'      => $pid,
                    'nama'     => $products[$pid]['nama'],
                    'ukuran'   => $products[$pid]['ukuran'],
                    'qty'      => $qty,
                    'dmg'      => $dmg,
                    'exp'      => $exp,
                    'state'    => $state,
                    'sold7'    => $sold7,
                    'avg'      => round($avg, 2),
                    'days'     => $days,
                    'exp_near' => $expNear,
                    'exp_days' => $expNear !== null ? (int)round((strtotime($expNear) - $today) / 86400) : null,
                    'last_do'  => isset($lastDoItem[$lid][$pid])
                        ? ['no' => $lastDoItem[$lid][$pid]['no'], 'date' => $lastDoItem[$lid][$pid]['date'], 'qty' => $lastDoItem[$lid][$pid]['qty']]
                        : null,
                    'sugg'     => 0,
                ];
            }

            // Urut: paling mendesak dulu, lalu yang paling cepat habis, lalu nama
            usort($items, function ($a, $b) use ($stateRank) {
                return [$stateRank[$a['state']], $a['days'] ?? PHP_INT_MAX, $a['nama']]
                   <=> [$stateRank[$b['state']], $b['days'] ?? PHP_INT_MAX, $b['nama']];
            });

            $counts = ['habis' => 0, 'kritis' => 0, 'menipis' => 0, 'aman' => 0];
            $total = 0; $sold7Total = 0; $soonest = null;
            foreach ($items as $it) {
                $counts[$it['state']]++;
                $total += $it['qty'];
                $sold7Total += $it['sold7'];
                if ($it['days'] !== null && ($soonest === null || $it['days'] < $soonest['days'])) {
                    $soonest = ['pid' => $it['pid'], 'nama' => $it['nama'], 'days' => $it['days']];
                }
            }

            // Saran qty (aturan di docblock)
            $cap = $loc['capacity'];
            $room = $cap > 0 ? max(0, $cap - $total) : PHP_INT_MAX;
            $share = ($cap > 0 && $items) ? max(1, intdiv($cap, count($items))) : 0;
            $suggItems = [];
            foreach ($items as &$it) {
                if ($it['state'] === 'aman') continue;
                $par = $cap > 0 ? $share : max($parNoCap, (int)ceil($it['avg'] * 7));
                $q = min(max(0, $par - $it['qty']), $room);
                if ($q <= 0) continue;
                $it['sugg'] = $q;
                if ($room !== PHP_INT_MAX) $room -= $q;
                $suggItems[] = ['pid' => $it['pid'], 'qty' => $q];
            }
            unset($it);

            if (!$items) {
                $lstate = 'kosong';
            } elseif ($counts['habis'] + $counts['kritis'] > 0) {
                $lstate = 'perlu';
            } elseif ($counts['menipis'] > 0) {
                $lstate = 'menipis';
            } else {
                $lstate = 'aman';
            }

            $loc['items']    = $items;
            $loc['counts']   = $counts;
            $loc['total']    = $total;
            $loc['fill_pct'] = $cap > 0 ? min(100, (int)round($total / $cap * 100)) : null;
            $loc['sold7']    = $sold7Total;
            $loc['soonest']  = $soonest;
            $loc['state']    = $lstate;
            $loc['last_do']  = $lastDo[$lid] ?? null;
            $loc['sugg']     = $suggItems;
            $loc['par_info'] = $cap > 0 ? $share : $parNoCap;

            $summary[$lstate]++;
            $summary['units'] += $total;
            $summary['need_items'] += $counts['habis'] + $counts['kritis'];
        }
        unset($loc);

        $locations = array_values($locations);
        usort($locations, function ($a, $b) use ($locRank) {
            return [$locRank[$a['state']], $a['code']] <=> [$locRank[$b['state']], $b['code']];
        });

        return [
            'locations'  => $locations,
            'products'   => array_values(array_filter($products, fn($p) => $p['active'])),
            'summary'    => $summary,
            'inactive'   => $inactiveCount,
            'thresholds' => ['kritis' => $kritis, 'menipis' => $menipis, 'par' => $parNoCap],
        ];
    }
}

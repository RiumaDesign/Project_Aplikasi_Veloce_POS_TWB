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
 * Retur barang rusak dan expired ke Gudang Sentral.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait Retur
{
    public function handleDeleteRetur($id) {
        $id = (int)$id;
        $ret = $this->db->query("SELECT * FROM returns WHERE id = $id")->fetch_assoc();
        if (!$ret) return ['status' => false, 'message' => 'Dokumen retur tidak ditemukan.'];

        // Retur dari Outlet/VM dibatalkan dengan memindahkan barang dari ruang karantina kembali ke titik asal.
        // Retur dari Gudang Sentral ditolak: batch FEFO yang dipotong tidak tercatat, jadi tidak bisa dikembalikan dengan tepat.
        $returnNumber = (string)$ret['return_number'];
        $sourceId = (int)$ret['source_location_id'];
        $prodId   = (int)$ret['product_id'];
        $qty      = (int)$ret['qty'];

        if ($sourceId === 1) {
            return ['status' => false, 'message' => "Retur $returnNumber berasal dari Gudang Sentral dan stoknya sudah dipotong dari batch gudang, jadi tidak bisa dihapus. Bila salah input, koreksi stok lewat Stock Opname."];
        }

        $this->db->begin_transaction();
        try {
            $this->db->query("SELECT id FROM returns WHERE id = $id FOR UPDATE");

            $stmtCnt = $this->db->prepare("SELECT COUNT(*) AS total FROM stock_mutations WHERE reference_type = ? AND reference_id = ?");
            $refType = self::REF_RETUR;
            $stmtCnt->bind_param("ss", $refType, $returnNumber);
            $stmtCnt->execute();
            $mutCount = (int)$stmtCnt->get_result()->fetch_assoc()['total'];
            $stmtCnt->close();
            if ($mutCount === 0 && $qty > 0) {
                throw new RuntimeException("Retur $returnNumber tidak punya jejak mutasi stok (data lama), jadi efek stoknya tidak bisa dibalik otomatis. Koreksi lewat Stock Opname.");
            }

            $colIsolasi = ($ret['return_type'] === 'expired') ? 'stock_expired' : 'stock_damaged';
            $qRow = $this->db->query("SELECT $colIsolasi AS karantina FROM stok_lokasi WHERE location_id = 1 AND product_id = $prodId FOR UPDATE")->fetch_assoc();
            $karantina = (int)($qRow['karantina'] ?? 0);
            if ($karantina < $qty) {
                throw new RuntimeException("Stok karantina untuk retur $returnNumber tinggal $karantina pcs dari $qty pcs (sudah dimusnahkan atau diproses), jadi retur tidak bisa dihapus.");
            }

            $this->db->query("UPDATE stok_lokasi SET $colIsolasi = $colIsolasi - $qty WHERE location_id = 1 AND product_id = $prodId");
            $this->db->query("INSERT INTO stok_lokasi (product_id, location_id, quantity) VALUES ($prodId, $sourceId, $qty) ON DUPLICATE KEY UPDATE quantity = quantity + $qty");

            $this->db->query("DELETE FROM return_items WHERE return_id = $id");
            $this->db->query("DELETE FROM returns WHERE id = $id");
            $stmtDelMut = $this->db->prepare("DELETE FROM stock_mutations WHERE reference_type = ? AND reference_id = ?");
            $stmtDelMut->bind_param("ss", $refType, $returnNumber);
            $stmtDelMut->execute();
            $stmtDelMut->close();

            $this->logActivity('Retur', 'DELETE', "Penghapusan Dokumen Retur: $returnNumber ($qty pcs dikembalikan ke titik asal)", $ret, null);
            $this->db->commit();
            return ['status' => true, 'message' => "Dokumen retur $returnNumber berhasil dihapus dan $qty pcs dikembalikan ke titik asal."];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => "Gagal menghapus retur: " . pesan_galat($e)];
        }
    }

    /** Lokasi aktif yang bisa menjadi asal retur, urut Gudang Sentral, outlet, VM. */
    public function getReturSources(): array {
        $rows = [];
        $res = $this->db->query("SELECT id, code, name, type, payment_method FROM locations WHERE status = 'active' ORDER BY id ASC");
        while ($res && ($r = $res->fetch_assoc())) {
            $id = (int)$r['id'];
            $kind = $id === 1 ? 'central' : (($r['type'] ?? '') === 'vm' ? 'vm' : (($r['type'] ?? '') === 'warehouse' ? null : 'outlet'));
            if ($kind === null) continue;
            $rows[] = [
                'id'      => $id,
                'code'    => (string)$r['code'],
                'name'    => (string)$r['name'],
                'kind'    => $kind,
                'payment' => strtolower((string)($r['payment_method'] ?? '')) === 'qris' ? 'qris' : 'cash',
            ];
        }
        return $rows;
    }

    /**
     * Stok yang bisa diretur, untuk form: satu query stok outlet/VM, satu query batch Gudang Sentral.
     * Angkanya sama dengan yang dicek server (returAvailability).
     */
    public function getReturStockData(): array {
        $products = [];
        $locStock = [];
        $central  = ['cash' => [], 'qris' => []];
        $addProduct = function (array $r) use (&$products) {
            $pid = (int)$r['pid'];
            if (!isset($products[$pid])) {
                $products[$pid] = ['id' => $pid, 'nama' => (string)$r['nama'], 'ukuran' => (string)($r['ukuran'] ?? ''), 'vendor' => (string)($r['vendor_nama'] ?? '')];
            }
        };
        $resL = $this->db->query("SELECT sl.location_id, sl.product_id AS pid, sl.quantity, p.nama, p.ukuran, COALESCE(v.nama_vendor, p.vendor) AS vendor_nama
                                  FROM stok_lokasi sl
                                  JOIN produk p ON p.id = sl.product_id
                                  JOIN locations l ON l.id = sl.location_id AND l.status = 'active'
                                  LEFT JOIN vendors v ON v.id = p.vendor_id
                                  WHERE sl.location_id <> 1 AND sl.quantity > 0");
        while ($resL && ($r = $resL->fetch_assoc())) {
            $addProduct($r);
            $locStock[(int)$r['location_id']][(int)$r['pid']] = (int)$r['quantity'];
        }
        $resB = $this->db->query("SELECT sb.produk_id AS pid, sb.sumber_stok, SUM(sb.qty_tersedia) AS qty, p.nama, p.ukuran, COALESCE(v.nama_vendor, p.vendor) AS vendor_nama
                                  FROM stok_batches sb
                                  JOIN produk p ON p.id = sb.produk_id
                                  LEFT JOIN vendors v ON v.id = p.vendor_id
                                  WHERE sb.status = 'available' AND sb.qty_tersedia > 0 AND sb.sumber_stok IN ('TUNAI', 'QRIS')
                                  GROUP BY sb.produk_id, sb.sumber_stok, p.nama, p.ukuran, v.nama_vendor, p.vendor");
        while ($resB && ($r = $resB->fetch_assoc())) {
            if ((int)$r['qty'] <= 0) continue;
            $addProduct($r);
            $central[$r['sumber_stok'] === 'QRIS' ? 'qris' : 'cash'][(int)$r['pid']] = (int)$r['qty'];
        }
        // Urut vendor lalu nama, sama dengan form lain
        $list = array_values($products);
        usort($list, fn($a, $b) => [strtolower($a['vendor'] ?: 'Lainnya'), strtolower($a['nama'])] <=> [strtolower($b['vendor'] ?: 'Lainnya'), strtolower($b['nama'])]);
        return ['products' => $list, 'locations' => $locStock, 'central' => $central];
    }

    /**
     * Stok per produk di asal retur. Gudang Sentral: jumlah batch available di gudang yang dipilih; outlet/VM: stok_lokasi.
     * $lock = true di dalam transaksi (baris dikunci FOR UPDATE).
     */
    private function returAvailability(int $sourceId, string $stockType, array $productIds, bool $lock): array {
        $avail = [];
        $forUpdate = $lock ? ' FOR UPDATE' : '';
        sort($productIds);
        foreach ($productIds as $pid) {
            $pid = (int)$pid;
            if ($sourceId === 1) {
                $sumber = $stockType === 'qris' ? 'QRIS' : 'TUNAI';
                $stmt = $this->db->prepare("SELECT id, qty_tersedia FROM stok_batches WHERE produk_id = ? AND sumber_stok = ? AND status = 'available'" . $forUpdate);
                $stmt->bind_param("is", $pid, $sumber);
                $stmt->execute();
                $res = $stmt->get_result();
                $sum = 0;
                while ($r = $res->fetch_assoc()) $sum += max(0, (int)$r['qty_tersedia']);
                $stmt->close();
                $avail[$pid] = $sum;
            } else {
                $stmt = $this->db->prepare("SELECT quantity FROM stok_lokasi WHERE location_id = ? AND product_id = ?" . $forUpdate);
                $stmt->bind_param("ii", $sourceId, $pid);
                $stmt->execute();
                $r = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $avail[$pid] = max(0, (int)($r['quantity'] ?? 0));
            }
        }
        return $avail;
    }

    /** Nomor retur dasar yang belum dipakai, termasuk versi berakhiran "-1", "-2", dst. */
    private function generateReturNumber(): string {
        $stmt = $this->db->prepare("SELECT 1 FROM returns WHERE return_number = ? OR return_number LIKE CONCAT(?, '-%') LIMIT 1");
        if (!$stmt) throw new RuntimeException('Nomor retur gagal dibuat.');
        for ($try = 0; $try < 50; $try++) {
            $candidate = 'RET-' . date('Ymd') . '-' . nomor_acak();
            $stmt->bind_param("ss", $candidate, $candidate);
            $stmt->execute();
            if (!$stmt->get_result()->fetch_row()) { $stmt->close(); return $candidate; }
            usleep(1);
        }
        $stmt->close();
        throw new RuntimeException('Nomor retur gagal dibuat.');
    }

    public function handleRetur($post) {
        $fail = fn(string $msg) => ['status' => false, 'message' => $msg];

        // 1. Asal barang: lokasi aktif
        $sourceRaw = trim((string)($post['source_location_id'] ?? ''));
        if (!ctype_digit($sourceRaw) || (int)$sourceRaw <= 0) return $fail('Pilih asal barang.');
        $sourceId = (int)$sourceRaw;
        $stmtLoc = $this->db->prepare("SELECT id, code, name, type, status, payment_method FROM locations WHERE id = ?");
        $stmtLoc->bind_param("i", $sourceId);
        $stmtLoc->execute();
        $loc = $stmtLoc->get_result()->fetch_assoc();
        $stmtLoc->close();
        if (!$loc) return $fail('Asal barang tidak ditemukan. Muat ulang halaman lalu pilih lagi.');
        if (($loc['status'] ?? '') !== 'active') return $fail("{$loc['name']} sedang tidak aktif, jadi tidak bisa menjadi asal retur.");
        $isCentral = $sourceId === 1;
        if (!$isCentral && ($loc['type'] ?? '') === 'warehouse') return $fail('Asal barang tidak valid. Pilih Gudang Sentral, outlet, atau vending machine.');

        // Gudang: Gudang Sentral memakai pilihan form; outlet/VM mengikuti cara bayar lokasi (pilihan form diabaikan)
        if ($isCentral) {
            $stRaw = strtolower(trim((string)($post['stock_type'] ?? '')));
            if (!in_array($stRaw, ['cash', 'qris'], true)) return $fail('Pilih Gudang Reguler atau Gudang QRIS untuk retur dari Gudang Sentral.');
            $stockType = $stRaw;
        } else {
            $stockType = strtolower((string)($loc['payment_method'] ?? '')) === 'qris' ? 'qris' : 'cash';
        }
        $gudangLabel = $stockType === 'qris' ? 'Gudang QRIS' : 'Gudang Reguler';
        $locName  = (string)$loc['name'];
        $stokLabel = $isCentral ? $gudangLabel : $locName;   // dipakai di pesan "melebihi stok ..."

        // 2. Tanggal: Y-m-d yang valid dan tidak setelah hari ini
        $tanggal = trim((string)($post['tanggal'] ?? ''));
        $dt = DateTime::createFromFormat('!Y-m-d', $tanggal);
        if ($tanggal === '' || !$dt || $dt->format('Y-m-d') !== $tanggal) {
            return $fail('Tanggal retur tidak valid. Pilih tanggal dari kalender.');
        }
        if ($tanggal > date('Y-m-d')) return $fail('Tanggal retur tidak boleh setelah hari ini.');

        // 3. Kronologi / alasan
        $catatan = trim((string)($post['alasan_retur'] ?? ''));
        if ($catatan === '') return $fail('Kronologi / alasan wajib diisi.');
        if (mb_strlen($catatan) > self::RET_MAX_ALASAN) {
            return $fail('Kronologi / alasan terlalu panjang (maksimal ' . self::RET_MAX_ALASAN . ' karakter).');
        }

        // 4. Baris produk: items[n][product_id|quantity|condition]; format lama satu produk tetap diterima
        $rawRows = [];
        if (!empty($post['items']) && is_array($post['items'])) {
            $rawRows = array_values($post['items']);
        } elseif (isset($post['product_id'])) {
            $rawRows = [['product_id' => $post['product_id'], 'quantity' => $post['quantity'] ?? '', 'condition' => $post['condition'] ?? '']];
        }
        $items = [];   // [['line', 'product_id', 'quantity', 'condition']]
        foreach ($rawRows as $n => $it) {
            if (!is_array($it)) continue;
            $line   = $n + 1;
            $pidRaw = trim((string)($it['product_id'] ?? ''));
            $qtyRaw = trim((string)($it['quantity'] ?? ''));
            $cond   = strtolower(trim((string)($it['condition'] ?? '')));
            if (($pidRaw === '' || $pidRaw === '0') && $qtyRaw === '') continue; // baris kosong
            if (!ctype_digit($pidRaw) || (int)$pidRaw <= 0) return $fail("Baris $line: pilih produk.");
            if (!ctype_digit($qtyRaw) || (int)$qtyRaw <= 0 || (int)$qtyRaw > self::RET_MAX_QTY) {
                return $fail("Baris $line: qty harus bilangan bulat lebih dari 0.");
            }
            if (!in_array($cond, self::RET_CONDITIONS, true)) return $fail("Baris $line: pilih kondisi barang (rusak / bocor atau kedaluwarsa).");
            $items[] = ['line' => $line, 'product_id' => (int)$pidRaw, 'quantity' => (int)$qtyRaw, 'condition' => $cond];
        }
        if (empty($items)) return $fail('Tambahkan minimal satu produk dengan qty.');

        // 5. Nama produk, produk ganda, dan stok di asal (total per produk): semuanya dicek sebelum transaksi dibuka
        $ids = array_values(array_unique(array_column($items, 'product_id')));
        $names = [];
        $resN = $this->db->query("SELECT id, nama, ukuran FROM produk WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")");
        while ($resN && ($rn = $resN->fetch_assoc())) {
            $names[(int)$rn['id']] = $this->rtProductLabel((string)$rn['nama'], (string)($rn['ukuran'] ?? ''));
        }
        $seenLine = [];
        $totalPerProduct = [];
        foreach ($items as $it) {
            $pid = $it['product_id'];
            if (!isset($names[$pid])) return $fail("Baris {$it['line']}: produk tidak ditemukan. Muat ulang halaman lalu pilih lagi.");
            if (isset($seenLine[$pid])) return $fail("Baris {$it['line']}: {$names[$pid]} sudah ada di baris {$seenLine[$pid]}.");
            $seenLine[$pid] = $it['line'];
            $totalPerProduct[$pid] = ($totalPerProduct[$pid] ?? 0) + $it['quantity'];
        }
        $avail = $this->returAvailability($sourceId, $stockType, $ids, false);
        foreach ($items as $it) {
            $pid = $it['product_id'];
            if ($totalPerProduct[$pid] > ($avail[$pid] ?? 0)) {
                return $fail("Baris {$it['line']}: {$names[$pid]} melebihi stok $stokLabel (diminta {$totalPerProduct[$pid]}, tersedia " . ($avail[$pid] ?? 0) . ").");
            }
        }

        $createdBy   = $this->currentUserName();
        $isMultiItem = count($items) > 1;
        $docNumbers  = [];
        $kondisiText = ['rusak' => 'rusak / bocor', 'expired' => 'kedaluwarsa'];

        $this->db->begin_transaction();
        try {
            $noRetur = $this->generateReturNumber();

            // Cek ulang stok dengan row lock (bisa berubah sejak validasi di atas), sebelum ada yang dipotong
            $availLocked = $this->returAvailability($sourceId, $stockType, $ids, true);
            foreach ($items as $it) {
                $pid = $it['product_id'];
                if ($totalPerProduct[$pid] > ($availLocked[$pid] ?? 0)) {
                    throw new DomainException("Baris {$it['line']}: {$names[$pid]} melebihi stok $stokLabel (diminta {$totalPerProduct[$pid]}, tersedia " . ($availLocked[$pid] ?? 0) . "). Stok baru saja berubah, periksa lagi.");
                }
            }

            $refTypeRet = self::REF_RETUR;
            $totalQty = 0;
            foreach ($items as $lineIdx => $it) {
                $lineNo    = $isMultiItem ? $noRetur . '-' . ($lineIdx + 1) : $noRetur;
                $docNumbers[] = $lineNo;
                $prodId    = $it['product_id'];
                $qty       = $it['quantity'];
                $condition = $it['condition'];
                $totalQty += $qty;

                // Potong stok asal (logika sama dengan versi satu produk)
                if ($isCentral) {
                    $this->doWrite("UPDATE stok_lokasi SET quantity = GREATEST(quantity - $qty, 0) WHERE location_id = 1 AND product_id = $prodId");
                    $colGudang = $stockType === 'qris' ? 'stok_gudang_qris' : 'stok_gudang_cash';
                    $this->doWrite("UPDATE produk SET stok_gudang = GREATEST(stok_gudang - $qty, 0), $colGudang = GREATEST($colGudang - $qty, 0) WHERE id = $prodId");

                    // Batch dengan kedaluwarsa terdekat dipotong lebih dulu
                    $sumberBatch = $stockType === 'qris' ? 'QRIS' : 'TUNAI';
                    $remaining = $qty;
                    $batchRes = $this->doWrite("SELECT id, qty_tersedia FROM stok_batches WHERE produk_id = $prodId AND sumber_stok = '$sumberBatch' AND status = 'available' ORDER BY tanggal_exp ASC, id ASC");
                    while ($remaining > 0 && ($b = $batchRes->fetch_assoc())) {
                        $take = min($remaining, (int)$b['qty_tersedia']);
                        if ($take <= 0) continue;
                        $newQty = (int)$b['qty_tersedia'] - $take;
                        $st = ($newQty <= 0) ? 'depleted' : 'available';
                        $this->doWrite("UPDATE stok_batches SET qty_tersedia = $newQty, status = '$st' WHERE id = " . (int)$b['id']);
                        $remaining -= $take;
                    }
                    if ($remaining > 0) {
                        throw new DomainException("Baris {$it['line']}: stok $gudangLabel untuk {$names[$prodId]} kurang $remaining pcs.");
                    }
                } else {
                    $this->doWrite("UPDATE stok_lokasi SET quantity = GREATEST(quantity - $qty, 0) WHERE location_id = $sourceId AND product_id = $prodId");
                }

                // Masuk ruang karantina Gudang Sentral (lokasi 1)
                $colIsolasi = $condition === 'expired' ? 'stock_expired' : 'stock_damaged';
                $this->doWrite("INSERT INTO stok_lokasi (product_id, location_id, quantity, $colIsolasi)
                                VALUES ($prodId, 1, 0, $qty)
                                ON DUPLICATE KEY UPDATE $colIsolasi = $colIsolasi + $qty");

                $stmtRet = $this->db->prepare("INSERT INTO returns (return_number, return_date, product_id, qty, source_location_id, destination_location_id, return_type, reason, status, created_by, stock_type) VALUES (?, ?, ?, ?, ?, 1, ?, ?, 'completed', ?, ?)");
                if (!$stmtRet) throw new RuntimeException('Dokumen retur gagal disimpan.');
                $stmtRet->bind_param("ssiiissss", $lineNo, $tanggal, $prodId, $qty, $sourceId, $condition, $catatan, $createdBy, $stockType);
                if (!$stmtRet->execute() || $stmtRet->affected_rows !== 1) {
                    throw new RuntimeException("Dokumen $lineNo gagal disimpan.");
                }
                $stmtRet->close();

                $mutNote = "Retur {$kondisiText[$condition]} dari $locName ($gudangLabel): $catatan";
                $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) VALUES (?, ?, 1, ?, 'return', ?, ?, ?, ?, ?, ?)");
                if (!$stmtMut) throw new RuntimeException('Mutasi stok gagal dicatat.');
                $stmtMut->bind_param("iiissssss", $prodId, $sourceId, $qty, $refTypeRet, $lineNo, $mutNote, $createdBy, $tanggal, $stockType);
                if (!$stmtMut->execute() || $stmtMut->affected_rows !== 1) {
                    throw new RuntimeException("Mutasi stok untuk $lineNo gagal dicatat.");
                }
                $stmtMut->close();

                $this->logActivity('Retur', 'CREATE', "Retur Barang Karantina: $lineNo ({$names[$prodId]}: $qty pcs, {$kondisiText[$condition]}) dari $locName ($gudangLabel) - Alasan: $catatan", null, [
                    'no_retur' => $lineNo,
                    'source'   => $locName,
                    'gudang'   => $gudangLabel,
                    'produk'   => $names[$prodId],
                    'qty'      => $qty,
                    'kondisi'  => $condition,
                    'alasan'   => $catatan,
                ]);
            }

            $this->db->commit();
            $nProduk = count($items);
            return [
                'status'      => true,
                'message'     => "Retur dari $locName ($gudangLabel) tersimpan: $nProduk produk · " . number_format($totalQty, 0, ',', '.') . " pcs masuk karantina. No. dokumen: " . implode(', ', $docNumbers) . '.',
                'no_retur'    => $noRetur,
                'doc_numbers' => $docNumbers,
            ];
        } catch (Throwable $e) {
            $this->db->rollback();
            if ($e instanceof DomainException) return $fail('Retur tidak disimpan. ' . $e->getMessage());
            error_log('[RETUR] ' . get_class($e) . ': ' . $e->getMessage());
            return $fail('Terjadi kesalahan saat menyimpan. Tidak ada stok yang dipindahkan, silakan coba lagi.');
        }
    }
}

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
 * Delivery order ke outlet dan VM, termasuk pengurangan FEFO dan refill slot VM.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait DeliveryOrder
{
    public function handleDeleteDO($id) {
        $id = (int)$id;
        $do = $this->db->query("SELECT * FROM delivery_orders WHERE id = $id")->fetch_assoc();
        if (!$do) return ['status' => false, 'message' => 'Surat Jalan DO tidak ditemukan.'];

        // DO dibatalkan dengan menarik barang kembali: stok tujuan dikurangi, batch FEFO asal dan stok gudang ditambah.
        // Ditolak bila stok di tujuan sudah lebih kecil dari yang dikirim (sudah terjual/berpindah)
        // atau bila DO tidak punya jejak batch/mutasi (data awal), karena efek stoknya tidak bisa dihitung ulang.
        $this->db->begin_transaction();
        try {
            $this->db->query("SELECT id FROM delivery_orders WHERE id = $id FOR UPDATE");
            $doNumber = (string)$do['do_number'];
            $destId   = (int)$do['destination_location_id'];

            $items = [];
            $resItems = $this->db->query("SELECT doi.*, p.nama AS nama_produk FROM delivery_order_items doi JOIN produk p ON p.id = doi.product_id WHERE doi.do_id = $id");
            while ($it = $resItems->fetch_assoc()) {
                $items[] = $it;
            }

            if (!empty($items)) {
                $stmtCnt = $this->db->prepare("SELECT COUNT(*) AS total FROM stock_mutations WHERE reference_type = ? AND reference_id = ?");
                $refType = self::REF_DO;
                $stmtCnt->bind_param("ss", $refType, $doNumber);
                $stmtCnt->execute();
                $mutCount = (int)$stmtCnt->get_result()->fetch_assoc()['total'];
                $stmtCnt->close();
                if ($mutCount === 0) {
                    throw new RuntimeException("DO $doNumber tidak punya jejak mutasi stok (data awal), jadi pengirimannya tidak bisa dibatalkan otomatis. Koreksi lewat Stock Opname.");
                }
            }

            $perProduct = [];
            foreach ($items as $it) {
                if (empty($it['batch_id'])) {
                    throw new RuntimeException("Item {$it['nama_produk']} pada DO $doNumber tidak mencatat batch asal. Koreksi lewat Stock Opname.");
                }
                $batchRow = $this->db->query("SELECT id FROM stok_batches WHERE id = " . (int)$it['batch_id'] . " FOR UPDATE")->fetch_assoc();
                if (!$batchRow) {
                    throw new RuntimeException("Batch asal untuk {$it['nama_produk']} pada DO $doNumber sudah tidak ada. Koreksi lewat Stock Opname.");
                }
                $pid = (int)$it['product_id'];
                if (!isset($perProduct[$pid])) {
                    $perProduct[$pid] = ['nama' => $it['nama_produk'], 'qty' => 0];
                }
                $perProduct[$pid]['qty'] += (int)$it['qty_sent'];
            }

            foreach ($perProduct as $pid => $info) {
                $destRow = $this->db->query("SELECT quantity FROM stok_lokasi WHERE location_id = $destId AND product_id = $pid FOR UPDATE")->fetch_assoc();
                $destQty = (int)($destRow['quantity'] ?? 0);
                if ($destQty < $info['qty']) {
                    throw new RuntimeException("Stok {$info['nama']} di lokasi tujuan tinggal $destQty pcs, sedangkan DO $doNumber mengirim {$info['qty']} pcs. Sebagian sudah terjual atau berpindah, jadi DO tidak bisa dihapus.");
                }
            }

            foreach ($items as $it) {
                $qty     = (int)$it['qty_sent'];
                $batchId = (int)$it['batch_id'];
                $this->db->query("UPDATE stok_batches SET qty_tersedia = qty_tersedia + $qty, status = IF(status = 'depleted', 'available', status) WHERE id = $batchId");
                $colInc = ($it['stock_type'] === 'qris') ? 'stok_gudang_qris' : 'stok_gudang_cash';
                $pid = (int)$it['product_id'];
                $this->db->query("UPDATE produk SET stok_gudang = stok_gudang + $qty, $colInc = $colInc + $qty WHERE id = $pid");
            }
            foreach ($perProduct as $pid => $info) {
                $qty = (int)$info['qty'];
                $this->db->query("UPDATE stok_lokasi SET quantity = quantity - $qty WHERE location_id = $destId AND product_id = $pid");
                $this->db->query("INSERT INTO stok_lokasi (product_id, location_id, quantity) VALUES ($pid, 1, $qty) ON DUPLICATE KEY UPDATE quantity = quantity + $qty");
            }

            $this->db->query("DELETE FROM delivery_order_items WHERE do_id = $id");
            $this->db->query("DELETE FROM delivery_orders WHERE id = $id");
            $stmtDelMut = $this->db->prepare("DELETE FROM stock_mutations WHERE reference_type = ? AND reference_id = ?");
            $refType = self::REF_DO;
            $stmtDelMut->bind_param("ss", $refType, $doNumber);
            $stmtDelMut->execute();
            $stmtDelMut->close();

            $this->logActivity('Delivery Order', 'DELETE', "Penghapusan Surat Jalan DO: $doNumber (barang ditarik kembali ke Gudang Sentral)", $do, null);
            $this->db->commit();
            return ['status' => true, 'message' => "Surat Jalan DO $doNumber berhasil dihapus dan stok dikembalikan ke Gudang Sentral."];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => "Gagal menghapus DO: " . pesan_galat($e)];
        }
    }

    /**
     * =========================================================================
     * 7. LOGIKA DEPENDENT CASCADING KIRIM DO
     * =========================================================================
     */
    public function getAvailableVendorsForDO($destinationId) {
        $destinationId = (int)$destinationId;
        $loc = $this->db->query("SELECT * FROM locations WHERE id = $destinationId")->fetch_assoc();
        if (!$loc) return ['status' => false, 'message' => 'Lokasi tidak valid'];

        $stockTypeAllowed = (strtolower((string)($loc['payment_method'] ?? 'cash')) === 'qris') ? 'QRIS' : 'TUNAI';

        $isTerasAdem = ($loc['code'] === 'OUT-TERAS-ADEM');

        $query = "SELECT DISTINCT v.id, v.nama_vendor, v.kode_vendor,
                         COALESCE(SUM(sb.qty_tersedia), 0) as total_qty_available
                  FROM vendors v
                  JOIN stok_batches sb ON sb.vendor_id = v.id
                  JOIN produk p ON p.id = sb.produk_id
                  WHERE sb.sumber_stok = '$stockTypeAllowed'
                    AND sb.status = 'available'
                    AND sb.qty_tersedia > 0
                    " . ($isTerasAdem ? "AND (UPPER(p.nama) LIKE '%AQUA%' OR UPPER(v.nama_vendor) LIKE '%AQUA%')" : "") . "
                  GROUP BY v.id
                  HAVING total_qty_available > 0
                  ORDER BY v.nama_vendor ASC";

        $res = $this->db->query($query);
        $vendors = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $vendors[] = $r;
            }
        }

        return [
            'status' => true,
            'destination_name' => $loc['name'],
            'destination_code' => $loc['code'],
            'stock_type_allowed' => $stockTypeAllowed,
            'is_teras_adem' => $isTerasAdem,
            'vendors' => $vendors
        ];
    }

    public function getAvailableProductsForDO($destinationId, $vendorId) {
        $destinationId = (int)$destinationId;
        $vendorId = (int)$vendorId;

        $loc = $this->db->query("SELECT * FROM locations WHERE id = $destinationId")->fetch_assoc();
        if (!$loc) return ['status' => false, 'message' => 'Lokasi tidak valid'];

        $stockTypeAllowed = (strtolower((string)($loc['payment_method'] ?? 'cash')) === 'qris') ? 'QRIS' : 'TUNAI';
        $isTerasAdem = ($loc['code'] === 'OUT-TERAS-ADEM');

        $query = "SELECT p.id, p.nama, p.satuan, p.ukuran, p.harga_tunai, p.harga_qris, p.gambar,
                         COALESCE(SUM(sb.qty_tersedia), 0) as available_qty,
                         MIN(sb.tanggal_exp) as exp_terdekat
                  FROM produk p
                  JOIN stok_batches sb ON sb.produk_id = p.id
                  WHERE sb.vendor_id = $vendorId
                    AND sb.sumber_stok = '$stockTypeAllowed'
                    AND sb.status = 'available'
                    AND sb.qty_tersedia > 0
                    " . ($isTerasAdem ? "AND UPPER(p.nama) LIKE '%AQUA%'" : "") . "
                  GROUP BY p.id
                  HAVING available_qty > 0
                  ORDER BY p.nama ASC";

        $res = $this->db->query($query);
        $products = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $products[] = $r;
            }
        }

        return [
            'status' => true,
            'stock_type_allowed' => $stockTypeAllowed,
            'products' => $products
        ];
    }

    public function getAvailableBatchesForDO($destinationId, $vendorId, $productId) {
        $destinationId = (int)$destinationId;
        $vendorId = (int)$vendorId;
        $productId = (int)$productId;

        $loc = $this->db->query("SELECT * FROM locations WHERE id = $destinationId")->fetch_assoc();
        $stockTypeAllowed = ($loc && strtolower((string)($loc['payment_method'] ?? 'cash')) === 'qris') ? 'QRIS' : 'TUNAI';

        $query = "SELECT sb.*, DATEDIFF(sb.tanggal_exp, CURDATE()) as sisa_hari
                  FROM stok_batches sb
                  WHERE sb.produk_id = $productId
                    AND sb.vendor_id = $vendorId
                    AND sb.sumber_stok = '$stockTypeAllowed'
                    AND sb.status = 'available'
                    AND sb.qty_tersedia > 0
                  ORDER BY sb.tanggal_exp ASC, sb.id ASC";

        $res = $this->db->query($query);
        $batches = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $batches[] = $r;
            }
        }

        return [
            'status' => true,
            'stock_type' => $stockTypeAllowed,
            'batches' => $batches
        ];
    }

    /**
     * =========================================================================
     * 8. TAB 5: EKSEKUSI DELIVERY ORDER & PENGURANGAN FEFO
     * =========================================================================
     * Form Kirim Barang (tab_dropout.php) mengirim matriks produk x tujuan ke handleDropOutDOMulti:
     * satu DO per tujuan, semua dalam satu transaksi. Penulisan per DO ada di writeDeliveryOrder().
     * Nama pengirim (delivery_orders.driver_name) selalu user yang login, tidak pernah dari browser.
     */

    /** Gudang asal DO mengikuti cara bayar tujuan: QRIS -> Gudang QRIS, selain itu Gudang Reguler. */
    private function doStockSource(array $loc): string {
        return strtolower((string)($loc['payment_method'] ?? 'cash')) === 'qris' ? 'QRIS' : 'TUNAI';
    }

    /** Nomor DO baru yang belum dipakai di database maupun di DO lain dalam pengiriman yang sama. */
    private function generateDoNumber(array $alreadyUsed): string {
        $stmt = $this->db->prepare("SELECT 1 FROM delivery_orders WHERE do_number = ? LIMIT 1");
        if (!$stmt) throw new RuntimeException('Nomor DO gagal dibuat.');
        for ($try = 0; $try < 50; $try++) {
            $candidate = 'DO-' . date('Ymd') . '-' . nomor_acak();
            if (in_array($candidate, $alreadyUsed, true)) { usleep(1); continue; }
            $stmt->bind_param("s", $candidate);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_row();
            if (!$exists) { $stmt->close(); return $candidate; }
            usleep(1);
        }
        $stmt->close();
        throw new RuntimeException('Nomor DO gagal dibuat.');
    }

    /** Query tulis di dalam transaksi DO: gagal berarti seluruh pengiriman dibatalkan. */
    private function doWrite(string $sql) {
        $res = $this->db->query($sql);
        if ($res === false) throw new RuntimeException('Perubahan stok gagal disimpan.');
        return $res;
    }

    /** Pesan error untuk user: pesan validasi apa adanya, kesalahan database diganti pesan umum. */
    private function doErrorText(Throwable $e): string {
        if ($e instanceof DomainException) return $e->getMessage();
        error_log('[DO] ' . get_class($e) . ': ' . $e->getMessage());
        return 'Terjadi kesalahan saat menyimpan. Tidak ada DO yang tersimpan, silakan coba lagi.';
    }

    /**
     * Tulis satu DO (dipanggil di dalam transaksi yang sudah dibuka pemanggil):
     * header DO berstatus 'received', pengurangan batch FEFO di gudang asal tujuan, delivery_order_items,
     * stock_mutations, stok_lokasi Gudang Sentral dan tujuan, kolom stok produk, lalu audit log.
     * $lines: daftar ['produk_id' => int, 'qty' => int, 'vendor_id' => int opsional].
     * Batch dikunci FOR UPDATE dan stok dihitung ulang; kekurangan stok melempar DomainException.
     */
    private function writeDeliveryOrder(array $destLoc, string $doDate, string $notes, array $lines, string $doNumber): array {
        $destId           = (int)$destLoc['id'];
        $stockTypeAllowed = $this->doStockSource($destLoc);
        $gudangLabel      = ($stockTypeAllowed === 'QRIS') ? 'Gudang QRIS' : 'Gudang Reguler';
        $stockTypeHeader  = ($stockTypeAllowed === 'QRIS') ? 'qris' : 'cash';
        $isTerasAdem      = ($destLoc['code'] === 'OUT-TERAS-ADEM');
        $createdBy        = $this->currentUserName();
        $driverName       = $createdBy; // "Dikirim oleh" = user gudang yang login
        $refTypeDO        = self::REF_DO;

        $stmtDO = $this->db->prepare("INSERT INTO delivery_orders (do_number, do_date, source_location_id, destination_location_id, stock_type, driver_name, status, notes, created_by) VALUES (?, ?, 1, ?, ?, ?, 'received', ?, ?)");
        if (!$stmtDO) throw new RuntimeException('Header DO gagal disimpan.');
        $stmtDO->bind_param("ssissss", $doNumber, $doDate, $destId, $stockTypeHeader, $driverName, $notes, $createdBy);
        if (!$stmtDO->execute()) throw new RuntimeException('Header DO gagal disimpan.');
        $doId = (int)$stmtDO->insert_id;
        $stmtDO->close();

        $totalSentPcs = 0;
        $auditItems = [];

        foreach ($lines as $line) {
            $prodId   = (int)($line['produk_id'] ?? 0);
            $qtySend  = (int)($line['qty'] ?? 0);
            $vendorId = (int)($line['vendor_id'] ?? 0);
            if ($prodId <= 0 || $qtySend <= 0) continue;

            $qName = $this->doWrite("SELECT nama FROM produk WHERE id = $prodId");
            $pNama = (string)(($qName->fetch_assoc())['nama'] ?? 'Produk');

            if ($isTerasAdem && stripos($pNama, 'AQUA') === false) {
                throw new DomainException("Outlet Teras Adem hanya menerima produk AQUA. Produk '$pNama' tidak bisa dikirim ke outlet ini.");
            }

            // Batch sesuai Vendor (opsional) + Jenis Stok, dikunci lalu dihitung ulang di dalam transaksi
            $vFilter = ($vendorId > 0) ? "AND vendor_id = $vendorId" : "";
            $batchRes = $this->doWrite("SELECT * FROM stok_batches
                                        WHERE produk_id = $prodId $vFilter AND sumber_stok = '$stockTypeAllowed' AND status = 'available' AND qty_tersedia > 0
                                        ORDER BY tanggal_exp ASC, id ASC FOR UPDATE");
            $batches = $batchRes->fetch_all(MYSQLI_ASSOC);
            $availableInBatches = 0;
            foreach ($batches as $b) $availableInBatches += (int)$b['qty_tersedia'];

            if ($qtySend > $availableInBatches) {
                throw new DomainException("Stok $gudangLabel tidak cukup untuk '$pNama' ke {$destLoc['name']}. Tersedia: $availableInBatches pcs, diminta: $qtySend pcs.");
            }

            // Pengurangan FEFO (First Expired First Out)
            $remainingToDeduct = $qtySend;
            foreach ($batches as $batch) {
                if ($remainingToDeduct <= 0) break;

                $batchId    = (int)$batch['id'];
                $bQtyAvail  = (int)$batch['qty_tersedia'];
                $bExp       = $batch['tanggal_exp'];
                $bVenId     = (int)$batch['vendor_id'];
                $deductFromThisBatch = min($remainingToDeduct, $bQtyAvail);

                $newBatchQty = $bQtyAvail - $deductFromThisBatch;
                $newStatus   = ($newBatchQty <= 0) ? 'depleted' : 'available';

                $this->doWrite("UPDATE stok_batches SET qty_tersedia = $newBatchQty, status = '$newStatus' WHERE id = $batchId");

                $stmtDOI = $this->db->prepare("INSERT INTO delivery_order_items (do_id, product_id, vendor_id, qty_sent, qty_received, batch_id, expired_date, stock_type, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if (!$stmtDOI) throw new RuntimeException('Item DO gagal disimpan.');
                $doiNote = "FEFO Lot: " . $batch['batch_code'];
                $stmtDOI->bind_param("iiiiiisss", $doId, $prodId, $bVenId, $deductFromThisBatch, $deductFromThisBatch, $batchId, $bExp, $stockTypeHeader, $doiNote);
                if (!$stmtDOI->execute()) throw new RuntimeException('Item DO gagal disimpan.');
                $stmtDOI->close();

                $mutNote = "Pengiriman DO $doNumber ke " . $destLoc['name'] . " (Batch: " . $batch['batch_code'] . ")";
                $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, vendor_id, batch_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, expired_date, stock_type) VALUES (?, ?, ?, 1, ?, ?, 'transfer_do', ?, ?, ?, ?, ?, ?, ?)");
                if (!$stmtMut) throw new RuntimeException('Mutasi stok gagal disimpan.');
                $stmtMut->bind_param("iiiiisssssss", $prodId, $bVenId, $batchId, $destId, $deductFromThisBatch, $refTypeDO, $doNumber, $mutNote, $createdBy, $doDate, $bExp, $stockTypeHeader);
                if (!$stmtMut->execute()) throw new RuntimeException('Mutasi stok gagal disimpan.');
                $stmtMut->close();

                $remainingToDeduct -= $deductFromThisBatch;
            }

            // Update stok_lokasi
            $this->doWrite("UPDATE stok_lokasi SET quantity = GREATEST(quantity - $qtySend, 0) WHERE location_id = 1 AND product_id = $prodId");
            $this->doWrite("INSERT INTO stok_lokasi (product_id, location_id, quantity)
                            VALUES ($prodId, $destId, $qtySend)
                            ON DUPLICATE KEY UPDATE quantity = quantity + $qtySend");

            // Update produk
            $colDec = ($stockTypeAllowed === 'QRIS') ? 'stok_gudang_qris' : 'stok_gudang_cash';
            $this->doWrite("UPDATE produk SET
                            stok_gudang = GREATEST(stok_gudang - $qtySend, 0),
                            $colDec = GREATEST($colDec - $qtySend, 0)
                            WHERE id = $prodId");

            $totalSentPcs += $qtySend;
            $auditItems[] = ['produk_id' => $prodId, 'produk' => $pNama, 'qty' => $qtySend] + ($vendorId > 0 ? ['vendor_id' => $vendorId] : []);
        }

        // Audit Trail DO
        $this->logActivity('DO', 'CREATE', "Pengiriman DO $doNumber ke {$destLoc['name']} ($totalSentPcs pcs - $stockTypeHeader)", null, [
            'do_number' => $doNumber,
            'destination' => $destLoc['name'],
            'stock_type' => $stockTypeHeader,
            'driver' => $driverName,
            'total_qty' => $totalSentPcs,
            'items' => $auditItems
        ]);

        return ['do_id' => $doId, 'do_number' => $doNumber, 'total' => $totalSentPcs];
    }

    /**
     * Kirim Barang multi tujuan. Payload: destinations[] (id lokasi), qty[<id tujuan>][<id produk>] = int,
     * do_date (Y-m-d), notes. Semua divalidasi sebelum transaksi; tujuan tanpa qty dilewati (tidak ada DO kosong).
     * Satu transaksi untuk semua DO: bila satu gagal, semuanya dibatalkan.
     */
    public function handleDropOutDOMulti($post) {
        $doDate  = trim((string)($post['do_date'] ?? ''));
        $notes   = trim((string)($post['notes'] ?? ''));
        $destRaw = $post['destinations'] ?? [];
        $qtyRaw  = $post['qty'] ?? [];

        $dtDo = DateTime::createFromFormat('!Y-m-d', $doDate);
        if (!$dtDo || $dtDo->format('Y-m-d') !== $doDate) {
            return ['status' => false, 'message' => 'Tanggal kirim tidak valid. Gunakan format tanggal yang benar.'];
        }
        if (mb_strlen($notes) > 1000) {
            return ['status' => false, 'message' => 'Catatan terlalu panjang (maksimal 1000 karakter).'];
        }

        // --- Tujuan ---
        if (!is_array($destRaw)) $destRaw = [];
        $destIds = [];
        foreach ($destRaw as $d) {
            $s = is_scalar($d) ? trim((string)$d) : '';
            if ($s === '' || !ctype_digit($s) || (int)$s <= 0) {
                return ['status' => false, 'message' => 'Data tujuan tidak valid. Muat ulang halaman lalu pilih tujuan lagi.'];
            }
            $destIds[(int)$s] = (int)$s;
        }
        if (!$destIds) {
            return ['status' => false, 'message' => 'Pilih minimal satu tujuan pengiriman.'];
        }

        $dests = [];
        $stmtLoc = $this->db->prepare("SELECT id, code, name, type, payment_method, status FROM locations WHERE id = ?");
        foreach ($destIds as $dId) {
            $stmtLoc->bind_param("i", $dId);
            $stmtLoc->execute();
            $loc = $stmtLoc->get_result()->fetch_assoc();
            if (!$loc) {
                $stmtLoc->close();
                return ['status' => false, 'message' => 'Ada tujuan yang tidak ditemukan. Muat ulang halaman lalu pilih tujuan lagi.'];
            }
            if ((int)$loc['id'] === 1 || $loc['type'] === 'warehouse') {
                $stmtLoc->close();
                return ['status' => false, 'message' => 'Gudang tidak bisa menjadi tujuan DO. Pilih outlet atau vending machine.'];
            }
            if (($loc['status'] ?? '') !== 'active') {
                $stmtLoc->close();
                return ['status' => false, 'message' => "Tujuan {$loc['name']} sedang tidak aktif. Hapus dari pilihan tujuan."];
            }
            $loc['short'] = ($loc['type'] === 'vm') ? (string)$loc['code'] : (string)$loc['name'];
            $dests[$dId] = $loc;
        }
        $stmtLoc->close();

        // --- Struktur qty: hanya kolom tujuan yang dipilih yang dibaca ---
        if (!is_array($qtyRaw)) {
            return ['status' => false, 'message' => 'Data qty tidak valid. Muat ulang halaman lalu coba lagi.'];
        }
        $rawCells = []; // destId => [prodId => string]
        $productIds = [];
        foreach ($qtyRaw as $dKey => $row) {
            $dId = (int)$dKey;
            if ((string)$dId !== (string)$dKey || !isset($dests[$dId])) continue;
            if (!is_array($row)) {
                return ['status' => false, 'message' => 'Data qty tidak valid. Muat ulang halaman lalu coba lagi.'];
            }
            foreach ($row as $pKey => $val) {
                if (!ctype_digit((string)$pKey) || (int)$pKey <= 0) {
                    return ['status' => false, 'message' => 'Data produk tidak valid. Muat ulang halaman lalu coba lagi.'];
                }
                $rawCells[$dId][(int)$pKey] = is_scalar($val) ? trim((string)$val) : null;
                $productIds[(int)$pKey] = (int)$pKey;
            }
        }

        // --- Produk ---
        $products = [];
        if ($productIds) {
            $in = implode(',', array_map('intval', $productIds));
            $qProd = $this->db->query("SELECT id, nama FROM produk WHERE id IN ($in)");
            while ($qProd && ($pr = $qProd->fetch_assoc())) $products[(int)$pr['id']] = (string)$pr['nama'];
            if (count($products) !== count($productIds)) {
                return ['status' => false, 'message' => 'Ada produk yang tidak ditemukan. Muat ulang halaman lalu coba lagi.'];
            }
        }

        // --- Nilai qty, aturan Teras Adem, kebutuhan per produk per gudang ---
        $plan = [];      // destId => [prodId => qty > 0], urut sesuai kiriman form
        $demand = [];    // prodId => ['TUNAI'|'QRIS' => total]
        $demandBy = [];  // prodId => [gudang => ["VM-01 70", ...]]
        $grandTotal = 0;
        foreach ($rawCells as $dId => $cells) {
            $loc = $dests[$dId];
            foreach ($cells as $pId => $v) {
                $pNama = $products[$pId];
                if ($v === '') $v = '0';
                if ($v === null || !ctype_digit($v) || strlen($v) > 7) {
                    return ['status' => false, 'message' => "Qty '$pNama' untuk {$loc['short']} harus bilangan bulat 0 atau lebih."];
                }
                $q = (int)$v;
                if ($q === 0) continue;
                if ($loc['code'] === 'OUT-TERAS-ADEM' && stripos($pNama, 'AQUA') === false) {
                    return ['status' => false, 'message' => "Outlet Teras Adem hanya menerima produk AQUA. Produk '$pNama' tidak bisa dikirim ke outlet ini."];
                }
                $wh = $this->doStockSource($loc);
                $plan[$dId][$pId] = $q;
                $demand[$pId][$wh] = ($demand[$pId][$wh] ?? 0) + $q;
                $demandBy[$pId][$wh][] = $loc['short'] . ' ' . $q;
                $grandTotal += $q;
            }
        }
        if ($grandTotal <= 0) {
            return ['status' => false, 'message' => 'Isi qty minimal satu produk untuk satu tujuan.'];
        }

        // Stok tersedia per produk per gudang dibanding total permintaan semua tujuan dari gudang yang sama
        $in = implode(',', array_map('intval', array_keys($demand)));
        $avail = [];
        $qAvail = $this->db->query("SELECT produk_id, sumber_stok, COALESCE(SUM(qty_tersedia), 0) AS sisa
                                    FROM stok_batches
                                    WHERE produk_id IN ($in) AND status = 'available' AND qty_tersedia > 0
                                    GROUP BY produk_id, sumber_stok");
        while ($qAvail && ($ra = $qAvail->fetch_assoc())) $avail[(int)$ra['produk_id']][$ra['sumber_stok']] = (int)$ra['sisa'];
        foreach ($demand as $pId => $byWh) {
            foreach ($byWh as $wh => $need) {
                $have = $avail[$pId][$wh] ?? 0;
                if ($need > $have) {
                    $label = ($wh === 'QRIS') ? 'Gudang QRIS' : 'Gudang Reguler';
                    $detail = count($demandBy[$pId][$wh]) > 1 ? ' (' . implode(', ', $demandBy[$pId][$wh]) . ')' : '';
                    return ['status' => false, 'message' => "Stok $label tidak cukup untuk '{$products[$pId]}': diminta $need pcs$detail, tersedia $have pcs."];
                }
            }
        }

        // --- Tulis semua DO dalam satu transaksi ---
        $this->db->begin_transaction();
        try {
            $created = [];
            $numbers = [];
            $total = 0;
            foreach ($destIds as $dId) {
                if (empty($plan[$dId])) continue; // tujuan tanpa qty: tidak dibuat DO
                $lines = [];
                foreach ($plan[$dId] as $pId => $q) $lines[] = ['produk_id' => $pId, 'qty' => $q];
                $doNumber = $this->generateDoNumber($numbers);
                $res = $this->writeDeliveryOrder($dests[$dId], $doDate, $notes, $lines, $doNumber);
                $created[] = $res;
                $numbers[] = $res['do_number'];
                $total += $res['total'];
            }
            $this->db->commit();
            return [
                'status'     => true,
                'message'    => count($numbers) . ' DO terkirim: ' . implode(', ', $numbers) . ' (' . $total . ' pcs).',
                'do_ids'     => array_column($created, 'do_id'),
                'do_numbers' => $numbers,
            ];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Gagal mengirim DO, tidak ada DO yang tersimpan. ' . $this->doErrorText($e)];
        }
    }

    /**
     * Versi lama: satu DO ke satu tujuan dengan payload items[] (produk_id, qty, vendor_id opsional).
     * Form Kirim Barang memakai handleDropOutDOMulti; fungsi ini tetap ada karena dipakai scratch/test_final_logic.php.
     * driver_name di payload diabaikan: nama pengirim selalu user yang login.
     */
    public function handleDropOutDO($post) {
        $destId    = (int)($post['destination_location_id'] ?? 0);
        $doDate    = trim((string)($post['do_date'] ?? ''));
        $notes     = trim((string)($post['notes'] ?? ''));
        $items     = $post['items'] ?? [];

        if ($destId <= 1) {
            return ['status' => false, 'message' => 'Pilih titik lokasi tujuan yang valid (Outlet atau VM).'];
        }

        $dtDo = DateTime::createFromFormat('!Y-m-d', $doDate);
        if (!$dtDo || $dtDo->format('Y-m-d') !== $doDate) {
            return ['status' => false, 'message' => 'Tanggal kirim tidak valid. Gunakan format tanggal yang benar.'];
        }

        $qLoc = $this->db->query("SELECT * FROM locations WHERE id = $destId");
        $destLoc = $qLoc ? $qLoc->fetch_assoc() : null;
        if (!$destLoc) {
            return ['status' => false, 'message' => 'Titik lokasi tujuan tidak ditemukan di sistem.'];
        }

        $stockTypeAllowed = $this->doStockSource($destLoc);
        $gudangLabel = ($stockTypeAllowed === 'QRIS') ? 'Gudang QRIS' : 'Gudang Reguler';

        $isTerasAdem = ($destLoc['code'] === 'OUT-TERAS-ADEM');

        if (!is_array($items) || empty($items)) {
            return ['status' => false, 'message' => 'Tambahkan minimal satu produk yang dikirimkan.'];
        }

        // Validasi semua baris sebelum transaksi dimulai: produk ada, qty > 0, tidak dobel, stok cukup
        $seenProducts = [];
        $rowNo = 0;
        foreach ($items as $item) {
            $rowNo++;
            if (!is_array($item)) {
                return ['status' => false, 'message' => "Baris $rowNo: data produk tidak valid."];
            }
            $prodId   = (int)($item['produk_id'] ?? 0);
            $qtySend  = (int)($item['qty'] ?? 0);
            $vendorId = (int)($item['vendor_id'] ?? 0);

            if ($prodId <= 0) {
                return ['status' => false, 'message' => "Baris $rowNo: pilih produk."];
            }
            $qProd = $this->db->query("SELECT id, nama FROM produk WHERE id = $prodId");
            $prodRow = $qProd ? $qProd->fetch_assoc() : null;
            if (!$prodRow) {
                return ['status' => false, 'message' => "Baris $rowNo: produk tidak ditemukan."];
            }
            $pNama = (string)$prodRow['nama'];
            if ($qtySend <= 0) {
                return ['status' => false, 'message' => "Baris $rowNo: qty untuk '$pNama' harus lebih dari 0."];
            }
            if (isset($seenProducts[$prodId])) {
                return ['status' => false, 'message' => "Produk '$pNama' muncul dua kali (baris {$seenProducts[$prodId]} dan baris $rowNo). Gabungkan qty-nya di satu baris."];
            }
            $seenProducts[$prodId] = $rowNo;

            if ($isTerasAdem && stripos($pNama, 'AQUA') === false) {
                return ['status' => false, 'message' => "Outlet Teras Adem hanya menerima produk AQUA. Produk '$pNama' tidak bisa dikirim ke outlet ini."];
            }

            $vFilter = ($vendorId > 0) ? "AND vendor_id = $vendorId" : "";
            $qAvail = $this->db->query("SELECT COALESCE(SUM(qty_tersedia), 0) as sisa FROM stok_batches WHERE produk_id = $prodId $vFilter AND sumber_stok = '$stockTypeAllowed' AND status = 'available' AND qty_tersedia > 0");
            $availableInBatches = (int)($qAvail ? $qAvail->fetch_assoc()['sisa'] : 0);
            if ($qtySend > $availableInBatches) {
                return ['status' => false, 'message' => "Stok $gudangLabel tidak cukup untuk '$pNama'. Tersedia: $availableInBatches pcs, diminta: $qtySend pcs."];
            }
        }

        $this->db->begin_transaction();
        try {
            $lines = [];
            foreach ($items as $item) {
                $lines[] = ['produk_id' => (int)($item['produk_id'] ?? 0), 'qty' => (int)($item['qty'] ?? 0), 'vendor_id' => (int)($item['vendor_id'] ?? 0)];
            }
            $res = $this->writeDeliveryOrder($destLoc, $doDate, $notes, $lines, $this->generateDoNumber([]));
            $this->db->commit();
            return ['status' => true, 'message' => "Surat Jalan DO {$res['do_number']} berhasil diterbitkan ({$res['total']} unit dikirim ke {$destLoc['name']}).", 'do_id' => $res['do_id'], 'do_number' => $res['do_number']];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Gagal menerbitkan Delivery Order: ' . $this->doErrorText($e)];
        }
    }

    /**
     * =========================================================================
     * 9. REFILL SLOT VM, RUMAH TANGGA, RETUR & STOCK OPNAME
     * =========================================================================
     */
    public function handleRefillVmSlot($post) {
        $vmId     = (int)($post['vm_id'] ?? 0);
        $slotNum  = (int)($post['slot_number'] ?? 0);
        $prodId   = (int)($post['product_id'] ?? 0);
        $qtyRefill= (int)($post['qty_refill'] ?? 0);

        if ($vmId <= 1 || $slotNum <= 0 || $prodId <= 0 || $qtyRefill <= 0) {
            return ['status' => false, 'message' => 'Parameter pengisian slot VM tidak lengkap.'];
        }

        $qVm = $this->db->query("SELECT * FROM locations WHERE id = $vmId AND type = 'vm'");
        $vm = $qVm ? $qVm->fetch_assoc() : null;
        if (!$vm) {
            return ['status' => false, 'message' => 'Mesin Vending Machine tidak valid.'];
        }

        $sumberStok = ($vm['payment_method'] === 'qris') ? 'QRIS' : 'TUNAI';

        $qAvail = $this->db->query("SELECT COALESCE(SUM(qty_tersedia), 0) as sisa FROM stok_batches WHERE produk_id = $prodId AND sumber_stok = '$sumberStok' AND status = 'available'");
        $avail = (int)($qAvail ? $qAvail->fetch_assoc()['sisa'] : 0);

        if ($qtyRefill > $avail) {
            return ['status' => false, 'message' => "Stok Gudang Sentral tidak cukup (Tersedia $avail pcs, diminta $qtyRefill pcs)."];
        }

        $this->db->begin_transaction();
        try {
            $remaining = $qtyRefill;
            $batchRes = $this->db->query("SELECT * FROM stok_batches WHERE produk_id = $prodId AND sumber_stok = '$sumberStok' AND status = 'available' ORDER BY tanggal_exp ASC, id ASC");

            while ($b = $batchRes->fetch_assoc()) {
                if ($remaining <= 0) break;
                $take = min($remaining, (int)$b['qty_tersedia']);
                $newQty = (int)$b['qty_tersedia'] - $take;
                $st = ($newQty <= 0) ? 'depleted' : 'available';
                $this->db->query("UPDATE stok_batches SET qty_tersedia = $newQty, status = '$st' WHERE id = {$b['id']}");
                $remaining -= $take;
            }

            $this->db->query("UPDATE stok_lokasi SET quantity = GREATEST(quantity - $qtyRefill, 0) WHERE location_id = 1 AND product_id = $prodId");
            $colDec = ($sumberStok === 'QRIS') ? 'stok_gudang_qris' : 'stok_gudang_cash';
            $this->db->query("UPDATE produk SET stok_gudang = GREATEST(stok_gudang - $qtyRefill, 0), $colDec = GREATEST($colDec - $qtyRefill, 0) WHERE id = $prodId");
            $this->db->query("INSERT INTO stok_lokasi (product_id, location_id, quantity) VALUES ($prodId, $vmId, $qtyRefill) ON DUPLICATE KEY UPDATE quantity = quantity + $qtyRefill");

            $pName = $this->db->query("SELECT nama FROM produk WHERE id = $prodId")->fetch_assoc()['nama'] ?? 'Produk';

            // display_stock dan status adalah kolom GENERATED di vm_display_slots (dihitung dari physical_stock), jadi tidak ditulis.
            $stmtSlot = $this->db->prepare("SELECT physical_stock FROM vm_display_slots WHERE vm_id = ? AND slot_number = ? FOR UPDATE");
            $stmtSlot->bind_param("ii", $vmId, $slotNum);
            $stmtSlot->execute();
            $curSlot = $stmtSlot->get_result()->fetch_assoc();
            $stmtSlot->close();
            if ($curSlot) {
                $newPhys = (int)$curSlot['physical_stock'] + $qtyRefill;
                $stmtUpd = $this->db->prepare("UPDATE vm_display_slots SET product_id = ?, product_name = ?, physical_stock = ? WHERE vm_id = ? AND slot_number = ?");
                $stmtUpd->bind_param("isiii", $prodId, $pName, $newPhys, $vmId, $slotNum);
                $stmtUpd->execute();
                $stmtUpd->close();
            } else {
                $slotCode = "R" . ceil($slotNum/6) . "-C" . ((($slotNum-1)%6)+1);
                $stmtIns = $this->db->prepare("INSERT INTO vm_display_slots (vm_id, slot_number, slot_code, product_id, product_name, physical_stock, max_capacity) VALUES (?, ?, ?, ?, ?, ?, 15)");
                $stmtIns->bind_param("iisisi", $vmId, $slotNum, $slotCode, $prodId, $pName, $qtyRefill);
                $stmtIns->execute();
                $stmtIns->close();
            }

            $refId = 'REFILL-' . $vm['code'] . '-S' . $slotNum . '-' . date('His');
            $mutNote = "Refill Angsuran Mesin " . $vm['name'] . " Slot #$slotNum (+ $qtyRefill pcs)";
            $stType = ($sumberStok === 'QRIS') ? 'qris' : 'cash';
            $today = date('Y-m-d');
            $createdBy = $this->currentUserName();
            $refType = self::REF_VM_REFILL;
            $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) VALUES (?, 1, ?, ?, 'transfer_do', ?, ?, ?, ?, ?, ?)");
            $stmtMut->bind_param("iiissssss", $prodId, $vmId, $qtyRefill, $refType, $refId, $mutNote, $createdBy, $today, $stType);
            $stmtMut->execute();
            $stmtMut->close();

            // Audit Trail REFILL
            $this->logActivity('DO', 'REFILL', "Refill VM {$vm['name']} Slot #$slotNum ($pName: $qtyRefill pcs)", null, [
                'vm_id' => $vmId,
                'slot_number' => $slotNum,
                'product_id' => $prodId,
                'product_name' => $pName,
                'qty_refill' => $qtyRefill
            ]);

            $this->db->commit();
            return ['status' => true, 'message' => "Slot #$slotNum pada {$vm['name']} berhasil diisi ulang ($qtyRefill pcs)."];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Gagal mengisi slot VM: ' . pesan_galat($e)];
        }
    }

    public function getVmPlanogramSlots($vmId) {
        $vmId = (int)$vmId;
        $slots = [];
        $res = $this->db->query("SELECT * FROM vm_display_slots WHERE vm_id = $vmId ORDER BY slot_number ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $slots[$r['slot_number']] = $r;
            }
        }
        return $slots;
    }
}

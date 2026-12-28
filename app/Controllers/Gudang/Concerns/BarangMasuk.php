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
 * Barang masuk dari vendor ke Gudang Reguler atau Gudang QRIS (lot FEFO).
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait BarangMasuk
{
    public function handleDeleteDropIn($id) {
        $id = (int)$id;
        $di = $this->db->query("SELECT * FROM drop_ins WHERE id = $id")->fetch_assoc();
        if (!$di) return ['status' => false, 'message' => 'Dokumen Drop-In tidak ditemukan.'];

        // Drop-In hanya boleh dihapus bila semua batch yang dibuatnya masih utuh (belum terkirim/terpakai).
        // Stok gudang lalu dikurangi lagi sebesar kuantitas yang dulu masuk, dalam transaksi yang sama.
        $this->db->begin_transaction();
        try {
            $this->db->query("SELECT id FROM drop_ins WHERE id = $id FOR UPDATE");
            $details = [];
            $resDet = $this->db->query("SELECT did.id, did.produk_id, did.batch_id, did.sumber_stok, did.jumlah,
                                               sb.id AS sb_id, sb.batch_code, sb.qty_awal, sb.qty_tersedia, sb.status AS batch_status
                                        FROM drop_in_details did
                                        LEFT JOIN stok_batches sb ON sb.id = did.batch_id
                                        WHERE did.dropin_id = $id
                                        FOR UPDATE");
            while ($d = $resDet->fetch_assoc()) {
                $details[] = $d;
            }

            if (empty($details) && (int)$di['total_qty'] > 0) {
                throw new RuntimeException("Dokumen {$di['nomor_dropin']} tidak punya rincian batch, jadi stoknya tidak bisa dikembalikan otomatis. Koreksi lewat Stock Opname.");
            }

            foreach ($details as $d) {
                if (empty($d['sb_id'])) {
                    throw new RuntimeException("Batch untuk salah satu baris {$di['nomor_dropin']} sudah tidak ada. Koreksi lewat Stock Opname.");
                }
                if ((int)$d['qty_tersedia'] !== (int)$d['jumlah'] || (int)$d['qty_awal'] !== (int)$d['jumlah'] || $d['batch_status'] !== 'available') {
                    throw new RuntimeException("Batch {$d['batch_code']} sudah terpakai (sisa {$d['qty_tersedia']} dari {$d['jumlah']} pcs). Dokumen tidak bisa dihapus; koreksi lewat Retur atau Stock Opname.");
                }
            }

            foreach ($details as $d) {
                $prodId = (int)$d['produk_id'];
                $qty    = (int)$d['jumlah'];
                $colDec = ($d['sumber_stok'] === 'QRIS') ? 'stok_gudang_qris' : 'stok_gudang_cash';
                $this->db->query("DELETE FROM stok_batches WHERE id = " . (int)$d['sb_id']);
                $this->db->query("UPDATE stok_lokasi SET quantity = GREATEST(quantity - $qty, 0) WHERE location_id = 1 AND product_id = $prodId");
                $this->db->query("UPDATE produk SET stok_gudang = GREATEST(stok_gudang - $qty, 0), $colDec = GREATEST($colDec - $qty, 0) WHERE id = $prodId");
            }

            $this->db->query("DELETE FROM drop_in_details WHERE dropin_id = $id");
            $this->db->query("DELETE FROM drop_ins WHERE id = $id");
            $stmtDelMut = $this->db->prepare("DELETE FROM stock_mutations WHERE reference_type = ? AND reference_id = ?");
            $refType = self::REF_DROPIN;
            $stmtDelMut->bind_param("ss", $refType, $di['nomor_dropin']);
            $stmtDelMut->execute();
            $stmtDelMut->close();

            $this->logActivity('Drop-In', 'DELETE', "Penghapusan Dokumen Drop-In: {$di['nomor_dropin']} (stok gudang dikurangi {$di['total_qty']} pcs)", $di, null);
            $this->db->commit();
            return ['status' => true, 'message' => "Dokumen Drop-In {$di['nomor_dropin']} berhasil dihapus dan stok gudang dikembalikan."];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => "Gagal menghapus drop-in: " . pesan_galat($e)];
        }
    }

    /**
     * =========================================================================
     * 6. TAB 4: DROP-IN PASOKAN MASUK (BATCH DUAL-TRACK FEFO)
     * =========================================================================
     */
    public function handleDropIn($post) {
        $nomorDI     = !empty($post['nomor_dropin']) ? trim($post['nomor_dropin']) : 'DI-' . date('Ymd') . '-' . nomor_acak();
        $tanggal     = !empty($post['tanggal_dropin']) ? (string)$post['tanggal_dropin'] : date('Y-m-d');
        $vendorId    = (int)($post['vendor_id'] ?? 0);
        $petugasNama = !empty($post['petugas_nama']) ? trim($post['petugas_nama']) : $this->currentUserName();
        $keterangan  = trim($post['keterangan'] ?? '');
        $items       = $post['items'] ?? [];

        $tglDatang = DateTime::createFromFormat('Y-m-d', $tanggal);
        if (!$tglDatang || $tglDatang->format('Y-m-d') !== $tanggal) {
            return ['status' => false, 'message' => 'Tanggal datang tidak valid.'];
        }
        if ($vendorId <= 0) {
            return ['status' => false, 'message' => 'Pilih vendor surat jalan ini.'];
        }

        if (empty($items)) {
            return ['status' => false, 'message' => 'Harap tambahkan minimal 1 baris produk pasokan masuk.'];
        }

        // Satu surat jalan = satu vendor. Vendor harus terdaftar dan aktif.
        $vStmt = $this->db->prepare("SELECT id FROM vendors WHERE id = ? AND status = 'active'");
        $vStmt->bind_param('i', $vendorId);
        $vStmt->execute();
        if (!$vStmt->get_result()->fetch_assoc()) {
            return ['status' => false, 'message' => 'Vendor tidak ditemukan atau tidak aktif. Pilih vendor dari daftar.'];
        }
        $vStmt->close();

        // Validasi setiap baris sebelum menulis apa pun: produk milik vendor ini, qty > 0, kedaluwarsa diisi dan tidak sebelum tanggal datang.
        $pStmt = $this->db->prepare("SELECT nama, vendor_id FROM produk WHERE id = ?");
        foreach ($items as $n => $item) {
            $prodId = (int)($item['produk_id'] ?? 0);
            $qty    = (int)($item['qty'] ?? 0);
            $exp    = trim((string)($item['tanggal_exp'] ?? ''));
            $baris  = 'Baris ' . ((int)$n + 1);
            if ($prodId <= 0 || $qty <= 0) {
                return ['status' => false, 'message' => "$baris: produk dan qty wajib diisi."];
            }
            $pStmt->bind_param('i', $prodId);
            $pStmt->execute();
            $prodRow = $pStmt->get_result()->fetch_assoc();
            if (!$prodRow) {
                return ['status' => false, 'message' => "$baris: produk tidak ditemukan."];
            }
            if ((int)$prodRow['vendor_id'] > 0 && (int)$prodRow['vendor_id'] !== $vendorId) {
                return ['status' => false, 'message' => "$baris: produk '{$prodRow['nama']}' bukan milik vendor surat jalan ini."];
            }
            $expDate = DateTime::createFromFormat('Y-m-d', $exp);
            if (!$expDate || $expDate->format('Y-m-d') !== $exp) {
                return ['status' => false, 'message' => "$baris: tanggal kedaluwarsa wajib diisi dengan benar."];
            }
            // Kedaluwarsa harus sesudah tanggal datang dan sesudah hari ini: barang yang kedaluwarsa hari ini/sudah lewat
            // tidak boleh masuk stok jual (catat lewat Retur bila memang diterima dalam kondisi itu).
            if ($exp <= $tanggal) {
                return ['status' => false, 'message' => "$baris: tanggal kedaluwarsa harus sesudah tanggal datang (minimal 1 hari setelahnya)."];
            }
            if ($exp <= date('Y-m-d')) {
                return ['status' => false, 'message' => "$baris: barang sudah kedaluwarsa atau kedaluwarsa hari ini, tidak bisa dicatat sebagai stok. Periksa lagi tanggalnya."];
            }
        }
        $pStmt->close();

        $this->db->begin_transaction();
        try {
            $totalItem = 0;
            $totalQty  = 0;

            foreach ($items as $item) {
                $qty = (int)($item['qty'] ?? 0);
                if ($qty > 0) {
                    $totalItem++;
                    $totalQty += $qty;
                }
            }

            if ($totalQty <= 0) {
                throw new Exception('Total kuantitas pasokan masuk harus lebih besar dari 0.');
            }

            $headerStockType = strtoupper($post['stock_type'] ?? 'TUNAI');
            if ($headerStockType !== 'QRIS') $headerStockType = 'TUNAI';

            $stmt = $this->db->prepare("INSERT INTO drop_ins (nomor_dropin, tanggal_dropin, vendor_id, petugas_nama, keterangan, total_item, total_qty, stock_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssissiis", $nomorDI, $tanggal, $vendorId, $petugasNama, $keterangan, $totalItem, $totalQty, $headerStockType);
            $stmt->execute();
            $dropinId = $stmt->insert_id;
            $stmt->close();

            foreach ($items as $idx => $item) {
                $prodId   = (int)($item['produk_id'] ?? 0);
                $qty      = (int)($item['qty'] ?? 0);
                // Satu surat jalan = satu vendor dan satu gudang: nilai per baris dari browser tidak dipakai
                $itemVendorId = $vendorId;
                $sumber   = $headerStockType;
                $tglExp   = trim((string)$item['tanggal_exp']); // sudah divalidasi di atas, tidak ada tanggal karangan

                if ($prodId <= 0 || $qty <= 0) continue;

                $sumberShort = ($sumber === 'QRIS') ? 'QRS' : 'TUN';
                // Tanggal di kode lot = tanggal barang datang (bukan hari pencatatan) agar cocok dengan fisik barang.
                // Akhiran acak dicek ke unique key idx_stok_batch_code supaya tidak gagal karena kembar.
                $stmtCekKode = $this->db->prepare("SELECT 1 FROM stok_batches WHERE batch_code = ? LIMIT 1");
                do {
                    $batchCode = sprintf("BTC-%s-%03d-%s-%s", str_replace('-', '', $tanggal), $prodId, $sumberShort, nomor_acak());
                    $stmtCekKode->bind_param("s", $batchCode);
                    $stmtCekKode->execute();
                    $kodeDipakai = $stmtCekKode->get_result()->num_rows > 0;
                } while ($kodeDipakai);
                $stmtCekKode->close();

                // Insert ke stok_batches: Produk + Vendor + Jenis Stok + Expired + Batch
                $stmtBatch = $this->db->prepare("INSERT INTO stok_batches (batch_code, produk_id, vendor_id, dropin_id, sumber_stok, tanggal_masuk, tanggal_exp, qty_awal, qty_tersedia, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'available')");
                $stmtBatch->bind_param("siiisssii", $batchCode, $prodId, $itemVendorId, $dropinId, $sumber, $tanggal, $tglExp, $qty, $qty);
                $stmtBatch->execute();
                $batchId = $stmtBatch->insert_id;
                $stmtBatch->close();

                // Insert ke drop_in_details
                $stmtDet = $this->db->prepare("INSERT INTO drop_in_details (dropin_id, produk_id, batch_id, sumber_stok, jumlah, tanggal_exp) VALUES (?, ?, ?, ?, ?, ?)");
                $stmtDet->bind_param("iiisis", $dropinId, $prodId, $batchId, $sumber, $qty, $tglExp);
                $stmtDet->execute();
                $stmtDet->close();

                // Update stok_lokasi (Gudang ID: 1)
                $this->db->query("INSERT INTO stok_lokasi (product_id, location_id, quantity) 
                                  VALUES ($prodId, 1, $qty) 
                                  ON DUPLICATE KEY UPDATE quantity = quantity + $qty");

                // Update produk
                $colInc = ($sumber === 'QRIS') ? 'stok_gudang_qris' : 'stok_gudang_cash';
                $this->db->query("UPDATE produk SET 
                                  stok_gudang = stok_gudang + $qty,
                                  $colInc = $colInc + $qty
                                  WHERE id = $prodId");

                // Catat stock_mutations
                $stockTypeMutation = ($sumber === 'QRIS') ? 'qris' : 'cash';
                $notesMutation = "Penerimaan Pasokan Masuk [Batch: $batchCode, Exp: $tglExp] dari Vendor";
                $refTypeDI = self::REF_DROPIN;
                $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, vendor_id, batch_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, expired_date, stock_type) VALUES (?, ?, ?, NULL, 1, ?, 'inbound', ?, ?, ?, ?, ?, ?, ?)");
                $stmtMut->bind_param("iiiisssssss", $prodId, $itemVendorId, $batchId, $qty, $refTypeDI, $nomorDI, $notesMutation, $petugasNama, $tanggal, $tglExp, $stockTypeMutation);
                $stmtMut->execute();
                $stmtMut->close();
            }

            $vName = $this->db->query("SELECT nama_vendor FROM vendors WHERE id = $vendorId")->fetch_assoc()['nama_vendor'] ?? 'Vendor';
            $this->logActivity('Drop-In', 'CREATE', "Penerimaan Pasokan Masuk $nomorDI dari $vName ($totalQty pcs)", null, [
                'nomor_di' => $nomorDI,
                'vendor_id' => $vendorId,
                'vendor' => $vName,
                'total_qty' => $totalQty,
                'total_item' => $totalItem
            ]);

            $this->db->commit();
            return ['status' => true, 'message' => "Drop-In nomor $nomorDI berhasil diproses ($totalQty pcs barang masuk).", 'dropin_id' => $dropinId, 'nomor_di' => $nomorDI];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Gagal memproses Drop-In: ' . pesan_galat($e)];
        }
    }
}

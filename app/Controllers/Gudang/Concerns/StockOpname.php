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
 * Stock opname: hitung fisik dan koreksi selisih.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait StockOpname
{
    public function handleDeleteOpname($id) {
        $id = (int)$id;
        $so = $this->db->query("SELECT * FROM stock_opname WHERE id = $id")->fetch_assoc();
        if (!$so) return ['status' => false, 'message' => 'Dokumen stock opname tidak ditemukan.'];

        // Opname menimpa stok dengan hasil hitung fisik dan memotong/menambah batch tanpa jejak per batch.
        // Opname yang sudah menyesuaikan stok tidak dihapus; koreksinya lewat opname baru. Opname tanpa selisih boleh dihapus.
        $adjusted = $this->db->query("SELECT COUNT(*) AS total FROM stock_opname_items WHERE opname_id = $id AND (difference_qty_cash <> 0 OR difference_qty_qris <> 0 OR difference_qty <> 0)")->fetch_assoc();
        if ((int)($adjusted['total'] ?? 0) > 0) {
            return ['status' => false, 'message' => "Berita Acara Opname {$so['opname_number']} sudah menyesuaikan stok ({$adjusted['total']} produk berselisih) dan tidak bisa dihapus. Lakukan opname baru untuk koreksi."];
        }

        $this->db->begin_transaction();
        try {
            $this->db->query("DELETE FROM stock_opname_items WHERE opname_id = $id");
            $this->db->query("DELETE FROM stock_opname WHERE id = $id");
            $stmtDelMut = $this->db->prepare("DELETE FROM stock_mutations WHERE reference_type = ? AND reference_id = ?");
            $refType = self::REF_OPNAME;
            $stmtDelMut->bind_param("ss", $refType, $so['opname_number']);
            $stmtDelMut->execute();
            $stmtDelMut->close();

            $this->logActivity('Stock Opname', 'DELETE', "Penghapusan Berita Acara Opname: {$so['opname_number']}", $so, null);
            $this->db->commit();
            return ['status' => true, 'message' => "Berita Acara Opname {$so['opname_number']} berhasil dihapus."];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => "Gagal menghapus opname: " . pesan_galat($e)];
        }
    }

    /**
     * Periksa isian opname. Mengembalikan kalimat kesalahan, atau null bila sah.
     * Dipanggil sebelum permintaan persetujuan dibuat, supaya isian yang salah tidak sampai ke Approval Center.
     */
    public function validateStockOpname(array $post): ?string
    {
        $tanggal = !empty($post['opname_date']) && is_string($post['opname_date']) ? trim($post['opname_date']) : date('Y-m-d');
        $dtOp = DateTime::createFromFormat('!Y-m-d', $tanggal);
        if (!$dtOp || $dtOp->format('Y-m-d') !== $tanggal) return 'Tanggal opname tidak valid. Pilih tanggal dari kalender.';
        if ($tanggal > date('Y-m-d')) return 'Tanggal opname tidak boleh setelah hari ini.';

        $items = $post['items'] ?? [];
        if (!is_array($items) || !$items) return 'Daftar produk opname kosong.';
        // Qty fisik negatif ditolak di server, apa pun yang dikirim browser.
        foreach ($items as $item) {
            foreach (['physical_qty_cash' => 'Reguler', 'physical_qty_qris' => 'QRIS'] as $field => $label) {
                if (isset($item[$field]) && (int)$item[$field] < 0) {
                    return "Qty fisik $label tidak boleh negatif (produk #" . (int)($item['product_id'] ?? 0) . ').';
                }
            }
        }
        return null;
    }

    /**
     * Simpan stock opname dan sesuaikan stok.
     * $snapshot: stok sistem saat opname diajukan, [product_id => ['cash' => n, 'qris' => n]]. Diisi hanya untuk opname yang
     * menunggu persetujuan. Bila stok bergerak selama menunggu, yang diterapkan adalah selisih hasil hitung, bukan angka
     * fisiknya, supaya penjualan atau kiriman yang terjadi sesudah penghitungan tidak ikut terhapus.
     */
    public function handleStockOpname($post, array $snapshot = []) {
        $locId       = (int)($post['location_id'] ?? 1);
        $auditor     = !empty($post['auditor_name']) ? trim($post['auditor_name']) : $this->currentUserName();
        $tanggal     = !empty($post['opname_date']) ? $post['opname_date'] : date('Y-m-d');
        $notes       = trim($post['notes'] ?? 'Audit Rutin Fisik Persediaan');
        $items       = $post['items'] ?? [];

        $invalid = $this->validateStockOpname($post);
        if ($invalid !== null) {
            return ['status' => false, 'message' => $invalid];
        }
        $tanggal = trim($tanggal);
        $opnameNumber = 'SOP-' . date('Ymd') . '-' . nomor_acak();

        $qLoc = $this->db->query("SELECT * FROM locations WHERE id = $locId");
        $locData = $qLoc ? $qLoc->fetch_assoc() : null;
        if (!$locData) {
            return ['status' => false, 'message' => 'Lokasi opname tidak ditemukan.'];
        }
        $isGudang = ($locId === 1);
        $isQrisVm = ($locData && $locData['type'] === 'vm' && $locData['payment_method'] === 'qris');

        $this->db->begin_transaction();
        try {
            $stmtSO = $this->db->prepare("INSERT INTO stock_opname (opname_number, opname_date, location_id, auditor_name, status, notes) VALUES (?, ?, ?, ?, 'adjusted', ?)");
            $stmtSO->bind_param("ssiss", $opnameNumber, $tanggal, $locId, $auditor, $notes);
            $stmtSO->execute();
            $opnameId = $stmtSO->insert_id;
            $stmtSO->close();

            $totalSelisihCash = 0;
            $totalSelisihQris = 0;
            $totalItemDiselaraskan = 0;

            foreach ($items as $item) {
                $prodId        = (int)($item['product_id'] ?? 0);
                if ($prodId <= 0) continue;

                // Stok sistem diambil ulang dari DB dengan row lock; system_qty_* dari browser diabaikan.
                if ($isGudang) {
                    $stmtSys = $this->db->prepare("SELECT COALESCE(stok_gudang_cash, 0) AS c, COALESCE(stok_gudang_qris, 0) AS q FROM produk WHERE id = ? FOR UPDATE");
                    $stmtSys->bind_param("i", $prodId);
                    $stmtSys->execute();
                    $sysRow = $stmtSys->get_result()->fetch_assoc();
                    $stmtSys->close();
                    if (!$sysRow) {
                        throw new RuntimeException("Produk #$prodId tidak ditemukan.");
                    }
                    $qtySysCash = (int)$sysRow['c'];
                    $qtySysQris = (int)$sysRow['q'];
                } else {
                    $stmtExists = $this->db->prepare("SELECT id FROM produk WHERE id = ? FOR UPDATE");
                    $stmtExists->bind_param("i", $prodId);
                    $stmtExists->execute();
                    $exists = $stmtExists->get_result()->fetch_assoc();
                    $stmtExists->close();
                    if (!$exists) {
                        throw new RuntimeException("Produk #$prodId tidak ditemukan.");
                    }
                    $stmtSys = $this->db->prepare("SELECT quantity FROM stok_lokasi WHERE product_id = ? AND location_id = ? FOR UPDATE");
                    $stmtSys->bind_param("ii", $prodId, $locId);
                    $stmtSys->execute();
                    $sysRow = $stmtSys->get_result()->fetch_assoc();
                    $stmtSys->close();
                    $locQty = (int)($sysRow['quantity'] ?? 0);
                    $qtySysCash = $isQrisVm ? 0 : $locQty;
                    $qtySysQris = $isQrisVm ? $locQty : 0;
                }

                // Stok saat ini; selisih dihitung terhadap stok pada saat penghitungan (snapshot) bila ada.
                $qtyNowCash = $qtySysCash;
                $qtyNowQris = $qtySysQris;
                if (isset($snapshot[$prodId])) {
                    $qtySysCash = (int)($snapshot[$prodId]['cash'] ?? 0);
                    $qtySysQris = (int)($snapshot[$prodId]['qris'] ?? 0);
                }

                $qtyPhysCash   = max(0, (int)($item['physical_qty_cash'] ?? 0));
                $qtyPhysQris   = max(0, (int)($item['physical_qty_qris'] ?? 0));
                if (!$isGudang) {
                    // Titik luar hanya punya satu jalur stok; jalur lainnya selalu 0.
                    if ($isQrisVm) $qtyPhysCash = 0; else $qtyPhysQris = 0;
                }
                $diffCash      = $qtyPhysCash - $qtySysCash;
                $diffQris      = $qtyPhysQris - $qtySysQris;
                $qtyNewCash    = $qtyNowCash + $diffCash;
                $qtyNewQris    = $qtyNowQris + $diffQris;
                if ($qtyNewCash < 0 || $qtyNewQris < 0) {
                    throw new RuntimeException("Stok produk #$prodId sudah berubah sejak dihitung dan tidak cukup untuk dikurangi. Hitung ulang produk ini.");
                }

                $totalSys      = $qtySysCash + $qtySysQris;
                $totalPhys     = $qtyPhysCash + $qtyPhysQris;
                $totalDiff     = $diffCash + $diffQris;
                $reason        = trim((string)($item['reason'] ?? ''));
                $moved         = ($qtyNowCash + $qtyNowQris) - $totalSys;
                if ($moved !== 0) {
                    $reason = trim($reason . ' (stok bergerak ' . ($moved > 0 ? '+' : '') . $moved . ' selama menunggu persetujuan)');
                }

                $stmtItem = $this->db->prepare("INSERT INTO stock_opname_items 
                    (opname_id, product_id, system_qty_cash, physical_qty_cash, difference_qty_cash, 
                     system_qty_qris, physical_qty_qris, difference_qty_qris, 
                     system_qty, physical_qty, difference_qty, reason) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtItem->bind_param("iiiiiiiiiiis", 
                    $opnameId, $prodId, 
                    $qtySysCash, $qtyPhysCash, $diffCash, 
                    $qtySysQris, $qtyPhysQris, $diffQris, 
                    $totalSys, $totalPhys, $totalDiff, $reason);
                $stmtItem->execute();
                $stmtItem->close();

                // Jika ada selisih di Tunai atau QRIS, lakukan penyesuaian stok
                if ($diffCash !== 0 || $diffQris !== 0) {
                    $totalItemDiselaraskan++;
                    if ($diffCash !== 0) $totalSelisihCash += $diffCash;
                    if ($diffQris !== 0) $totalSelisihQris += $diffQris;

                    // 1. Rekonsiliasi di Gudang Sentral (Lokasi ID: 1)
                    if ($isGudang) {
                        $this->db->query("UPDATE produk SET 
                                          stok_gudang_cash = $qtyNewCash, 
                                          stok_gudang_qris = $qtyNewQris, 
                                          stok_gudang = ($qtyNewCash + $qtyNewQris) 
                                          WHERE id = $prodId");

                        $this->db->query("INSERT INTO stok_lokasi (product_id, location_id, quantity) 
                                          VALUES ($prodId, 1, ($qtyNewCash + $qtyNewQris)) 
                                          ON DUPLICATE KEY UPDATE quantity = ($qtyNewCash + $qtyNewQris)");

                        // Catat mutasi untuk selisih Tunai jika ada
                        if ($diffCash !== 0) {
                            $mutNote = "Opname Fisik $opnameNumber - Jalur TUNAI: Sistem $qtySysCash, Fisik $qtyPhysCash (Selisih: " . ($diffCash > 0 ? "+$diffCash" : "$diffCash") . "). $reason";
                            $destLoc = ($diffCash > 0) ? 1 : null;
                            $srcLoc  = ($diffCash < 0) ? 1 : null;
                            $absDiff = abs($diffCash);
                            $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) VALUES (?, ?, ?, ?, 'adjustment', 'stock_opname', ?, ?, ?, ?, 'cash')");
                            $stmtMut->bind_param("iiiissss", $prodId, $srcLoc, $destLoc, $absDiff, $opnameNumber, $mutNote, $auditor, $tanggal);
                            $stmtMut->execute();
                            $stmtMut->close();

                            // Sesuaikan batch TUNAI (FEFO) jika minus, atau buat batch adjustment jika surplus
                            if ($diffCash < 0) {
                                $toDeduct = abs($diffCash);
                                $bRes = $this->db->query("SELECT * FROM stok_batches WHERE produk_id = $prodId AND sumber_stok = 'TUNAI' AND status = 'available' AND qty_tersedia > 0 ORDER BY tanggal_exp ASC, id ASC");
                                while ($b = $bRes->fetch_assoc()) {
                                    if ($toDeduct <= 0) break;
                                    $ded = min($toDeduct, (int)$b['qty_tersedia']);
                                    $newBQty = (int)$b['qty_tersedia'] - $ded;
                                    $stB = ($newBQty <= 0) ? 'depleted' : 'available';
                                    $this->db->query("UPDATE stok_batches SET qty_tersedia = $newBQty, status = '$stB' WHERE id = {$b['id']}");
                                    $toDeduct -= $ded;
                                }
                            } elseif ($diffCash > 0) {
                                $adjBatch = "BTC-ADJ-" . date('Ymd') . "-TUN-" . nomor_acak();
                                $expDefault = date('Y-m-d', strtotime('+180 days'));
                                $qV = $this->db->query("SELECT vendor_id FROM stok_batches WHERE produk_id = $prodId LIMIT 1");
                                $vId = $qV && $qV->num_rows > 0 ? (int)$qV->fetch_assoc()['vendor_id'] : 1;
                                $this->db->query("INSERT INTO stok_batches (batch_code, produk_id, vendor_id, sumber_stok, tanggal_masuk, tanggal_exp, qty_awal, qty_tersedia, status) VALUES ('$adjBatch', $prodId, $vId, 'TUNAI', '$tanggal', '$expDefault', $diffCash, $diffCash, 'available')");
                            }
                        }

                        // Catat mutasi untuk selisih QRIS jika ada
                        if ($diffQris !== 0) {
                            $mutNote = "Opname Fisik $opnameNumber - Jalur QRIS: Sistem $qtySysQris, Fisik $qtyPhysQris (Selisih: " . ($diffQris > 0 ? "+$diffQris" : "$diffQris") . "). $reason";
                            $destLoc = ($diffQris > 0) ? 1 : null;
                            $srcLoc  = ($diffQris < 0) ? 1 : null;
                            $absDiff = abs($diffQris);
                            $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) VALUES (?, ?, ?, ?, 'adjustment', 'stock_opname', ?, ?, ?, ?, 'qris')");
                            $stmtMut->bind_param("iiiissss", $prodId, $srcLoc, $destLoc, $absDiff, $opnameNumber, $mutNote, $auditor, $tanggal);
                            $stmtMut->execute();
                            $stmtMut->close();

                            // Sesuaikan batch QRIS (FEFO) jika minus, atau buat batch adjustment jika surplus
                            if ($diffQris < 0) {
                                $toDeduct = abs($diffQris);
                                $bRes = $this->db->query("SELECT * FROM stok_batches WHERE produk_id = $prodId AND sumber_stok = 'QRIS' AND status = 'available' AND qty_tersedia > 0 ORDER BY tanggal_exp ASC, id ASC");
                                while ($b = $bRes->fetch_assoc()) {
                                    if ($toDeduct <= 0) break;
                                    $ded = min($toDeduct, (int)$b['qty_tersedia']);
                                    $newBQty = (int)$b['qty_tersedia'] - $ded;
                                    $stB = ($newBQty <= 0) ? 'depleted' : 'available';
                                    $this->db->query("UPDATE stok_batches SET qty_tersedia = $newBQty, status = '$stB' WHERE id = {$b['id']}");
                                    $toDeduct -= $ded;
                                }
                            } elseif ($diffQris > 0) {
                                $adjBatch = "BTC-ADJ-" . date('Ymd') . "-QRS-" . nomor_acak();
                                $expDefault = date('Y-m-d', strtotime('+180 days'));
                                $qV = $this->db->query("SELECT vendor_id FROM stok_batches WHERE produk_id = $prodId LIMIT 1");
                                $vId = $qV && $qV->num_rows > 0 ? (int)$qV->fetch_assoc()['vendor_id'] : 1;
                                $this->db->query("INSERT INTO stok_batches (batch_code, produk_id, vendor_id, sumber_stok, tanggal_masuk, tanggal_exp, qty_awal, qty_tersedia, status) VALUES ('$adjBatch', $prodId, $vId, 'QRIS', '$tanggal', '$expDefault', $diffQris, $diffQris, 'available')");
                            }
                        }
                    } else {
                        // 2. Rekonsiliasi di Titik Luar (Outlet atau VM)
                        $stockTypeExt = $isQrisVm ? 'qris' : 'cash';
                        $newQtyExt = $isQrisVm ? $qtyNewQris : $qtyNewCash;
                        $diffExt   = $isQrisVm ? $diffQris : $diffCash;

                        $this->db->query("INSERT INTO stok_lokasi (product_id, location_id, quantity) 
                                          VALUES ($prodId, $locId, $newQtyExt) 
                                          ON DUPLICATE KEY UPDATE quantity = $newQtyExt");

                        $mutNote = "Opname Fisik $opnameNumber di {$locData['name']} (Jalur " . strtoupper($stockTypeExt) . ": Selisih " . ($diffExt > 0 ? "+$diffExt" : "$diffExt") . "). $reason";
                        $destLoc = ($diffExt > 0) ? $locId : null;
                        $srcLoc  = ($diffExt < 0) ? $locId : null;
                        $absDiff = abs($diffExt);
                        $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) VALUES (?, ?, ?, ?, 'adjustment', 'stock_opname', ?, ?, ?, ?, ?)");
                        $stmtMut->bind_param("iiiisssss", $prodId, $srcLoc, $destLoc, $absDiff, $opnameNumber, $mutNote, $auditor, $tanggal, $stockTypeExt);
                        $stmtMut->execute();
                        $stmtMut->close();
                    }
                }
            }

            $locName = $locData['name'] ?? 'Lokasi';

            // Audit Trail Opname
            $this->logActivity('Stock Opname', 'CREATE', "Stock Opname Fisik: $opnameNumber di $locName ($totalItemDiselaraskan SKU disesuaikan: Reguler " . ($totalSelisihCash >= 0 ? "+$totalSelisihCash" : "$totalSelisihCash") . " pcs, QRIS " . ($totalSelisihQris >= 0 ? "+$totalSelisihQris" : "$totalSelisihQris") . " pcs)", null, [
                'opname_number' => $opnameNumber,
                'location' => $locName,
                'auditor' => $auditor,
                'selisih_tunai' => $totalSelisihCash,
                'selisih_qris' => $totalSelisihQris,
                'total_disesuaikan' => $totalItemDiselaraskan
            ]);

            $this->db->commit();
            return ['status' => true, 'message' => "Stock Opname $opnameNumber berhasil diselesaikan. ($totalItemDiselaraskan produk disesuaikan).", 'opname_id' => $opnameId, 'opname_number' => $opnameNumber];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Gagal memproses Stock Opname: ' . pesan_galat($e)];
        }
    }
    /**
     * Hitung selisih opname tanpa menyimpan apa pun (dipakai untuk memutuskan perlu persetujuan atau tidak).
     * Aturannya sama dengan handleStockOpname: stok sistem dibaca dari database, bukan dari isian browser.
     * Mengembalikan ['location' => nama lokasi, 'items' => [['produk', 'sistem', 'fisik', 'selisih'], ...]] untuk yang berselisih, dan
     * 'snapshot' => stok sistem saat ini per produk (disimpan bersama permintaan persetujuan).
     */
    public function previewOpnameDifferences(array $post): array
    {
        $locId = (int)($post['location_id'] ?? 1);
        $stmt = $this->db->prepare("SELECT code, name, type, payment_method FROM locations WHERE id = ?");
        $stmt->bind_param('i', $locId);
        $stmt->execute();
        $loc = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$loc) return ['location' => '', 'items' => [], 'snapshot' => []];
        $isGudang = ($locId === 1);
        $isQrisVm = ($loc['type'] === 'vm' && $loc['payment_method'] === 'qris');

        $out = [];
        $snapshot = [];
        foreach ((array)($post['items'] ?? []) as $item) {
            $prodId = (int)($item['product_id'] ?? 0);
            if ($prodId <= 0) continue;
            if ($isGudang) {
                $stmt = $this->db->prepare("SELECT nama, COALESCE(stok_gudang_cash, 0) AS c, COALESCE(stok_gudang_qris, 0) AS q FROM produk WHERE id = ?");
                $stmt->bind_param('i', $prodId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$row) continue;
                $snapshot[$prodId] = ['cash' => (int)$row['c'], 'qris' => (int)$row['q']];
                $sys  = (int)$row['c'] + (int)$row['q'];
                $phys = max(0, (int)($item['physical_qty_cash'] ?? 0)) + max(0, (int)($item['physical_qty_qris'] ?? 0));
                $different = max(0, (int)($item['physical_qty_cash'] ?? 0)) !== (int)$row['c'] || max(0, (int)($item['physical_qty_qris'] ?? 0)) !== (int)$row['q'];
            } else {
                $stmt = $this->db->prepare("SELECT p.nama, COALESCE(sl.quantity, 0) AS qty FROM produk p LEFT JOIN stok_lokasi sl ON sl.product_id = p.id AND sl.location_id = ? WHERE p.id = ?");
                $stmt->bind_param('ii', $locId, $prodId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$row) continue;
                $snapshot[$prodId] = ['cash' => $isQrisVm ? 0 : (int)$row['qty'], 'qris' => $isQrisVm ? (int)$row['qty'] : 0];
                $sys  = (int)$row['qty'];
                $phys = max(0, (int)($item[$isQrisVm ? 'physical_qty_qris' : 'physical_qty_cash'] ?? 0));
                $different = $phys !== $sys;
            }
            if ($different) $out[] = ['produk' => $row['nama'], 'sistem' => $sys, 'fisik' => $phys, 'selisih' => $phys - $sys];
        }
        return ['location' => $loc['code'] . ' ' . $loc['name'], 'items' => $out, 'snapshot' => $snapshot];
    }
}

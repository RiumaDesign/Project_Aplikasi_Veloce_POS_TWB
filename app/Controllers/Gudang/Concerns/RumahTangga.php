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
 * Pengambilan minuman untuk rapat dan tamu dari Gudang Reguler.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait RumahTangga
{
    public function handleDeleteRumahTangga($id) {
        $id = (int)$id;
        $rt = $this->db->query("SELECT * FROM rumah_tangga WHERE id = $id")->fetch_assoc();
        if (!$rt) return ['status' => false, 'message' => 'Catatan pengeluaran rapat tidak ditemukan.'];

        // Pengeluaran RT memotong batch FEFO Tunai tanpa mencatat batch mana yang terpakai.
        // Menghapus catatannya akan membuat stok hilang tanpa jejak, dan mengembalikannya ke batch tidak bisa dilakukan dengan tepat.
        if ((int)$rt['kuantitas'] > 0) {
            return [
                'status' => false,
                'message' => "Catatan " . ($rt['no_dokumen'] ?: "ID $id") . " sudah memotong stok Reguler Gudang Sentral ({$rt['kuantitas']} pcs) dan tidak bisa dihapus. Bila salah input, koreksi stok lewat Stock Opname."
            ];
        }

        $this->db->begin_transaction();
        try {
            $this->db->query("DELETE FROM rumah_tangga WHERE id = $id");
            if (!empty($rt['no_dokumen'])) {
                $stmtDelMut = $this->db->prepare("DELETE FROM stock_mutations WHERE reference_type = ? AND reference_id = ?");
                $refType = self::REF_RT;
                $stmtDelMut->bind_param("ss", $refType, $rt['no_dokumen']);
                $stmtDelMut->execute();
                $stmtDelMut->close();
            }

            $this->logActivity('Rumah Tangga', 'DELETE', "Penghapusan Pengeluaran Rapat: " . ($rt['no_dokumen'] ?? "ID $id"), $rt, null);
            $this->db->commit();
            return ['status' => true, 'message' => "Catatan konsumsi rapat berhasil dihapus."];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => "Gagal menghapus catatan rapat: " . pesan_galat($e)];
        }
    }

    /** Produk dengan stok Gudang Reguler > 0, urut vendor lalu nama (satu query). */
    public function getRumahTanggaProducts(): array {
        $rows = [];
        $res = $this->db->query("SELECT p.id, p.nama, p.ukuran, COALESCE(v.nama_vendor, p.vendor) AS vendor_nama,
                                        LEAST(b.avail, GREATEST(p.stok_gudang_cash, 0), GREATEST(COALESCE(sl.quantity, 0), 0)) AS avail
                                 FROM (SELECT produk_id, SUM(qty_tersedia) AS avail
                                       FROM stok_batches
                                       WHERE sumber_stok = 'TUNAI' AND status = 'available'
                                       GROUP BY produk_id) b
                                 JOIN produk p ON p.id = b.produk_id
                                 LEFT JOIN vendors v ON v.id = p.vendor_id
                                 LEFT JOIN stok_lokasi sl ON sl.location_id = 1 AND sl.product_id = p.id
                                 HAVING avail > 0
                                 ORDER BY vendor_nama ASC, p.nama ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = [
                    'id'     => (int)$r['id'],
                    'nama'   => (string)$r['nama'],
                    'ukuran' => (string)($r['ukuran'] ?? ''),
                    'vendor' => (string)($r['vendor_nama'] ?? ''),
                    'avail'  => (int)$r['avail'],
                ];
            }
        }
        return $rows;
    }

    /** True bila akun yang login punya baris di tabel kasir (syarat rumah_tangga.id_petugas). */
    public function rumahTanggaPetugasTerdaftar(): bool {
        return $this->resolveKasirPetugasId() !== null;
    }

    /** Nama produk untuk pesan; ukuran hanya ditambahkan bila belum tertulis di nama (aturan sama dengan form). */
    private function rtProductLabel(string $nama, string $ukuran): string {
        $ukuran = trim($ukuran);
        if ($ukuran === '') return $nama;
        $norm = fn($s) => strtolower(preg_replace('/\s+/', '', $s));
        return str_contains($norm($nama), $norm($ukuran)) ? $nama : "$nama ($ukuran)";
    }

    public function handleRumahTanggaMeeting($post) {
        $fail = fn(string $msg) => ['status' => false, 'message' => $msg];

        // 1. Petugas: rumah_tangga.id_petugas ber-FK ke tabel kasir
        $createdBy = $this->currentUserName();
        $idPetugas = $this->resolveKasirPetugasId();
        if ($idPetugas === null) {
            return $fail("Akun \"$createdBy\" belum terdaftar sebagai petugas gudang, jadi pengambilan Rumah Tangga tidak bisa disimpan. Minta admin mendaftarkan akun ini sebagai petugas gudang.");
        }

        // 2. Data rapat
        $tanggal = trim((string)($post['tanggal'] ?? ''));
        $dt = DateTime::createFromFormat('!Y-m-d', $tanggal);
        if ($tanggal === '' || !$dt || $dt->format('Y-m-d') !== $tanggal) {
            return $fail('Tanggal tidak valid. Pilih tanggal dari kalender.');
        }
        $keperluan = trim((string)($post['keperluan'] ?? ''));
        $pj        = trim((string)($post['penanggung_jawab'] ?? ''));
        $divisi    = trim((string)($post['divisi'] ?? ''));
        if ($pj === '')        return $fail('Penanggung jawab (PIC) wajib diisi.');
        if ($divisi === '')    return $fail('Divisi / unit wajib diisi.');
        if ($keperluan === '') return $fail('Agenda / keperluan wajib diisi.');
        if (mb_strlen($pj) > self::RT_MAX_PIC)            return $fail('Nama penanggung jawab terlalu panjang (maksimal ' . self::RT_MAX_PIC . ' karakter).');
        if (mb_strlen($divisi) > self::RT_MAX_DIVISI)     return $fail('Divisi / unit terlalu panjang (maksimal ' . self::RT_MAX_DIVISI . ' karakter).');
        if (mb_strlen($keperluan) > self::RT_MAX_AGENDA)  return $fail('Agenda / keperluan terlalu panjang (maksimal ' . self::RT_MAX_AGENDA . ' karakter).');

        // 3. Baris produk: items[n][product_id], items[n][quantity] (format lama id_produk/kuantitas tetap diterima).
        //    Nomor baris = urutan baris yang dikirim form, sama dengan nomor yang tampil di layar.
        $rawRows = [];
        if (!empty($post['items']) && is_array($post['items'])) {
            $rawRows = array_values($post['items']);
        } elseif (isset($post['id_produk'])) {
            $rawRows = [['product_id' => $post['id_produk'], 'quantity' => $post['kuantitas'] ?? '']];
        }
        $items = [];   // [['line' => int, 'product_id' => int, 'quantity' => int]]
        foreach ($rawRows as $n => $it) {
            if (!is_array($it)) continue;
            $line   = $n + 1;
            $pidRaw = trim((string)($it['product_id'] ?? $it['id_produk'] ?? ''));
            $qtyRaw = trim((string)($it['quantity'] ?? $it['kuantitas'] ?? $it['qty'] ?? ''));
            if (($pidRaw === '' || $pidRaw === '0') && $qtyRaw === '') continue; // baris kosong
            if (!ctype_digit($pidRaw) || (int)$pidRaw <= 0) return $fail("Baris $line: pilih produk.");
            if (!ctype_digit($qtyRaw) || (int)$qtyRaw <= 0 || (int)$qtyRaw > self::RT_MAX_QTY) {
                return $fail("Baris $line: qty harus bilangan bulat lebih dari 0.");
            }
            $items[] = ['line' => $line, 'product_id' => (int)$pidRaw, 'quantity' => (int)$qtyRaw];
        }
        if (empty($items)) {
            return $fail('Tambahkan minimal satu produk dengan qty.');
        }

        // 4. Nama produk, produk ganda, dan stok Gudang Reguler: semuanya dicek sebelum transaksi dibuka
        $ids = array_values(array_unique(array_column($items, 'product_id')));
        $names = [];
        $resN = $this->db->query("SELECT id, nama, ukuran FROM produk WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")");
        while ($resN && ($rn = $resN->fetch_assoc())) {
            $names[(int)$rn['id']] = $this->rtProductLabel((string)$rn['nama'], (string)($rn['ukuran'] ?? ''));
        }
        $avail = [];
        foreach ($this->getRumahTanggaProducts() as $ap) $avail[$ap['id']] = $ap['avail'];

        $seenLine = [];
        foreach ($items as $it) {
            $pid = $it['product_id'];
            if (!isset($names[$pid])) return $fail("Baris {$it['line']}: produk tidak ditemukan. Muat ulang halaman lalu pilih lagi.");
            if (isset($seenLine[$pid])) {
                return $fail("Baris {$it['line']}: {$names[$pid]} sudah ada di baris {$seenLine[$pid]}. Gabungkan qty-nya di satu baris.");
            }
            $seenLine[$pid] = $it['line'];
            $tersedia = $avail[$pid] ?? 0;
            if ($it['quantity'] > $tersedia) {
                return $fail("Baris {$it['line']}: {$names[$pid]} melebihi stok Gudang Reguler (diminta {$it['quantity']}, tersedia $tersedia).");
            }
        }

        // rumah_tangga.no_dokumen UNIQUE dan tabel ini satu baris per produk:
        // satu item memakai nomor dasar, multi-item memakai nomor dasar + "-1", "-2", dst.
        $noDokumen   = 'RT-' . date('Ymd') . '-' . nomor_acak();
        $isMultiItem = count($items) > 1;
        $docNumbers  = [];

        $this->db->begin_transaction();
        try {
            // Cek ulang stok dengan row lock (bisa berubah sejak validasi di atas), sebelum ada yang dipotong
            $sorted = $items;
            usort($sorted, fn($a, $b) => $a['product_id'] <=> $b['product_id']);
            foreach ($sorted as $it) {
                $pid = $it['product_id'];
                $stmtP = $this->db->prepare("SELECT stok_gudang_cash FROM produk WHERE id = ? FOR UPDATE");
                $stmtP->bind_param("i", $pid);
                $stmtP->execute();
                $pRow = $stmtP->get_result()->fetch_assoc();
                $stmtP->close();
                if (!$pRow) throw new DomainException("Baris {$it['line']}: produk tidak ditemukan. Muat ulang halaman lalu pilih lagi.");

                $stmtB = $this->db->prepare("SELECT id, qty_tersedia FROM stok_batches WHERE produk_id = ? AND sumber_stok = 'TUNAI' AND status = 'available' FOR UPDATE");
                $stmtB->bind_param("i", $pid);
                $stmtB->execute();
                $resB = $stmtB->get_result();
                $availBatch = 0;
                while ($rb = $resB->fetch_assoc()) $availBatch += (int)$rb['qty_tersedia'];
                $stmtB->close();

                $stmtL = $this->db->prepare("SELECT quantity FROM stok_lokasi WHERE location_id = 1 AND product_id = ? FOR UPDATE");
                $stmtL->bind_param("i", $pid);
                $stmtL->execute();
                $lRow = $stmtL->get_result()->fetch_assoc();
                $stmtL->close();

                $availCash = max(0, min($availBatch, (int)$pRow['stok_gudang_cash'], (int)($lRow['quantity'] ?? 0)));
                if ($it['quantity'] > $availCash) {
                    throw new DomainException("Baris {$it['line']}: {$names[$pid]} melebihi stok Gudang Reguler (diminta {$it['quantity']}, tersedia $availCash). Stok baru saja berubah, periksa lagi.");
                }
            }

            $totalAllQty = 0;
            $processedNames = [];
            $refTypeRT = self::REF_RT;
            $mutNote = "Pengeluaran Rumah Tangga ($keperluan) - PJ: $pj [$divisi]";

            foreach ($items as $lineIdx => $it) {
                $lineDocNumber = $isMultiItem ? $noDokumen . '-' . ($lineIdx + 1) : $noDokumen;
                $docNumbers[] = $lineDocNumber;
                $prodId = $it['product_id'];
                $qty    = $it['quantity'];
                $totalAllQty += $qty;

                // Batch TUNAI dengan kedaluwarsa terdekat dipotong lebih dulu
                $remaining = $qty;
                $batchRes = $this->doWrite("SELECT id, qty_tersedia FROM stok_batches WHERE produk_id = $prodId AND sumber_stok = 'TUNAI' AND status = 'available' ORDER BY tanggal_exp ASC, id ASC");
                while ($remaining > 0 && ($b = $batchRes->fetch_assoc())) {
                    $take = min($remaining, (int)$b['qty_tersedia']);
                    $newQty = (int)$b['qty_tersedia'] - $take;
                    $st = ($newQty <= 0) ? 'depleted' : 'available';
                    $this->doWrite("UPDATE stok_batches SET qty_tersedia = $newQty, status = '$st' WHERE id = " . (int)$b['id']);
                    $remaining -= $take;
                }
                if ($remaining > 0) {
                    throw new DomainException("Baris {$it['line']}: stok Gudang Reguler untuk {$names[$prodId]} kurang $remaining pcs.");
                }

                // Potong stok_lokasi Gudang Sentral (lokasi 1) dan kolom stok produk; cukupnya stok sudah dicek di atas
                $this->doWrite("UPDATE stok_lokasi SET quantity = quantity - $qty WHERE location_id = 1 AND product_id = $prodId");
                $this->doWrite("UPDATE produk SET stok_gudang = stok_gudang - $qty, stok_gudang_cash = stok_gudang_cash - $qty WHERE id = $prodId");

                $stmtRT = $this->db->prepare("INSERT INTO rumah_tangga (no_dokumen, tanggal, id_produk, kuantitas, keperluan, penanggung_jawab, divisi, stock_type, id_petugas) VALUES (?, ?, ?, ?, ?, ?, ?, 'cash', ?)");
                $stmtRT->bind_param("ssiisssi", $lineDocNumber, $tanggal, $prodId, $qty, $keperluan, $pj, $divisi, $idPetugas);
                if (!$stmtRT->execute() || $stmtRT->affected_rows !== 1) {
                    throw new RuntimeException("Baris $lineDocNumber gagal disimpan.");
                }
                $stmtRT->close();

                $processedNames[] = "{$names[$prodId]} ($qty pcs)";

                $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) VALUES (?, 1, NULL, ?, 'rumah_tangga', ?, ?, ?, ?, ?, 'cash')");
                $stmtMut->bind_param("iisssss", $prodId, $qty, $refTypeRT, $lineDocNumber, $mutNote, $createdBy, $tanggal);
                if (!$stmtMut->execute() || $stmtMut->affected_rows !== 1) {
                    throw new RuntimeException("Mutasi stok untuk $lineDocNumber gagal dicatat.");
                }
                $stmtMut->close();
            }

            $itemSummary = implode(', ', $processedNames);
            $this->logActivity('Rumah Tangga', 'CREATE', "Pengeluaran Konsumsi Rapat ($noDokumen): $itemSummary - PJ: $pj ($divisi)", null, [
                'dokumen' => $noDokumen,
                'nomor_baris' => $docNumbers,
                'keperluan' => $keperluan,
                'pj' => $pj,
                'divisi' => $divisi,
                'items' => $processedNames,
                'total_qty' => $totalAllQty,
                'stock_source' => 'Gudang Sentral (Stok Reguler)'
            ]);

            $this->db->commit();
            $nProduk = count($items);
            return [
                'status' => true,
                'message' => "Pengambilan $noDokumen tersimpan: $nProduk produk · " . number_format($totalAllQty, 0, ',', '.') . " pcs dari Gudang Reguler.",
                'doc_number' => $noDokumen,
                'doc_numbers' => $docNumbers
            ];
        } catch (Throwable $e) {
            $this->db->rollback();
            if ($e instanceof DomainException) {
                return $fail('Pengambilan tidak disimpan. ' . pesan_galat($e));
            }
            error_log('[RT] ' . get_class($e) . ': ' . $e->getMessage());
            return $fail('Terjadi kesalahan saat menyimpan. Tidak ada stok yang dipotong, silakan coba lagi.');
        }
    }
}

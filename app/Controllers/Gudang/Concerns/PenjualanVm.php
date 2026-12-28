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
 * Penjualan vending machine dari hitung sisa barang di mesin.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait PenjualanVm
{
    /** Data halaman Penjualan VM: VM aktif, produk yang ada stoknya, hitungan terakhir, dan dokumen di tanggal terpilih. */
    public function getVmSalesPageData(string $tanggal): array
    {
        $vms = [];
        $res = $this->db->query("SELECT id, code, name, payment_method FROM locations
                                 WHERE type = 'vm' AND COALESCE(status, 'active') = 'active' ORDER BY code");
        while ($res && $r = $res->fetch_assoc()) {
            $id = (int)$r['id'];
            $vms[$id] = [
                'id' => $id, 'code' => (string)$r['code'], 'name' => (string)$r['name'],
                'lane' => $r['payment_method'] === 'qris' ? 'qris' : 'tunai',
                'last' => null, 'counted_doc' => null, 'items' => [],
            ];
        }
        if (!$vms) return ['vms' => []];
        $ids = implode(',', array_keys($vms));

        $res = $this->db->query("SELECT sl.location_id, p.id, p.nama, p.harga, p.harga_tunai, p.harga_vm, sl.quantity
                                 FROM stok_lokasi sl JOIN produk p ON p.id = sl.product_id
                                 WHERE sl.location_id IN ($ids) AND sl.quantity > 0
                                 ORDER BY p.nama");
        while ($res && $r = $res->fetch_assoc()) {
            $vms[(int)$r['location_id']]['items'][] = [
                'product_id' => (int)$r['id'], 'nama' => (string)$r['nama'],
                'stok' => (int)$r['quantity'], 'harga' => produk_harga_vm($r),
            ];
        }

        $res = $this->db->query("SELECT location_id, MAX(tanggal_hitung) AS last_date FROM vm_sales
                                 WHERE status = 'aktif' AND location_id IN ($ids) GROUP BY location_id");
        while ($res && $r = $res->fetch_assoc()) {
            $vms[(int)$r['location_id']]['last'] = (string)$r['last_date'];
        }

        $stmt = $this->db->prepare("SELECT location_id, doc_no FROM vm_sales WHERE status = 'aktif' AND tanggal_hitung = ?");
        $stmt->bind_param('s', $tanggal);
        $stmt->execute();
        $r2 = $stmt->get_result();
        while ($r = $r2->fetch_assoc()) {
            if (isset($vms[(int)$r['location_id']])) $vms[(int)$r['location_id']]['counted_doc'] = (string)$r['doc_no'];
        }
        $stmt->close();

        return ['vms' => array_values($vms)];
    }

    /** Riwayat dokumen penjualan VM (filter periode memakai riwayat_periode). */
    public function getVmSalesHistory(array $f, int $limit): array
    {
        $where = '1=1';
        $types = '';
        $params = [];
        if ($f['active']) {
            $where = 'v.tanggal_hitung BETWEEN ? AND ?';
            $types = 'ss';
            $params = [$f['from'], $f['to']];
        }
        $stmt = $this->db->prepare("SELECT v.*, l.code AS loc_code, l.name AS loc_name
                                    FROM vm_sales v JOIN locations l ON l.id = v.location_id
                                    WHERE $where ORDER BY v.tanggal_hitung DESC, v.id DESC LIMIT $limit");
        if ($types !== '') $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (!$rows) return [];

        // Hanya dokumen aktif terakhir per VM yang boleh dibatalkan (hitungan sesudahnya memakai stok hasil dokumen ini)
        $latest = [];
        $res = $this->db->query("SELECT location_id, MAX(id) AS id FROM vm_sales v1
                                 WHERE status = 'aktif' AND tanggal_hitung = (SELECT MAX(tanggal_hitung) FROM vm_sales v2 WHERE v2.location_id = v1.location_id AND v2.status = 'aktif')
                                 GROUP BY location_id");
        while ($res && $r = $res->fetch_assoc()) $latest[(int)$r['id']] = true;

        $ids = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
        $items = [];
        $res = $this->db->query("SELECT i.*, p.nama FROM vm_sale_items i JOIN produk p ON p.id = i.product_id
                                 WHERE i.vm_sale_id IN ($ids) ORDER BY p.nama");
        while ($res && $r = $res->fetch_assoc()) $items[(int)$r['vm_sale_id']][] = $r;

        foreach ($rows as &$r) {
            $r['items'] = $items[(int)$r['id']] ?? [];
            $r['can_void'] = $r['status'] === 'aktif' && isset($latest[(int)$r['id']]);
        }
        unset($r);
        return $rows;
    }

    /**
     * Simpan satu batch penjualan VM. $post['tanggal'] = tanggal hitung, $post['payload'] = JSON:
     * [{location_id, received, items: [{product_id, sisa}]}]. Setiap VM wajib lengkap: semua produk yang
     * punya stok di VM itu harus diisi sisanya. Seluruh batch ditolak bila satu VM tidak valid.
     */
    public function handleVmSales(array $post): array
    {
        $tanggal = (string)($post['tanggal'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !checkdate((int)substr($tanggal, 5, 2), (int)substr($tanggal, 8, 2), (int)substr($tanggal, 0, 4))) {
            return ['status' => false, 'message' => 'Tanggal hitung tidak valid.'];
        }
        if ($tanggal > date('Y-m-d')) {
            return ['status' => false, 'message' => 'Tanggal hitung tidak boleh setelah hari ini.'];
        }
        if ($tanggal < date('Y-m-d', strtotime('-31 days'))) {
            return ['status' => false, 'message' => 'Tanggal hitung paling lama 31 hari ke belakang.'];
        }
        $payload = json_decode((string)($post['payload'] ?? ''), true);
        if (!is_array($payload) || !$payload) {
            return ['status' => false, 'message' => 'Belum ada VM yang diisi lengkap. Isi sisa semua produk di VM itu.'];
        }
        $catatan = mb_substr(trim((string)($post['catatan'] ?? '')), 0, 255);

        $actor     = $this->currentUserName();
        $batchNo   = 'PVMB-' . date('YmdHis');
        $countedAt = $tanggal . ' ' . date('H:i:s');
        $saved     = [];

        $this->db->begin_transaction();
        try {
            $seen = [];
            foreach ($payload as $vm) {
                $locId = (int)($vm['location_id'] ?? 0);
                if ($locId <= 0 || isset($seen[$locId])) throw new RuntimeException('Data VM tidak valid atau terkirim dua kali.');
                $seen[$locId] = true;

                $loc = $this->db->query("SELECT id, code, name, type, payment_method, COALESCE(status, 'active') AS status
                                         FROM locations WHERE id = $locId FOR UPDATE")->fetch_assoc();
                if (!$loc || $loc['type'] !== 'vm' || $loc['status'] !== 'active') {
                    throw new RuntimeException('Lokasi #' . $locId . ' bukan VM aktif.');
                }
                $code = (string)$loc['code'];

                $stmt = $this->db->prepare("SELECT doc_no FROM vm_sales WHERE location_id = ? AND tanggal_hitung = ? AND status = 'aktif' LIMIT 1");
                $stmt->bind_param('is', $locId, $tanggal);
                $stmt->execute();
                $dup = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($dup) throw new RuntimeException("$code sudah dihitung pada tanggal ini ({$dup['doc_no']}). Batalkan dokumen itu dulu bila ingin mengisi ulang.");

                $last = $this->db->query("SELECT MAX(tanggal_hitung) AS d FROM vm_sales WHERE location_id = $locId AND status = 'aktif'")->fetch_assoc()['d'] ?? null;
                if ($last && $tanggal < $last) {
                    throw new RuntimeException("$code sudah punya hitungan pada " . tanggal_id('j M Y', strtotime($last)) . '. Tanggal hitung tidak boleh lebih awal dari hitungan terakhir.');
                }


                // Stok tercatat dikunci; semua produk yang ada stoknya wajib diisi sisanya
                $stock = [];
                $res = $this->db->query("SELECT sl.product_id, sl.quantity, p.nama, p.harga, p.harga_tunai, p.harga_vm
                                         FROM stok_lokasi sl JOIN produk p ON p.id = sl.product_id
                                         WHERE sl.location_id = $locId AND sl.quantity > 0 FOR UPDATE");
                while ($r = $res->fetch_assoc()) $stock[(int)$r['product_id']] = $r;
                if (!$stock) throw new RuntimeException("$code tidak punya stok tercatat, jadi tidak ada yang bisa dihitung.");

                $input = [];
                foreach ((array)($vm['items'] ?? []) as $it) {
                    $pid = (int)($it['product_id'] ?? 0);
                    if (!isset($stock[$pid])) throw new RuntimeException("Produk #$pid tidak ada di stok $code. Muat ulang halaman.");
                    if (!isset($it['sisa']) || !is_numeric($it['sisa']) || (int)$it['sisa'] != $it['sisa']) {
                        throw new RuntimeException("Sisa {$stock[$pid]['nama']} di $code harus angka bulat.");
                    }
                    $input[$pid] = (int)$it['sisa'];
                }
                $lines = [];
                $totalQty = 0;
                $expected = 0.0;
                foreach ($stock as $pid => $s) {
                    if (!array_key_exists($pid, $input)) throw new RuntimeException("Sisa {$s['nama']} di $code belum diisi.");
                    $sisa = $input[$pid];
                    $tercatat = (int)$s['quantity'];
                    if ($sisa < 0 || $sisa > $tercatat) {
                        throw new RuntimeException("Sisa {$s['nama']} di $code ($sisa) lebih dari stok tercatat ($tercatat). Periksa hitungan, atau catat refill/DO yang belum masuk.");
                    }
                    $harga = produk_harga_vm($s);
                    $terjual = $tercatat - $sisa;
                    if ($terjual > 0 && $harga <= 0) throw new RuntimeException("Harga {$s['nama']} belum diatur di Master produk.");
                    $sub = round($terjual * $harga, 2);
                    $lines[] = compact('pid', 'tercatat', 'sisa', 'terjual', 'harga', 'sub');
                    $totalQty += $terjual;
                    $expected += $sub;
                }

                $docBase = 'PVM-' . str_replace('-', '', $tanggal) . '-' . $code;
                $docNo = $docBase;
                for ($n = 2; $this->db->query("SELECT 1 FROM vm_sales WHERE doc_no = '" . $this->db->real_escape_string($docNo) . "'")->num_rows > 0; $n++) {
                    $docNo = $docBase . '-' . $n;
                }
                $lane = $loc['payment_method'] === 'qris' ? 'qris' : 'tunai';
                // Uang tidak dihitung terpisah: penerimaan dianggap sama dengan omzet hasil hitung sisa
                $received = round($expected, 2);
                $selisih  = 0.0;

                $stmt = $this->db->prepare("INSERT INTO vm_sales (doc_no, batch_no, location_id, tanggal_hitung, counted_at, period_from, payment_method,
                                            total_qty, expected, received, selisih, status, catatan, created_by)
                                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif', ?, ?)");
                $stmt->bind_param('ssissssidddss', $docNo, $batchNo, $locId, $tanggal, $countedAt, $last, $lane, $totalQty, $expected, $received, $selisih, $catatan, $actor);
                $stmt->execute();
                $saleId = (int)$this->db->insert_id;
                $stmt->close();

                $stItem = $this->db->prepare("INSERT INTO vm_sale_items (vm_sale_id, product_id, stok_tercatat, sisa, terjual, harga, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stSale = $this->db->prepare("INSERT INTO penjualan (invoice_no, location_id, product_id, qty, harga_satuan, total_harga, payment_method, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stMut  = $this->db->prepare("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type)
                                              VALUES (?, ?, NULL, ?, 'sale', ?, ?, ?, ?, ?, ?)");
                $refType = self::REF_VM_SALE;
                $stockType = $lane === 'qris' ? 'qris' : 'cash';
                foreach ($lines as $l) {
                    $stItem->bind_param('iiiiidd', $saleId, $l['pid'], $l['tercatat'], $l['sisa'], $l['terjual'], $l['harga'], $l['sub']);
                    $stItem->execute();
                    if ($l['terjual'] <= 0) continue;
                    $harga = (float)$l['harga'];
                    $stSale->bind_param('siiiddss', $docNo, $locId, $l['pid'], $l['terjual'], $harga, $l['sub'], $lane, $countedAt);
                    $stSale->execute();
                    $this->db->query("UPDATE stok_lokasi SET quantity = quantity - {$l['terjual']}, updated_at = NOW() WHERE location_id = $locId AND product_id = {$l['pid']}");
                    $note = "Penjualan VM $docNo di $code (hitung sisa {$l['sisa']} dari {$l['tercatat']})";
                    $stMut->bind_param('iiissssss', $l['pid'], $locId, $l['terjual'], $refType, $docNo, $note, $actor, $tanggal, $stockType);
                    $stMut->execute();
                }
                $stItem->close(); $stSale->close(); $stMut->close();

                $saved[] = ['doc' => $docNo, 'code' => $code, 'qty' => $totalQty, 'omzet' => $expected, 'selisih' => $selisih];
            }

            $this->logActivity('Penjualan VM', 'CREATE', "Penjualan VM $batchNo tanggal $tanggal: " . implode(', ', array_map(fn($s) => "{$s['code']} {$s['qty']} pcs", $saved)), null, [
                'batch_no' => $batchNo, 'tanggal_hitung' => $tanggal, 'dokumen' => $saved,
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Penjualan VM tidak disimpan: ' . pesan_galat($e)];
        }

        $qty = array_sum(array_column($saved, 'qty'));
        $om  = array_sum(array_column($saved, 'omzet'));
        return ['status' => true, 'message' => 'Penjualan ' . count($saved) . ' VM tersimpan: ' . number_format($qty, 0, ',', '.') . ' pcs, Rp ' . number_format($om, 0, ',', '.') . '.',
                'tanggal' => $tanggal, 'actor' => $actor, 'saved' => $saved];
    }

    /** Batalkan dokumen penjualan VM: stok VM dikembalikan, baris penjualan dan mutasinya dihapus, dokumen ditandai batal. */
    public function handleVoidVmSale(array $post): array
    {
        $id = (int)($post['id'] ?? 0);
        $alasan = mb_substr(trim((string)($post['alasan'] ?? '')), 0, 255);
        if (mb_strlen($alasan) < 5) return ['status' => false, 'message' => 'Tulis alasan pembatalan (minimal 5 huruf).'];

        $this->db->begin_transaction();
        try {
            $doc = $this->db->query("SELECT v.*, l.code FROM vm_sales v JOIN locations l ON l.id = v.location_id WHERE v.id = $id FOR UPDATE")->fetch_assoc();
            if (!$doc) throw new RuntimeException('Dokumen tidak ditemukan.');
            if ($doc['status'] !== 'aktif') throw new RuntimeException("Dokumen {$doc['doc_no']} sudah dibatalkan.");
            $locId = (int)$doc['location_id'];
            $later = $this->db->query("SELECT doc_no FROM vm_sales WHERE location_id = $locId AND status = 'aktif' AND id <> $id
                                       AND (tanggal_hitung > '{$doc['tanggal_hitung']}' OR (tanggal_hitung = '{$doc['tanggal_hitung']}' AND id > $id)) LIMIT 1")->fetch_assoc();
            if ($later) throw new RuntimeException("{$doc['code']} sudah punya hitungan sesudahnya ({$later['doc_no']}). Batalkan yang terbaru dulu.");

            $items = $this->db->query("SELECT product_id, terjual FROM vm_sale_items WHERE vm_sale_id = $id AND terjual > 0")->fetch_all(MYSQLI_ASSOC);
            foreach ($items as $it) {
                $pid = (int)$it['product_id']; $q = (int)$it['terjual'];
                $this->db->query("INSERT INTO stok_lokasi (product_id, location_id, quantity) VALUES ($pid, $locId, $q)
                                  ON DUPLICATE KEY UPDATE quantity = quantity + $q, updated_at = NOW()");
            }
            $docNo = (string)$doc['doc_no'];
            $stmt = $this->db->prepare("DELETE FROM penjualan WHERE invoice_no = ? AND location_id = ?");
            $stmt->bind_param('si', $docNo, $locId);
            $stmt->execute();
            $stmt->close();
            $refType = self::REF_VM_SALE;
            $stmt = $this->db->prepare("DELETE FROM stock_mutations WHERE reference_type = ? AND reference_id = ?");
            $stmt->bind_param('ss', $refType, $docNo);
            $stmt->execute();
            $stmt->close();
            $actor = $this->currentUserName();
            $stmt = $this->db->prepare("UPDATE vm_sales SET status = 'batal', voided_by = ?, voided_at = NOW(), void_reason = ? WHERE id = ?");
            $stmt->bind_param('ssi', $actor, $alasan, $id);
            $stmt->execute();
            $stmt->close();

            $this->logActivity('Penjualan VM', 'DELETE', "Pembatalan penjualan VM $docNo ({$doc['code']}): $alasan", $doc, null);
            $this->db->commit();
            return ['status' => true, 'message' => "Dokumen $docNo dibatalkan. Stok {$doc['code']} dikembalikan seperti sebelum hitungan.",
                    'doc_no' => $docNo, 'code' => $doc['code'], 'qty' => (int)$doc['total_qty'], 'omzet' => (float)$doc['expected'], 'alasan' => $alasan, 'actor' => $actor];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => 'Gagal membatalkan: ' . pesan_galat($e)];
        }
    }
}

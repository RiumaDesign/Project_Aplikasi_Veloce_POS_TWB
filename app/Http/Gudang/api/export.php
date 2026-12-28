<?php
/**
 * Ekspor Excel (.xls) untuk laporan Gudang.
 */

// 16. Export Excel Generic (.xls)
if ($action === 'export_excel') {
    $type = $_GET['type'] ?? 'mutasi';
    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=Laporan_Logistik_{$type}_" . date('Ymd_His') . ".xls");
    header("Pragma: no-cache");
    header("Expires: 0");

    if ($type === 'mutasi') {
        // Ikut filter Buku mutasi yang aktif (mut_periode/mut_dari/mut_sampai, mut_jenis, mut_prod; tautan lama m_*).
        // Tanpa batas baris. Kolom Saldo hanya bila satu produk dipilih (metode: GudangController::getBukuMutasi).
        require_once APP_PATH . '/Helpers/riwayat_filter.php';
        $bmP = buku_mutasi_params();
        $bm = $gudangCtrl->getBukuMutasi([
            'from' => $bmP['f']['from'], 'to' => $bmP['f']['to'], 'jenis' => $bmP['jenis'],
            'product_id' => $bmP['product_id'], 'limit' => 0,
        ]);
        // Teks yang diawali = + - @ diberi tanda kutip agar tidak dibaca sebagai rumus oleh Excel
        $xlsCell = static function ($v): string {
            $v = str_replace(["\t", "\r", "\n"], ' ', (string)$v);
            return ($v !== '' && !is_numeric($v) && strpbrk($v[0], '=+-@') !== false) ? "'" . $v : $v;
        };
        $jenisLabel = ['inbound' => 'Masuk', 'transfer_do' => 'DO keluar', 'rumah_tangga' => 'Rumah tangga', 'return' => 'Retur', 'adjustment' => 'Opname/koreksi', 'sale' => 'Penjualan'];
        $hasSaldo = $bm['product'] !== null;
        echo "Tanggal\tJam\tNo. Referensi\tProduk\tJenis\tDari\tKe\tJalur\tMasuk\tKeluar" . ($hasSaldo ? "\tSaldo Gudang Sentral" : '') . "\tPetugas\tCatatan\n";
        $rows = $hasSaldo ? array_reverse($bm['rows']) : $bm['rows'];
        if ($hasSaldo) {
            echo "\t\t\t" . $xlsCell($bm['product']['nama']) . "\tSaldo awal\t\t\t\t\t\t" . (int)$bm['opening'] . "\t\t\n";
        }
        foreach ($rows as $r) {
            $in = \App\Controllers\GudangController::mutasiArah($r) === 'in';
            $dari = $r['mutation_type'] === 'inbound' ? ($r['nama_vendor'] ?: 'Vendor') : ($r['nama_asal'] ?: '');
            $ke = $r['mutation_type'] === 'rumah_tangga' ? 'Rumah tangga' : ($r['nama_tujuan'] ?: '');
            if ($r['mutation_type'] === 'return') $ke = 'Karantina Gudang Sentral';
            $jam = !empty($r['entry_time']) ? substr((string)$r['entry_time'], 0, 5) : date('H:i', (int)strtotime((string)$r['created_at']));
            $cols = [
                date('d/m/Y', (int)strtotime((string)$r['tgl'])), $jam, $r['reference_id'] ?? '', $r['nama_produk'],
                $jenisLabel[$r['mutation_type']] ?? $r['mutation_type'], $dari, $ke,
                $r['stock_type'] === 'qris' ? 'QRIS' : ($r['stock_type'] === 'cash' ? 'Reguler' : ''),
                $in ? (int)$r['quantity'] : '', $in ? '' : (int)$r['quantity'],
            ];
            if ($hasSaldo) $cols[] = (int)$r['saldo'];
            $cols[] = $r['created_by'] ?? '';
            $cols[] = $r['notes'] ?? '';
            echo implode("\t", array_map($xlsCell, $cols)) . "\n";
        }
    } elseif ($type === 'retur') {
        echo "No. Retur\tTanggal\tTitik Asal\tProduk\tTanggal Expired\tKuantitas\tTipe\tAlasan Kerusakan\n";
        $res = $db->query("SELECT r.*, l.name as outlet_name, p.nama as nama_produk,
                                   COALESCE((SELECT MIN(sb.tanggal_exp)
                                             FROM stok_batches sb
                                             WHERE sb.produk_id = r.product_id
                                               AND sb.status = 'available'
                                               AND sb.qty_tersedia > 0
                                             ORDER BY sb.tanggal_exp ASC, sb.id ASC
                                             LIMIT 1), '-') AS expired_date
                                FROM returns r
                                JOIN locations l ON l.id = r.source_location_id
                                JOIN produk p ON p.id = r.product_id
                                " . (function () use ($db) {
                                // Ikut filter tanggal di tabel riwayat retur (?ret_periode=...), bila ada
                                require_once APP_PATH . '/Helpers/riwayat_filter.php';
                                $f = riwayat_periode('ret');
                                return $f['active']
                                    ? "WHERE r.return_date BETWEEN '" . $db->real_escape_string($f['from']) . "' AND '" . $db->real_escape_string($f['to']) . "'"
                                    : '';
                            })() . "
                                ORDER BY r.return_date DESC, r.id DESC");
        while ($r = $res->fetch_assoc()) {
            echo "{$r['return_number']}\t{$r['return_date']}\t{$r['outlet_name']}\t{$r['nama_produk']}\t{$r['expired_date']}\t{$r['qty']}\t{$r['return_type']}\t{$r['reason']}\n";
        }
    } elseif ($type === 'opname') {
        echo "No. Opname\tTanggal\tLokasi\tAuditor\tProduk\tSistem Reguler\tFisik Reguler\tSelisih Reguler\tSistem QRIS\tFisik QRIS\tSelisih QRIS\tTotal Selisih\tKeterangan\n";
        $res = $db->query("SELECT so.opname_number, so.opname_date, l.name as loc_name, so.auditor_name, 
                                      p.nama as nama_produk, 
                                      soi.system_qty_cash, soi.physical_qty_cash, soi.difference_qty_cash,
                                      soi.system_qty_qris, soi.physical_qty_qris, soi.difference_qty_qris,
                                      soi.difference_qty, soi.reason
                               FROM stock_opname so 
                               JOIN locations l ON l.id = so.location_id 
                               LEFT JOIN stock_opname_items soi ON soi.opname_id = so.id
                               LEFT JOIN produk p ON p.id = soi.product_id
                               ORDER BY so.id DESC, soi.id ASC");
        while ($r = $res->fetch_assoc()) {
            echo "{$r['opname_number']}\t{$r['opname_date']}\t{$r['loc_name']}\t{$r['auditor_name']}\t{$r['nama_produk']}\t{$r['system_qty_cash']}\t{$r['physical_qty_cash']}\t{$r['difference_qty_cash']}\t{$r['system_qty_qris']}\t{$r['physical_qty_qris']}\t{$r['difference_qty_qris']}\t{$r['difference_qty']}\t{$r['reason']}\n";
        }
    }

    // Audit Trail EXPORT
    $gudangCtrl->logActivity('Export', 'EXPORT', "Ekspor Dokumen Laporan Logistik ($type)", null, [
        'type' => $type,
        'filename' => "Laporan_Logistik_{$type}_" . date('Ymd_His') . ".xls"
    ]);
    exit;
}

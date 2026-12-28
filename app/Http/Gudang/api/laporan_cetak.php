<?php
/**
 * Endpoint JSON yang menyusun laporan siap cetak (stok, mutasi, matriks, retur, opname, audit).
 */

// 15B. AJAX: Ambil Data & Render Laporan Lengkap untuk Cetak PDF
if ($action === 'ajax_get_laporan_data') {
    header('Content-Type: application/json; charset=utf-8');
    
    // Semua filter divalidasi ketat karena sebagian dipakai langsung di klausa WHERE.
    $validDate = static function ($value, string $default): string {
        $value = (string)$value;
        $dt = DateTime::createFromFormat('!Y-m-d', $value);
        return ($dt && $dt->format('Y-m-d') === $value) ? $value : $default;
    };
    $validTime = static function ($value, string $default): string {
        $value = (string)$value;
        if (preg_match('/^(\d{2}):(\d{2})$/', $value, $m) && (int)$m[1] <= 23 && (int)$m[2] <= 59) {
            return $value;
        }
        return $default;
    };

    $jenisLaporan = in_array($_GET['jenis_laporan'] ?? '', ['matriks_stok', 'posisi_stok', 'mutasi_stok', 'audit_trail'], true) ? $_GET['jenis_laporan'] : 'matriks_stok';
    $tglMulai     = $validDate($_GET['tgl_mulai'] ?? '', date('Y-m-d'));
    $tglSelesai   = $validDate($_GET['tgl_selesai'] ?? '', date('Y-m-d'));
    $jamMulai     = $validTime($_GET['jam_mulai'] ?? '', '00:00');
    $jamSelesai   = $validTime($_GET['jam_selesai'] ?? '', '23:59');
    $isAllHours   = isset($_GET['all_hours']) && ($_GET['all_hours'] === '1' || $_GET['all_hours'] === 'true');
    if ($isAllHours) {
        $jamMulai = '00:00';
        $jamSelesai = '23:59';
    }
    $rawLokasi    = (string)($_GET['lokasi_id'] ?? 'all');
    $lokasiId     = in_array($rawLokasi, ['all', 'outlets', 'vms'], true) ? $rawLokasi : (ctype_digit($rawLokasi) ? $rawLokasi : 'all');
    $rawVendor    = (string)($_GET['vendor_id'] ?? 'all');
    $vendorId     = ctype_digit($rawVendor) ? $rawVendor : 'all';
    $productId    = (int)($_GET['product_id'] ?? 0);
    $stockType    = strtolower((string)($_GET['stock_type'] ?? 'all'));
    if ($stockType === 'tunai') $stockType = 'cash';
    if (!in_array($stockType, ['all', 'cash', 'qris'], true)) $stockType = 'all';
    $petugas      = (string)($_GET['petugas'] ?? 'all');
    $statusTrx    = in_array($_GET['status_transaksi'] ?? '', ['all', 'completed', 'pending', 'cancelled'], true) ? $_GET['status_transaksi'] : 'all';
    $docFormat    = in_array($_GET['format_dokumen'] ?? '', ['landscape', 'portrait'], true) ? $_GET['format_dokumen'] : ($jenisLaporan === 'matriks_stok' ? 'landscape' : 'portrait');

    // Resolusi teks metadata
    $vendorName = 'Semua Vendor Resmi';
    if ($vendorId !== 'all') {
        $vRow = $db->query("SELECT nama_vendor FROM vendors WHERE id = " . (int)$vendorId)->fetch_assoc();
        if ($vRow) $vendorName = $vRow['nama_vendor'];
    }

    $productName = 'Semua SKU Minuman';
    if ($productId > 0) {
        $pRow = $db->query("SELECT nama FROM produk WHERE id = $productId")->fetch_assoc();
        if ($pRow) $productName = $pRow['nama'];
    }

    $locCountRow = $db->query("SELECT SUM(type = 'outlet') AS outlet_count, SUM(type = 'vm') AS vm_count FROM locations WHERE status = 'active'")->fetch_assoc();
    $outletCount = (int)($locCountRow['outlet_count'] ?? 0);
    $vmCount     = (int)($locCountRow['vm_count'] ?? 0);

    $lokasiName = "Seluruh Titik Kawasan (Gudang, $outletCount Outlet & $vmCount VM)";
    if ($lokasiId === '1') {
        $lokasiName = 'Gudang Sentral Borobudur [WH-CENTRAL]';
    } elseif ($lokasiId === 'outlets') {
        $lokasiName = "Seluruh Outlet Kasir ($outletCount Outlet Kawasan)";
    } elseif ($lokasiId === 'vms') {
        $lokasiName = "Seluruh Vending Machine ($vmCount VM)";
    } elseif ($lokasiId !== 'all') {
        $lRow = $db->query("SELECT name, code FROM locations WHERE id = " . (int)$lokasiId)->fetch_assoc();
        if ($lRow) $lokasiName = "[{$lRow['code']}] {$lRow['name']}";
    }

    // Metadata ditampilkan lewat innerText di assets/js/gudang/laporan.js, jadi nama tidak di-escape HTML di sini.
    $petugasName = 'Semua Petugas & Log Sistem';
    if ($petugas !== 'all') {
        $petStmt = $db->prepare("SELECT nama FROM users WHERE username = ? OR nama = ? LIMIT 1");
        $petStmt->bind_param('ss', $petugas, $petugas);
        $petStmt->execute();
        $uRow = $petStmt->get_result()->fetch_assoc();
        $petStmt->close();
        $petugasName = $uRow ? $uRow['nama'] : $petugas;
    }

    $jenisStokText = 'Semua Gudang (Reguler & QRIS)';
    if ($stockType === 'TUNAI' || $stockType === 'cash') $jenisStokText = 'Khusus Gudang Reguler (Outlet Kasir)';
    if ($stockType === 'QRIS' || $stockType === 'qris') $jenisStokText = 'Khusus Gudang QRIS (Mesin VM)';

    $statusTrxText = 'Semua Status';
    if ($statusTrx === 'completed') $statusTrxText = 'Selesai / Terverifikasi';
    if ($statusTrx === 'pending') $statusTrxText = 'Tertunda / Dalam Proses';
    if ($statusTrx === 'cancelled') $statusTrxText = 'Dibatalkan / Retur';

    $metadata = [
        'doc_no'        => 'LAP-' . strtoupper(substr(str_replace('_', '', $jenisLaporan), 0, 4)) . '-' . date('ymd-His'),
        'tanggal_cetak' => tanggal_id('d M Y H:i') . ' WIB',
        'periode'       => date('d/m/Y', strtotime($tglMulai)) . ' s/d ' . date('d/m/Y', strtotime($tglSelesai)),
        'jam'           => ($isAllHours || ($jamMulai === '00:00' && $jamSelesai === '23:59')) ? '24 Jam Operasional' : "$jamMulai - $jamSelesai WIB",
        'lokasi'        => $lokasiName,
        'vendor'        => $vendorName,
        'produk'        => $productName,
        'jenis_stok'    => $jenisStokText,
        'petugas'       => $petugasName,
        'status_trx'    => $statusTrxText,
        'format'        => $docFormat
    ];

    // Generate Table Content HTML
    $html = '';
    $docTitle = 'LAPORAN DISTRIBUSI LOGISTIK';

    if ($jenisLaporan === 'matriks_stok') {
        $docTitle = 'MATRIKS SEBARAN STOK SILANG (CROSS-LOCATION HEATMAP MATRIX)';
        $mFilters = [
            'vendor_id'         => $vendorId,
            'product_id'        => $productId,
            'location_id'       => $lokasiId,
            'stock_type'        => $stockType,
            'include_warehouse' => ($lokasiId === 'all' || $lokasiId === '1')
        ];
        $mData = $gudangCtrl->getLaporanMatriksStok($mFilters);
        $locations = $mData['locations'];
        $matrix    = $mData['matrix'];
        $locTotals = $mData['loc_totals'];

        $html .= '<div style="margin-bottom:12px; font-size:11px; color:#444;">';
        $html .= 'Memetakan posisi persediaan seluruh SKU minuman aktif terhadap ' . count($locations) . ' titik lokasi distribusi terpilih.';
        $html .= '</div>';

        $html .= '<table class="print-table" style="width:100%; border-collapse:collapse; font-size:10.5px; border:1px solid #111;">';
        $html .= '<thead><tr style="background:#f1f5f9; color:#000; font-weight:700;">';
        $html .= '<th style="border:1px solid #111; padding:6px 4px; width:30px; text-align:center;">No</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 8px; text-align:left; min-width:160px;">Produk</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:80px; text-align:left;">Vendor</th>';

        foreach ($locations as $l) {
            $isWh = ((int)$l['id'] === 1);
            $bgHdr = $isWh ? '#e0f2fe' : '#f8fafc';
            $html .= '<th style="border:1px solid #111; padding:6px 4px; text-align:center; font-size:9.5px; background:' . $bgHdr . ';">';
            $html .= htmlspecialchars($l['code']);
            $html .= '</th>';
        }
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:65px; text-align:right; background:#f1f5f9;">Total titik</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:65px; text-align:right; background:#e2e8f0; font-weight:800;">Total</th>';
        $html .= '</tr></thead><tbody>';

        if (empty($matrix)) {
            $html .= '<tr><td colspan="' . (count($locations) + 5) . '" style="border:1px solid #111; padding:16px; text-align:center; color:#666;">Tidak ada produk yang sesuai dengan filter yang dipilih.</td></tr>';
        } else {
            $no = 1;
            foreach ($matrix as $pId => $mItem) {
                $html .= '<tr style="background:#fff;">';
                $html .= '<td style="border:1px solid #111; padding:5px 4px; text-align:center;">' . $no++ . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 8px; font-weight:700;">' . htmlspecialchars($mItem['nama']) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; font-size:9px; color:#333;">' . htmlspecialchars($mItem['kode_vendor'] ?: $mItem['vendor']) . '</td>';

                foreach ($locations as $l) {
                    $qty = $mItem['stocks'][$l['id']] ?? 0;
                    $cellBg = '#ffffff';
                    $cellColor = '#000000';
                    if ($qty == 0) {
                        $cellBg = '#ffe4e6';
                        $cellColor = '#be123c';
                    } elseif ($qty <= 3) {
                        $cellBg = '#fecdd3';
                        $cellColor = '#9f1239';
                    } elseif ($qty <= 10) {
                        $cellBg = '#fef3c7';
                        $cellColor = '#b45309';
                    } else {
                        $cellBg = '#dcfce7';
                        $cellColor = '#15803d';
                    }

                    $html .= '<td style="border:1px solid #111; padding:5px 3px; text-align:center; font-weight:700; font-family:monospace; background:' . $cellBg . '; color:' . $cellColor . ';">';
                    $html .= $qty;
                    $html .= '</td>';
                }

                $html .= '<td style="border:1px solid #111; padding:5px 6px; text-align:right; font-weight:700; font-family:monospace; background:#fafafa;">' . number_format($mItem['total_titik']) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; text-align:right; font-weight:800; font-family:monospace; background:#f1f5f9;">' . number_format($mItem['total_semua']) . '</td>';
                $html .= '</tr>';
            }

            // Row Total Bawah
            $html .= '<tr style="background:#e2e8f0; font-weight:800; border-top:2px solid #111;">';
            $html .= '<td colspan="3" style="border:1px solid #111; padding:6px 8px; text-align:center; text-transform:uppercase;">TOTAL PER TITIK LOKASI</td>';
            foreach ($locations as $l) {
                $totL = $locTotals[$l['id']] ?? 0;
                $html .= '<td style="border:1px solid #111; padding:6px 3px; text-align:center; font-family:monospace;">' . number_format($totL) . '</td>';
            }
            $html .= '<td style="border:1px solid #111; padding:6px 6px; text-align:right; font-family:monospace;">' . number_format($mData['grand_total_titik']) . '</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 6px; text-align:right; font-family:monospace; background:#cbd5e1;">' . number_format($mData['grand_total_semua']) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';

        // Legend Cetak
        $html .= '<div style="display:flex; gap:16px; align-items:center; margin-top:10px; font-size:10px; color:#333;">';
        $html .= '<span style="font-weight:700;">Indikator Status:</span>';
        $html .= '<span style="display:inline-flex; align-items:center; gap:4px;"><span style="width:12px; height:12px; background:#ffe4e6; border:1px solid #be123c; display:inline-block;"></span> Kosong (0 pcs)</span>';
        $html .= '<span style="display:inline-flex; align-items:center; gap:4px;"><span style="width:12px; height:12px; background:#fecdd3; border:1px solid #9f1239; display:inline-block;"></span> Kritis (1-3 pcs)</span>';
        $html .= '<span style="display:inline-flex; align-items:center; gap:4px;"><span style="width:12px; height:12px; background:#fef3c7; border:1px solid #b45309; display:inline-block;"></span> Menipis (4-10 pcs)</span>';
        $html .= '<span style="display:inline-flex; align-items:center; gap:4px;"><span style="width:12px; height:12px; background:#dcfce7; border:1px solid #15803d; display:inline-block;"></span> Aman (>10 pcs)</span>';
        $html .= '</div>';
    } elseif ($jenisLaporan === 'posisi_stok') {
        $docTitle = 'LAPORAN POSISI & REKAPITULASI STOK KAWASAN';
        $mFilters = [
            'vendor_id'         => $vendorId,
            'product_id'        => $productId,
            'location_id'       => 'all',
            'stock_type'        => $stockType,
            'include_warehouse' => true
        ];
        $mData = $gudangCtrl->getLaporanMatriksStok($mFilters);
        $matrix = $mData['matrix'];

        $html .= '<table class="print-table" style="width:100%; border-collapse:collapse; font-size:11px; border:1px solid #111;">';
        $html .= '<thead><tr style="background:#f1f5f9; font-weight:700;">';
        $html .= '<th style="border:1px solid #111; padding:7px 5px; width:35px; text-align:center;">No</th>';
        $html .= '<th style="border:1px solid #111; padding:7px 8px; text-align:left;">Produk</th>';
        $html .= '<th style="border:1px solid #111; padding:7px 8px; width:130px; text-align:left;">Vendor</th>';
        $html .= '<th style="border:1px solid #111; padding:7px 8px; width:100px; text-align:right;">Gudang Sentral</th>';
        $html .= '<th style="border:1px solid #111; padding:7px 8px; width:95px; text-align:right;">Stok outlet</th>';
        $html .= '<th style="border:1px solid #111; padding:7px 8px; width:95px; text-align:right;">Stok VM</th>';
        $html .= '<th style="border:1px solid #111; padding:7px 8px; width:105px; text-align:right; font-weight:800; background:#e2e8f0;">Total</th>';
        $html .= '<th style="border:1px solid #111; padding:7px 8px; width:95px; text-align:center;">Status</th>';
        $html .= '</tr></thead><tbody>';

        $no = 1;
        $totGudang = 0; $totOutlet = 0; $totVM = 0; $totSemua = 0;

        foreach ($matrix as $pId => $m) {
            $outletStock = 0;
            $vmStock = 0;
            foreach ($mData['locations'] as $l) {
                $qty = $m['stocks'][$l['id']] ?? 0;
                if ($l['type'] === 'outlet') $outletStock += $qty;
                if ($l['type'] === 'vm') $vmStock += $qty;
            }
            $whStock = $m['wh_stock'];
            $totalRow = $whStock + $outletStock + $vmStock;

            $totGudang += $whStock;
            $totOutlet += $outletStock;
            $totVM     += $vmStock;
            $totSemua  += $totalRow;

            $statusLabel = 'Aman';
            $statusColor = '#15803d';
            if ($totalRow == 0) { $statusLabel = 'Habis'; $statusColor = '#be123c'; }
            elseif ($totalRow <= 20) { $statusLabel = 'Kritis'; $statusColor = '#b91c1c'; }
            elseif ($totalRow <= 60) { $statusLabel = 'Menipis'; $statusColor = '#b45309'; }

            $html .= '<tr style="background:#fff;">';
            $html .= '<td style="border:1px solid #111; padding:6px 4px; text-align:center;">' . $no++ . '</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 8px; font-weight:700;">' . htmlspecialchars($m['nama']) . '</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 8px; font-size:10px;">' . htmlspecialchars($m['vendor']) . '</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 8px; text-align:right; font-family:monospace; font-weight:700;">' . number_format($whStock) . ' pcs</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 8px; text-align:right; font-family:monospace;">' . number_format($outletStock) . ' pcs</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 8px; text-align:right; font-family:monospace;">' . number_format($vmStock) . ' pcs</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 8px; text-align:right; font-family:monospace; font-weight:800; background:#f8fafc;">' . number_format($totalRow) . ' pcs</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 8px; text-align:center; font-weight:700; color:' . $statusColor . ';">' . $statusLabel . '</td>';
            $html .= '</tr>';
        }

        $html .= '<tr style="background:#e2e8f0; font-weight:800; border-top:2px solid #111;">';
        $html .= '<td colspan="3" style="border:1px solid #111; padding:7px 8px; text-align:center;">TOTAL KESELURUHAN</td>';
        $html .= '<td style="border:1px solid #111; padding:7px 8px; text-align:right; font-family:monospace;">' . number_format($totGudang) . ' pcs</td>';
        $html .= '<td style="border:1px solid #111; padding:7px 8px; text-align:right; font-family:monospace;">' . number_format($totOutlet) . ' pcs</td>';
        $html .= '<td style="border:1px solid #111; padding:7px 8px; text-align:right; font-family:monospace;">' . number_format($totVM) . ' pcs</td>';
        $html .= '<td style="border:1px solid #111; padding:7px 8px; text-align:right; font-family:monospace; background:#cbd5e1;">' . number_format($totSemua) . ' pcs</td>';
        $html .= '<td style="border:1px solid #111; padding:7px 8px; text-align:center;">TERDATA</td>';
        $html .= '</tr>';
        $html .= '</tbody></table>';
    } elseif ($jenisLaporan === 'mutasi_stok') {
        $docTitle = 'BUKU BESAR MUTASI STOK FISIK LOGISTIK';
        $mWhere = ["1=1"];
        $mWhere[] = "DATE(sm.mutation_date) BETWEEN '$tglMulai' AND '$tglSelesai'";
        if (!$isAllHours && $jamMulai && $jamSelesai) {
            $mWhere[] = "TIME(sm.created_at) BETWEEN '$jamMulai:00' AND '$jamSelesai:59'";
        }
        if ($productId > 0) $mWhere[] = "sm.product_id = $productId";
        if ($vendorId !== 'all') $mWhere[] = "sm.vendor_id = " . (int)$vendorId;
        if ($stockType !== 'all') {
            // $stockType sudah di-whitelist ke 'cash' / 'qris'.
            $mWhere[] = "LOWER(sm.stock_type) = '$stockType'";
        }
        if ($lokasiId !== 'all') {
            if ($lokasiId === '1') $mWhere[] = "(sm.source_location_id = 1 OR sm.destination_location_id = 1)";
            elseif ($lokasiId === 'outlets') $mWhere[] = "(loc_dst.type = 'outlet' OR loc_src.type = 'outlet')";
            elseif ($lokasiId === 'vms') $mWhere[] = "(loc_dst.type = 'vm' OR loc_src.type = 'vm')";
            else {
                $lIdInt = (int)$lokasiId;
                $mWhere[] = "(sm.source_location_id = $lIdInt OR sm.destination_location_id = $lIdInt)";
            }
        }
        $mParams = [];
        if ($petugas !== 'all') {
            $mWhere[] = "(sm.created_by LIKE ?)";
            $mParams[] = '%' . addcslashes($petugas, '%_\\') . '%';
        }

        $mWhereSql = implode(' AND ', $mWhere);
        $mQuery = "SELECT sm.*, p.nama as nama_produk, 
                              loc_src.name as nama_asal, loc_src.code as kode_asal,
                              loc_dst.name as nama_tujuan, loc_dst.code as kode_tujuan,
                              v.nama_vendor, sb.batch_code
                       FROM stock_mutations sm
                       JOIN produk p ON p.id = sm.product_id
                       LEFT JOIN locations loc_src ON loc_src.id = sm.source_location_id
                       LEFT JOIN locations loc_dst ON loc_dst.id = sm.destination_location_id
                       LEFT JOIN vendors v ON v.id = sm.vendor_id
                       LEFT JOIN stok_batches sb ON sb.id = sm.batch_id
                       WHERE $mWhereSql
                       ORDER BY sm.id DESC LIMIT 400";
        $mStmt = $db->prepare($mQuery);
        if ($mParams) {
            $mStmt->bind_param(str_repeat('s', count($mParams)), ...$mParams);
        }
        $mStmt->execute();
        $resM = $mStmt->get_result();

        $html .= '<table class="print-table" style="width:100%; border-collapse:collapse; font-size:10.5px; border:1px solid #111;">';
        $html .= '<thead><tr style="background:#f1f5f9; font-weight:700;">';
        $html .= '<th style="border:1px solid #111; padding:6px 4px; width:28px; text-align:center;">No</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:75px; text-align:center;">Waktu</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:95px; text-align:left;">No. dokumen</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 8px; text-align:left;">Produk</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:75px; text-align:center;">Jenis mutasi</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:50px; text-align:center;">Gudang</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:55px; text-align:right;">Qty</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:110px; text-align:left;">Asal &rarr; Tujuan</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:80px; text-align:left;">Petugas</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 8px; text-align:left;">Keterangan</th>';
        $html .= '</tr></thead><tbody>';

        if (!$resM || $resM->num_rows === 0) {
            $html .= '<tr><td colspan="10" style="border:1px solid #111; padding:16px; text-align:center; color:#666;">Tidak ada catatan mutasi fisik dalam rentang parameter yang dipilih.</td></tr>';
        } else {
            $no = 1;
            $totMutasiQty = 0;
            while ($rm = $resM->fetch_assoc()) {
                $totMutasiQty += (int)$rm['quantity'];
                $tLabel = ucfirst($rm['mutation_type']);
                if ($rm['mutation_type'] === 'inbound') $tLabel = 'Inbound';
                if ($rm['mutation_type'] === 'transfer_do') $tLabel = 'Kirim DO';
                if ($rm['mutation_type'] === 'rumah_tangga') $tLabel = 'RT Direksi';
                if ($rm['mutation_type'] === 'return') $tLabel = 'Retur';

                $asal = $rm['kode_asal'] ?: ($rm['nama_asal'] ?: 'Supplier');
                $tujuan = $rm['kode_tujuan'] ?: ($rm['nama_tujuan'] ?: 'Gudang Pusat');

                $html .= '<tr style="background:#fff;">';
                $html .= '<td style="border:1px solid #111; padding:5px 3px; text-align:center;">' . $no++ . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 4px; text-align:center; font-size:9.5px;">' . date('d/m/y H:i', strtotime($rm['created_at'])) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; font-family:monospace; font-size:9.5px;">' . htmlspecialchars($rm['reference_id'] ?: '-') . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 8px; font-weight:700;">' . htmlspecialchars($rm['nama_produk']) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 4px; text-align:center; font-size:9.5px;">' . $tLabel . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 4px; text-align:center; font-weight:700; font-size:9px;">' . strtoupper($rm['stock_type'] ?: 'TUNAI') . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; text-align:right; font-family:monospace; font-weight:700;">' . number_format($rm['quantity']) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; font-size:9.5px;">' . htmlspecialchars($asal . ' → ' . $tujuan) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; font-size:9.5px;">' . htmlspecialchars($rm['created_by'] ?: 'Sistem') . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 8px; font-size:9.5px; color:#444;">' . htmlspecialchars($rm['notes'] ?: '-') . '</td>';
                $html .= '</tr>';
            }

            $html .= '<tr style="background:#e2e8f0; font-weight:800; border-top:2px solid #111;">';
            $html .= '<td colspan="6" style="border:1px solid #111; padding:6px 8px; text-align:center;">TOTAL VOLUME UNIT TERMUTASI</td>';
            $html .= '<td style="border:1px solid #111; padding:6px 6px; text-align:right; font-family:monospace;">' . number_format($totMutasiQty) . '</td>';
            $html .= '<td colspan="3" style="border:1px solid #111; padding:6px 8px; text-align:left;">Pcs Produk Minuman</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
    } elseif ($jenisLaporan === 'audit_trail') {
        $docTitle = 'LOG AUDIT TRAIL & PERUBAHAN SISTEM OPERASIONAL';
        // Gabungan dua sumber log: audit_logs (aktivitas gudang dari GudangController::logActivity)
        // dan activity_logs (login/logout dan aksi admin/kasir). Kolom Sumber menunjukkan asalnya.
        $buildLogFilter = static function (string $timeCol, string $userNameExpr) use ($tglMulai, $tglSelesai, $isAllHours, $jamMulai, $jamSelesai, $petugas): array {
            $where  = ["$timeCol >= ?", "$timeCol < DATE_ADD(?, INTERVAL 1 DAY)"];
            $params = [$tglMulai, $tglSelesai];
            if (!$isAllHours) {
                $where[]  = "TIME($timeCol) BETWEEN ? AND ?";
                $params[] = "$jamMulai:00";
                $params[] = "$jamSelesai:59";
            }
            if ($petugas === 'kasir') {
                // Opsi "Seluruh Staf Kasir Outlet" di form cetak.
                $where[] = "r.name = 'kasir'";
            } elseif ($petugas !== 'all') {
                $where[]  = "(u.username = ? OR u.nama = ? OR $userNameExpr = ?)";
                $params[] = $petugas;
                $params[] = $petugas;
                $params[] = $petugas;
            }
            return [implode(' AND ', $where), $params];
        };
        [$gWhere, $gParams] = $buildLogFilter('au.waktu', 'au.user_nama');
        [$kWhere, $kParams] = $buildLogFilter('ac.created_at', 'ac.username');
        $qAudit = "SELECT * FROM (
                           SELECT 'Gudang' AS sumber, au.waktu AS log_time, au.id AS log_id,
                                  COALESCE(u.nama, au.user_nama) AS user_label, au.modul AS module, au.aktivitas AS action,
                                  au.data_info AS description, IF(au.aktivitas = 'FAILED', 'failed', 'success') AS status
                           FROM audit_logs au
                           LEFT JOIN users u ON u.id = au.user_id
                           LEFT JOIN roles r ON r.id = u.role_id
                           WHERE $gWhere
                           UNION ALL
                           SELECT CASE WHEN ac.role = 'kasir' THEN 'Kasir' WHEN ac.role = 'staf_gudang' THEN 'Gudang' ELSE 'Admin' END AS sumber,
                                  ac.created_at AS log_time, ac.id AS log_id,
                                  COALESCE(u.nama, NULLIF(ac.username, '')) AS user_label, ac.module AS module, ac.action AS action,
                                  ac.description AS description, ac.status AS status
                           FROM activity_logs ac
                           LEFT JOIN users u ON u.id = ac.user_id
                           LEFT JOIN roles r ON r.id = u.role_id
                           WHERE $kWhere
                       ) logs
                       ORDER BY log_time DESC, log_id DESC LIMIT 400";
        $aParams = array_merge($gParams, $kParams);
        $stmtA = $db->prepare($qAudit);
        $stmtA->bind_param(str_repeat('s', count($aParams)), ...$aParams);
        $stmtA->execute();
        $resA = $stmtA->get_result();
        $stmtA->close();

        $html .= '<table class="print-table" style="width:100%; border-collapse:collapse; font-size:10.5px; border:1px solid #111;">';
        $html .= '<thead><tr style="background:#f1f5f9; font-weight:700;">';
        $html .= '<th style="border:1px solid #111; padding:6px 4px; width:30px; text-align:center;">No</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:80px; text-align:center;">Waktu</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:55px; text-align:center;">Sumber</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 8px; width:110px; text-align:left;">Pengguna</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:80px; text-align:center;">Modul</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:80px; text-align:center;">Aksi</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 10px; text-align:left;">Rincian</th>';
        $html .= '<th style="border:1px solid #111; padding:6px 6px; width:70px; text-align:center;">Status</th>';
        $html .= '</tr></thead><tbody>';

        if (!$resA || $resA->num_rows === 0) {
            $html .= '<tr><td colspan="8" style="border:1px solid #111; padding:16px; text-align:center; color:#666;">Tidak ada catatan log aktivitas dalam rentang waktu yang dipilih.</td></tr>';
        } else {
            $no = 1;
            while ($ra = $resA->fetch_assoc()) {
                $uName = (string)($ra['user_label'] ?? '') !== '' ? $ra['user_label'] : 'Sistem';
                $rowStatus = (string)($ra['status'] ?? '') !== '' ? $ra['status'] : 'success';
                $html .= '<tr style="background:#fff;">';
                $html .= '<td style="border:1px solid #111; padding:5px 4px; text-align:center;">' . $no++ . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; text-align:center; font-size:9.5px;">' . date('d/m/y H:i:s', strtotime($ra['log_time'])) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; text-align:center; font-size:9.5px;">' . htmlspecialchars($ra['sumber']) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 8px; font-weight:700;">' . htmlspecialchars($uName) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; text-align:center; font-size:9.5px;">' . htmlspecialchars(strtoupper((string)($ra['module'] ?? '-'))) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; text-align:center; font-weight:700; font-size:9.5px;">' . htmlspecialchars(strtoupper((string)($ra['action'] ?? '-'))) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 10px; font-size:10px;">' . htmlspecialchars((string)($ra['description'] ?? '-')) . '</td>';
                $html .= '<td style="border:1px solid #111; padding:5px 6px; text-align:center; font-weight:700; color:' . ($rowStatus === 'success' ? '#15803d' : '#be123c') . ';">' . htmlspecialchars(strtoupper($rowStatus)) . '</td>';
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table>';
    }

    // Bentuk respons harus cocok dengan assets/js/gudang/laporan.js (data.status, data.title, data.metadata, data.html).
    $response = [
        'status'   => true,
        'title'    => $docTitle,
        'metadata' => $metadata,
        'html'     => $html,
    ];

    echo json_encode($response);
    exit;
}

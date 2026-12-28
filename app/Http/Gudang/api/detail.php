<?php
/**
 * Endpoint JSON untuk rincian: lot produk, sebaran stok, DO, barang masuk, stock opname.
 */

// 11. AJAX: Ambil Batches per Produk
if ($action === 'ajax_get_batches') {
    header('Content-Type: application/json');
    $prodId = (int)($_GET['prod_id'] ?? 0);
    $res = $db->query("SELECT * FROM stok_batches WHERE produk_id = $prodId AND status = 'available' AND qty_tersedia > 0 ORDER BY tanggal_exp ASC");
    $batches = [];
    if ($res) {
        while ($b = $res->fetch_assoc()) {
            $diff = (strtotime($b['tanggal_exp']) - strtotime(date('Y-m-d'))) / 86400;
            $b['sisa_hari'] = (int)$diff;
            $batches[] = $b;
        }
    }
    echo json_encode(['status' => true, 'batches' => $batches]);
    exit;
}

// 12. AJAX: Ambil Detail Sebaran Produk
if ($action === 'ajax_get_product_distribution') {
    header('Content-Type: application/json');
    $prodId = (int)($_GET['prod_id'] ?? 0);
    $res = $db->query("SELECT l.id, l.code, l.name, l.type, COALESCE(sl.quantity, 0) as quantity
                           FROM locations l
                           LEFT JOIN stok_lokasi sl ON sl.location_id = l.id AND sl.product_id = $prodId
                           WHERE l.id != 1
                           ORDER BY l.type ASC, l.code ASC");
    $dist = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $dist[] = $r;
        }
    }
    echo json_encode(['status' => true, 'distribution' => $dist]);
    exit;
}

// 13. AJAX: Ambil Rincian DO untuk Cetak
if ($action === 'ajax_get_do_detail') {
    header('Content-Type: application/json');
    $doId = (int)($_GET['do_id'] ?? 0);
    $doHead = $db->query("SELECT do.*, l.name as destination_name FROM delivery_orders do JOIN locations l ON l.id = do.destination_location_id WHERE do.id = $doId")->fetch_assoc();
    $items = [];
    $resItem = $db->query("SELECT doi.*, p.nama as nama_produk, sb.batch_code FROM delivery_order_items doi JOIN produk p ON p.id = doi.product_id LEFT JOIN stok_batches sb ON sb.id = doi.batch_id WHERE doi.do_id = $doId");
    if ($resItem) {
        while ($it = $resItem->fetch_assoc()) {
            $items[] = $it;
        }
    }
    echo json_encode([
        'status'      => true,
        'destination' => $doHead['destination_name'] ?? '-',
        'driver'      => ($doHead['driver_name'] ?? '') !== '' ? $doHead['driver_name'] : '-',
        'notes'       => $doHead['notes'] ?? '',
        'items'       => $items
    ]);
    exit;
}

// 14. AJAX: Ambil Rincian Drop-In untuk Cetak / Modal
if ($action === 'ajax_get_dropin_detail') {
    header('Content-Type: application/json');
    $diId = (int)($_GET['di_id'] ?? 0);
    $head = $db->query("SELECT di.*, v.nama_vendor FROM drop_ins di JOIN vendors v ON v.id = di.vendor_id WHERE di.id = $diId")->fetch_assoc();
    $items = [];
    $res = $db->query("SELECT did.*, p.nama as nama_produk, sb.batch_code 
                           FROM drop_in_details did 
                           JOIN produk p ON p.id = did.produk_id 
                           LEFT JOIN stok_batches sb ON sb.id = did.batch_id 
                           WHERE did.dropin_id = $diId");
    if ($res) {
        while ($it = $res->fetch_assoc()) {
            $items[] = $it;
        }
    }
    echo json_encode([
        'status'      => true,
        'nomor_di'    => $head['nomor_dropin'] ?? '-',
        'tanggal'     => $head['tanggal_dropin'] ?? '-',
        'vendor'      => $head['nama_vendor'] ?? '-',
        'gudang'      => $head['stock_type'] ?? 'TUNAI',
        'petugas'     => $head['petugas_nama'] ?? '-',
        'keterangan'  => $head['keterangan'] ?? '-',
        'total_item'  => $head['total_item'] ?? 0,
        'total_qty'   => $head['total_qty'] ?? 0,
        'items'       => $items
    ]);
    exit;
}

// 15. AJAX: Ambil Rincian Stock Opname untuk Cetak / Modal
if ($action === 'ajax_get_opname_detail') {
    header('Content-Type: application/json');
    $soId = (int)($_GET['so_id'] ?? 0);
    $head = $db->query("SELECT so.*, l.name as loc_name, l.code as loc_code FROM stock_opname so JOIN locations l ON l.id = so.location_id WHERE so.id = $soId")->fetch_assoc();
    $items = [];
    $res = $db->query("SELECT soi.*, p.nama as nama_produk FROM stock_opname_items soi JOIN produk p ON p.id = soi.product_id WHERE soi.opname_id = $soId");
    if ($res) {
        while ($it = $res->fetch_assoc()) {
            $items[] = $it;
        }
    }
    echo json_encode([
        'status'    => true,
        'nomor_so'  => $head['opname_number'] ?? '-',
        'tanggal'   => $head['opname_date'] ?? '-',
        'lokasi'    => '[' . ($head['loc_code'] ?? '') . '] ' . ($head['loc_name'] ?? '-'),
        'auditor'   => $head['auditor_name'] ?? '-',
        'notes'     => $head['notes'] ?? '-',
        'items'     => $items
    ]);
    exit;
}

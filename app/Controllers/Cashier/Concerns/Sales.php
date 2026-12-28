<?php

namespace App\Controllers\Cashier\Concerns;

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
 * Transaksi penjualan: simpan, riwayat, struk, dan void.
 *
 * Bagian dari CashierController; method di sini memakai properti dan helper kelas itu.
 */
trait Sales
{
    /**
     * Proses Transaksi Penjualan POS Kasir (Multi-Item Cart)
     */
    public function processSale(array $data): array
    {
        $userId        = (int)($data['user_id'] ?? 0);
        $outletId      = (int)($data['outlet_id'] ?? 0);
        $sessionId     = (int)($data['session_id'] ?? 0);
        $paymentMethod = in_array($data['payment_method'] ?? '', ['tunai', 'qris', 'cash'], true) ? $data['payment_method'] : 'tunai';
        if ($paymentMethod === 'cash') $paymentMethod = 'tunai';
        
        $paymentMethodDbPenjualan = $paymentMethod; // 'tunai' or 'qris'
        $paymentMethodDbCashier   = ($paymentMethod === 'tunai') ? 'cash' : 'qris';

        // Kasir tidak memakai PPN maupun diskon: total = jumlah (qty x harga DB).
        // Field harga/diskon dari browser sengaja tidak dibaca.
        $cashReceived  = (float)($data['cash_received'] ?? 0);
        $notes         = trim((string)($data['notes'] ?? ''));
        $customerName  = trim((string)($data['customer_name'] ?? 'Pelanggan Umum'));
        $createdByName = trim((string)($data['created_by_name'] ?? 'Kasir'));
        $items         = $data['items'] ?? [];

        if (empty($items) || !is_array($items)) {
            return ['status' => false, 'message' => 'Keranjang transaksi masih kosong. Silakan pilih minimal 1 produk.'];
        }

        if ($outletId <= 0) {
            return ['status' => false, 'message' => 'Outlet penjualan tidak valid.'];
        }

        if ($userId <= 0) {
            return ['status' => false, 'message' => 'Sesi login kasir tidak valid. Silakan masuk kembali.'];
        }

        // Outlet harus termasuk penugasan user (role dikirim oleh cashier.php dari sesi login).
        $userRole = (string)($data['user_role'] ?? '');
        if (!$this->isOutletAssigned($userId, $userRole, $outletId)) {
            return ['status' => false, 'message' => 'Outlet ini tidak ditugaskan ke akun Anda. Transaksi ditolak.'];
        }

        $inTransaction = false;
        try {
            // Memulai Transaksi Database secara Atomik
            $this->db->begin_transaction();
            $inTransaction = true;

            // Cek Sesi Kasir: harus milik user ini, di outlet ini, dan masih terbuka.
            $sessionSql = "SELECT * FROM cashier_sessions
                           WHERE user_id = $userId AND outlet_id = $outletId AND status IN ('open', 'reopened')";
            $sessionSql .= $sessionId > 0 ? " AND id = $sessionId" : " ORDER BY opened_at DESC LIMIT 1";
            $sRes = $this->db->query($sessionSql . " FOR UPDATE");
            $session = $sRes ? $sRes->fetch_assoc() : null;
            if (!$session) {
                $this->db->rollback();
                $inTransaction = false;
                return [
                    'status' => false,
                    'message' => $sessionId > 0
                        ? 'Shift ini bukan milik Anda, bukan untuk outlet ini, atau sudah ditutup. Muat ulang halaman kasir.'
                        : 'Shift kasir belum dibuka atau sudah ditutup. Buka shift kasir terlebih dahulu untuk memulai transaksi.'
                ];
            }
            $sessionId = (int)$session['id'];

            // Ambil Data Outlet untuk Struk
            $outletName = 'Outlet Ritel';
            $outletCode = 'OUT';
            $locRes = $this->db->query("SELECT name, code FROM locations WHERE id = $outletId LIMIT 1");
            if ($locRes && $locRow = $locRes->fetch_assoc()) {
                $outletName = $locRow['name'];
                $outletCode = $locRow['code'];
            }
            $isTerasAdem = $this->isTerasAdemOutlet((string)$outletCode);

            $subtotal = 0;
            $validatedItems = [];

            // 1. Validasi Stok & Harga untuk setiap Item
            foreach ($items as $item) {
                $productId = (int)($item['product_id'] ?? 0);
                $qty       = max(1, (int)($item['qty'] ?? 1));

                if ($productId <= 0) {
                    throw new Exception('ID Produk tidak valid dalam keranjang.');
                }

                // Lock baris stok di stok_lokasi
                $stkRes = $this->db->query("SELECT quantity FROM stok_lokasi WHERE location_id = $outletId AND product_id = $productId FOR UPDATE");
                $available = $stkRes ? (int)($stkRes->fetch_assoc()['quantity'] ?? 0) : 0;

                // Ambil info produk
                $pRes = $this->db->query("SELECT id, nama, satuan, harga, harga_tunai FROM produk WHERE id = $productId");
                $prod = $pRes ? $pRes->fetch_assoc() : null;
                if (!$prod) {
                    throw new Exception("Produk #$productId tidak ditemukan di sistem.");
                }

                if ($this->isRestrictedInOutlet($isTerasAdem, (string)$prod['nama'])) {
                    throw new Exception("'{$prod['nama']}' tidak boleh dijual di $outletName. Di outlet ini hanya Aqua 600ml yang dijual. Hapus produk ini dari keranjang.");
                }

                // Cek stok cukup
                if ($available < $qty) {
                    throw new Exception("Stok untuk '{$prod['nama']}' tidak mencukupi! Tersedia di outlet: $available item, diminta: $qty item.");
                }

                // Harga satuan = Harga Jual di Master Produk, sama untuk Tunai maupun QRIS.
                // Harga dari browser tidak pernah dipakai.
                $price = produk_harga_jual($prod);

                if ($price <= 0) {
                    throw new RuntimeException("Harga '{$prod['nama']}' belum diatur di master produk. Hubungi admin sebelum menjual produk ini.");
                }

                $lineTotal = round($price * $qty, 2);
                $subtotal += $lineTotal;

                $validatedItems[] = [
                    'product_id' => $productId,
                    'product_name' => $prod['nama'],
                    'satuan' => $prod['satuan'],
                    'qty' => $qty,
                    'unit_price' => $price,
                    'line_total' => $lineTotal
                ];
            }

            // Hitung Grand Total (tanpa PPN dan tanpa diskon)
            $grandTotal = $subtotal;

            // Validasi uang tunai diterima
            $changeAmount = 0;
            if ($paymentMethod === 'tunai') {
                if ($cashReceived < $grandTotal) {
                    throw new Exception("Nominal uang tunai yang diterima (Rp " . number_format($cashReceived, 0, ',', '.') . ") kurang dari total belanja (Rp " . number_format($grandTotal, 0, ',', '.') . ").");
                }
                $changeAmount = $cashReceived - $grandTotal;
            } else {
                $cashReceived = $grandTotal;
            }

            // 2. Buat Nomor Invoice Unik
            $invoiceNo = 'INV-' . date('Ymd') . '-' . nomor_acak(4);

            // 3. Simpan Tiap Item ke 'penjualan' & 'cashier_sales' dan kurangi stok
            $penjualanStmt = $this->db->prepare("INSERT INTO penjualan 
                (invoice_no, location_id, product_id, qty, harga_satuan, total_harga, payment_method, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            if (!$penjualanStmt) {
                throw new Exception("Gagal prepare statement penjualan: " . $this->db->error);
            }

            $cashierStmt = $this->db->prepare("INSERT INTO cashier_sales 
                (session_id, user_id, outlet_id, product_id, payment_method, quantity, unit_price, total_amount, sale_date, sold_at, notes, reference_code, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), NOW(), ?, ?, ?)");
            if (!$cashierStmt) {
                throw new Exception("Gagal prepare statement cashier_sales: " . $this->db->error);
            }

            $mutationStmt = $this->db->prepare("INSERT INTO stock_mutations 
                (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type) 
                VALUES (?, ?, NULL, ?, 'sale', 'cashier_sale', ?, ?, ?, CURDATE(), ?)");
            if (!$mutationStmt) {
                throw new Exception("Gagal prepare statement mutasi: " . $this->db->error);
            }

            foreach ($validatedItems as $vItem) {
                $pid   = $vItem['product_id'];
                $pqty  = $vItem['qty'];
                $pprice= $vItem['unit_price'];
                $ptotal= $vItem['line_total'];

                // A. Insert ke 'penjualan' (untuk dashboard eksekutif & monitoring)
                $penjualanStmt->bind_param('siiidds', $invoiceNo, $outletId, $pid, $pqty, $pprice, $ptotal, $paymentMethodDbPenjualan);
                if (!$penjualanStmt->execute()) {
                    throw new Exception("Gagal menyimpan data penjualan: " . $penjualanStmt->error);
                }

                // B. Insert ke 'cashier_sales' (untuk audit shift kasir)
                $itemNotes = $notes ?: "Penjualan POS $invoiceNo ($customerName)";
                $cashierStmt->bind_param('iiiisiddsss', $sessionId, $userId, $outletId, $pid, $paymentMethodDbCashier, $pqty, $pprice, $ptotal, $itemNotes, $invoiceNo, $createdByName);
                if (!$cashierStmt->execute()) {
                    throw new Exception("Gagal menyimpan riwayat kasir: " . $cashierStmt->error);
                }

                // C. Potong Stok di 'stok_lokasi'
                $updStock = $this->db->query("UPDATE stok_lokasi SET quantity = quantity - $pqty, updated_at = NOW() WHERE location_id = $outletId AND product_id = $pid");
                if (!$updStock) {
                    throw new Exception("Gagal memotong stok lokasi: " . $this->db->error);
                }

                // D. Catat Mutasi Stok di 'stock_mutations' (alokasi stok: lihat stockAllocationFor)
                $stockAllocationTrack = $this->stockAllocationFor((int)$outletId, (string)$outletCode);

                $mutNotes = "Penjualan kasir $invoiceNo di $outletCode (Alokasi Stok: " . strtoupper($stockAllocationTrack) . ", Bayar: " . strtoupper($paymentMethod) . ")";
                $mutationStmt->bind_param('iiissss', $pid, $outletId, $pqty, $invoiceNo, $mutNotes, $createdByName, $stockAllocationTrack);
                if (!$mutationStmt->execute()) {
                    throw new Exception("Gagal mencatat mutasi kartu stok: " . $mutationStmt->error);
                }
            }

            $penjualanStmt->close();
            $cashierStmt->close();
            $mutationStmt->close();

            // 4. Update Akumulasi di 'cashier_sessions'
            $cashField = ($paymentMethod === 'tunai') ? 'total_cash_sales' : 'total_qris_sales';
            $sessionUpd = $this->db->query("UPDATE cashier_sessions 
                SET $cashField = $cashField + $grandTotal, 
                    total_sales = total_sales + $grandTotal, 
                    closing_cash = opening_cash + total_cash_sales, 
                    closing_qris = opening_qris + total_qris_sales 
                WHERE id = $sessionId");
            if (!$sessionUpd) {
                throw new Exception("Gagal memperbarui total sesi kasir: " . $this->db->error);
            }

            // Commit Transaksi
            $this->db->commit();
            $inTransaction = false;

            // Konstruksi Payload Struk Lengkap
            $receiptData = [
                'invoice_no'     => $invoiceNo,
                'session_code'   => $session['session_code'],
                'date_time'      => date('d/m/Y H:i:s'),
                'cashier_name'   => $createdByName,
                'customer_name'  => $customerName,
                'outlet_name'    => $outletName,
                'outlet_code'    => $outletCode,
                'payment_method' => strtoupper($paymentMethod),
                'items'          => $validatedItems,
                'subtotal'       => $subtotal,
                'total'          => $grandTotal,
                'cash_received'  => $cashReceived,
                'change'         => $changeAmount,
                'notes'          => $notes
            ];

            return [
                'status'  => true,
                'message' => "Transaksi $invoiceNo berhasil diselesaikan!",
                'receipt' => $receiptData
            ];

        } catch (Throwable $e) {
            if ($inTransaction) {
                $this->db->rollback();
            }
            return [
                'status'  => false,
                'message' => pesan_galat($e)
            ];
        }
    }

    /**
     * Dapatkan riwayat transaksi terkini untuk outlet / sesi saat ini
     */
    public function getRecentInvoices(int $outletId, int $sessionId = 0, int $limit = 20): array
    {
        $outletId = (int)$outletId;
        $sessionId = (int)$sessionId;
        $limit = max(5, min(100, (int)$limit));

        $where = ["1=1"];
        if ($outletId > 0) {
            $where[] = "p.location_id = $outletId";
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT p.invoice_no, 
                       MIN(p.created_at) AS transaction_time, 
                       p.payment_method, 
                       COUNT(p.id) AS item_count, 
                       SUM(p.qty) AS total_qty, 
                       SUM(p.total_harga) AS grand_total,
                       MIN(p.location_id) AS location_id,
                       (SELECT MIN(cs.session_id) FROM cashier_sales cs WHERE cs.reference_code = p.invoice_no) AS session_id,
                       l.name AS outlet_name,
                       l.code AS outlet_code
                FROM penjualan p
                LEFT JOIN locations l ON l.id = p.location_id
                WHERE $whereSql
                GROUP BY p.invoice_no, p.payment_method, l.name, l.code
                ORDER BY MIN(p.created_at) DESC
                LIMIT $limit";

        $res = $this->db->query($sql);
        $invoices = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['grand_total'] = (float)$row['grand_total'];
                $row['total_qty']   = (int)$row['total_qty'];
                $row['item_count']  = (int)$row['item_count'];
                $row['location_id'] = (int)$row['location_id'];
                $row['session_id']  = (int)($row['session_id'] ?? 0);
                $invoices[] = $row;
            }
        }

        return $invoices;
    }

    /**
     * Dapatkan detail struk lengkap berdasarkan Invoice No (untuk Cetak Ulang / Reprint)
     */
    public function getReceiptByInvoice(string $invoiceNo): ?array
    {
        $invoiceNo = trim($invoiceNo);
        $stmt = $this->db->prepare("SELECT p.*, pr.nama AS product_name, pr.satuan, l.name AS outlet_name, l.code AS outlet_code
                FROM penjualan p
                LEFT JOIN produk pr ON pr.id = p.product_id
                LEFT JOIN locations l ON l.id = p.location_id
                WHERE p.invoice_no = ?
                ORDER BY p.id ASC");
        $stmt->bind_param('s', $invoiceNo);
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res || $res->num_rows === 0) {
            return null;
        }

        $items = [];
        $subtotal = 0;
        $first = null;

        while ($r = $res->fetch_assoc()) {
            if (!$first) $first = $r;
            $lineTotal = (float)$r['total_harga'];
            $subtotal += $lineTotal;

            $items[] = [
                'product_id'   => (int)$r['product_id'],
                'product_name' => $r['product_name'] ?? '-',
                'satuan'       => $r['satuan'] ?? 'Pcs',
                'qty'          => (int)$r['qty'],
                'unit_price'   => (float)$r['harga_satuan'],
                'line_total'   => $lineTotal
            ];
        }

        // Ambil info kasir dari cashier_sales jika tersedia
        $cashierName = '-';
        $sessionCode = '-';
        $csStmt = $this->db->prepare("SELECT cs.created_by, s.session_code
                                   FROM cashier_sales cs
                                   LEFT JOIN cashier_sessions s ON s.id = cs.session_id
                                   WHERE cs.reference_code = ? LIMIT 1");
        $csStmt->bind_param('s', $invoiceNo);
        $csStmt->execute();
        $csRes = $csStmt->get_result();
        if ($csRes && $csRow = $csRes->fetch_assoc()) {
            if (!empty($csRow['created_by'])) $cashierName = $csRow['created_by'];
            if (!empty($csRow['session_code'])) $sessionCode = $csRow['session_code'];
        }

        $method = strtoupper($first['payment_method'] ?? 'TUNAI');

        return [
            'invoice_no'     => $first['invoice_no'],
            'session_code'   => $sessionCode,
            'date_time'      => date('d/m/Y H:i:s', strtotime($first['created_at'])),
            'cashier_name'   => $cashierName,
            'customer_name'  => 'Pelanggan Umum',
            'outlet_name'    => $first['outlet_name'] ?? '-',
            'outlet_code'    => $first['outlet_code'] ?? '-',
            'payment_method' => $method,
            'items'          => $items,
            'subtotal'       => $subtotal,
            'total'          => $subtotal,
            'is_reprint'     => true,
            'notes'          => 'Struk Cetak Ulang (Reprint)'
        ];
    }

    public function voidInvoice(string $invoiceNo, string $reason, int $userId, string $userName, string $userRole = ''): array
    {
        $invoiceNo = trim($invoiceNo);
        $reason = trim($reason);
        $userId = (int)$userId;

        if ($reason === '') {
            return ['status' => false, 'message' => 'Alasan pembatalan / void transaksi wajib diisi.'];
        }
        if (mb_strlen($reason) < 5) {
            return ['status' => false, 'message' => 'Alasan pembatalan minimal 5 karakter.'];
        }

        if ($invoiceNo === '') {
            return ['status' => false, 'message' => 'Nomor invoice wajib diisi.'];
        }

        $inTransaction = false;
        try {
            // Semua pembacaan dilakukan di dalam transaksi + FOR UPDATE agar invoice tidak bisa di-void dua kali.
            $this->db->begin_transaction();
            $inTransaction = true;

            // Ambil data penjualan
            $itemsRes = $this->execPrepared("SELECT * FROM penjualan WHERE invoice_no = ? ORDER BY id ASC FOR UPDATE", 's', [$invoiceNo]);
            if (!$itemsRes || $itemsRes->num_rows === 0) {
                $this->db->rollback();
                $inTransaction = false;
                return ['status' => false, 'message' => 'Transaksi tidak ditemukan atau sudah dibatalkan.'];
            }

            $items = [];
            $totalRefund = 0;
            $locationId = 0;

            while ($row = $itemsRes->fetch_assoc()) {
                $items[] = $row;
                $totalRefund += (float)$row['total_harga'];
                $locationId = (int)$row['location_id'];
            }

            // Baris cashier_sales invoice ini (sumber jumlah transaksi & total shift)
            $salesRows = [];
            $sessionId = 0;
            $refundCash = 0.0;
            $refundQris = 0.0;
            $csRes = $this->execPrepared("SELECT * FROM cashier_sales WHERE reference_code = ? ORDER BY id ASC FOR UPDATE", 's', [$invoiceNo]);
            while ($csRes && ($csRow = $csRes->fetch_assoc())) {
                $salesRows[] = $csRow;
                if ($sessionId === 0) {
                    $sessionId = (int)$csRow['session_id'];
                }
                if ((int)$csRow['session_id'] === $sessionId) {
                    if ($csRow['payment_method'] === 'qris') {
                        $refundQris += (float)$csRow['total_amount'];
                    } else {
                        $refundCash += (float)$csRow['total_amount'];
                    }
                }
            }

            // Kasir hanya boleh void invoice dari outlet dan shift miliknya yang sedang terbuka.
            // super_admin boleh void tanpa batasan ini.
            if ($userRole !== 'super_admin') {
                $activeShift = $this->getActiveShift($userId, 0);
                $denyMessage = '';
                if (!$activeShift) {
                    $denyMessage = 'Void hanya bisa dilakukan saat shift Anda sedang terbuka.';
                } elseif ($sessionId <= 0 || $sessionId !== (int)$activeShift['id']) {
                    $denyMessage = "Invoice $invoiceNo bukan dari shift Anda yang sedang terbuka ({$activeShift['session_code']}), jadi tidak bisa di-void dari sini. Hubungi supervisor.";
                } elseif ($locationId !== (int)$activeShift['outlet_id']) {
                    $denyMessage = "Invoice $invoiceNo tercatat di outlet lain, bukan outlet shift Anda. Void ditolak.";
                }
                if ($denyMessage !== '') {
                    $this->db->rollback();
                    $inTransaction = false;
                    return ['status' => false, 'message' => $denyMessage];
                }
            }

            // Kode lokasi untuk alokasi stok cadangan (bila mutasi penjualan aslinya tidak ditemukan)
            $locCode = '';
            $locRes = $this->db->query("SELECT code FROM locations WHERE id = $locationId LIMIT 1");
            if ($locRes && ($locRow = $locRes->fetch_assoc())) {
                $locCode = (string)$locRow['code'];
            }
            $fallbackStockType = $this->stockAllocationFor($locationId, $locCode);

            // 1. Kembalikan stok ke 'stok_lokasi'
            $mutRef   = 'VOID-' . $invoiceNo;
            $mutNotes = "Void transaksi $invoiceNo: $reason";
            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $pqty = (int)$it['qty'];

                if (!$this->db->query("UPDATE stok_lokasi SET quantity = quantity + $pqty WHERE location_id = $locationId AND product_id = $pid")) {
                    throw new RuntimeException('Gagal mengembalikan stok: ' . $this->db->error);
                }

                // stock_type mengikuti mutasi penjualan asli (cash/qris)
                $stockType = $fallbackStockType;
                $stRes = $this->execPrepared("SELECT stock_type FROM stock_mutations
                                              WHERE reference_type = 'cashier_sale' AND mutation_type = 'sale'
                                                AND reference_id = ? AND product_id = ?
                                              ORDER BY id ASC LIMIT 1", 'si', [$invoiceNo, $pid]);
                if ($stRes && ($stRow = $stRes->fetch_assoc()) && in_array($stRow['stock_type'], ['cash', 'qris'], true)) {
                    $stockType = $stRow['stock_type'];
                }

                // Catat mutasi pembatalan
                $this->execPrepared("INSERT INTO stock_mutations (product_id, source_location_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, notes, created_by, mutation_date, stock_type)
                    VALUES (?, NULL, ?, ?, 'adjustment', 'void_sale', ?, ?, ?, CURDATE(), ?)",
                    'iiissss', [$pid, $locationId, $pqty, $mutRef, $mutNotes, $userName, $stockType]);
            }

            // 2. Kurangi akumulasi penjualan di sesi kasir sesuai metode bayar.
            //    Selama shift masih terbuka, closing_* adalah nilai ekspektasi (opening + penjualan), sama seperti processSale.
            //    Bila shift sudah ditutup, closing_* adalah hasil hitung fisik dan tidak diubah.
            if ($sessionId > 0 && ($refundCash > 0 || $refundQris > 0)) {
                if (!$this->db->query("UPDATE cashier_sessions
                    SET total_cash_sales = GREATEST(0, total_cash_sales - $refundCash),
                        total_qris_sales = GREATEST(0, total_qris_sales - $refundQris),
                        total_sales = GREATEST(0, total_sales - " . ($refundCash + $refundQris) . "),
                        closing_cash = IF(status IN ('open', 'reopened'), opening_cash + total_cash_sales, closing_cash),
                        closing_qris = IF(status IN ('open', 'reopened'), opening_qris + total_qris_sales, closing_qris)
                    WHERE id = $sessionId")) {
                    throw new RuntimeException('Gagal memperbarui total sesi kasir: ' . $this->db->error);
                }
            }

            // 3. Hapus dari penjualan & cashier_sales agar omzet, jumlah transaksi dan total shift bersih.
            //    Salinan baris disimpan di audit log (old_value).
            $this->execPrepared("DELETE FROM penjualan WHERE invoice_no = ?", 's', [$invoiceNo]);
            $this->execPrepared("DELETE FROM cashier_sales WHERE reference_code = ?", 's', [$invoiceNo]);

            // 4. Catat Audit Log
            $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $auditText = "Void Invoice $invoiceNo (Rp " . number_format($totalRefund, 0, ',', '.') . "). Alasan: $reason. Dibatalkan oleh $userName.";
            $oldValue = json_encode(['penjualan' => $items, 'cashier_sales' => $salesRows]);
            $auditSessionId = $sessionId > 0 ? $sessionId : null;
            $this->execPrepared("INSERT INTO cashier_audit_logs (session_id, user_id, action, reason, old_value, ip_address, user_agent, created_at)
                VALUES (?, ?, 'invoice_void', ?, ?, ?, ?, NOW())",
                'iissss', [$auditSessionId, $userId, $auditText, $oldValue, $ip, $ua]);

            $this->db->commit();
            $inTransaction = false;
            return [
                'status' => true,
                'message' => "Transaksi $invoiceNo berhasil dibatalkan (VOID). Stok outlet telah dikembalikan secara otomatis.",
                'invoice_no' => $invoiceNo,
                'total' => $totalRefund
            ];
        } catch (Throwable $e) {
            if ($inTransaction) {
                $this->db->rollback();
            }
            return ['status' => false, 'message' => 'Gagal membatalkan transaksi: ' . pesan_galat($e)];
        }
    }
}

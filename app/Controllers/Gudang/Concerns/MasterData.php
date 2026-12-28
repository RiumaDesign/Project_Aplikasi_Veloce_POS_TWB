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
 * Master produk dan vendor: daftar, tambah, ubah, hapus.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait MasterData
{
    /**
     * =========================================================================
     * 5. TAB 3: MASTER PRODUK & VENDOR
     * =========================================================================
     */
    public function getMasterProdukAndVendors() {
        $vendors = [];
        $vRes = $this->db->query("SELECT v.*, 
                                  (SELECT COUNT(*) FROM produk p WHERE UPPER(p.vendor) = UPPER(v.nama_vendor) OR UPPER(p.vendor) LIKE CONCAT('%', UPPER(v.kode_vendor), '%')) as total_sku,
                                  (SELECT COALESCE(SUM(p.stok_gudang), 0) FROM produk p WHERE UPPER(p.vendor) = UPPER(v.nama_vendor) OR UPPER(p.vendor) LIKE CONCAT('%', UPPER(v.kode_vendor), '%')) as total_stok
                                  FROM vendors v 
                                  ORDER BY v.status ASC, v.nama_vendor ASC");
        if ($vRes) {
            while ($vr = $vRes->fetch_assoc()) {
                $vendors[] = $vr;
            }
        }

        $products = [];
        $pRes = $this->db->query("SELECT p.*, 
                                  (SELECT GROUP_CONCAT(outlet_id) FROM product_outlets po WHERE po.product_id = p.id) as outlet_mappings,
                                  (SELECT GROUP_CONCAT(vendor_id) FROM produk_vendors pv WHERE pv.produk_id = p.id) as vendor_mappings
                                  FROM produk p 
                                  ORDER BY p.id ASC");
        if ($pRes) {
            while ($pr = $pRes->fetch_assoc()) {
                $products[] = $pr;
            }
        }

        // Kartu prinsipal dibentuk dari Master Vendor aktif, dihitung per vendor_id produk.
        $cardPrincipals = [];
        foreach ($vendors as $v) {
            if (($v['status'] ?? 'active') !== 'active') {
                continue;
            }
            $cardPrincipals[(int)$v['id']] = [
                'id'   => (int)$v['id'],
                'nama' => (string)$v['nama_vendor'],
                'sku'  => 0,
                'stok' => 0,
            ];
        }
        foreach ($products as $pr) {
            $pvId = (int)($pr['vendor_id'] ?? 0);
            if ($pvId > 0 && isset($cardPrincipals[$pvId])) {
                $cardPrincipals[$pvId]['sku']++;
                $cardPrincipals[$pvId]['stok'] += (int)$pr['stok_gudang'];
            }
        }

        return [
            'vendors'         => $vendors,
            'products'        => $products,
            'cardPrincipals'  => $cardPrincipals
        ];
    }

    public function handleAddProduct($post, $files = []) {
        $nama       = trim($post['nama'] ?? '');
        $subKat     = trim($post['sub_kategori'] ?? 'Minuman');
        $satuan     = trim($post['satuan'] ?? 'Botol');
        $ukuran     = trim($post['ukuran'] ?? '');
        // Satu harga jual untuk Tunai maupun QRIS; kolom harga, harga_tunai, harga_qris diisi nilai yang sama
        $harga      = (int)($post['harga_tunai'] ?? 0) ?: (int)($post['harga'] ?? 0);
        $hargaTunai = $harga;
        $hargaQris  = $harga;
        // Harga VM opsional: kosong atau sama dengan harga jual disimpan NULL (ikut harga jual outlet)
        $hargaVm    = (int)($post['harga_vm'] ?? 0);
        $hargaVm    = ($hargaVm > 0 && $hargaVm !== $harga) ? $hargaVm : null;
        $payType    = $post['payment_type'] ?? 'all';
        $status     = $post['status'] ?? 'active';
        $vendorName = trim($post['vendor'] ?? 'COCA COLA');
        
        // Stok awal dual-track persediaan (Tunai & QRIS)
        $stokAwalTunai = max(0, (int)($post['stok_awal_tunai'] ?? 0));
        $stokAwalQris  = max(0, (int)($post['stok_awal_qris'] ?? 0));
        $totalStokAwal = $stokAwalTunai + $stokAwalQris;

        if (empty($nama)) {
            return ['status' => false, 'message' => 'Nama produk wajib diisi.'];
        }

        // Vendor wajib terdaftar: id-nya disimpan ke produk.vendor_id (dipakai Barang Masuk, laporan, dan kartu vendor).
        $vId = $this->vendorIdByName($vendorName);
        if ($vId === null) {
            return ['status' => false, 'message' => "Vendor '$vendorName' tidak ditemukan di Master Vendor. Pilih vendor dari daftar."];
        }

        // Produk yang sama (nama, ukuran, vendor) tidak boleh didaftarkan dua kali. Stok tambahan, termasuk stok QRIS,
        // dicatat lewat Barang Masuk ke produk yang sudah ada.
        $dupe = $this->findDuplicateProduct($nama, $ukuran, $vId);
        if ($dupe) {
            $statusTxt = $dupe['status'] === 'active' ? 'aktif' : 'nonaktif';
            return ['status' => false, 'message' => "Produk '{$dupe['nama']}' ({$dupe['ukuran']}) dari vendor ini sudah terdaftar (ID {$dupe['id']}, $statusTxt). Untuk menambah stok Reguler atau QRIS, gunakan menu Barang Masuk." . ($dupe['status'] === 'active' ? '' : ' Aktifkan kembali produk itu bila ingin memakainya lagi.')];
        }

        // Stok awal wajib punya tanggal kedaluwarsa asli (dipakai FEFO dan peringatan expired), bukan tanggal karangan.
        $expAwal = trim((string)($post['tanggal_exp_awal'] ?? ''));
        if ($totalStokAwal > 0) {
            $expDt = DateTime::createFromFormat('!Y-m-d', $expAwal);
            if ($expAwal === '' || !$expDt || $expDt->format('Y-m-d') !== $expAwal) {
                return ['status' => false, 'message' => 'Isi tanggal kedaluwarsa stok awal sesuai yang tertera di kemasan.'];
            }
            if ($expAwal <= date('Y-m-d')) {
                return ['status' => false, 'message' => 'Tanggal kedaluwarsa stok awal harus sesudah hari ini.'];
            }
        }

        // Upload Foto Produk
        $gambarPath = null;
        if (!empty($files['foto']['name']) && $files['foto']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($files['foto']['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            if (in_array($ext, $allowedExts)) {
                $uploadDir = APP_ROOT . '/uploads/produk/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $newFileName = 'prod_' . time() . '_' . strtolower(nomor_acak(6)) . '.' . $ext;
                $targetFile  = $uploadDir . $newFileName;
                if (move_uploaded_file($files['foto']['tmp_name'], $targetFile)) {
                    $gambarPath = 'uploads/produk/' . $newFileName;
                }
            }
        }

        $today = date('Y-m-d');
        // Semua insert (produk, stok_lokasi, batch, mutasi, audit) satu transaksi: gagal di tengah berarti tidak ada yang tersimpan.
        $this->db->begin_transaction();
        try {
            $stmt = $this->db->prepare("INSERT INTO produk (nama, vendor, vendor_id, sub_kategori, satuan, ukuran, harga, harga_tunai, harga_qris, harga_vm, payment_type, status, gambar, stok_gudang, stok_gudang_cash, stok_gudang_qris, tanggal_input) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssisssiiiisssiiis", $nama, $vendorName, $vId, $subKat, $satuan, $ukuran, $harga, $hargaTunai, $hargaQris, $hargaVm, $payType, $status, $gambarPath, $totalStokAwal, $stokAwalTunai, $stokAwalQris, $today);
            $stmt->execute();
            $prodId = $stmt->insert_id;
            $stmt->close();

            // Inisialisasi stok Gudang Sentral ID: 1
            $this->db->query("INSERT INTO stok_lokasi (product_id, location_id, quantity) VALUES ($prodId, 1, $totalStokAwal) ON DUPLICATE KEY UPDATE quantity = $totalStokAwal");

            $expDefault = $expAwal;   // sudah divalidasi di atas bila ada stok awal
            $createdBy = $this->currentUserName();
            $refType = self::REF_PRODUK_INIT;

            // Stok awal per jalur: terbitkan batch dan mutasi penerimaan perdana.
            $lanes = [
                ['qty' => $stokAwalTunai, 'sumber' => 'TUNAI', 'short' => 'TUN', 'label' => 'Reguler', 'stock_type' => 'cash'],
                ['qty' => $stokAwalQris,  'sumber' => 'QRIS',  'short' => 'QRS', 'label' => 'QRIS',  'stock_type' => 'qris'],
            ];
            foreach ($lanes as $lane) {
                if ($lane['qty'] <= 0) continue;
                $laneQty = $lane['qty'];
                $sumberInit = $lane['sumber'];
                $batchCode = 'BTC-INIT-' . date('Ymd') . '-' . $lane['short'] . '-' . nomor_acak();
                $stmtBatchInit = $this->db->prepare("INSERT INTO stok_batches (batch_code, produk_id, vendor_id, sumber_stok, tanggal_masuk, tanggal_exp, qty_awal, qty_tersedia, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'available')");
                $stmtBatchInit->bind_param("siisssii", $batchCode, $prodId, $vId, $sumberInit, $today, $expDefault, $laneQty, $laneQty);
                $stmtBatchInit->execute();
                $batchId = $stmtBatchInit->insert_id;
                $stmtBatchInit->close();

                $refDO = 'INIT-' . date('Ymd') . '-' . nomor_acak();
                $mutNote = "Saldo Awal Pendaftaran Produk: $nama (Jalur {$lane['label']})";
                $stockType = $lane['stock_type'];
                $stmtMut = $this->db->prepare("INSERT INTO stock_mutations (product_id, destination_location_id, quantity, mutation_type, reference_type, reference_id, batch_id, vendor_id, notes, created_by, mutation_date, stock_type) VALUES (?, 1, ?, 'inbound', ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtMut->bind_param("iissiissss", $prodId, $laneQty, $refType, $refDO, $batchId, $vId, $mutNote, $createdBy, $today, $stockType);
                $stmtMut->execute();
                $stmtMut->close();
            }

            // Audit Trail CREATE
            $this->logActivity('Produk', 'CREATE', "Pendaftaran Master Produk: $nama ($vendorName) - Stok Awal: Reguler $stokAwalTunai pcs, QRIS $stokAwalQris pcs", null, [
                'id' => $prodId,
                'nama' => $nama,
                'vendor' => $vendorName,
                'kategori' => $subKat,
                'satuan' => $satuan,
                'harga_tunai' => $hargaTunai,
                'harga_qris' => $hargaQris,
                'harga_vm' => $hargaVm,
                'stok_awal_tunai' => $stokAwalTunai,
                'stok_awal_qris' => $stokAwalQris,
                'status' => $status
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            if ($gambarPath !== null) {
                @unlink(APP_ROOT . '/' . $gambarPath);
            }
            return ['status' => false, 'message' => 'Gagal mendaftarkan produk, tidak ada data yang disimpan: ' . pesan_galat($e)];
        }

        return ['status' => true, 'message' => "Produk '$nama' berhasil didaftarkan.", 'product_id' => $prodId];
    }

    public function handleEditProduct($post, $files = []) {
        $id         = (int)($post['id'] ?? 0);
        $nama       = trim($post['nama'] ?? '');
        $subKat     = trim($post['sub_kategori'] ?? 'Minuman');
        $satuan     = trim($post['satuan'] ?? 'Botol');
        $ukuran     = trim($post['ukuran'] ?? '');
        // Satu harga jual untuk Tunai maupun QRIS; kolom harga, harga_tunai, harga_qris diisi nilai yang sama
        $harga      = (int)($post['harga_tunai'] ?? 0) ?: (int)($post['harga'] ?? 0);
        $hargaTunai = $harga;
        $hargaQris  = $harga;
        // Harga VM opsional: kosong atau sama dengan harga jual disimpan NULL (ikut harga jual outlet)
        $hargaVm    = (int)($post['harga_vm'] ?? 0);
        $hargaVm    = ($hargaVm > 0 && $hargaVm !== $harga) ? $hargaVm : null;
        $payType    = $post['payment_type'] ?? 'all';
        $status     = $post['status'] ?? 'active';
        $vendorName = trim($post['vendor'] ?? '');

        if ($id <= 0 || empty($nama)) {
            return ['status' => false, 'message' => 'Data produk tidak valid.'];
        }

        $oldData = $this->db->query("SELECT * FROM produk WHERE id = $id")->fetch_assoc();
        if (!$oldData) {
            return ['status' => false, 'message' => 'Produk tidak ditemukan.'];
        }

        $vId = $this->vendorIdByName($vendorName);
        if ($vId === null) {
            return ['status' => false, 'message' => "Vendor '$vendorName' tidak ditemukan di Master Vendor. Pilih vendor dari daftar."];
        }
        $dupe = $this->findDuplicateProduct($nama, $ukuran, $vId, $id);
        if ($dupe) {
            return ['status' => false, 'message' => "Sudah ada produk '{$dupe['nama']}' ({$dupe['ukuran']}) dari vendor ini (ID {$dupe['id']}). Perubahan tidak disimpan agar produk tidak dobel."];
        }

        $gambarPath = $oldData['gambar'];
        if (!empty($files['foto']['name']) && $files['foto']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($files['foto']['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            if (in_array($ext, $allowedExts)) {
                $uploadDir = APP_ROOT . '/uploads/produk/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $newFileName = 'prod_' . time() . '_' . strtolower(nomor_acak(6)) . '.' . $ext;
                $targetFile  = $uploadDir . $newFileName;
                if (move_uploaded_file($files['foto']['tmp_name'], $targetFile)) {
                    $gambarPath = 'uploads/produk/' . $newFileName;
                }
            }
        }

        $stmt = $this->db->prepare("UPDATE produk SET nama = ?, vendor = ?, vendor_id = ?, sub_kategori = ?, satuan = ?, ukuran = ?, harga = ?, harga_tunai = ?, harga_qris = ?, harga_vm = ?, payment_type = ?, status = ?, gambar = ? WHERE id = ?");
        $stmt->bind_param("ssisssiiiisssi", $nama, $vendorName, $vId, $subKat, $satuan, $ukuran, $harga, $hargaTunai, $hargaQris, $hargaVm, $payType, $status, $gambarPath, $id);
        $stmt->execute();
        $stmt->close();

        $newData = [
            'id' => $id,
            'nama' => $nama,
            'vendor' => $vendorName,
            'vendor_id' => $vId,
            'sub_kategori' => $subKat,
            'satuan' => $satuan,
            'ukuran' => $ukuran,
            'harga_tunai' => $hargaTunai,
            'harga_qris' => $hargaQris,
            'harga_vm' => $hargaVm,
            'status' => $status,
            'gambar' => $gambarPath
        ];

        // Audit Trail UPDATE
        $this->logActivity('Produk', 'UPDATE', "Pembaruan Master Produk: $nama (ID: $id)", $oldData, $newData);

        return ['status' => true, 'message' => "Perubahan produk '$nama' berhasil disimpan.", 'product_id' => $id];
    }

    /** ID vendor dari nama yang dipilih di form produk (pilihan form berisi nama_vendor). Null bila tidak terdaftar. */
    private function vendorIdByName(string $vendorName): ?int {
        if ($vendorName === '') return null;
        $stmt = $this->db->prepare("SELECT id FROM vendors WHERE nama_vendor = ? LIMIT 1");
        $stmt->bind_param("s", $vendorName);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int)$row['id'] : null;
    }

    /** Produk lain dengan nama, ukuran, dan vendor yang sama (tanpa membedakan huruf besar/kecil dan spasi). */
    private function findDuplicateProduct(string $nama, string $ukuran, int $vendorId, int $exceptId = 0): ?array {
        $norm = static fn(string $s): string => strtoupper(preg_replace('/\s+/', '', $s));
        $stmt = $this->db->prepare("SELECT id, nama, ukuran, status FROM produk
                                    WHERE vendor_id = ? AND id <> ?
                                      AND UPPER(REPLACE(nama, ' ', '')) = ? AND UPPER(REPLACE(COALESCE(ukuran, ''), ' ', '')) = ?
                                    ORDER BY (status = 'active') DESC, id ASC LIMIT 1");
        $n = $norm($nama);
        $u = $norm($ukuran);
        $stmt->bind_param("iiss", $vendorId, $exceptId, $n, $u);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /**
     * Periksa isian vendor. Mengembalikan pesan kesalahan, atau string kosong bila isian sah.
     * $exceptId: id vendor yang sedang diubah, supaya kodenya sendiri tidak dianggap dobel.
     */
    private function vendorInputError(string $kode, string $nama, string $kontak, string $status, int $exceptId = 0): string {
        if ($kode === '') return 'ID vendor wajib diisi.';
        if ($nama === '') return 'Nama vendor wajib diisi.';
        if (mb_strlen($kode) > 50) return 'ID vendor paling panjang 50 karakter.';
        if (mb_strlen($nama) > 150) return 'Nama vendor paling panjang 150 karakter.';
        if (mb_strlen($kontak) > 100) return 'Kontak paling panjang 100 karakter.';
        if (!in_array($status, ['active', 'inactive'], true)) return 'Status vendor tidak dikenal.';

        $stmt = $this->db->prepare("SELECT id FROM vendors WHERE kode_vendor = ? AND id <> ? LIMIT 1");
        $stmt->bind_param("si", $kode, $exceptId);
        $stmt->execute();
        $dobel = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($dobel) return "ID vendor '$kode' sudah dipakai vendor lain.";

        return '';
    }

    public function handleAddVendor($post) {
        $kode   = trim((string)($post['kode_vendor'] ?? ''));
        $nama   = trim((string)($post['nama_vendor'] ?? ''));
        $alamat = trim((string)($post['alamat'] ?? ''));
        $kontak = trim((string)($post['kontak'] ?? ''));
        $status = (string)($post['status'] ?? 'active');

        $error = $this->vendorInputError($kode, $nama, $kontak, $status);
        if ($error !== '') return ['status' => false, 'message' => $error];

        $stmt = $this->db->prepare("INSERT INTO vendors (kode_vendor, nama_vendor, alamat, kontak, status) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $kode, $nama, $alamat, $kontak, $status);
        $stmt->execute();
        $vId = $stmt->insert_id;
        $stmt->close();

        $this->logActivity('Vendor', 'CREATE', "Pendaftaran Vendor: $nama ($kode)", null, $post);
        return ['status' => true, 'message' => "Vendor mitra '$nama' berhasil didaftarkan.", 'vendor_id' => $vId];
    }

    public function handleEditVendor($post) {
        $id     = (int)($post['id'] ?? 0);
        $kode   = trim((string)($post['kode_vendor'] ?? ''));
        $nama   = trim((string)($post['nama_vendor'] ?? ''));
        $alamat = trim((string)($post['alamat'] ?? ''));
        $kontak = trim((string)($post['kontak'] ?? ''));
        $status = (string)($post['status'] ?? 'active');

        $oldData = $this->db->query("SELECT * FROM vendors WHERE id = $id")->fetch_assoc();
        if (!$oldData) return ['status' => false, 'message' => 'Vendor tidak ditemukan.'];

        $error = $this->vendorInputError($kode, $nama, $kontak, $status, $id);
        if ($error !== '') return ['status' => false, 'message' => $error];

        $stmt = $this->db->prepare("UPDATE vendors SET kode_vendor = ?, nama_vendor = ?, alamat = ?, kontak = ?, status = ? WHERE id = ?");
        $stmt->bind_param("sssssi", $kode, $nama, $alamat, $kontak, $status, $id);
        $stmt->execute();
        $stmt->close();

        // Nama vendor juga tersimpan sebagai teks di produk.vendor (pilihan form produk): ikut diperbarui saat vendor diganti nama.
        if ($nama !== (string)$oldData['nama_vendor']) {
            $oldNama = (string)$oldData['nama_vendor'];
            $stmtP = $this->db->prepare("UPDATE produk SET vendor = ?, vendor_id = ? WHERE vendor_id = ? OR vendor = ?");
            $stmtP->bind_param("siis", $nama, $id, $id, $oldNama);
            $stmtP->execute();
            $stmtP->close();
        }

        $this->logActivity('Vendor', 'UPDATE', "Pembaruan Vendor: $nama (ID: $id)", $oldData, $post);
        return ['status' => true, 'message' => "Profil vendor '$nama' berhasil diperbarui."];
    }

    public function handleDeleteProduct($id) {
        $id = (int)$id;
        $oldData = $this->db->query("SELECT * FROM produk WHERE id = $id")->fetch_assoc();
        if (!$oldData) return ['status' => false, 'message' => 'Produk tidak ditemukan.'];

        // Riwayat/stok yang membuat produk tidak boleh dihapus permanen (cukup dinonaktifkan).
        // Baris stok_lokasi bernilai 0 bukan riwayat: itu hanya slot stok per lokasi dan ikut terhapus (ON DELETE CASCADE).
        $references = [
            'cashier_sales'           => "product_id = $id",
            'penjualan'               => "product_id = $id",
            'vm_sale_items'           => "product_id = $id",
            'stock_mutations'         => "product_id = $id",
            'stock_opname_items'      => "product_id = $id",
            'delivery_order_items'    => "product_id = $id",
            'returns'                 => "product_id = $id",
            'return_items'            => "product_id = $id",
            'rumah_tangga'            => "id_produk = $id",
            'drop_in_details'         => "produk_id = $id",
            'stok_batches'            => "produk_id = $id",
            'product_batches'         => "product_id = $id",
            'damaged_goods_transfers' => "product_id = $id",
            'approval_requests'       => "product_id = $id",
            'stok_lokasi'             => "product_id = $id AND (quantity <> 0 OR stock_damaged <> 0 OR stock_expired <> 0)",
            'vm_display_slots'        => "product_id = $id",
            'vm_slots'                => "id_produk = $id"
        ];
        $referenceCounts = [];

        foreach ($references as $table => $where) {
            $tableEscaped = $this->db->real_escape_string($table);
            $tableExists = $this->db->query("SHOW TABLES LIKE '$tableEscaped'");
            if (!$tableExists || $tableExists->num_rows === 0) {
                continue;
            }
            $countResult = $this->db->query("SELECT COUNT(*) AS total FROM `$table` WHERE $where");
            if ($countResult) {
                $count = (int)$countResult->fetch_assoc()['total'];
                if ($count > 0) {
                    $referenceCounts[$table] = $count;
                }
            }
        }
        if ((int)$oldData['stok_gudang'] + (int)$oldData['stok_gudang_cash'] + (int)$oldData['stok_gudang_qris'] > 0) {
            $referenceCounts['produk.stok_gudang'] = (int)$oldData['stok_gudang'];
        }

        if ($referenceCounts) {
            $oldStatus = $oldData['status'];
            $this->db->query("UPDATE produk SET status = 'inactive' WHERE id = $id");
            $this->logActivity('Produk', 'DEACTIVATE', "Produk '{$oldData['nama']}' dinonaktifkan karena memiliki histori atau stok", $oldData, [
                'id' => $id,
                'status_before' => $oldStatus,
                'status_after' => 'inactive',
                'references' => $referenceCounts
            ]);
            return [
                'status' => true,
                'message' => "Produk '{$oldData['nama']}' memiliki histori/stok dan dinonaktifkan agar data audit tetap utuh."
            ];
        }

        $this->db->begin_transaction();
        try {
            $this->db->query("DELETE FROM produk_vendors WHERE produk_id = $id");
            $this->db->query("DELETE FROM product_outlets WHERE product_id = $id");
            // Peringatan otomatis (mis. "stok habis") untuk produk ini tidak berarti lagi setelah produknya dihapus.
            $this->db->query("DELETE FROM anomaly_logs WHERE product_id = $id");
            $this->db->query("DELETE FROM produk WHERE id = $id");

            $this->logActivity('Produk', 'DELETE', "Penghapusan produk tanpa histori: {$oldData['nama']} (ID: $id)", $oldData, null);
            $this->db->commit();

            // Foto baru dihapus setelah commit, supaya rollback tidak meninggalkan produk tanpa gambar.
            // Hanya foto unggahan sendiri (uploads/produk/) yang tidak dipakai produk lain; gambar bawaan di assets/ tidak pernah dihapus.
            $gambar = (string)($oldData['gambar'] ?? '');
            if ($gambar !== '' && str_starts_with($gambar, 'uploads/produk/') && !str_contains($gambar, '..')) {
                $stmtImg = $this->db->prepare("SELECT COUNT(*) FROM produk WHERE gambar = ?");
                $stmtImg->bind_param('s', $gambar);
                $stmtImg->execute();
                $dipakaiLain = (int)$stmtImg->get_result()->fetch_row()[0];
                $stmtImg->close();
                if ($dipakaiLain === 0 && is_file(APP_ROOT . '/' . $gambar)) {
                    @unlink(APP_ROOT . '/' . $gambar);
                }
            }
            return ['status' => true, 'message' => "Produk '{$oldData['nama']}' berhasil dihapus karena belum memiliki histori atau stok."];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => "Gagal menghapus produk: " . pesan_galat($e)];
        }
    }

    public function handleDeleteVendor($id) {
        $id = (int)$id;
        $oldData = $this->db->query("SELECT * FROM vendors WHERE id = $id")->fetch_assoc();
        if (!$oldData) return ['status' => false, 'message' => 'Vendor tidak ditemukan.'];

        $nama = $oldData['nama_vendor'];

        // Vendor yang masih dipakai produk tidak boleh dihapus: produk akan kehilangan vendornya.
        $produkRes = $this->db->query("SELECT nama FROM produk WHERE vendor_id = $id ORDER BY nama");
        $produkNama = [];
        while ($produkRes && ($r = $produkRes->fetch_row())) $produkNama[] = $r[0];
        if ($produkNama) {
            $daftar = implode(', ', array_slice($produkNama, 0, 3)) . (count($produkNama) > 3 ? ', dan ' . (count($produkNama) - 3) . ' lainnya' : '');
            return ['status' => false, 'message' => "Vendor '$nama' masih dipakai " . count($produkNama) . " produk ($daftar). Pindahkan atau hapus produknya dulu, atau ubah status vendor menjadi nonaktif."];
        }

        // Riwayat barang masuk/batch/DO/mutasi tetap menunjuk vendor ini, jadi vendor dengan riwayat cukup dinonaktifkan.
        $riwayat = [];
        foreach (['drop_ins' => 'barang masuk', 'stok_batches' => 'lot stok', 'delivery_order_items' => 'baris DO', 'stock_mutations' => 'mutasi stok'] as $tabel => $label) {
            $cek = $this->db->query("SHOW TABLES LIKE '$tabel'");
            if (!$cek || $cek->num_rows === 0) continue;
            $n = (int)$this->db->query("SELECT COUNT(*) FROM `$tabel` WHERE vendor_id = $id")->fetch_row()[0];
            if ($n > 0) $riwayat[] = "$n $label";
        }
        if ($riwayat) {
            if ($oldData['status'] !== 'inactive') {
                $this->db->query("UPDATE vendors SET status = 'inactive' WHERE id = $id");
                $this->logActivity('Vendor', 'DEACTIVATE', "Vendor '$nama' dinonaktifkan karena memiliki riwayat", $oldData, ['status' => 'inactive', 'riwayat' => $riwayat]);
            }
            return ['status' => true, 'message' => "Vendor '$nama' sudah punya riwayat (" . implode(', ', $riwayat) . "), jadi dinonaktifkan, bukan dihapus, agar laporan lama tetap utuh."];
        }

        $this->db->begin_transaction();
        try {
            $this->db->query("DELETE FROM produk_vendors WHERE vendor_id = $id");
            $this->db->query("DELETE FROM vendors WHERE id = $id");

            $this->logActivity('Vendor', 'DELETE', "Penghapusan Vendor Mitra: {$oldData['nama_vendor']} (ID: $id)", $oldData, null);
            $this->db->commit();
            return ['status' => true, 'message' => "Vendor mitra '{$oldData['nama_vendor']}' berhasil dihapus."];
        } catch (Throwable $e) {
            $this->db->rollback();
            return ['status' => false, 'message' => "Gagal menghapus vendor: " . pesan_galat($e)];
        }
    }

    public function getAllProducts() {
        $products = [];
        $res = $this->db->query("SELECT * FROM produk WHERE status = 'active' ORDER BY nama ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $products[] = $r;
            }
        }
        return $products;
    }
}

<?php
/**
 * Migrasi skema otomatis. Dijalankan sekali tiap VELOCE_SCHEMA_VERSION naik (lihat runSchemaMigrationsOnce).
 */

// Versi skema yang diharapkan kode ini. Naikkan angka ini setiap kali isi ensure*SchemaCompatibility berubah,
// supaya migrasi otomatis dijalankan ulang satu kali pada request berikutnya.
// v3: deskripsi izin di tabel permissions diselaraskan dengan fitur yang dikontrolnya (ensurePermissionDescriptions).
// v4: penjualan VM hasil hitung sisa (produk.harga_vm, tabel vm_sales dan vm_sale_items; ensureVmSalesSchema).
// v5: persetujuan transaksi (kolom tambahan di approval_requests; ensureApprovalSchema).
// v6: produk.vendor_id diisi dari nama vendor untuk produk lama yang belum punya, produk.vendor dilebarkan
//     menjadi 150 karakter seperti vendors.nama_vendor (ensureProductVendorLink).
// v7: persetujuan hanya lewat Approval Center (kolom dan pengaturan bot dibuang di ensureApprovalSchema).
if (!defined('VELOCE_SCHEMA_VERSION')) {
    define('VELOCE_SCHEMA_VERSION', 7);
}

if (!function_exists('schemaQuerySafe')) {
    // Query migrasi otomatis; kolom/index yang sudah ada tidak boleh menghentikan halaman.
    function schemaQuerySafe($db, string $sql) {
        try {
            return $db->query($sql);
        } catch (Throwable $e) {
            error_log('Migrasi skema dilewati: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('ensureLocationSchemaCompatibility')) {
    function ensureLocationSchemaCompatibility($db) {
        if (!$db || !method_exists($db, 'query')) {
            return;
        }

        $cols = [];
        $res = schemaQuerySafe($db, 'SHOW COLUMNS FROM locations');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cols[] = $row['Field'];
            }
        }

        $additions = [];
        if (!in_array('description', $cols, true)) {
            $additions[] = in_array('type', $cols, true)
                ? "ADD COLUMN description TEXT NULL AFTER type"
                : "ADD COLUMN description TEXT NULL";
        }
        if (!in_array('capacity', $cols, true)) {
            $additions[] = in_array('description', $cols, true)
                ? "ADD COLUMN capacity INT NOT NULL DEFAULT 0 AFTER description"
                : "ADD COLUMN capacity INT NOT NULL DEFAULT 0";
        }
        if (!in_array('is_active', $cols, true)) {
            $additions[] = in_array('capacity', $cols, true)
                ? "ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER capacity"
                : "ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1";
        }
        if (!in_array('payment_method', $cols, true)) {
            $additions[] = in_array('type', $cols, true)
                ? "ADD COLUMN payment_method ENUM('cash','qris','all') NOT NULL DEFAULT 'cash' AFTER type"
                : "ADD COLUMN payment_method ENUM('cash','qris','all') NOT NULL DEFAULT 'cash'";
        }
        if (!in_array('status', $cols, true)) {
            $target = in_array('address', $cols, true) ? 'address' : (in_array('payment_method', $cols, true) ? 'payment_method' : 'type');
            $additions[] = "ADD COLUMN status ENUM('active','inactive','maintenance') NOT NULL DEFAULT 'active' AFTER $target";
        }

        foreach ($additions as $sql) {
            schemaQuerySafe($db, 'ALTER TABLE locations ' . $sql);
        }

        $currentColsRes = schemaQuerySafe($db, 'SHOW COLUMNS FROM locations');
        $currentCols = [];
        if ($currentColsRes) {
            while ($row = $currentColsRes->fetch_assoc()) {
                $currentCols[] = $row['Field'];
            }
        }

        if (in_array('payment_method', $currentCols, true)) {
            // 'all' adalah nilai enum yang sah (lokasi menerima tunai dan QRIS), jadi tidak ikut ditimpa.
            schemaQuerySafe($db, "UPDATE locations SET payment_method = CASE
                WHEN LOWER(COALESCE(payment_method, '')) IN ('qris','qr','q-ris') THEN 'qris'
                WHEN LOWER(COALESCE(payment_method, '')) IN ('tunai','cash','cashless','tuna') THEN 'cash'
                ELSE 'cash'
            END WHERE payment_method IS NULL OR payment_method = '' OR LOWER(payment_method) NOT IN ('cash','qris','all')");
        }

        if (in_array('status', $currentCols, true)) {
            schemaQuerySafe($db, "UPDATE locations SET status = 'active' WHERE status IS NULL OR status = ''");
        }

        if (in_array('is_active', $currentCols, true)) {
            schemaQuerySafe($db, "UPDATE locations SET is_active = CASE WHEN status = 'active' THEN 1 ELSE 0 END WHERE is_active IS NULL OR is_active NOT IN (0,1)");
        }
    }
}

if (!function_exists('ensureCashierSchemaCompatibility')) {
    function ensureCashierSchemaCompatibility($db) {
        if (!$db || !method_exists($db, 'query')) {
            return;
        }

        $tables = [
            'cashier_sessions' => "CREATE TABLE IF NOT EXISTS cashier_sessions (
                id INT NOT NULL AUTO_INCREMENT,
                user_id INT NOT NULL,
                outlet_id INT NULL,
                session_code VARCHAR(50) NOT NULL UNIQUE,
                shift_date DATE NOT NULL,
                opening_cash DECIMAL(15,2) NOT NULL DEFAULT 0,
                opening_qris DECIMAL(15,2) NOT NULL DEFAULT 0,
                total_cash_sales DECIMAL(15,2) NOT NULL DEFAULT 0,
                total_qris_sales DECIMAL(15,2) NOT NULL DEFAULT 0,
                total_sales DECIMAL(15,2) NOT NULL DEFAULT 0,
                closing_cash DECIMAL(15,2) NOT NULL DEFAULT 0,
                closing_qris DECIMAL(15,2) NOT NULL DEFAULT 0,
                status ENUM('open','closed','reopened') NOT NULL DEFAULT 'open',
                opened_by VARCHAR(100) NOT NULL DEFAULT '',
                closed_by VARCHAR(100) NOT NULL DEFAULT '',
                opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                closed_at DATETIME NULL,
                notes TEXT NULL,
                PRIMARY KEY (id),
                KEY idx_user_id (user_id),
                KEY idx_outlet_id (outlet_id),
                KEY idx_shift_date (shift_date),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'cashier_sales' => "CREATE TABLE IF NOT EXISTS cashier_sales (
                id BIGINT NOT NULL AUTO_INCREMENT,
                session_id INT NOT NULL,
                user_id INT NOT NULL,
                outlet_id INT NULL,
                product_id INT NULL,
                payment_method ENUM('cash','qris') NOT NULL DEFAULT 'cash',
                quantity INT NOT NULL DEFAULT 0,
                unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
                total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                sale_date DATE NOT NULL,
                sold_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                notes TEXT NULL,
                reference_code VARCHAR(80) NOT NULL DEFAULT '',
                created_by VARCHAR(100) NOT NULL DEFAULT '',
                PRIMARY KEY (id),
                KEY idx_session_id (session_id),
                KEY idx_user_id (user_id),
                KEY idx_outlet_id (outlet_id),
                KEY idx_payment_method (payment_method),
                KEY idx_sale_date (sale_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'cashier_shift_closures' => "CREATE TABLE IF NOT EXISTS cashier_shift_closures (
                id BIGINT NOT NULL AUTO_INCREMENT,
                session_id INT NOT NULL,
                user_id INT NOT NULL,
                outlet_id INT NULL,
                opening_cash DECIMAL(15,2) NOT NULL DEFAULT 0,
                closing_cash DECIMAL(15,2) NOT NULL DEFAULT 0,
                cash_sales_total DECIMAL(15,2) NOT NULL DEFAULT 0,
                qris_sales_total DECIMAL(15,2) NOT NULL DEFAULT 0,
                total_sales DECIMAL(15,2) NOT NULL DEFAULT 0,
                difference DECIMAL(15,2) NOT NULL DEFAULT 0,
                notes TEXT NULL,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_session_id (session_id),
                KEY idx_user_id (user_id),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'cashier_audit_logs' => "CREATE TABLE IF NOT EXISTS cashier_audit_logs (
                id BIGINT NOT NULL AUTO_INCREMENT,
                session_id INT NULL,
                user_id INT NOT NULL,
                action VARCHAR(80) NOT NULL DEFAULT '',
                reason TEXT NULL,
                old_value LONGTEXT NULL,
                new_value LONGTEXT NULL,
                ip_address VARCHAR(45) NOT NULL DEFAULT '',
                user_agent VARCHAR(500) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_session_id (session_id),
                KEY idx_user_id (user_id),
                KEY idx_action (action),
                KEY idx_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'cashier_user_outlets' => "CREATE TABLE IF NOT EXISTS cashier_user_outlets (
                user_id INT NOT NULL,
                outlet_id INT NOT NULL,
                assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id),
                KEY idx_outlet_id (outlet_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];

        foreach ($tables as $sql) {
            schemaQuerySafe($db, $sql);
        }

        $keyResult = schemaQuerySafe($db, "SHOW INDEX FROM cashier_user_outlets WHERE Key_name='PRIMARY'");
        $primaryColumns = [];
        if ($keyResult) {
            while ($key = $keyResult->fetch_assoc()) {
                $primaryColumns[(int)$key['Seq_in_index']] = $key['Column_name'];
            }
        }
        ksort($primaryColumns);
        if (array_values($primaryColumns) !== ['user_id', 'outlet_id']) {
            schemaQuerySafe($db, "ALTER TABLE cashier_user_outlets DROP PRIMARY KEY, ADD PRIMARY KEY (user_id, outlet_id)");
        }
    }
}

if (!function_exists('ensurePermissionDescriptions')) {
    // Idempoten: hanya mengubah kolom description untuk kode izin yang sudah ada; tidak menambah/menghapus izin
    // dan tidak menyentuh role_permissions. Teks ini tampil di daftar centang izin pada Manajemen Akun > Role.
    function ensurePermissionDescriptions($db): void {
        $descriptions = [
            'stock.view'         => 'Lihat monitoring stok multi-titik, katalog persediaan, dan kedaluwarsa (FEFO)',
            'outlet.view'        => 'Lihat stok kasir outlet di Monitoring Stok',
            'vm.view'            => 'Lihat stok vending machine di Monitoring Stok',
            'report.sales'       => 'Laporan penjualan per titik, produk, dan hari',
            'report.stock'       => 'Laporan stok inventaris & arus mutasi logistik',
            'report.performance' => 'Laporan kinerja outlet & vending machine',
            'report.executive'   => 'Ringkasan eksekutif (siap cetak)',
            'system.manage'      => 'Kelola pengaturan sistem (identitas perusahaan, keamanan login, ambang stok)',
            'backup.manage'      => 'Kelola backup & restore database di portal Gudang',
            'master.view'        => 'Lihat data master & buka portal Gudang (baca saja)',
            'master.manage'      => 'Kelola data master & transaksi Gudang (perlu juga izin lihat data master)',
        ];
        $stmt = $db->prepare("UPDATE permissions SET description = ? WHERE code = ? AND description <> ?");
        foreach ($descriptions as $code => $desc) {
            $stmt->bind_param('sss', $desc, $code, $desc);
            $stmt->execute();
        }
        $stmt->close();
    }
}

if (!function_exists('ensureVmSalesSchema')) {
    // Penjualan VM dicatat dari hitung sisa barang di mesin (VM tidak terhubung ke aplikasi).
    // Satu baris vm_sales = satu VM pada satu tanggal hitung; rincian per produk di vm_sale_items.
    function ensureVmSalesSchema($db): void {
        $cols = [];
        $res = schemaQuerySafe($db, 'SHOW COLUMNS FROM produk');
        if ($res) {
            while ($row = $res->fetch_assoc()) $cols[] = $row['Field'];
        }
        if ($cols && !in_array('harga_vm', $cols, true)) {
            schemaQuerySafe($db, "ALTER TABLE produk ADD COLUMN harga_vm INT NULL DEFAULT NULL AFTER harga_qris");
        }
        schemaQuerySafe($db, "CREATE TABLE IF NOT EXISTS vm_sales (
            id INT NOT NULL AUTO_INCREMENT,
            doc_no VARCHAR(50) NOT NULL,
            batch_no VARCHAR(50) NOT NULL,
            location_id INT NOT NULL,
            tanggal_hitung DATE NOT NULL,
            counted_at DATETIME NOT NULL,
            period_from DATE NULL,
            payment_method ENUM('tunai','qris') NOT NULL DEFAULT 'tunai',
            total_qty INT NOT NULL DEFAULT 0,
            expected DECIMAL(12,2) NOT NULL DEFAULT 0,
            received DECIMAL(12,2) NOT NULL DEFAULT 0,
            selisih DECIMAL(12,2) NOT NULL DEFAULT 0,
            status ENUM('aktif','batal') NOT NULL DEFAULT 'aktif',
            catatan VARCHAR(255) NULL,
            created_by VARCHAR(100) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            voided_by VARCHAR(100) NULL,
            voided_at DATETIME NULL,
            void_reason VARCHAR(255) NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_vm_sales_doc (doc_no),
            KEY idx_vm_sales_loc (location_id, status, tanggal_hitung),
            KEY idx_vm_sales_batch (batch_no),
            CONSTRAINT fk_vm_sales_loc FOREIGN KEY (location_id) REFERENCES locations (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        schemaQuerySafe($db, "CREATE TABLE IF NOT EXISTS vm_sale_items (
            id INT NOT NULL AUTO_INCREMENT,
            vm_sale_id INT NOT NULL,
            product_id INT NOT NULL,
            stok_tercatat INT NOT NULL DEFAULT 0,
            sisa INT NOT NULL DEFAULT 0,
            terjual INT NOT NULL DEFAULT 0,
            harga DECIMAL(12,2) NOT NULL DEFAULT 0,
            subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_vm_items_sale (vm_sale_id),
            CONSTRAINT fk_vm_items_sale FOREIGN KEY (vm_sale_id) REFERENCES vm_sales (id) ON DELETE CASCADE,
            CONSTRAINT fk_vm_items_prod FOREIGN KEY (product_id) REFERENCES produk (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }
}

if (!function_exists('ensureApprovalSchema')) {
    // Kolom untuk persetujuan: aksi yang ditahan, isiannya, dan hasil eksekusinya.
    function ensureApprovalSchema($db): void {
        $cols = [];
        $res = schemaQuerySafe($db, 'SHOW COLUMNS FROM approval_requests');
        if (!$res) return;
        while ($row = $res->fetch_assoc()) $cols[$row['Field']] = $row['Type'];
        $add = [
            'action'       => "VARCHAR(60) NULL",
            'portal'       => "VARCHAR(20) NULL",
            'payload'      => "LONGTEXT NULL",
            'decided_via'  => "VARCHAR(20) NULL",
            'exec_status'  => "VARCHAR(20) NULL",
            'exec_message' => "TEXT NULL",
            'executed_at'  => "DATETIME NULL",
        ];
        foreach ($add as $name => $def) {
            if (!isset($cols[$name])) schemaQuerySafe($db, "ALTER TABLE approval_requests ADD COLUMN $name $def");
        }
        if (isset($cols['tg_messages'])) schemaQuerySafe($db, 'ALTER TABLE approval_requests DROP COLUMN tg_messages');
        schemaQuerySafe($db, "DELETE FROM settings WHERE key_name LIKE 'telegram\\_%' OR key_name = 'approval_chat_id'");
        // Nama petugas tidak boleh terisi nama orang tertentu bila kolomnya tidak dikirim.
        schemaQuerySafe($db, "ALTER TABLE audit_logs ALTER COLUMN user_nama SET DEFAULT ''");
        schemaQuerySafe($db, "ALTER TABLE drop_ins ALTER COLUMN petugas_nama SET DEFAULT ''");
        if (isset($cols['status']) && strpos($cols['status'], 'cancelled') === false) {
            schemaQuerySafe($db, "ALTER TABLE approval_requests MODIFY COLUMN status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending'");
        }
    }
}

if (!function_exists('ensureProductVendorLink')) {
    // Produk yang didaftarkan sebelum perbaikan v6 tersimpan tanpa vendor_id, sehingga daftar produk di Barang Masuk kosong.
    // Idempoten: hanya mengisi vendor_id yang kosong/0 dan hanya bila nama vendor cocok persis dengan Master Vendor.
    function ensureProductVendorLink($db): void {
        schemaQuerySafe($db, "ALTER TABLE produk MODIFY COLUMN vendor VARCHAR(150) NOT NULL DEFAULT ''");
        schemaQuerySafe($db, "UPDATE produk p JOIN vendors v ON v.nama_vendor = p.vendor
                              SET p.vendor_id = v.id
                              WHERE p.vendor_id IS NULL OR p.vendor_id = 0");
    }
}

if (!function_exists('storedSchemaVersion')) {
    // Versi skema tersimpan di settings.key_name = 'schema_version'. Baris/tabel belum ada dianggap versi 0.
    function storedSchemaVersion($db): int {
        try {
            $res = $db->query("SELECT value FROM settings WHERE key_name = 'schema_version' LIMIT 1");
            $row = $res ? $res->fetch_assoc() : null;
            return (int)($row['value'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('runSchemaMigrationsOnce')) {
    // Migrasi hanya jalan saat versi tersimpan lebih rendah dari VELOCE_SCHEMA_VERSION, bukan di setiap request.
    function runSchemaMigrationsOnce($db): void {
        if (storedSchemaVersion($db) >= VELOCE_SCHEMA_VERSION) {
            return;
        }

        try {
            ensureLocationSchemaCompatibility($db);
            ensureCashierSchemaCompatibility($db);
            ensurePermissionDescriptions($db);
            ensureVmSalesSchema($db);
            ensureApprovalSchema($db);
            ensureProductVendorLink($db);
            // Versi hanya dicatat bila tabel inti benar-benar ada; kalau belum, migrasi dicoba lagi nanti.
            $db->query('SELECT 1 FROM locations LIMIT 1');
            $db->query('SELECT 1 FROM cashier_user_outlets LIMIT 1');
            $db->query('SELECT 1 FROM vm_sales LIMIT 1');
            $db->query('SELECT harga_vm FROM produk LIMIT 1');
            $db->query('SELECT action, exec_status FROM approval_requests LIMIT 1');
        } catch (Throwable $e) {
            error_log('Pemeriksaan skema gagal: ' . $e->getMessage());
            return;
        }

        try {
            $stmt = $db->prepare("INSERT INTO settings (key_name, value, category, type, description)
                                  VALUES ('schema_version', ?, 'system', 'integer', 'Versi migrasi skema otomatis (diisi oleh config/database.php)')
                                  ON DUPLICATE KEY UPDATE value = VALUES(value)");
            $version = (string)VELOCE_SCHEMA_VERSION;
            $stmt->bind_param('s', $version);
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $e) {
            // Tabel settings belum ada: migrasi akan dicoba lagi pada request berikutnya.
            error_log('Versi skema tidak tersimpan: ' . $e->getMessage());
        }
    }
}

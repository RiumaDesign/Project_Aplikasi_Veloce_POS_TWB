# Veloce POS

Aplikasi kasir dan gudang minuman berbasis web untuk outlet dan vending machine di kawasan wisata. Dibangun sebagai Capstone Project Teknik Informatika S1, Fakultas Teknik, Universitas Muhammadiyah Magelang.

Tiga portal dalam satu aplikasi:

- **Administrator**: pemantauan stok semua titik, laporan penjualan, persetujuan transaksi, jejak audit, akun dan hak akses.
- **Gudang**: barang masuk, kirim barang (DO) dengan urutan FEFO, penjualan vending machine, retur, stock opname, cadangan database.
- **Kasir**: buka dan tutup shift, transaksi tunai dan QRIS, struk, pembatalan yang menunggu persetujuan.

Data di `database/veloce_pos.sql` adalah data contoh. Vendor, pengguna, stok, dan transaksinya fiktif.

Kebutuhan: PHP 8.3 (ekstensi mysqli), MySQL 8 atau MariaDB 10.4 ke atas, Apache.

## Menjalankan di komputer sendiri

**Dengan Docker**

```
docker compose up --build
```

Buka `http://localhost:8080`. Akun contoh terkunci sampai `VELOCE_ADMIN_PASSWORD` dan `VELOCE_DEMO_PASSWORD` diisi (minimal 8 karakter) di berkas `.env`.

**Dengan Laragon atau XAMPP**

1. Taruh folder ini di folder web, lalu buat database kosong bernama `veloce_pos`.
2. Salin `.env.example` menjadi `.env`, isi koneksi database, `VELOCE_ADMIN_PASSWORD`, dan `VELOCE_DEMO_PASSWORD`.
3. Jalankan `php app/Console/pasang.php` dari folder proyek, lalu buka aplikasi di browser.

Akun contoh: `admin` (super admin), `supervisor`, `gudang1`, `gudang2`, `kasir1`, `kasir2`. Tidak ada password bawaan di repositori ini.

## Memasang di hosting

Aplikasi membutuhkan PHP dan MySQL, sehingga tidak bisa berjalan di GitHub Pages.

**Railway** (memakai `Dockerfile` dan `railway.json`)

1. Buat proyek baru dari repositori ini, lalu tambahkan layanan MySQL di proyek yang sama.
2. Isi variabel pada layanan aplikasi:

   | Variabel | Nilai |
   | --- | --- |
   | `DB_HOST` | `${{MySQL.MYSQLHOST}}` |
   | `DB_PORT` | `${{MySQL.MYSQLPORT}}` |
   | `DB_USER` | `${{MySQL.MYSQLUSER}}` |
   | `DB_PASS` | `${{MySQL.MYSQLPASSWORD}}` |
   | `DB_NAME` | `${{MySQL.MYSQLDATABASE}}` |
   | `VELOCE_ADMIN_PASSWORD` | password akun `admin` |
   | `VELOCE_DEMO_PASSWORD` | password akun contoh lainnya |

3. Buat domain publik di pengaturan jaringan layanan aplikasi. Database terisi otomatis saat aplikasi pertama kali menyala. Akun terkunci sampai kedua variabel password diisi, dan mengganti nilainya mengganti password akunnya.
4. Pasang volume di `/var/www/html/uploads` dan `/var/www/html/storage` bila foto produk dan berkas cadangan harus bertahan setelah pemasangan ulang.

**Hosting PHP biasa (cPanel dan sejenisnya)**

1. Unggah semua berkas, lalu impor `database/veloce_pos.sql` lewat phpMyAdmin.
2. Isi `.env` dengan koneksi database dari hosting.
3. Di komputer sendiri jalankan `php app/Console/pasang.php --cetak-sql`, lalu tempel hasilnya di tab SQL phpMyAdmin untuk mengaktifkan akun.

## Memperbarui aplikasi yang sudah berjalan

Cadangkan database dari Gudang > Backup & Restore, lalu ganti folder `app/`, `assets/`, `config/`, dan `database/`. Jangan hapus `.env` dan `uploads/`. Perubahan struktur tabel berjalan otomatis pada halaman pertama yang dibuka (`database/migrations/schema.php`).

## Struktur folder

```
admin.php, gudang.php, cashier.php     entry point tiap portal (tipis, hanya urutan alur)
login.php, logout.php, index.php       masuk, keluar, halaman awal

app/
  bootstrap.php        konstanta path, konfigurasi, helper, autoload kelas App\
  Controllers/         logika bisnis dan akses database
    AdminController.php, GudangController.php, CashierController.php
    Admin/Concerns/, Gudang/Concerns/, Cashier/Concerns/   method per fitur (trait)
  Http/                alur satu permintaan per portal
    Admin/             auth.php, actions.php, page.php
    Cashier/           auth.php, actions.php, page.php
    Gudang/            auth.php, access.php, page.php, actions/, api/
    Auth/              login dan logout
  Views/               HTML per portal: admin/, gudang/, cashier/, auth/
  Helpers/             format angka dan tanggal, ikon, filter riwayat
  Support/             sesi, portal, CSRF, persetujuan, pesan kesalahan
  Console/             pasang.php (pemasangan database, dari terminal)

assets/                css/, js/, img/ (js/gudang/ berisi skrip Gudang per fitur)
config/                env.php, database.php
database/              veloce_pos.sql (struktur dan data contoh), migrations/
docker/                pengaturan Apache dan PHP untuk hosting
storage/               cadangan yang dibuat dari aplikasi
uploads/               foto produk
```

Folder `app/`, `config/`, `database/`, `storage/`, dan `docker/` ditutup dari akses browser lewat `.htaccess`.

## Alur satu permintaan

Contoh `gudang.php`: `bootstrap` → `Http/Gudang/auth.php` (siapa yang login) → bila ada `action`: `access.php` (izin), lalu `actions/` dan `api/` → `page.php` (data halaman) → `Views/gudang/layout.php`.

## Aturan menambah kode

- Query dan aturan bisnis masuk ke trait di `app/Controllers/<Portal>/Concerns/`.
- Aksi form atau AJAX masuk ke `app/Http/<Portal>/`.
- HTML masuk ke `app/Views/<portal>/`. JavaScript masuk ke `assets/js/`; nilai dari server dikirim lewat objek kecil seperti `window.GUDANG`.
- Perubahan tabel ditambahkan sebagai versi baru di `database/migrations/schema.php`.

## Persetujuan transaksi

Void kasir, batal penjualan VM, hapus dokumen gudang, dan stock opname berselisih menunggu persetujuan. Setiap jenis punya saklar di Admin > Pengaturan sistem.

1. Permintaan disimpan di `approval_requests` dan muncul sebagai lencana di menu Approval center.
2. Admin menyetujui atau menolak. Pemohon tidak bisa memutuskan permintaannya sendiri.
3. Halaman pemohon menanyakan status setiap beberapa detik (`assets/js/approval-wait.js`), lalu menjalankan aksinya satu kali setelah disetujui. Pelaku yang tercatat di audit tetap pemohonnya.

Kode: `app/Support/approval.php`, `app/Http/Gudang/actions/approval.php`, dan bagian approval di `app/Http/Cashier/actions.php`.

## Logo

Simpan logo sebagai `assets/img/logo-twb.svg` (atau `.png`, `.webp`, `.jpg`). Sidebar, halaman login, dan kop cetak memakainya otomatis.

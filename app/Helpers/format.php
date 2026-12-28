<?php
/**
 * Helper format dan harga yang dipakai semua portal.
 */

if (!function_exists('produk_harga_jual')) {
    // Satu-satunya sumber "Harga Jual" produk: dipakai Master Produk, katalog POS, dan transaksi POS.
    // Form produk menyimpan nilai yang sama ke harga dan harga_tunai; harga_qris tidak dipakai lagi.
    function produk_harga_jual(array $produk): int {
        return (int)($produk['harga_tunai'] ?? 0) ?: (int)($produk['harga'] ?? 0);
    }
}
if (!function_exists('produk_harga_vm')) {
    // Harga di vending machine; kosong (NULL/0) berarti mengikuti harga jual outlet
    function produk_harga_vm(array $produk): int {
        return (int)($produk['harga_vm'] ?? 0) ?: produk_harga_jual($produk);
    }
}

if (!function_exists('tanggal_id')) {
    // Seperti date(), tetapi nama bulan (format M dan F) ditulis dalam bahasa Indonesia
    function tanggal_id(string $format, ?int $timestamp = null): string {
        static $bulan = [
            'January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April',
            'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus',
            'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember',
            'Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr', 'Jun' => 'Jun', 'Jul' => 'Jul',
            'Aug' => 'Agu', 'Sep' => 'Sep', 'Oct' => 'Okt', 'Nov' => 'Nov', 'Dec' => 'Des',
        ];
        return strtr(date($format, $timestamp ?? time()), $bulan);
    }
}

if (!function_exists('adm_doc_attr')) {
    /**
     * Atribut data-adm-doc untuk baris yang bisa diklik di Portal Admin (pop-up di assets/js/admin-doc.js).
     * $doc: ['title' => ..., 'meta' => [[label, nilai], ...], 'blocks' => [[label, teks, 'pre'?], ...]]
     */
    function adm_doc_attr(array $doc): string {
        return ' data-adm-doc="' . htmlspecialchars(json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8') . '"';
    }
}

if (!function_exists('audit_value_text')) {
    /**
     * Nilai lama/baru jejak audit untuk ditampilkan: JSON dirapikan, isian rahasia disamarkan, panjang dibatasi.
     */
    function audit_value_text($raw, int $max = 4000): string {
        $raw = trim((string)$raw);
        if ($raw === '' || strtolower($raw) === 'null') return '';
        $data = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
            array_walk_recursive($data, function (&$v, $k) {
                if (is_string($k) && preg_match('/pass|token|secret|hash|csrf/i', $k)) $v = '(disamarkan)';
            });
            $raw = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return mb_strlen($raw) > $max ? mb_substr($raw, 0, $max) . "\n... (dipotong)" : $raw;
    }
}

/**
 * Akhiran acak untuk nomor dokumen, mis. INV-20261228-9F3A1C.
 * uniqid() tidak dipakai: akhirannya hanya mikrodetik jam, sehingga dua transaksi di hari yang sama bisa bernomor sama.
 */
if (!function_exists('nomor_acak')) {
    function nomor_acak(int $bytes = 3): string {
        return strtoupper(bin2hex(random_bytes($bytes)));
    }
}

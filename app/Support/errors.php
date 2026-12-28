<?php
/**
 * Pesan kesalahan yang aman ditampilkan ke pengguna.
 *
 * Exception yang dilempar aplikasi (RuntimeException, DomainException, dan sejenisnya) berisi kalimat untuk pengguna.
 * Kesalahan database dan kesalahan PHP memuat nama tabel, isi query, atau lokasi file, jadi hanya dicatat di log server.
 */
function pesan_galat(Throwable $e): string {
    if ($e instanceof mysqli_sql_exception || $e instanceof Error) {
        $kode = strtoupper(bin2hex(random_bytes(3)));
        error_log("[$kode] " . get_class($e) . ': ' . $e->getMessage() . ' di ' . $e->getFile() . ':' . $e->getLine());
        return "Terjadi kesalahan pada server. Tidak ada data yang diubah. Kode laporan: $kode.";
    }
    return $e->getMessage();
}

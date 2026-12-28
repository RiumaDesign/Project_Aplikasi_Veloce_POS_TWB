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
 * Cadangan dan pemulihan database.
 *
 * Bagian dari GudangController; method di sini memakai properti dan helper kelas itu.
 */
trait Backup
{
    /**
     * =========================================================================
     * 11. SISTEM BACKUP & RESTORE DATA BASIS LOGISTIK
     * =========================================================================
     */
    public function generateSqlDump() {
        $tables = [];
        $res = $this->db->query("SHOW TABLES");
        if ($res) {
            while ($row = $res->fetch_row()) {
                $tables[] = $row[0];
            }
        }

        $sql  = "-- ========================================================\n";
        $sql .= "-- VELOCE POS GUDANG SENTRAL BOROBUDUR - DATABASE BACKUP\n";
        $sql .= "-- Waktu Pembuatan : " . date('Y-m-d H:i:s') . "\n";
        $sql .= "-- Database         : veloce_pos_gudang\n";
        $sql .= "-- Total Tabel      : " . count($tables) . "\n";
        $sql .= "-- ========================================================\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n";
        $sql .= "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n";
        $sql .= "SET NAMES utf8mb4;\n\n";

        foreach ($tables as $tbl) {
            $sql .= "-- --------------------------------------------------------\n";
            $sql .= "-- Struktur Tabel `$tbl`\n";
            $sql .= "-- --------------------------------------------------------\n";
            $sql .= "DROP TABLE IF EXISTS `$tbl`;\n";
            $qCreate = $this->db->query("SHOW CREATE TABLE `$tbl`");
            if ($qCreate) {
                $rowCreate = $qCreate->fetch_row();
                $sql .= $rowCreate[1] . ";\n\n";
            }

            // Kolom hitungan (GENERATED) tidak boleh diisi saat restore, jadi tidak ikut ditulis.
            $columns = [];
            $qCols = $this->db->query("SHOW COLUMNS FROM `$tbl`");
            while ($col = $qCols->fetch_assoc()) {
                if (!preg_match('/(VIRTUAL|STORED|PERSISTENT) GENERATED/i', (string)$col['Extra'])) $columns[] = '`' . $col['Field'] . '`';
            }

            $qData = $this->db->query("SELECT " . implode(', ', $columns) . " FROM `$tbl`");
            if ($qData && $qData->num_rows > 0) {
                $sql .= "-- Data Tabel `$tbl` (" . $qData->num_rows . " baris)\n";
                while ($row = $qData->fetch_assoc()) {
                    $cols = array_keys($row);
                    $vals = [];
                    foreach ($row as $val) {
                        if ($val === null) {
                            $vals[] = "NULL";
                        } else {
                            $vals[] = "'" . $this->db->real_escape_string($val) . "'";
                        }
                    }
                    $sql .= "INSERT INTO `$tbl` (`" . implode("`, `", $cols) . "`) VALUES (" . implode(", ", $vals) . ");\n";
                }
                $sql .= "\n";
            }
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        return $sql;
    }

    public function createBackupSnapshot() {
        $backupDir = STORAGE_PATH . '/backups/';
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0777, true);
        }

        $filename = 'backup_veloce_pos_' . date('Y-m-d_His') . '.sql';
        $filepath = $backupDir . $filename;
        $content  = $this->generateSqlDump();

        if (file_put_contents($filepath, $content) !== false) {
            $sizeKb = round(filesize($filepath) / 1024, 2);
            $this->logActivity('Backup', 'CREATE', "Pembuatan Snapshot Cadangan Database: $filename ($sizeKb KB)", null, [
                'filename' => $filename,
                'size_kb' => $sizeKb,
                'created_at' => date('Y-m-d H:i:s')
            ]);
            return ['status' => true, 'message' => "Snapshot cadangan database berhasil dibuat: $filename ($sizeKb KB)", 'filename' => $filename];
        }

        return ['status' => false, 'message' => "Gagal menyimpan file snapshot ke direktori backups/"];
    }

    /**
     * Cek bahwa isi file adalah dump buatan aplikasi ini. Mengembalikan pesan error, atau null bila valid.
     */
    public function validateSqlDump($sqlContent): ?string {
        if (!is_string($sqlContent) || trim($sqlContent) === '') {
            return 'Isi file SQL kosong atau tidak dapat dibaca.';
        }
        if (strlen($sqlContent) > self::RESTORE_MAX_BYTES) {
            return 'Ukuran file SQL melebihi batas 50 MB.';
        }
        if (strpos(substr($sqlContent, 0, 1024), self::DUMP_HEADER_MARKER) === false) {
            return 'File ini bukan cadangan Veloce POS (header cadangan tidak ditemukan).';
        }
        $missing = [];
        foreach (self::DUMP_REQUIRED_TABLES as $tbl) {
            if (!preg_match('/^CREATE TABLE `' . preg_quote($tbl, '/') . '`/m', $sqlContent)) {
                $missing[] = $tbl;
            }
        }
        if ($missing) {
            return 'File cadangan tidak lengkap, struktur tabel berikut tidak ada: ' . implode(', ', $missing) . '.';
        }
        // Perintah di luar isi dump biasa (pindah/ubah database lain, akun, atau akses file server) ditolak.
        if (preg_match('/^\s*(DROP\s+DATABASE|CREATE\s+DATABASE|USE\s|GRANT\s|REVOKE\s|CREATE\s+USER|ALTER\s+USER|DROP\s+USER|SET\s+PASSWORD)/mi', $sqlContent)
            || preg_match('/\bINTO\s+(OUTFILE|DUMPFILE)\b|\bLOAD_FILE\s*\(|\bLOAD\s+DATA\b/i', $sqlContent)) {
            return 'File cadangan berisi perintah yang tidak diizinkan untuk restore.';
        }
        return null;
    }

    /**
     * Restore dari isi dump. Sebelum restore dibuat snapshot pengaman otomatis.
     * $sourceLabel hanya untuk pesan dan log (nama file).
     */
    public function restoreSqlBackup($sqlContent, $sourceLabel = 'file unggahan') {
        $invalid = $this->validateSqlDump($sqlContent);
        if ($invalid !== null) {
            return ['status' => false, 'message' => "Restore dari $sourceLabel ditolak: $invalid"];
        }

        $snap = $this->createBackupSnapshot();
        if (!$snap['status']) {
            return ['status' => false, 'message' => 'Restore dibatalkan karena snapshot pengaman gagal dibuat: ' . $snap['message']];
        }
        $safetyFile = $snap['filename'];

        $modeRow = $this->db->query("SELECT @@SESSION.sql_mode AS m")->fetch_assoc();
        $originalSqlMode = (string)($modeRow['m'] ?? '');

        // Setiap hasil multi_query dicek. Dengan MYSQLI_REPORT_STRICT error dilempar sebagai exception,
        // errno tetap dicek untuk berjaga bila mode report berubah.
        $statementNo = 0;
        $error = null;
        $this->db->query("SET FOREIGN_KEY_CHECKS=0");
        try {
            $statementNo = 1;
            if (!$this->db->multi_query($sqlContent)) {
                $error = $this->db->error;
            } else {
                while (true) {
                    if ($res = $this->db->store_result()) {
                        $res->free();
                    }
                    if ($this->db->errno) {
                        $error = $this->db->error;
                        break;
                    }
                    if (!$this->db->more_results()) break;
                    $statementNo++;
                    if (!$this->db->next_result()) {
                        $error = $this->db->error ?: 'Perintah gagal dijalankan.';
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        } finally {
            // Buang sisa hasil multi_query agar koneksi bisa dipakai lagi.
            try {
                while ($this->db->more_results() && $this->db->next_result()) {
                    if ($r = $this->db->store_result()) $r->free();
                }
            } catch (Throwable $ignored) {
            }
            try {
                $this->db->query("SET FOREIGN_KEY_CHECKS=1");
                $stmtMode = $this->db->prepare("SET SESSION sql_mode = ?");
                $stmtMode->bind_param("s", $originalSqlMode);
                $stmtMode->execute();
                $stmtMode->close();
            } catch (Throwable $ignored) {
            }
        }

        if ($error !== null) {
            try {
                // Bisa gagal bila restore berhenti setelah tabel audit_logs di-drop.
                $this->logActivity('Restore', 'FAILED', "Restore Database dari $sourceLabel gagal pada perintah SQL ke-$statementNo", null, [
                    'sumber' => $sourceLabel,
                    'perintah_ke' => $statementNo,
                    'error' => $error,
                    'snapshot_pengaman' => $safetyFile
                ]);
            } catch (Throwable $ignored) {
            }
            return ['status' => false, 'message' => "Restore dari $sourceLabel gagal pada perintah SQL ke-$statementNo: $error. Perintah sebelumnya sudah terlanjur dijalankan, jadi database bisa setengah terpulihkan. Pulihkan kembali dari snapshot pengaman $safetyFile."];
        }

        try {
            $this->logActivity('Restore', 'UPDATE', "Pemulihan (Restore) Database dari $sourceLabel", null, [
                'sumber' => $sourceLabel,
                'jumlah_perintah' => $statementNo,
                'snapshot_pengaman' => $safetyFile,
                'restored_at' => date('Y-m-d H:i:s')
            ]);
        } catch (Throwable $ignored) {
            // Restore sudah berhasil; kegagalan mencatat log tidak mengubah hasilnya.
        }

        return ['status' => true, 'message' => "Database berhasil dipulihkan dari $sourceLabel ($statementNo perintah SQL). Snapshot sebelum restore disimpan sebagai $safetyFile."];
    }

    public function getBackupList() {
        $backupDir = STORAGE_PATH . '/backups/';
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0777, true);
        }

        $files = [];
        $scanned = scandir($backupDir);
        foreach ($scanned as $f) {
            if ($f === '.' || $f === '..' || substr($f, -4) !== '.sql') continue;
            $full = $backupDir . $f;
            $files[] = [
                'filename'   => $f,
                'size_bytes' => filesize($full),
                'size_kb'    => round(filesize($full) / 1024, 1),
                'modified'   => filemtime($full),
                'date_str'   => date('d/m/Y H:i:s', filemtime($full))
            ];
        }

        usort($files, function($a, $b) {
            return $b['modified'] <=> $a['modified'];
        });

        return $files;
    }

    public function deleteBackupFile($filename) {
        $filename = basename((string)$filename);
        if (!preg_match('/^[A-Za-z0-9._-]+\.sql$/', $filename)) {
            return ['status' => false, 'message' => "Nama file cadangan tidak valid."];
        }
        $filepath = STORAGE_PATH . '/backups/' . $filename;
        if (file_exists($filepath)) {
            @unlink($filepath);
            $this->logActivity('Backup', 'DELETE', "Penghapusan File Cadangan: $filename", null, null);
            return ['status' => true, 'message' => "File cadangan '$filename' berhasil dihapus."];
        }
        return ['status' => false, 'message' => "File cadangan tidak ditemukan."];
    }
}

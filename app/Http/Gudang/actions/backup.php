<?php
/**
 * Aksi cadangan database: unduh, buat snapshot, pulihkan, hapus file.
 */

// 10-bk-dl. Unduh Langsung Backup SQL Database
if ($action === 'download_sql_backup') {
    $sql = $gudangCtrl->generateSqlDump();
    $filename = 'backup_veloce_pos_' . date('Y-m-d_His') . '.sql';
    header("Content-Type: application/sql");
    header("Content-Disposition: attachment; filename=$filename");
    header("Content-Length: " . strlen($sql));
    header("Pragma: no-cache");
    header("Expires: 0");
    echo $sql;

    $gudangCtrl->logActivity('Backup', 'EXPORT', "Unduh File Cadangan Database: $filename", null, [
        'filename' => $filename,
        'size_bytes' => strlen($sql)
    ]);
    exit;
}

// 10-bk-snap. Buat Snapshot Lokal Cadangan Database
if ($action === 'create_backup_snapshot') {
    $result = $gudangCtrl->createBackupSnapshot();
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=backup');
    exit;
}

// 10-bk-rest. Restore Database dari File SQL
if ($action === 'handle_restore_sql' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploadErr = $_FILES['sql_file']['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($uploadErr !== UPLOAD_ERR_NO_FILE) {
        $origName = basename((string)($_FILES['sql_file']['name'] ?? ''));
        $tmpPath  = (string)($_FILES['sql_file']['tmp_name'] ?? '');
        $size     = (int)($_FILES['sql_file']['size'] ?? 0);
        if ($uploadErr === UPLOAD_ERR_INI_SIZE || $uploadErr === UPLOAD_ERR_FORM_SIZE || $size > \App\Controllers\GudangController::RESTORE_MAX_BYTES) {
            $result = ['status' => false, 'message' => 'Ukuran file SQL melebihi batas 50 MB.'];
        } elseif (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'sql') {
            $result = ['status' => false, 'message' => 'Hanya file berekstensi .sql yang bisa dipulihkan.'];
        } elseif ($uploadErr !== UPLOAD_ERR_OK || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
            $result = ['status' => false, 'message' => "Unggahan file gagal (kode error $uploadErr)."];
        } else {
            $result = $gudangCtrl->restoreSqlBackup((string)file_get_contents($tmpPath), "file unggahan $origName");
        }
        $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
        $_SESSION['flash_msg']  = $result['message'];
    } elseif (!empty($_POST['restore_file'])) {
        $fname = (string)$_POST['restore_file'];
        $fpath = STORAGE_PATH . '/backups/' . $fname;
        if (!preg_match('/^[A-Za-z0-9._-]+\.sql$/', $fname) || !is_file($fpath)) {
            $result = ['status' => false, 'message' => 'File cadangan tidak ditemukan di server.'];
        } elseif (filesize($fpath) > \App\Controllers\GudangController::RESTORE_MAX_BYTES) {
            $result = ['status' => false, 'message' => 'Ukuran file SQL melebihi batas 50 MB.'];
        } else {
            $result = $gudangCtrl->restoreSqlBackup((string)file_get_contents($fpath), "file cadangan $fname");
        }
        $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
        $_SESSION['flash_msg']  = $result['message'];
    } else {
        $_SESSION['flash_type'] = 'error';
        $_SESSION['flash_msg']  = "Tidak ada file SQL yang diunggah untuk dipulihkan.";
    }
    header('Location: gudang.php?tab=backup');
    exit;
}

// 10-bk-del. Hapus File Cadangan Snapshot
if ($action === 'delete_backup_file') {
    $filename = (string)($_POST['filename'] ?? '');
    $result = $gudangCtrl->deleteBackupFile($filename);
    $_SESSION['flash_type'] = $result['status'] ? 'success' : 'error';
    $_SESSION['flash_msg']  = $result['message'];
    header('Location: gudang.php?tab=backup');
    exit;
}

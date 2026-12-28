<?php

namespace App\Controllers\Admin\Concerns;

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
 * Notifikasi sistem dan status sudah dibaca per pengguna.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait Notifications
{
    // ====================================================================
    // NOTIFIKASI
    // ====================================================================

    /**
     * Status baca notifikasi broadcast (user_id=0) disimpan per user di notification_reads.
     * Kolom notifications.is_read hanya berlaku untuk notifikasi milik satu user.
     * Tabel dibuat sekali bila belum ada; dicek dulu agar DDL (implicit commit) tidak jalan di setiap request.
     */
    private function ensureNotificationReadsTable(): void
    {
        static $checked = false;
        if ($checked) return;
        if (!$this->tableExists('notification_reads')) {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS notification_reads (
                    notification_id BIGINT NOT NULL,
                    user_id INT NOT NULL,
                    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (notification_id, user_id),
                    KEY idx_user (user_id),
                    CONSTRAINT fk_notification_reads_notification FOREIGN KEY (notification_id)
                        REFERENCES notifications (id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }
        $checked = true;
    }

    /**
     * Ekspresi SQL "sudah dibaca oleh user ini" untuk alias tabel notifications n.
     * Broadcast lama yang sudah is_read=1 sebelum notification_reads ada tetap dianggap terbaca;
     * kode ini tidak lagi menulis is_read pada broadcast.
     */
    private function notifReadExpr(int $user_id): string
    {
        return "(CASE WHEN n.user_id = 0
                    THEN (n.is_read = 1 OR EXISTS (SELECT 1 FROM notification_reads nr WHERE nr.notification_id = n.id AND nr.user_id = $user_id))
                    ELSE n.is_read = 1 END)";
    }

    public function getNotifications(int $user_id, bool $unread_only = false): array
    {
        $this->ensureNotificationReadsTable();
        $readExpr = $this->notifReadExpr($user_id);
        $cond = $unread_only ? "AND NOT $readExpr" : "";
        $res  = $this->db->query(
            "SELECT n.id, n.user_id, n.type, n.title, n.message, n.link, n.icon, n.created_at,
                    ($readExpr) AS is_read
             FROM notifications n
             WHERE (n.user_id=$user_id OR n.user_id=0) $cond
             ORDER BY n.created_at DESC LIMIT 20"
        );
        $rows = [];
        if ($res) while ($r = $res->fetch_assoc()) { $r['is_read'] = (int)$r['is_read']; $rows[] = $r; }
        return $rows;
    }

    public function markNotificationsRead(int $user_id): void
    {
        if ($user_id <= 0) return;
        $this->ensureNotificationReadsTable();
        // Notifikasi pribadi: flag di baris itu sendiri
        $this->db->query("UPDATE notifications SET is_read=1 WHERE user_id=$user_id AND is_read=0");
        // Broadcast: catat hanya untuk user ini, tidak mengubah status user lain
        $this->db->query(
            "INSERT IGNORE INTO notification_reads (notification_id, user_id)
             SELECT n.id, $user_id FROM notifications n WHERE n.user_id = 0"
        );
    }

    public function getUnreadNotifCount(int $user_id): int
    {
        $this->ensureNotificationReadsTable();
        $readExpr = $this->notifReadExpr($user_id);
        return $this->safeQueryInt("SELECT COUNT(*) FROM notifications n WHERE (n.user_id=$user_id OR n.user_id=0) AND NOT $readExpr");
    }
}

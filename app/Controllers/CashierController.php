<?php
/**
 * VELOCE POS: CASHIER & SALES CONTROLLER
 * PT Taman Wisata Borobudur
 * Enterprise Point of Sale Engine
 */


namespace App\Controllers;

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

class CashierController
{
    use \App\Controllers\Cashier\Concerns\Outlets;
    use \App\Controllers\Cashier\Concerns\Shifts;
    use \App\Controllers\Cashier\Concerns\Sales;

    private mysqli $db;

    public function __construct(?mysqli $db = null)
    {
        $this->db = $db ?? getDbConnection();
    }

    /**
     * Batalkan / Void Transaksi dengan Alasan Audit & Rollback Stok
     */
    /**
     * Jalankan query dengan prepared statement. Mengembalikan mysqli_result untuk SELECT, true untuk query lain.
     */
    private function execPrepared(string $sql, string $types, array $params)
    {
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result === false ? true : $result;
    }
}

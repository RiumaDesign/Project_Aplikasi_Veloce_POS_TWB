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
 * Pengaturan sistem: profil perusahaan, keamanan, dan ambang stok.
 *
 * Bagian dari AdminController; method di sini memakai properti dan helper kelas itu.
 */
trait Settings
{
    /** Nilai tersimpan untuk kunci SETTINGS_FORM (default bila baris belum ada). key => ['value', 'updated_at'] */
    public function getSettingsValues(): array
    {
        $keys = array_keys(self::SETTINGS_FORM);
        $out  = [];
        foreach ($keys as $k) $out[$k] = ['value' => self::SETTINGS_DEFAULTS[$k], 'updated_at' => null];
        $in   = implode(',', array_fill(0, count($keys), '?'));
        foreach ($this->fetchAllPrepared("SELECT key_name, value, updated_at FROM settings WHERE key_name IN ($in)", str_repeat('s', count($keys)), $keys) as $r) {
            $out[$r['key_name']] = ['value' => (string)$r['value'], 'updated_at' => $r['updated_at']];
        }
        return $out;
    }

    /** Identitas perusahaan untuk kop laporan dan ekspor PDF. */
    public function getCompanyProfile(): array
    {
        $v = $this->getSettingsValues();
        $name = trim($v['company_name']['value']);
        return [
            'name'    => $name !== '' ? $name : self::SETTINGS_DEFAULTS['company_name'],
            'address' => $v['company_address']['value'],
            'phone'   => $v['company_phone']['value'],
            'email'   => $v['company_email']['value'],
        ];
    }

    /** Ambang status stok (Kritis/Menipis) untuk Laporan Stok Inventaris. */
    public function getStockThresholds(): array
    {
        $v = $this->getSettingsValues();
        $kritis  = max(0, (int)$v['stok_kritis_threshold']['value']);
        $menipis = max($kritis + 1, (int)$v['stok_menipis_threshold']['value']);
        return ['kritis' => $kritis, 'menipis' => $menipis];
    }

    public function handleUpdateSettings(array $post): array
    {
        if (!$this->can('system.manage'))
            return ['success' => false, 'message' => 'Anda tidak memiliki izin untuk mengubah pengaturan sistem.'];

        $errors = [];
        $clean  = [];
        foreach (self::SETTINGS_FORM as $key => $def) {
            $raw = $post[$key] ?? null;
            if (!is_string($raw)) { $errors[$key] = 'Wajib diisi.'; continue; }
            $v = trim($raw);
            if ($def['kind'] === 'bool') {
                if ($v !== '0' && $v !== '1') { $errors[$key] = 'Pilihan tidak dikenal.'; continue; }
                $clean[$key] = $v;
                continue;
            }
            if ($def['kind'] === 'int') {
                if (!preg_match('/^\d{1,9}$/', $v)) { $errors[$key] = 'Harus berupa angka bulat.'; continue; }
                $n = (int)$v;
                if ($n < $def['min'] || $n > $def['max']) { $errors[$key] = "Harus antara {$def['min']} dan {$def['max']}."; continue; }
                $clean[$key] = (string)$n;
                continue;
            }
            if ($v === '' && !empty($def['required'])) { $errors[$key] = 'Wajib diisi.'; continue; }
            if (mb_strlen($v) > $def['max']) { $errors[$key] = "Maksimal {$def['max']} karakter."; continue; }
            if (preg_match('/[\x00-\x1F\x7F]/u', $v) || !mb_check_encoding($v, 'UTF-8')) { $errors[$key] = 'Tidak boleh berisi baris baru atau karakter khusus.'; continue; }
            if ($v !== '' && $def['kind'] === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) { $errors[$key] = 'Format email tidak valid.'; continue; }
            if ($v !== '' && $def['kind'] === 'phone' && !preg_match('/^[0-9+()\-. ]{5,40}$/', $v)) { $errors[$key] = 'Gunakan angka, spasi, tanda +, -, titik, atau kurung (minimal 5 karakter).'; continue; }
            $clean[$key] = $v;
        }
        if (!isset($errors['stok_kritis_threshold'], $errors['stok_menipis_threshold'])
            && isset($clean['stok_kritis_threshold'], $clean['stok_menipis_threshold'])
            && (int)$clean['stok_menipis_threshold'] <= (int)$clean['stok_kritis_threshold']) {
            $errors['stok_menipis_threshold'] = 'Harus lebih besar dari batas stok kritis.';
        }
        if ($errors)
            return ['success' => false, 'message' => 'Periksa kembali isian yang ditandai.', 'errors' => $errors];

        $current = $this->getSettingsValues();
        $old = $new = [];
        foreach ($clean as $key => $value) {
            if ($current[$key]['value'] !== $value) {
                $old[$key] = $current[$key]['value'];
                $new[$key] = $value;
            }
        }
        if (!$new) return ['success' => true, 'message' => 'Tidak ada perubahan pengaturan.', 'changed' => 0];

        $this->db->begin_transaction();
        try {
            $upd = $this->db->prepare("UPDATE settings SET value = ? WHERE key_name = ?");
            $ins = $this->db->prepare("INSERT INTO settings (key_name, value, category, type, description) VALUES (?, ?, ?, ?, ?)");
            foreach ($new as $key => $value) {
                $exists = (int)$this->fetchAllPrepared("SELECT COUNT(*) AS n FROM settings WHERE key_name = ?", 's', [$key])[0]['n'] > 0;
                if ($exists) {
                    $upd->bind_param('ss', $value, $key);
                    $upd->execute();
                } else {
                    [$cat, $type] = self::SETTINGS_CATEGORY[self::SETTINGS_FORM[$key]['group']];
                    if (self::SETTINGS_FORM[$key]['kind'] === 'int') $type = 'integer';
                    $desc = self::SETTINGS_FORM[$key]['label'];
                    $ins->bind_param('sssss', $key, $value, $cat, $type, $desc);
                    $ins->execute();
                }
            }
            $upd->close();
            $ins->close();
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        $labels = array_map(fn($k) => self::SETTINGS_FORM[$k]['label'], array_keys($new));
        $flags  = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $this->log(
            (int)($_SESSION['admin_id'] ?? 0), $_SESSION['admin_username'] ?? '', $_SESSION['admin_role'] ?? '',
            'settings', 'update', 'Ubah pengaturan sistem: ' . implode(', ', $labels),
            json_encode($old, $flags), json_encode($new, $flags)
        );
        return ['success' => true, 'message' => count($new) . ' pengaturan berhasil disimpan.', 'changed' => count($new)];
    }
}

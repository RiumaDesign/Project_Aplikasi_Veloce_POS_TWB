<?php
/**
 * Filter tanggal untuk tabel riwayat di tab gudang (Barang Masuk, DO, Rumah Tangga, Retur).
 * Parameter GET memakai awalan per tab agar tidak bentrok: {prefix}_periode, {prefix}_dari, {prefix}_sampai.
 * periode: semua (default, N data terakhir) | hari | minggu (Senin s.d. hari ini) | bulan (tgl 1 s.d. hari ini) | rentang.
 */

if (!function_exists('riwayat_periode')) {
    function riwayat_periode(string $prefix): array
    {
        $valid = function ($v) {
            if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return null;
            [$y, $m, $d] = array_map('intval', explode('-', $v));
            return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
        };
        $periode = $_GET[$prefix . '_periode'] ?? 'semua';
        if (!in_array($periode, ['semua', 'hari', 'minggu', 'bulan', 'rentang'], true)) $periode = 'semua';
        $from = $to = null;
        $error = '';
        $today = date('Y-m-d');

        if ($periode === 'hari') {
            $from = $to = $today;
        } elseif ($periode === 'minggu') {
            $from = date('Y-m-d', strtotime('monday this week'));
            $to   = $today;
        } elseif ($periode === 'bulan') {
            $from = date('Y-m-01');
            $to   = $today;
        } elseif ($periode === 'rentang') {
            $from = $valid($_GET[$prefix . '_dari'] ?? '');
            $to   = $valid($_GET[$prefix . '_sampai'] ?? '');
            if (!$from || !$to) {
                $error = 'Isi tanggal dari dan sampai.';
            } elseif ($from > $to) {
                $error = 'Tanggal "dari" harus sebelum atau sama dengan tanggal "sampai".';
            }
            if ($error) {
                $periode = 'semua';
                $from = $to = null;
            }
        }
        return ['prefix' => $prefix, 'periode' => $periode, 'from' => $from, 'to' => $to, 'error' => $error, 'active' => $from !== null];
    }

    /** Teks jumlah di kanan judul, mis. "3 surat jalan · 1 Okt 2026 s.d. 2 Okt 2026". */
    function riwayat_count_text(array $f, int $count, string $noun, int $defaultLimit = 50, int $filterLimit = 500): string
    {
        if (!$f['active']) {
            return $count >= $defaultLimit ? "$defaultLimit $noun terakhir" : "$count $noun";
        }
        $fmt = fn($ymd) => tanggal_id('j M Y', (int)strtotime($ymd));
        $range = $f['from'] === $f['to'] ? $fmt($f['from']) : $fmt($f['from']) . ' s.d. ' . $fmt($f['to']);
        return "$count $noun · $range" . ($count >= $filterLimit ? " ($filterLimit pertama)" : '');
    }

    /**
     * Form filter (GET). $anchor = id bagian riwayat agar halaman langsung kembali ke tabel setelah difilter.
     * $keep = parameter GET lain yang ikut dibawa (mis. ['sub' => 'ledger', 'mut_jenis' => 'do']); nilai kosong dilewati.
     */
    function riwayat_filter_form(string $tab, array $f, string $anchor, string $ariaLabel, int $defaultLimit = 50, array $keep = []): string
    {
        $p = $f['prefix'];
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $today = date('Y-m-d');
        $keep = array_filter($keep, fn($v) => $v !== null && $v !== '');
        $keepQs = $keep ? '&' . http_build_query($keep, '', '&', PHP_QUERY_RFC3986) : '';
        $html = '<form class="hist-filter" method="get" action="gudang.php#' . $e($anchor) . '">'
              . '<input type="hidden" name="tab" value="' . $e($tab) . '">';
        foreach ($keep as $k => $v) {
            $html .= '<input type="hidden" name="' . $e($k) . '" value="' . $e($v) . '">';
        }
        $html .= '<div class="lap-field lap-field-seg"><span>Periode</span><div class="gd-period-seg" role="group" aria-label="' . $e($ariaLabel) . '">';
        foreach (['semua' => 'Semua', 'hari' => 'Hari Ini', 'minggu' => 'Minggu Ini', 'bulan' => 'Bulan Ini'] as $key => $label) {
            $href = 'gudang.php?tab=' . rawurlencode($tab) . $keepQs . ($key === 'semua' ? '' : '&' . $p . '_periode=' . $key) . '#' . $anchor;
            $on = $f['periode'] === $key;
            $html .= '<a class="gd-period-btn' . ($on ? ' is-active' : '') . '" href="' . $e($href) . '"' . ($on ? ' aria-current="true"' : '') . '>' . $label . '</a>';
        }
        $html .= '</div></div>'
              . '<div class="hist-filter-range">'
              . '<input type="hidden" name="' . $e($p) . '_periode" value="rentang">'
              . '<label class="lap-field"><span>Dari</span><input type="date" name="' . $e($p) . '_dari" class="form-control" max="' . $today . '" value="' . $e($f['from'] ?? date('Y-m-01')) . '" required></label>'
              . '<label class="lap-field"><span>Sampai</span><input type="date" name="' . $e($p) . '_sampai" class="form-control" max="' . $today . '" value="' . $e($f['to'] ?? $today) . '" required></label>'
              . '<button type="submit" class="btn btn-primary btn-sm lap-filter-go">' . render_icon('search', '', 14) . ' Tampilkan</button>'
              . '</div>';
        if ($f['error']) {
            $html .= '<div class="gd-period-error" role="alert">' . render_icon('warning', '', 14) . ' ' . $e($f['error']) . " Ditampilkan $defaultLimit data terakhir.</div>";
        }
        return $html . '</form>';
    }
}

if (!function_exists('buku_mutasi_params')) {
    /**
     * Filter Buku mutasi dari GET, dipakai tab Laporan (app/Views/gudang/tab_mutasi.php) dan export .xls (gudang.php).
     * mut_periode/mut_dari/mut_sampai (riwayat_periode 'mut'), mut_jenis, mut_prod.
     * Tautan lama tetap jalan: m_type (inbound, transfer_do, ...), m_prod, m_date (satu tanggal).
     */
    function buku_mutasi_params(): array
    {
        $jenisValid = ['semua', 'masuk', 'do', 'rt', 'retur', 'opname', 'jual'];
        $legacyType = ['inbound' => 'masuk', 'transfer_do' => 'do', 'rumah_tangga' => 'rt', 'return' => 'retur', 'adjustment' => 'opname', 'sale' => 'jual'];

        $jenis = $_GET['mut_jenis'] ?? null;
        if (!is_string($jenis) && is_string($_GET['m_type'] ?? null)) $jenis = $legacyType[$_GET['m_type']] ?? 'semua';
        if (!in_array($jenis, $jenisValid, true)) $jenis = 'semua';

        $pid = $_GET['mut_prod'] ?? ($_GET['m_prod'] ?? 0);
        $pid = is_scalar($pid) ? max(0, (int)$pid) : 0;

        $f = riwayat_periode('mut');
        $mDate = $_GET['m_date'] ?? '';
        if (!isset($_GET['mut_periode']) && is_string($mDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $mDate)) {
            [$y, $m, $d] = array_map('intval', explode('-', $mDate));
            if (checkdate($m, $d, $y)) {
                $f = ['prefix' => 'mut', 'periode' => 'rentang', 'from' => $mDate, 'to' => $mDate, 'error' => '', 'active' => true];
            }
        }
        return ['f' => $f, 'jenis' => $jenis, 'product_id' => $pid];
    }
}

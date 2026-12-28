<?php
/**
 * Tab Laporan: Posisi stok, Buku mutasi, Jejak audit
 * Route: gudang.php?tab=mutasi&sub=matriks|ledger|audit
 * Data: GudangController::getPosisiStok(), getBukuMutasi(), getAuditTrail() (aturan status dan saldo dijelaskan di sana).
 * JS: assets/js/gudang/laporan.js (toggle kolom kosong, cari produk, drawer detail sel, export).
 */
require_once APP_PATH . '/Helpers/riwayat_filter.php';

$lapE  = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$lapNf = static fn($n) => number_format((int)$n, 0, ',', '.');
$lapHari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

$subTab = $_GET['sub'] ?? 'matriks';
if (!in_array($subTab, ['matriks', 'ledger', 'audit'], true)) $subTab = 'matriks';

$lapTabs = [
    'matriks' => ['Posisi stok', 'globe'],
    'ledger'  => ['Buku mutasi', 'ledger'],
    'audit'   => ['Jejak audit', 'audit'],
];
$lapPrintType = ['matriks' => 'matriks_stok', 'ledger' => 'mutasi_stok', 'audit' => 'audit_trail'][$subTab];

$lapThr = ['kritis' => 3, 'menipis' => 10];
try {
    $lapThr = (new \App\Controllers\AdminController())->getStockThresholds();
} catch (Throwable $e) {
    error_log('Laporan posisi stok: ambang stok memakai nilai bawaan: ' . $e->getMessage());
}

if ($subTab === 'matriks') {
    $psF = [
        'vendor_id'  => is_string($_GET['mat_vendor'] ?? null) && ctype_digit($_GET['mat_vendor']) ? $_GET['mat_vendor'] : 'all',
        'location'   => in_array($_GET['mat_loc'] ?? '', ['outlets', 'vms', '1'], true) ? $_GET['mat_loc'] : 'all',
        'stock_type' => in_array($_GET['mat_type'] ?? '', ['cash', 'qris'], true) ? $_GET['mat_type'] : 'all',
    ];
    $ps = $gudangCtrl->getPosisiStok($psF, (int)$lapThr['kritis'], (int)$lapThr['menipis']);
    $psVendors = ($gudangCtrl->getMasterProdukAndVendors())['vendors'] ?? [];
    $psThr = $ps['thresholds'];
    $psBucketLabel = ['tunai' => 'Reguler', 'qris' => 'QRIS'];
    $psGroups = [];
    if ($ps['outlets']) $psGroups[] = ['Outlet kasir', $ps['outlets']];
    if ($ps['vms']) $psGroups[] = ['Vending machine', $ps['vms']];
    $psColCount = 2 + count($ps['buckets']) + count($ps['outlets']) + count($ps['vms']);
    $psFiltered = $psF['vendor_id'] !== 'all' || $psF['location'] !== 'all' || $psF['stock_type'] !== 'all';
    $psTip = static function (array $c, string $prod, array $col) use ($psThr, $lapNf): string {
        $where = $prod . ' di ' . $col['name'];
        if ($c['level'] === 'habis') return "$where: habis (0 pcs)";
        if ($c['level'] === 'kritis') return "$where: " . $lapNf($c['qty']) . " pcs, kritis (batas kritis {$psThr['kritis']} pcs)";
        if ($c['level'] === 'menipis') return "$where: " . $lapNf($c['qty']) . " pcs, menipis (batas menipis {$psThr['menipis']} pcs)";
        return "$where: " . $lapNf($c['qty']) . ' pcs, aman';
    };
    $psHiddenParts = [];
    if ($ps['hidden']['outlet']) $psHiddenParts[] = $ps['hidden']['outlet'] . ' outlet';
    if ($ps['hidden']['vm']) $psHiddenParts[] = $ps['hidden']['vm'] . ' VM';
} elseif ($subTab === 'ledger') {
    $bmP = buku_mutasi_params();
    $bmF = $bmP['f'];
    $bmLimitDefault = 200;
    $bmLimitFilter = 1000;
    $bm = $gudangCtrl->getBukuMutasi([
        'from'       => $bmF['from'],
        'to'         => $bmF['to'],
        'jenis'      => $bmP['jenis'],
        'product_id' => $bmP['product_id'],
        'limit'      => $bmF['active'] ? $bmLimitFilter : $bmLimitDefault,
    ]);
    $bmProd = $bm['product'];
    $bmRows = $bm['rows'];
    if ($bmProd) $bmRows = array_reverse($bmRows); // satu produk: urut terlama dulu agar saldo terbaca berurutan
    $bmProducts = $gudangCtrl->getAllProducts();

    $bmJenis = [
        'semua'  => 'Semua',
        'masuk'  => 'Masuk',
        'do'     => 'DO keluar',
        'rt'     => 'Rumah tangga',
        'retur'  => 'Retur',
        'opname' => 'Opname & koreksi',
        'jual'   => 'Penjualan',
    ];
    $bmTypeTag = [
        'inbound'      => ['Masuk', 'is-masuk'],
        'transfer_do'  => ['DO keluar', 'is-do'],
        'rumah_tangga' => ['Rumah tangga', 'is-rt'],
        'return'       => ['Retur', 'is-retur'],
        'adjustment'   => ['Opname', 'is-opname'],
        'sale'         => ['Penjualan', 'is-jual'],
    ];
    // Parameter yang dibawa antar-filter
    $bmPeriodQs = $bmF['active'] ? ($bmF['periode'] === 'rentang'
        ? ['mut_periode' => 'rentang', 'mut_dari' => $bmF['from'], 'mut_sampai' => $bmF['to']]
        : ['mut_periode' => $bmF['periode']]) : [];
    $bmUrl = static function (array $over) use ($bmPeriodQs, $bmP): string {
        $q = array_merge(['tab' => 'mutasi', 'sub' => 'ledger'], $bmPeriodQs,
            ['mut_jenis' => $bmP['jenis'] !== 'semua' ? $bmP['jenis'] : null, 'mut_prod' => $bmP['product_id'] ?: null], $over);
        $q = array_filter($q, fn($v) => $v !== null && $v !== '');
        return 'gudang.php?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    };
    $bmExportQs = array_filter(array_merge(['action' => 'export_excel', 'type' => 'mutasi'], $bmPeriodQs,
        ['mut_jenis' => $bmP['jenis'] !== 'semua' ? $bmP['jenis'] : null, 'mut_prod' => $bmP['product_id'] ?: null]), fn($v) => $v !== null);
    $bmExportUrl = 'gudang.php?' . http_build_query($bmExportQs, '', '&', PHP_QUERY_RFC3986);

    // Kelompok per hari + total masuk/keluar
    $bmDays = [];
    $bmIn = 0;
    $bmOut = 0;
    foreach ($bmRows as $r) {
        $arah = \App\Controllers\GudangController::mutasiArah($r);
        $r['_arah'] = $arah;
        $d = (string)$r['tgl'];
        if (!isset($bmDays[$d])) $bmDays[$d] = ['rows' => [], 'in' => 0, 'out' => 0];
        $bmDays[$d]['rows'][] = $r;
        $bmDays[$d][$arah] += (int)$r['quantity'];
        if ($arah === 'in') $bmIn += (int)$r['quantity']; else $bmOut += (int)$r['quantity'];
    }
    $bmCount = count($bmRows);
    $bmFmtDay = static fn(string $ymd) => tanggal_id('j M Y', (int)strtotime($ymd));
    $bmRange = $bmF['active']
        ? ($bmF['from'] === $bmF['to'] ? $bmFmtDay($bmF['from']) : $bmFmtDay($bmF['from']) . ' s.d. ' . $bmFmtDay($bmF['to']))
        : '';
    $bmCountText = $bmF['active']
        ? "$bmCount baris · $bmRange" . ($bm['truncated'] ? " ($bmLimitFilter terbaru)" : '')
        : ($bm['truncated'] ? "$bmLimitDefault baris terbaru" : "$bmCount baris");
    $bmLocName = static function ($code, $name): string {
        $n = trim((string)$name);
        return $n !== '' ? $n : (string)$code;
    };
} else {
    $auF = riwayat_periode('au');
    $auditFilters = [
        'modul'     => is_string($_GET['a_modul'] ?? null) ? $_GET['a_modul'] : 'all',
        'aktivitas' => is_string($_GET['a_act'] ?? null) ? $_GET['a_act'] : 'all',
        'q'         => is_string($_GET['a_q'] ?? null) ? trim($_GET['a_q']) : '',
        'from'      => $auF['from'],
        'to'        => $auF['to'],
    ];
    $auditLogs = $gudangCtrl->getAuditTrail($auditFilters);
    $auditKpis = $gudangCtrl->getAuditSummaryKpis();
    $auKeep = [
        'sub'     => 'audit',
        'a_modul' => $auditFilters['modul'] !== 'all' ? $auditFilters['modul'] : null,
        'a_act'   => $auditFilters['aktivitas'] !== 'all' ? $auditFilters['aktivitas'] : null,
        'a_q'     => $auditFilters['q'],
    ];
}
?>

<div class="card-box lap-wrap">
    <div class="lap-head">
        <div class="lap-titles">
            <h2><?= render_icon('chart', '', 20) ?> Laporan stok dan mutasi</h2>
            <p class="lap-sub">Posisi stok di gudang dan titik jual, catatan barang keluar-masuk, dan jejak perubahan data.</p>
        </div>
        <div class="lap-actions">
            <button type="button" class="btn btn-outline btn-sm" onclick="openModalFilterCetak('<?= $lapPrintType ?>')">
                <?= render_icon('print', '', 15) ?> Cetak PDF
            </button>
            <?php if ($subTab === 'ledger'): ?>
                <button type="button" class="btn btn-outline btn-sm" id="bmExportBtn" data-href="<?= $lapE($bmExportUrl) ?>" onclick="exportMutasiExcel()" title="Export sesuai filter periode, jenis, dan produk yang aktif">
                    <?= render_icon('document', '', 15) ?> Export (.xls)
                </button>
            <?php endif; ?>
        </div>
    </div>

    <nav class="gd-period-seg lap-tabs" aria-label="Bagian laporan">
        <?php foreach ($lapTabs as $key => [$label, $icon]): ?>
            <a href="gudang.php?tab=mutasi&amp;sub=<?= $key ?>" class="gd-period-btn<?= $subTab === $key ? ' is-active' : '' ?>"<?= $subTab === $key ? ' aria-current="page"' : '' ?>>
                <?= render_icon($icon, '', 15) ?> <?= $label ?>
            </a>
        <?php endforeach; ?>
    </nav>

<?php if ($subTab === 'matriks'): ?>
    <!-- ================= POSISI STOK ================= -->
    <form method="GET" action="gudang.php" class="lap-filter" aria-label="Filter posisi stok">
        <input type="hidden" name="tab" value="mutasi">
        <input type="hidden" name="sub" value="matriks">
        <label class="lap-field">
            <span>Vendor</span>
            <select name="mat_vendor" class="form-control">
                <option value="all">Semua vendor</option>
                <?php foreach ($psVendors as $v): ?>
                    <option value="<?= (int)$v['id'] ?>"<?= (string)$psF['vendor_id'] === (string)$v['id'] ? ' selected' : '' ?>><?= $lapE($v['nama_vendor']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="lap-field">
            <span>Tipe lokasi</span>
            <select name="mat_loc" class="form-control">
                <option value="all"<?= $psF['location'] === 'all' ? ' selected' : '' ?>>Gudang, outlet, dan VM</option>
                <option value="outlets"<?= $psF['location'] === 'outlets' ? ' selected' : '' ?>>Hanya outlet kasir</option>
                <option value="vms"<?= $psF['location'] === 'vms' ? ' selected' : '' ?>>Hanya vending machine</option>
                <option value="1"<?= $psF['location'] === '1' ? ' selected' : '' ?>>Hanya Gudang Sentral</option>
            </select>
        </label>
        <label class="lap-field">
            <span>Jenis stok</span>
            <select name="mat_type" class="form-control">
                <option value="all"<?= $psF['stock_type'] === 'all' ? ' selected' : '' ?>>Reguler dan QRIS</option>
                <option value="cash"<?= $psF['stock_type'] === 'cash' ? ' selected' : '' ?>>Reguler</option>
                <option value="qris"<?= $psF['stock_type'] === 'qris' ? ' selected' : '' ?>>QRIS</option>
            </select>
        </label>
        <div class="lap-filter-btns">
            <button type="submit" class="btn btn-primary btn-sm lap-filter-go"><?= render_icon('search', '', 14) ?> Tampilkan</button>
            <?php if ($psFiltered): ?><a href="gudang.php?tab=mutasi&amp;sub=matriks" class="btn btn-outline btn-sm">Reset</a><?php endif; ?>
        </div>
        <label class="lap-field lap-search">
            <span>Cari produk</span>
            <input type="search" id="psSearch" class="form-control" placeholder="Nama produk atau vendor" autocomplete="off">
        </label>
    </form>

    <div class="ps-bar">
        <ul class="ps-chips" aria-label="Ringkasan posisi stok">
            <?php if ($ps['buckets']): ?><li class="ps-chip">Gudang <strong><?= $lapNf($ps['summary']['gudang']) ?></strong> pcs</li><?php endif; ?>
            <?php if ($psGroups): ?>
                <li class="ps-chip">Di titik jual <strong><?= $lapNf($ps['summary']['titik']) ?></strong> pcs</li>
                <li class="ps-chip is-habis"><span class="mon-dot is-habis" aria-hidden="true"></span><strong><?= $lapNf($ps['summary']['habis']) ?></strong> habis</li>
                <li class="ps-chip is-menipis"><span class="mon-dot is-menipis" aria-hidden="true"></span><strong><?= $lapNf($ps['summary']['menipis']) ?></strong> menipis</li>
            <?php endif; ?>
        </ul>
        <div class="ps-toggle-wrap">
            <label class="ps-toggle">
                <input type="checkbox" id="psShowEmpty">
                <span class="ps-switch" aria-hidden="true"></span>
                Tampilkan titik dan produk kosong
            </label>
            <span class="ps-hidden-notes" id="psHiddenNotes">
                <?php if ($psHiddenParts): ?><span class="ps-note-chip"><?= $lapE(implode(' dan ', $psHiddenParts)) ?> belum diisi, disembunyikan</span><?php endif; ?>
                <?php if ($ps['hidden']['rows']): ?><span class="ps-note-chip"><?= (int)$ps['hidden']['rows'] ?> produk kosong disembunyikan</span><?php endif; ?>
            </span>
        </div>
    </div>

    <div class="ps-table-wrap ps-hide-empty" id="psWrap" role="region" aria-label="Tabel posisi stok" tabindex="0">
        <table class="ps-table" id="psTable">
            <thead>
                <tr>
                    <th scope="col" rowspan="2" class="ps-prod">Produk</th>
                    <?php if ($ps['buckets']): ?>
                        <th scope="colgroup" colspan="<?= count($ps['buckets']) ?>" class="ps-grp is-gudang">Gudang Sentral</th>
                    <?php endif; ?>
                    <?php foreach ($psGroups as [$gLabel, $gCols]):
                        $spanAll = count($gCols);
                        $spanMin = count(array_filter($gCols, fn($c) => !$c['empty'])); ?>
                        <th scope="colgroup" class="ps-grp" colspan="<?= max(1, $spanMin) ?>" data-span-all="<?= $spanAll ?>" data-span-min="<?= $spanMin ?>"<?= $spanMin === 0 ? ' data-empty="1"' : '' ?>><?= $gLabel ?></th>
                    <?php endforeach; ?>
                    <th scope="col" rowspan="2" class="ps-total">Total</th>
                </tr>
                <tr>
                    <?php foreach ($ps['buckets'] as $b): ?>
                        <th scope="col" class="ps-colh is-gudang"><?= $psBucketLabel[$b] ?></th>
                    <?php endforeach; ?>
                    <?php foreach ($psGroups as [$gLabel, $gCols]): foreach ($gCols as $c): ?>
                        <th scope="col" class="ps-colh" title="<?= $lapE($c['code'] . ' · ' . $c['name']) ?>"<?= $c['empty'] ? ' data-empty="1"' : '' ?>>
                            <?= $lapE($gLabel === 'Vending machine' ? $c['code'] : $c['short']) ?>
                        </th>
                    <?php endforeach; endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$ps['rows']): ?>
                    <tr><td colspan="<?= $psColCount ?>" class="ps-empty-row">Tidak ada produk aktif yang cocok dengan filter.</td></tr>
                <?php endif; ?>
                <?php foreach ($ps['rows'] as $row): ?>
                    <tr data-search="<?= $lapE(mb_strtolower($row['nama'] . ' ' . $row['vendor'])) ?>"<?= $row['empty'] ? ' data-empty="1"' : '' ?>>
                        <th scope="row" class="ps-prod">
                            <span class="ps-pname"><?= $lapE($row['nama']) ?></span>
                            <?php if ($row['vendor'] !== ''): ?><small><?= $lapE($row['vendor']) ?></small><?php endif; ?>
                        </th>
                        <?php foreach ($row['gudang'] as $b => $g): ?>
                            <?php if ($g['state'] === 'none'): ?>
                                <td class="ps-g is-none"><span aria-hidden="true">·</span><span class="mon-sr">Belum pernah masuk</span></td>
                            <?php else: ?>
                                <td class="ps-g<?= $g['state'] === 'zero' ? ' is-zero' : '' ?>"<?= $g['state'] === 'zero' ? ' title="Stok gudang ' . $psBucketLabel[$b] . ' habis"' : '' ?>><?= $lapNf($g['qty']) ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php foreach ($psGroups as [$gLabel, $gCols]): foreach ($gCols as $c):
                            $cell = $row['cells'][$c['id']];
                            $emptyAttr = $c['empty'] ? ' data-empty="1"' : ''; ?>
                            <?php if ($cell['state'] === 'none'): ?>
                                <td class="ps-c is-none"<?= $emptyAttr ?>><span aria-hidden="true">·</span><span class="mon-sr">Belum pernah dikirim</span></td>
                            <?php else: $tip = $psTip($cell, $row['nama'], $c); ?>
                                <td class="ps-c is-<?= $cell['state'] ?>"<?= $emptyAttr ?>>
                                    <button type="button" class="ps-cell" data-loc="<?= (int)$c['id'] ?>" data-pid="<?= (int)$row['id'] ?>" title="<?= $lapE($tip) ?>" aria-label="<?= $lapE($tip . '. Lihat detail') ?>"><?= $lapNf($cell['qty']) ?></button>
                                </td>
                            <?php endif; ?>
                        <?php endforeach; endforeach; ?>
                        <td class="ps-total"><?= $lapNf($row['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="ps-nomatch" id="psNoMatch" hidden><td colspan="<?= $psColCount ?>" class="ps-empty-row">Tidak ada produk yang cocok dengan pencarian.</td></tr>
            </tbody>
            <?php if ($ps['rows']): ?>
            <tfoot>
                <tr>
                    <th scope="row" class="ps-prod">Total</th>
                    <?php foreach ($ps['buckets'] as $b): ?><td class="ps-g"><?= $lapNf($ps['g_totals'][$b]) ?></td><?php endforeach; ?>
                    <?php foreach ($psGroups as [$gLabel, $gCols]): foreach ($gCols as $c): ?>
                        <td class="ps-c"<?= $c['empty'] ? ' data-empty="1"' : '' ?>><?= $lapNf($ps['col_totals'][$c['id']]) ?></td>
                    <?php endforeach; endforeach; ?>
                    <td class="ps-total"><?= $lapNf($ps['grand_total']) ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>

    <div class="ps-legend" aria-label="Keterangan warna">
        <?php if ($psGroups): ?>
            <span><span class="ps-sw is-aman" aria-hidden="true"></span>Aman</span>
            <span><span class="ps-sw is-menipis" aria-hidden="true"></span>Menipis (&le; <?= (int)$psThr['menipis'] ?> pcs, kritis &le; <?= (int)$psThr['kritis'] ?> pcs)</span>
            <span><span class="ps-sw is-habis" aria-hidden="true"></span>Habis</span>
            <span><span class="ps-dot-none" aria-hidden="true">·</span>Belum pernah dikirim</span>
            <span class="ps-legend-note">Klik angka di kolom titik untuk melihat lot, kedaluwarsa, dan DO terakhir. Angka merah di kolom gudang berarti stok gudang habis.</span>
        <?php else: ?>
            <span><span class="ps-dot-none" aria-hidden="true">·</span>Belum pernah masuk gudang</span>
            <span>Angka merah berarti stok gudang habis.</span>
        <?php endif; ?>
    </div>

    <!-- Drawer detail sel (memakai gaya drawer tab Monitoring) -->
    <div class="mon-drawer-backdrop" id="psDrawerBackdrop" hidden></div>
    <div class="mon-drawer ps-drawer" id="psDrawer" role="dialog" aria-modal="true" aria-labelledby="psDrawerTitle" tabindex="-1" hidden>
        <div class="mon-drawer-head">
            <div class="mon-drawer-id">
                <div class="mon-code" id="psDrawerCode"></div>
                <h3 id="psDrawerTitle">Detail stok</h3>
                <div class="mon-tags" id="psDrawerTags"></div>
            </div>
            <button type="button" class="mon-drawer-close" id="psDrawerClose" aria-label="Tutup detail"><?= render_icon('close', '', 18) ?></button>
        </div>
        <div class="mon-drawer-body" id="psDrawerBody" aria-live="polite"></div>
        <div class="mon-drawer-foot"><button type="button" class="btn btn-outline" data-ps-close>Tutup</button></div>
    </div>

<?php elseif ($subTab === 'ledger'): ?>
    <!-- ================= BUKU MUTASI ================= -->
    <section id="bukuMutasi" class="bm-section" aria-label="Buku mutasi">
        <?= riwayat_filter_form('mutasi', $bmF, 'bukuMutasi', 'Periode buku mutasi', $bmLimitDefault, [
            'sub'       => 'ledger',
            'mut_jenis' => $bmP['jenis'] !== 'semua' ? $bmP['jenis'] : null,
            'mut_prod'  => $bmP['product_id'] ?: null,
        ]) ?>

        <div class="bm-tools">
            <div class="lap-field lap-field-seg">
            <span id="bmJenisLabel">Jenis mutasi</span>
            <nav class="gd-period-seg bm-types" aria-labelledby="bmJenisLabel">
                <?php foreach ($bmJenis as $key => $label): ?>
                    <a class="gd-period-btn<?= $bmP['jenis'] === $key ? ' is-active' : '' ?>" href="<?= $lapE($bmUrl(['mut_jenis' => $key === 'semua' ? null : $key]) . '#bukuMutasi') ?>"<?= $bmP['jenis'] === $key ? ' aria-current="true"' : '' ?>><?= $lapE($label) ?></a>
                <?php endforeach; ?>
            </nav>
            </div>
            <form method="GET" action="gudang.php#bukuMutasi" class="bm-prod-form">
                <input type="hidden" name="tab" value="mutasi">
                <input type="hidden" name="sub" value="ledger">
                <?php foreach ($bmPeriodQs as $k => $v): ?><input type="hidden" name="<?= $lapE($k) ?>" value="<?= $lapE($v) ?>"><?php endforeach; ?>
                <?php if ($bmP['jenis'] !== 'semua'): ?><input type="hidden" name="mut_jenis" value="<?= $lapE($bmP['jenis']) ?>"><?php endif; ?>
                <label class="lap-field">
                    <span>Produk</span>
                    <select name="mut_prod" class="form-control" id="bmProdSelect">
                        <option value="0">Semua produk</option>
                        <?php foreach ($bmProducts as $ap): ?>
                            <option value="<?= (int)$ap['id'] ?>"<?= $bmP['product_id'] === (int)$ap['id'] ? ' selected' : '' ?>><?= $lapE($ap['nama']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="btn btn-primary btn-sm lap-filter-go"><?= render_icon('search', '', 14) ?> Tampilkan</button>
            </form>
        </div>

        <p class="bm-count" aria-live="polite">
            <strong><?= $lapE($bmCountText) ?></strong><?php if ($bmIn): ?> · masuk <span class="bm-in">+<?= $lapNf($bmIn) ?></span><?php endif; ?><?php if ($bmOut): ?><?= $bmIn ? ',' : ' ·' ?> keluar <span class="bm-outv">&minus;<?= $lapNf($bmOut) ?></span><?php endif; ?>
        </p>

        <?php if ($bmProd): ?>
            <p class="bm-saldo-note">
                <?= render_icon('info', '', 14) ?>
                <span>Saldo = stok jual Gudang Sentral (Reguler + QRIS) untuk <strong><?= $lapE($bmProd['nama']) ?></strong> setelah baris itu, dihitung mundur dari stok saat ini (<?= $lapNf($bmProd['current']) ?> pcs).
                Retur dari titik masuk ruang karantina, sedangkan penjualan dan opname di titik tidak menyentuh gudang, jadi baris-baris itu tidak mengubah saldo<?= $bmP['jenis'] !== 'semua' ? '. Mutasi jenis lain yang tidak tampil karena filter tetap dihitung' : '' ?>.</span>
            </p>
        <?php endif; ?>

        <?php if (!$bmRows): ?>
            <div class="mon-empty"><p>Tidak ada mutasi untuk filter ini.</p>
                <?php if ($bmF['active'] || $bmP['jenis'] !== 'semua' || $bmP['product_id']): ?><a class="btn btn-sm btn-outline" href="gudang.php?tab=mutasi&amp;sub=ledger">Hapus semua filter</a><?php endif; ?>
            </div>
            <?php if ($bmProd): ?><div class="bm-opening"><span>Saldo Gudang Sentral saat ini</span><strong><?= $lapNf($bmProd['current']) ?></strong></div><?php endif; ?>
        <?php else: ?>
            <?php if ($bmProd): ?>
                <div class="bm-opening"><span>Saldo awal periode</span><strong><?= $lapNf($bm['opening']) ?></strong></div>
            <?php endif; ?>
            <?php foreach ($bmDays as $day => $g):
                $ts = (int)strtotime($day); ?>
                <div class="bm-day">
                    <h3 class="bm-day-head">
                        <?= $lapE($lapHari[(int)date('w', $ts)] . ', ' . tanggal_id('j F Y', $ts)) ?>
                        <span>· <?= implode(', ', array_filter([$g['in'] ? 'masuk +' . $lapNf($g['in']) : '', $g['out'] ? 'keluar &minus;' . $lapNf($g['out']) : ''])) ?></span>
                    </h3>
                    <ul class="bm-list<?= $bmProd ? ' has-saldo' : '' ?>">
                        <?php foreach ($g['rows'] as $r):
                            $t = (string)$r['mutation_type'];
                            [$tagLabel, $tagCls] = $bmTypeTag[$t] ?? [ucfirst($t), 'is-opname'];
                            if ($t === 'adjustment' && ($r['reference_type'] ?? '') !== 'stock_opname') $tagLabel = 'Koreksi';
                            $src = $r['source_location_id'] === null ? null : (int)$r['source_location_id'];
                            $dst = $r['destination_location_id'] === null ? null : (int)$r['destination_location_id'];
                            $asal = $bmLocName($r['kode_asal'], $r['nama_asal']);
                            $tujuan = $bmLocName($r['kode_tujuan'], $r['nama_tujuan']);
                            switch ($t) {
                                case 'inbound':      $flow = 'dari ' . ((string)($r['nama_vendor'] ?? '') !== '' ? $r['nama_vendor'] : 'vendor'); break;
                                case 'transfer_do':  $flow = 'ke ' . ($tujuan !== '' ? $tujuan : '-'); break;
                                case 'rumah_tangga': $flow = 'untuk rumah tangga'; break;
                                case 'return':       $flow = 'dari ' . ($asal !== '' ? $asal : '-') . ' ke karantina'; break;
                                case 'sale':         $flow = 'di ' . ($asal !== '' ? $asal : '-'); break;
                                default:             $flow = 'di ' . (($src ?? $dst) === 1 ? 'Gudang Sentral' : ($asal !== '' ? $asal : ($tujuan !== '' ? $tujuan : '-')));
                            }
                            $jalur = $r['stock_type'] === 'qris' ? 'QRIS' : ($r['stock_type'] === 'cash' ? 'Reguler' : '');
                            if ($jalur !== '') $jalur = ($src === 1 || $dst === 1 ? 'Gudang ' : 'Jalur ') . $jalur;
                            $meta = array_filter([
                                (string)($r['reference_id'] ?? ''),
                                $flow,
                                $jalur,
                                (string)($r['batch_code'] ?? '') !== '' ? 'lot ' . $r['batch_code'] : '',
                                (string)($r['created_by'] ?? ''),
                            ], fn($x) => $x !== '');
                            $time = !empty($r['entry_time']) ? substr((string)$r['entry_time'], 0, 5) : date('H:i', (int)strtotime((string)$r['created_at']));
                            $notes = trim((string)($r['notes'] ?? ''));
                            $isIn = $r['_arah'] === 'in'; ?>
                            <li class="bm-row">
                                <span class="bm-time"><?= $lapE($time) ?></span>
                                <div class="bm-main">
                                    <span class="bm-prod"><?= $lapE($r['nama_produk']) ?></span>
                                    <span class="bm-meta"><?= $lapE(implode(' · ', $meta)) ?></span>
                                    <?php if ($notes !== ''): ?>
                                        <details class="bm-note"><summary>Catatan</summary><p><?= $lapE($notes) ?></p></details>
                                    <?php endif; ?>
                                </div>
                                <span class="bm-tag <?= $tagCls ?>"><?= $lapE($tagLabel) ?></span>
                                <span class="bm-qty <?= $isIn ? 'is-in' : 'is-out' ?>"><?= $isIn ? '+' : '&minus;' ?><?= $lapNf($r['quantity']) ?><span class="mon-sr"> pcs <?= $isIn ? 'masuk' : 'keluar' ?></span></span>
                                <?php if ($bmProd): ?>
                                    <span class="bm-saldo"><small>Saldo</small> <?= $lapNf($r['saldo']) ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
            <?php if ($bmProd): ?>
                <div class="bm-opening is-end"><span>Saldo akhir periode</span><strong><?= $lapNf($bm['closing']) ?></strong></div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

<?php else: ?>
    <!-- ================= JEJAK AUDIT ================= -->
    <div class="au-kpis">
        <div class="au-kpi"><span>Total aktivitas</span><strong><?= $lapNf($auditKpis['total']) ?></strong></div>
        <div class="au-kpi"><span>Hari ini</span><strong><?= $lapNf($auditKpis['today']) ?></strong></div>
        <div class="au-kpi"><span>Perubahan data</span><strong><?= $lapNf($auditKpis['updates']) ?></strong></div>
        <div class="au-kpi is-crit"><span>Hapus dan retur</span><strong><?= $lapNf($auditKpis['critical']) ?></strong></div>
    </div>

    <section id="jejakAudit" aria-label="Jejak audit">
        <?= riwayat_filter_form('mutasi', $auF, 'jejakAudit', 'Periode jejak audit', 200, $auKeep) ?>

        <form method="GET" action="gudang.php#jejakAudit" class="lap-filter">
            <input type="hidden" name="tab" value="mutasi">
            <input type="hidden" name="sub" value="audit">
            <?php if ($auF['active']): ?>
                <input type="hidden" name="au_periode" value="<?= $lapE($auF['periode']) ?>">
                <?php if ($auF['periode'] === 'rentang'): ?>
                    <input type="hidden" name="au_dari" value="<?= $lapE($auF['from']) ?>">
                    <input type="hidden" name="au_sampai" value="<?= $lapE($auF['to']) ?>">
                <?php endif; ?>
            <?php endif; ?>
            <label class="lap-field">
                <span>Modul</span>
                <select name="a_modul" class="form-control">
                    <?php foreach (['all' => 'Semua modul', 'Produk' => 'Produk', 'Vendor' => 'Vendor', 'Drop-In' => 'Drop-In', 'DO' => 'Delivery Order', 'Refill VM' => 'Refill VM', 'Rumah Tangga' => 'Rumah Tangga', 'Retur' => 'Retur', 'Opname' => 'Stock Opname', 'Export' => 'Export'] as $val => $lbl): ?>
                        <option value="<?= $lapE($val) ?>"<?= $auditFilters['modul'] === $val ? ' selected' : '' ?>><?= $lapE($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="lap-field">
                <span>Aktivitas</span>
                <select name="a_act" class="form-control">
                    <?php foreach (['all' => 'Semua aktivitas', 'CREATE' => 'Buat data (CREATE)', 'UPDATE' => 'Ubah data (UPDATE)', 'DELETE' => 'Hapus data (DELETE)', 'EXPORT' => 'Unduh dokumen (EXPORT)'] as $val => $lbl): ?>
                        <option value="<?= $lapE($val) ?>"<?= $auditFilters['aktivitas'] === $val ? ' selected' : '' ?>><?= $lapE($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="lap-field lap-search">
                <span>Kata kunci</span>
                <input type="search" name="a_q" class="form-control" placeholder="Nama pengguna atau rincian data" value="<?= $lapE($auditFilters['q']) ?>">
            </label>
            <div class="lap-filter-btns">
                <button type="submit" class="btn btn-primary btn-sm lap-filter-go"><?= render_icon('search', '', 14) ?> Tampilkan</button>
                <a href="gudang.php?tab=mutasi&amp;sub=audit" class="btn btn-outline btn-sm">Reset</a>
            </div>
        </form>

        <p class="bm-count"><strong><?= $lapE(riwayat_count_text($auF, count($auditLogs), 'rekaman', 200, 500)) ?></strong></p>

        <div class="table-responsive">
            <table class="data-table m-cards" id="auditTrailTable" data-m-title="5">
                <thead>
                    <tr>
                        <th style="width: 120px;">Waktu</th>
                        <th style="width: 130px;">Pengguna</th>
                        <th style="width: 110px;">Modul</th>
                        <th style="width: 100px; text-align: center;">Aktivitas</th>
                        <th>Rincian</th>
                        <th style="width: 140px; text-align: center;">Sebelum &rarr; sesudah</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($auditLogs)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 32px; color: var(--text-muted);">
                                Belum ada rekaman audit yang sesuai dengan filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($auditLogs as $log):
                            $actBadge = ['CREATE' => 'badge-green', 'UPDATE' => 'badge-yellow', 'DELETE' => 'badge-red', 'EXPORT' => 'badge-blue'][$log['aktivitas']] ?? 'badge-gray';
                            $hasDiff = (!empty($log['old_value']) || !empty($log['new_value']));
                            $wTs = (int)strtotime((string)$log['waktu']); ?>
                            <tr>
                                <td class="au-time"><?= date('d/m/Y', $wTs) ?><br><small><?= date('H:i:s', $wTs) ?></small></td>
                                <td>
                                    <div class="au-user"><?= $lapE($log['user_nama']) ?></div>
                                    <small class="au-ip">IP <?= $lapE($log['ip_address'] ?? '-') ?></small>
                                </td>
                                <td><span class="badge badge-blue" style="font-size: 11px;"><?= $lapE($log['modul']) ?></span></td>
                                <td style="text-align: center;"><span class="badge <?= $actBadge ?>" style="font-size: 11px; font-weight: 700;"><?= $lapE($log['aktivitas']) ?></span></td>
                                <td class="au-info"><?= $lapE($log['data_info']) ?></td>
                                <td style="text-align: center;">
                                    <?php if ($hasDiff): ?>
                                        <button type="button" class="btn btn-sm btn-outline au-diff-btn" onclick="openAuditDiffModal(<?= (int)$log['id'] ?>)">
                                            <?= render_icon('eye', '', 13) ?> Lihat
                                        </button>
                                    <?php else: ?>
                                        <span class="mon-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
</div>

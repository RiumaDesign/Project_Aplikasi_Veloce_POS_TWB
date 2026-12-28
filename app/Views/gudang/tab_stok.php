<?php
/**
 * Tab 1: Stok Fisik Gudang
 * Route: gudang.php?tab=stok
 */
$filterJalur = $_GET['filter_jalur'] ?? 'all';
$stokData = $gudangCtrl->getStokGudangData($filterJalur);
$products = $stokData['products'];
$batches  = $stokData['batches'];

// Hitung 4 Mini Status Stok
$totalLayak = 0;
$totalTunai = 0;
$totalQris  = 0;
$totalKarantina = $kpis['rusak_expired'];

foreach ($products as $p) {
    $totalLayak += (int)$p['stok_gudang'];
    $totalTunai += (int)$p['stok_gudang_cash'];
    $totalQris  += (int)$p['stok_gudang_qris'];
}
?>

<div class="card-box">
    <!-- Header Tab & Toolbar Filter -->
    <div class="card-header-flex">
        <div>
            <h2><?= render_icon('package', '', 20) ?> Persediaan Fisik Gudang Sentral Borobudur</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-top: 4px;">
                Pusat kendali persediaan internal dengan pemisahan Gudang Reguler dan Gudang QRIS & manajemen FEFO terpadu.
            </p>
        </div>
        <div class="toolbar-flex">
            <!-- Filter Pills Jalur -->
            <div style="display: flex; gap: 4px; background: var(--bg-subtle); padding: 3px; border-radius: var(--radius-xs); border: 1px solid var(--border-color);">
                <a href="gudang.php?tab=stok&filter_jalur=all" class="btn btn-sm <?= $filterJalur === 'all' ? 'btn-primary' : 'btn-outline' ?>" style="border:none;">
                    Semua Produk
                </a>
                <a href="gudang.php?tab=stok&filter_jalur=cash" class="btn btn-sm <?= $filterJalur === 'cash' ? 'btn-primary' : 'btn-outline' ?>" style="border:none;">
                    <?= render_icon('cart', '', 14) ?> Gudang Reguler
                </a>
                <a href="gudang.php?tab=stok&filter_jalur=qris" class="btn btn-sm <?= $filterJalur === 'qris' ? 'btn-primary' : 'btn-outline' ?>" style="border:none;">
                    <?= render_icon('dashboard', '', 14) ?> Gudang QRIS
                </a>
            </div>

            <!-- Search Box -->
            <div class="search-input-box">
                <span class="search-icon-pos"><?= render_icon('search', '', 16) ?></span>
                <input type="text" id="searchStokInput" placeholder="Cari nama minuman, SKU, vendor..." onkeyup="filterStokTable()">
            </div>

            <!-- Action Inbound Cepat -->
            <a href="gudang.php?tab=dropin" class="btn btn-primary btn-sm">
                <?= render_icon('dropin', '', 14) ?> Inbound Pasokan
            </a>
        </div>
    </div>

    <!-- 4 Kartu Mini Status Stok -->
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 20px;">
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-xs); padding: 14px 16px;">
            <div style="font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.04em;">Total Stok Layak</div>
            <div style="font-size: 22px; font-weight: 600; color: var(--text-primary); margin-top: 4px;">
                <?= number_format($totalLayak, 0, ',', '.') ?> <span style="font-size: 12px; font-weight: 400; color: var(--text-muted);">unit</span>
            </div>
        </div>
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-xs); padding: 14px 16px; border-left: 3px solid var(--color-success);">
            <div style="font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.04em;">Gudang Reguler</div>
            <div style="font-size: 22px; font-weight: 600; color: var(--color-success); margin-top: 4px;">
                <?= number_format($totalTunai, 0, ',', '.') ?> <span style="font-size: 12px; font-weight: 400; color: var(--text-muted);">unit</span>
            </div>
        </div>
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-xs); padding: 14px 16px; border-left: 3px solid var(--color-purple);">
            <div style="font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.04em;">Gudang QRIS</div>
            <div style="font-size: 22px; font-weight: 600; color: var(--color-purple); margin-top: 4px;">
                <?= number_format($totalQris, 0, ',', '.') ?> <span style="font-size: 12px; font-weight: 400; color: var(--text-muted);">unit</span>
            </div>
        </div>
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-xs); padding: 14px 16px; border-left: 3px solid var(--color-critical);">
            <div style="font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.04em;">Karantina / Rusak</div>
            <div style="font-size: 22px; font-weight: 600; color: var(--color-critical); margin-top: 4px;">
                <?= number_format($totalKarantina, 0, ',', '.') ?> <span style="font-size: 12px; font-weight: 400; color: var(--text-muted);">unit</span>
            </div>
        </div>
    </div>

    <!-- Segmented Tab Dalam: Ringkasan Produk vs Rincian Lot FEFO -->
    <div style="display: flex; gap: 8px; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
        <button id="btnViewRingkasan" class="btn btn-sm btn-primary" onclick="switchStokView('ringkasan')">
            Ringkasan SKU Minuman (<?= count($products) ?>)
        </button>
        <button id="btnViewBatch" class="btn btn-sm btn-outline" onclick="switchStokView('batch')">
            Rincian Lot/Batch FEFO (<?= count($batches) ?> Lot Aktif)
        </button>
    </div>

    <!-- VIEW 1: TABEL RINGKASAN PRODUK GUDANG (DESKTOP) -->
    <div id="viewStokRingkasan" class="desktop-table-view">
        <div class="table-responsive">
            <table class="data-table" id="stokTable">
                <thead>
                    <tr>
                        <th style="width: 50px;">No</th>
                        <th>Produk & vendor</th>
                        <th style="text-align: right;">Gudang Reguler</th>
                        <th style="text-align: right;">Gudang QRIS</th>
                        <th style="text-align: right;">Stok gudang</th>
                        <th>Expired terdekat</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                Tidak ada data produk yang sesuai dengan filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($products as $idx => $p): ?>
                            <?php 
                                $isCritical = ($p['stok_gudang'] <= 10);
                                $expDate = $p['exp_terdekat'];
                                $sisaHari = $p['sisa_hari_exp'];
                                $statusExp = $p['status_exp_fefo'];
                            ?>
                            <tr class="stok-row" data-name="<?= strtolower(htmlspecialchars($p['nama'])) ?>" data-vendor="<?= strtolower(htmlspecialchars($p['vendor'])) ?>">
                                <td style="font-family: var(--font-mono); color: var(--text-muted);"><?= $idx + 1 ?></td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <div style="width: 40px; height: 40px; border-radius: 8px; background: var(--bg-main); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                                            <?php if (!empty($p['gambar']) && file_exists(APP_ROOT . '/' . $p['gambar'])): ?>
                                                <img src="<?= htmlspecialchars($p['gambar']) ?>" alt="" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                            <?php else: ?>
                                                <?= render_icon('package', '', 20) ?>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div style="font-weight: 700; color: var(--text-primary); font-size: 13px;">
                                                <?= htmlspecialchars($p['nama']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-muted); display: flex; gap: 8px; align-items: center; margin-top: 2px;">
                                                <span><?= render_icon('tag', '', 12) ?> <?= htmlspecialchars($p['vendor']) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 700; color: var(--color-success);">
                                    <?= number_format($p['stok_gudang_cash'], 0, ',', '.') ?> pcs
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 700; color: var(--color-qris);">
                                    <?= number_format($p['stok_gudang_qris'], 0, ',', '.') ?> pcs
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 800; font-size: 14px; <?= $isCritical ? 'color: var(--color-critical);' : '' ?>">
                                    <?= number_format($p['stok_gudang'], 0, ',', '.') ?> pcs
                                    <?php if ($isCritical): ?>
                                        <span title="Stok Kritis <= 10 pcs" style="display:inline-block; animation: pulsing 1.2s infinite;"><?= render_icon('warning', '', 13) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($expDate): ?>
                                        <div style="display: flex; flex-direction: column; gap: 2px;">
                                            <span style="font-family: var(--font-mono); font-size: 12px; font-weight: 600;">
                                                <?= date('d/m/Y', strtotime($expDate)) ?>
                                            </span>
                                            <?php if ($statusExp === 'kritis'): ?>
                                                <span class="badge badge-red" style="font-size: 10px; padding: 2px 6px;">Kritis: <?= $sisaHari ?> hr</span>
                                            <?php elseif ($statusExp === 'peringatan'): ?>
                                                <span class="badge badge-yellow" style="font-size: 10px; padding: 2px 6px;">Perhatian: <?= $sisaHari ?> hr</span>
                                            <?php else: ?>
                                                <span class="badge badge-green" style="font-size: 10px; padding: 2px 6px;">Aman: <?= $sisaHari ?> hr</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge badge-gray">- Kosong -</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <div style="display: inline-flex; gap: 6px;">
                                        <button type="button" class="btn btn-sm btn-outline" style="min-height:32px; padding:4px 8px; font-size:11px;" 
                                                onclick="openBatchModal(<?= (int)$p['id'] ?>, <?= htmlspecialchars(json_encode((string)$p['nama'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                                            <?= render_icon('search', '', 13) ?> Lot/Batch
                                        </button>
                                        <a href="gudang.php?tab=dropout&pre_product=<?= $p['id'] ?>" class="btn btn-sm btn-outline" style="min-height:32px; padding:4px 8px; font-size:11px;">
                                            <?= render_icon('truck', '', 13) ?> Kirim DO
                                        </a>
                                        <a href="gudang.php?tab=dropin&pre_product=<?= $p['id'] ?>" class="btn btn-sm btn-primary" style="min-height:32px; padding:4px 8px; font-size:11px;">
                                            <?= render_icon('dropin', '', 13) ?> Inbound
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- VIEW 1: MOBILE CARD VIEW (Responsive < 640px) -->
    <div id="viewStokMobile" class="mobile-card-view" style="display: none;">
        <?php foreach ($products as $p): ?>
            <div class="card-box" style="padding: 16px; margin-bottom: 12px; border-left: 4px solid var(--primary);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                    <div style="font-weight: 800; font-size: 14px;"><?= htmlspecialchars($p['nama']) ?></div>
                    <span class="badge badge-blue"><?= htmlspecialchars($p['vendor']) ?></span>
                </div>
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: 10px 0; text-align: center; background: var(--bg-main); padding: 10px; border-radius: var(--radius-sm);">
                    <div>
                        <div style="font-size: 10px; color: var(--text-muted);">Gudang Reguler</div>
                        <div style="font-weight: 800; color: var(--color-success);"><?= $p['stok_gudang_cash'] ?></div>
                    </div>
                    <div>
                        <div style="font-size: 10px; color: var(--text-muted);">Gudang QRIS</div>
                        <div style="font-weight: 800; color: var(--color-qris);"><?= $p['stok_gudang_qris'] ?></div>
                    </div>
                    <div>
                        <div style="font-size: 10px; color: var(--text-muted);">Total</div>
                        <div style="font-weight: 800; color: var(--text-primary);"><?= $p['stok_gudang'] ?></div>
                    </div>
                </div>
                <div style="display: flex; gap: 8px; margin-top: 12px;">
                    <a href="gudang.php?tab=dropout&pre_product=<?= $p['id'] ?>" class="btn btn-sm btn-outline" style="flex:1;">
                        <?= render_icon('truck', '', 14) ?> Kirim DO
                    </a>
                    <a href="gudang.php?tab=dropin&pre_product=<?= $p['id'] ?>" class="btn btn-sm btn-primary" style="flex:1;">
                        <?= render_icon('dropin', '', 14) ?> Inbound
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- VIEW 2: TABEL RINCIAN LOT/BATCH PERSEDIAAN GUDANG (MODE FEFO) -->
    <div id="viewStokBatch" style="display: none;">
        <div class="table-responsive">
            <table class="data-table" id="batchTable">
                <thead>
                    <tr>
                        <th>Kode lot</th>
                        <th>Produk</th>
                        <th>Gudang</th>
                        <th>Tanggal masuk</th>
                        <th>Tanggal expired</th>
                        <th>Sisa hari</th>
                        <th style="text-align: right;">Stok</th>
                        <th style="text-align: center;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($batches)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                Tidak ada lot persediaan aktif yang tersimpan.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($batches as $b): ?>
                            <tr>
                                <td style="font-family: var(--font-mono); font-weight: 700; color: var(--primary);">
                                    <?= htmlspecialchars($b['batch_code']) ?>
                                </td>
                                <td style="font-weight: 700; color: var(--text-primary);">
                                    <?= htmlspecialchars($b['nama_produk']) ?>
                                </td>
                                <td>
                                    <?php if ($b['sumber_stok'] === 'TUNAI'): ?>
                                        <span class="badge badge-green"><?= render_icon('cart', '', 13) ?> Gudang Reguler</span>
                                    <?php else: ?>
                                        <span class="badge badge-purple"><?= render_icon('dashboard', '', 13) ?> Gudang QRIS</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-family: var(--font-mono); font-size: 12px;">
                                    <?= date('d/m/Y', strtotime($b['tanggal_masuk'])) ?>
                                </td>
                                <td style="font-family: var(--font-mono); font-size: 12px; font-weight: 700;">
                                    <?= date('d/m/Y', strtotime($b['tanggal_exp'])) ?>
                                    <?php if (!empty($gudangCanWrite)): ?>
                                    <details style="display:inline-block; margin-left:6px; font-weight:400;">
                                        <summary style="cursor:pointer; font-size:11px; color:var(--primary); font-family:var(--font-body, inherit);">Ubah</summary>
                                        <form action="gudang.php?action=handle_edit_batch_exp" method="POST" style="display:flex; gap:4px; margin-top:4px;"
                                              data-confirm="Ubah tanggal kedaluwarsa lot <?= htmlspecialchars($b['batch_code']) ?>? Pastikan sesuai yang tertera di kemasan.">
                                            <input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
                                            <input type="date" name="tanggal_exp" value="<?= htmlspecialchars($b['tanggal_exp']) ?>" min="<?= htmlspecialchars(date('Y-m-d', strtotime($b['tanggal_masuk'] . ' +1 day'))) ?>" class="form-control" required style="padding:2px 6px; font-size:12px; min-height:28px;">
                                            <button type="submit" class="btn btn-sm btn-primary" style="min-height:28px; padding:2px 8px; font-size:11px;">Simpan</button>
                                        </form>
                                    </details>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span style="font-family: var(--font-mono); font-weight: 700; <?= $b['sisa_hari'] <= 30 ? 'color: var(--color-critical);' : '' ?>">
                                        <?= $b['sisa_hari'] ?> hari
                                    </span>
                                </td>
                                <td style="text-align: right; font-family: var(--font-mono); font-weight: 800; font-size: 14px;">
                                    <?= number_format($b['qty_tersedia'], 0, ',', '.') ?> <span style="font-size:11px; font-weight:500;">/ <?= $b['qty_awal'] ?></span>
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($b['status_badge'] === 'kritis'): ?>
                                        <span class="badge badge-red"><?= render_icon('warning', '', 13) ?> Prioritas Keluar (≤30d)</span>
                                    <?php elseif ($b['status_badge'] === 'perhatian'): ?>
                                        <span class="badge badge-yellow"><?= render_icon('warning', '', 13) ?> Siap Distribusi (≤60d)</span>
                                    <?php else: ?>
                                        <span class="badge badge-green"><?= render_icon('check', '', 13) ?> Stok Aman (>60d)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

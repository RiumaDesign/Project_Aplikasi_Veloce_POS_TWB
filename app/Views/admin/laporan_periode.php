<?php
/**
 * FILTER PERIODE LAPORAN (Penjualan, Transaksi per struk, Laporan shift, Kinerja Titik, Ringkasan Eksekutif)
 * Dipanggil dari tab_laporan.php. Periode sudah divalidasi oleh AdminController::resolveReportPeriod(),
 * filter struk oleh AdminController::resolveStrukFilters(), filter shift oleh resolveShiftFilters().
 */
$isStruk   = $subtab === 'struk';
$isShift   = $subtab === 'shift';
$strukF    = $isStruk ? $lap_struk_filters : [];
$shiftF    = $isShift ? $lap_shift_filters : [];
$hasTitik  = in_array($subtab, ['penjualan', 'struk', 'shift'], true);
$kasirSel  = $isStruk ? $strukF['kasir'] : ($isShift ? $shiftF['kasir'] : 0);
$lapPresetUrl = static function (string $preset) use ($subtab, $lap_location_id, $isStruk, $strukF, $isShift, $shiftF, $hasTitik): string {
    $q = ['tab' => 'laporan', 'subtab' => $subtab, 'periode' => $preset];
    if ($hasTitik && $lap_location_id > 0) $q['lokasi'] = $lap_location_id;
    if ($isStruk) {
        if ($strukF['metode'] !== '') $q['metode'] = $strukF['metode'];
        if ($strukF['kasir'] > 0)     $q['kasir']  = $strukF['kasir'];
        if ($strukF['cari'] !== '')   $q['cari']   = $strukF['cari'];
    }
    if ($isShift) {
        if ($shiftF['kasir'] > 0)      $q['kasir']  = $shiftF['kasir'];
        if ($shiftF['status'] !== '') $q['status'] = $shiftF['status'];
    }
    return 'admin.php?' . http_build_query($q);
};
$lapPresets = ['hari' => 'Hari ini', 'minggu' => 'Minggu ini', 'bulan' => 'Bulan ini'];
?>
<div class="card lap-noprint lap-filter">
    <div class="card-body lap-filter-body">
        <div class="lap-filter-field lap-filter-presets">
            <span class="lap-filter-label" id="lap-periode-label">Periode</span>
            <div class="lap-filter-seg" role="group" aria-labelledby="lap-periode-label">
                <?php foreach ($lapPresets as $key => $label): ?>
                <a href="<?= htmlspecialchars($lapPresetUrl($key)) ?>" class="lap-filter-seg-btn<?= $lap_period['preset'] === $key ? ' active' : '' ?>" <?= $lap_period['preset'] === $key ? 'aria-current="true"' : '' ?>><?= $label ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <form method="GET" action="admin.php" class="lap-filter-form" id="lap-filter-form">
            <input type="hidden" name="tab" value="laporan">
            <input type="hidden" name="subtab" value="<?= htmlspecialchars($subtab) ?>">
            <input type="hidden" name="periode" value="custom">
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="lap-dari">Dari</label>
                <input type="date" id="lap-dari" name="dari" class="filter-input" value="<?= htmlspecialchars($lap_period['from']) ?>" required>
            </div>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="lap-sampai">Sampai</label>
                <input type="date" id="lap-sampai" name="sampai" class="filter-input" value="<?= htmlspecialchars($lap_period['to']) ?>" required>
            </div>
            <?php if ($hasTitik): ?>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="lap-lokasi">Titik</label>
                <select id="lap-lokasi" name="lokasi" class="filter-select">
                    <option value="0"><?= ($isShift || $isStruk) ? 'Semua outlet' : 'Semua outlet &amp; VM' ?></option>
                    <?php foreach (['outlet' => 'Outlet Kasir', 'vm' => 'Vending Machine'] as $type => $groupLabel):
                        if (!in_array($type, array_column($lap_locations, 'type'), true)) continue;
                        if ($type === 'vm' && ($isStruk || $isShift)) continue; // struk dan shift hanya ada di outlet kasir ?>
                    <optgroup label="<?= $groupLabel ?>">
                        <?php foreach ($lap_locations as $l): if ($l['type'] !== $type) continue; ?>
                        <option value="<?= (int)$l['id'] ?>" <?= $lap_location_id === (int)$l['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($l['code'] . ' · ' . $l['name']) ?><?= $l['status'] !== 'active' ? ' (nonaktif)' : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <?php if ($isShift): ?>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="lap-status">Status</label>
                <select id="lap-status" name="status" class="filter-select lap-filter-narrow">
                    <option value="">Semua status</option>
                    <option value="terbuka" <?= $shiftF['status'] === 'terbuka' ? 'selected' : '' ?>>Terbuka</option>
                    <option value="ditutup" <?= $shiftF['status'] === 'ditutup' ? 'selected' : '' ?>>Ditutup</option>
                </select>
            </div>
            <?php endif; ?>
            <?php if ($isStruk): ?>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="lap-metode">Metode</label>
                <select id="lap-metode" name="metode" class="filter-select lap-filter-narrow">
                    <option value="">Semua metode</option>
                    <option value="tunai" <?= $strukF['metode'] === 'tunai' ? 'selected' : '' ?>>Tunai</option>
                    <option value="qris" <?= $strukF['metode'] === 'qris' ? 'selected' : '' ?>>QRIS</option>
                </select>
            </div>
            <?php endif; ?>
            <?php if ($isStruk || $isShift): ?>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="lap-kasir">Kasir</label>
                <select id="lap-kasir" name="kasir" class="filter-select lap-filter-narrow">
                    <option value="0">Semua kasir</option>
                    <?php foreach ($lap_cashiers as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $kasirSel === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['nama'] !== '' ? $c['nama'] : $c['username']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <?php if ($isStruk): ?>
            <div class="lap-filter-field">
                <label class="lap-filter-label" for="lap-cari">No. struk</label>
                <input type="search" id="lap-cari" name="cari" class="filter-input" value="<?= htmlspecialchars($strukF['cari']) ?>" placeholder="INV-..." maxlength="40" pattern="[A-Za-z0-9\-]*" title="Huruf, angka, dan tanda hubung">
            </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary btn-sm lap-filter-submit">
                <?= render_icon('search', '', 14) ?>
                <span>Tampilkan</span>
            </button>
        </form>
    </div>
    <?php if ($lap_period['error'] !== ''): ?>
    <div class="lap-alert" role="alert">
        <?= render_icon('warning', '', 15) ?>
        <span><?= htmlspecialchars($lap_period['error']) ?> Menampilkan periode Bulan ini.</span>
    </div>
    <?php endif; ?>
</div>

<p class="lap-period-line">
    Periode <strong><?= htmlspecialchars($lap_period['label']) ?></strong>
    (<?= (int)$lap_period['days'] ?> hari)<?= $isShift ? ', berdasarkan waktu buka shift' : '' ?><?php if ($hasTitik && $lap_location_id > 0):
        foreach ($lap_locations as $l) if ((int)$l['id'] === $lap_location_id) echo ' · Titik <strong>' . htmlspecialchars($l['code'] . ' · ' . $l['name']) . '</strong>';
    endif; ?>
</p>

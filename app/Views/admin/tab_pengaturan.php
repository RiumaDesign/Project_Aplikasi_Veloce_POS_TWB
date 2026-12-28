<?php
/**
 * PENGATURAN SISTEM (izin system.manage)
 * Hanya kunci tabel settings yang benar-benar dibaca kode (AdminController::SETTINGS_FORM).
 * Disimpan lewat POST action=update_settings (CSRF), setiap perubahan dicatat di audit trail modul "settings".
 */
$setGroups = [
    'company' => [
        'title' => 'Identitas Perusahaan',
        'icon'  => 'building',
        'desc'  => 'Tampil di kop Ringkasan Eksekutif dan di dokumen ekspor PDF Admin Portal.',
    ],
    'security' => [
        'title' => 'Keamanan Login',
        'icon'  => 'lock',
        'desc'  => 'Batas sesi berlaku untuk Admin Portal. Batas percobaan login berlaku untuk semua portal (Admin, Gudang, Kasir); akun dikunci setelah batas tercapai.',
    ],
    'stock' => [
        'title' => 'Ambang Status Stok',
        'icon'  => 'box',
        'desc'  => 'Menentukan status Kritis dan Menipis di Laporan Stok Inventaris (total stok gudang Reguler + QRIS per produk).',
    ],
    'approval' => [
        'title' => 'Persetujuan Transaksi',
        'icon'  => 'check',
        'desc'  => 'Aksi yang dinyalakan di sini tidak langsung dijalankan. Permintaannya masuk ke Approval Center, lalu dijalankan otomatis setelah disetujui. Super admin tidak perlu persetujuan.',
    ],
];
$setHints = [
    'company_phone'           => 'Opsional. Contoh: (0293) 788266',
    'company_email'           => 'Opsional.',
    'session_timeout_minutes' => 'Sesi Admin Portal berakhir bila tidak ada aktivitas selama waktu ini (5 sampai 1440 menit).',
    'max_login_attempts'      => 'Antara 3 dan 20 kali.',
    'stok_kritis_threshold'   => 'Stok di atas 0 sampai nilai ini berstatus Kritis.',
    'stok_menipis_threshold'  => 'Stok di atas batas kritis sampai nilai ini berstatus Menipis. Harus lebih besar dari batas kritis.',
    'approval_void_kasir'     => 'Kasir membatalkan transaksi yang sudah dibayar.',
    'approval_void_vm'        => 'Dokumen hitung sisa VM dibatalkan.',
    'approval_hapus_dokumen'  => 'Barang masuk, delivery order, rumah tangga, retur, dan stock opname dihapus.',
    'approval_opname_selisih' => 'Jumlah fisik berbeda dari stok di aplikasi. Opname yang cocok tetap langsung tersimpan.',
];
$lastUpdated = null;
foreach ($settings_values as $sv) {
    if ($sv['updated_at'] !== null && ($lastUpdated === null || $sv['updated_at'] > $lastUpdated)) $lastUpdated = $sv['updated_at'];
}
?>
<div class="page-header">
    <div class="page-header-left">
        <h1>Pengaturan Sistem</h1>
        <p>Ubah identitas perusahaan, aturan keamanan login, ambang status stok, dan transaksi yang wajib disetujui. Setiap perubahan tercatat di Buku Audit Trail.</p>
    </div>
</div>

<form id="set-form" class="set-form" novalidate>
    <?php foreach ($setGroups as $groupKey => $g): ?>
    <section class="card set-group" aria-labelledby="set-h-<?= $groupKey ?>">
        <div class="card-header">
            <h3 id="set-h-<?= $groupKey ?>"><?= render_icon($g['icon'], '', 16) ?><span><?= $g['title'] ?></span></h3>
        </div>
        <div class="card-body">
            <p class="set-group-desc"><?= $g['desc'] ?></p>
            <div class="set-grid">
                <?php foreach (\App\Controllers\AdminController::SETTINGS_FORM as $key => $def): if ($def['group'] !== $groupKey) continue;
                    $id    = 'set-' . $key;
                    $value = $settings_values[$key]['value'] ?? '';
                    if ($def['kind'] === 'bool'): ?>
                <div class="form-group set-field set-switch-field">
                    <label class="set-switch" for="<?= $id ?>">
                        <input type="hidden" name="<?= $key ?>" value="0">
                        <input type="checkbox" id="<?= $id ?>" name="<?= $key ?>" value="1"<?= $value !== '0' ? ' checked' : '' ?> aria-describedby="<?= $id ?>-hint <?= $id ?>-err">
                        <span class="set-switch-track" aria-hidden="true"></span>
                        <span class="set-switch-label"><?= htmlspecialchars($def['label']) ?></span>
                    </label>
                    <?php if (isset($setHints[$key])): ?><div class="form-hint" id="<?= $id ?>-hint"><?= htmlspecialchars($setHints[$key]) ?></div><?php endif; ?>
                    <div class="set-error" id="<?= $id ?>-err" role="alert"></div>
                </div>
                <?php continue; endif;
                    $isInt = $def['kind'] === 'int';
                    $type  = $isInt ? 'number' : ($def['kind'] === 'email' ? 'email' : ($def['kind'] === 'phone' ? 'tel' : 'text'));
                ?>
                <div class="form-group set-field <?= $key === 'company_address' ? 'set-field-wide' : '' ?>">
                    <label class="form-label" for="<?= $id ?>">
                        <?= htmlspecialchars($def['label']) ?><?php if (!$isInt && !empty($def['required'])): ?><span class="required" aria-hidden="true">*</span><?php endif; ?>
                    </label>
                    <div class="set-input-wrap">
                        <input class="form-control" id="<?= $id ?>" name="<?= $key ?>" type="<?= $type ?>"
                               value="<?= htmlspecialchars($value) ?>"
                               <?= $isInt ? 'inputmode="numeric" step="1" min="' . (int)$def['min'] . '" max="' . (int)$def['max'] . '"' : 'maxlength="' . (int)$def['max'] . '"' ?>
                               <?= (!$isInt && !empty($def['required'])) || $isInt ? 'required' : '' ?>
                               aria-describedby="<?= $id ?>-hint <?= $id ?>-err">
                        <?php if (!empty($def['unit'])): ?><span class="set-unit"><?= $def['unit'] ?></span><?php endif; ?>
                    </div>
                    <?php if (isset($setHints[$key])): ?><div class="form-hint" id="<?= $id ?>-hint"><?= htmlspecialchars($setHints[$key]) ?></div><?php endif; ?>
                    <div class="set-error" id="<?= $id ?>-err" role="alert"></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endforeach; ?>

    <div class="set-actions">
        <span class="set-updated"><?= $lastUpdated ? 'Terakhir diubah ' . htmlspecialchars(tanggal_id('d M Y H:i', (int)strtotime($lastUpdated))) . ' WIB' : '' ?></span>
        <button type="button" class="btn btn-outline btn-sm" id="set-reset">Batalkan Perubahan</button>
        <button type="submit" class="btn btn-primary btn-sm" id="set-save" style="display:inline-flex;align-items:center;gap:6px;">
            <?= render_icon('check', '', 14) ?>
            <span>Simpan Pengaturan</span>
        </button>
    </div>
</form>

<script>
(function () {
    const form = document.getElementById('set-form');
    const saveBtn = document.getElementById('set-save');
    if (!form) return;

    function clearErrors() {
        form.querySelectorAll('.set-error').forEach(function (el) { el.textContent = ''; });
        form.querySelectorAll('[aria-invalid]').forEach(function (el) { el.removeAttribute('aria-invalid'); });
    }

    document.getElementById('set-reset').addEventListener('click', function () {
        form.reset();
        clearErrors();
    });

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        clearErrors();
        const params = { action: 'update_settings' };
        new FormData(form).forEach(function (v, k) { params[k] = v; });
        saveBtn.disabled = true;
        const res = await adminPost(params);
        saveBtn.disabled = false;
        if (res.errors) {
            let first = null;
            Object.keys(res.errors).forEach(function (key) {
                const input = form.querySelector('[name="' + key + '"]');
                const err = document.getElementById('set-' + key + '-err');
                if (err) err.textContent = res.errors[key];
                if (input) {
                    input.setAttribute('aria-invalid', 'true');
                    if (!first) first = input;
                }
            });
            if (first) first.focus();
        }
        showToast(res.message, res.success ? 'success' : 'danger');
        if (res.success && res.changed > 0) {
            // Nilai bawaan form diperbarui agar "Batalkan Perubahan" kembali ke nilai yang baru disimpan
            form.querySelectorAll('input').forEach(function (input) {
                if (input.type === 'checkbox') { input.defaultChecked = input.checked; return; }
                if (input.type === 'hidden') { input.defaultValue = input.value; return; }
                input.defaultValue = input.value.trim(); input.value = input.value.trim();
            });
        }
    });
})();
</script>

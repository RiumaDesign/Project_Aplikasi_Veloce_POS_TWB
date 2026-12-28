<?php
/**
 * AUDIT TRAIL TAB
 */
$audit       = $audit_data;
$current_page = (int)($_GET['page'] ?? 1);
$modules_list = $audit_modules ?? [];   // modul yang benar-benar punya catatan
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Audit Trail</h1>
        <p>Riwayat aktivitas dari semua portal: login dan Admin, transaksi dan master data Gudang, serta shift dan void Kasir · <?= (int)$audit['total'] ?> entri</p>
    </div>
</div>

<!-- Filter audit: satu baris, label di atas, tinggi 38px (pola sama dengan filter Laporan) -->
<form method="GET" action="admin.php" class="card lap-filter-body adm-filter-standalone">
    <input type="hidden" name="tab" value="audit">
    <div class="lap-filter-field">
        <label class="lap-filter-label" for="audit-user">Username</label>
        <input type="search" name="username" id="audit-user" class="filter-input" placeholder="Nama pengguna" value="<?= htmlspecialchars($_GET['username'] ?? '') ?>">
    </div>
    <div class="lap-filter-field">
        <label class="lap-filter-label" for="audit-module">Modul</label>
        <select name="module" id="audit-module" class="filter-select lap-filter-narrow">
            <option value="">Semua modul</option>
            <?php foreach ($modules_list as $m): ?>
            <option value="<?= htmlspecialchars($m) ?>" <?= ($_GET['module']??'')===$m?'selected':'' ?>><?= htmlspecialchars(ucfirst($m)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="lap-filter-field">
        <label class="lap-filter-label" for="audit-status">Status</label>
        <select name="status" id="audit-status" class="filter-select lap-filter-narrow">
            <option value="">Semua status</option>
            <option value="success" <?= ($_GET['status']??'')==='success'?'selected':'' ?>>Sukses</option>
            <option value="failed"  <?= ($_GET['status']??'')==='failed' ?'selected':'' ?>>Gagal</option>
        </select>
    </div>
    <div class="lap-filter-field">
        <label class="lap-filter-label" for="audit-from">Dari</label>
        <input type="date" name="date_from" id="audit-from" class="filter-input" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
    </div>
    <div class="lap-filter-field">
        <label class="lap-filter-label" for="audit-to">Sampai</label>
        <input type="date" name="date_to" id="audit-to" class="filter-input" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
    </div>
    <button type="submit" class="btn btn-primary btn-sm lap-filter-submit"><?= render_icon('search', '', 14) ?><span>Tampilkan</span></button>
    <a href="admin.php?tab=audit" class="btn btn-outline btn-sm lap-filter-submit">Reset</a>
</form>

<div class="card">
    <div class="table-wrap">
    <table class="data-table m-cards" data-m-title="7" data-m-hide="1">
        <thead>
            <tr>
                <th>#</th>
                <th>Waktu</th>
                <th>Pengguna</th>
                <th>Role</th>
                <th>Modul</th>
                <th>Aksi</th>
                <th>Deskripsi</th>
                <th>IP</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($audit['data'])): ?>
        <tr><td colspan="9" style="text-align:center;padding:40px;color:var(--text-3)">Tidak ada data aktivitas</td></tr>
        <?php else: ?>
        <?php foreach ($audit['data'] as $i => $log): 
            $row_num = ($audit['page']-1) * $audit['per_page'] + $i + 1;
            $auditDoc = [
                'title' => 'Aktivitas ' . $log['id'],
                'meta'  => [
                    ['Waktu', date('d/m/Y H:i:s', strtotime($log['created_at']))],
                    ['Pengguna', $log['username']],
                    ['Role', str_replace('_', ' ', (string)$log['role'])],
                    ['Modul', ucfirst((string)$log['module'])],
                    ['Aksi', $log['action']],
                    ['Status', $log['status'] === 'success' ? 'Sukses' : 'Gagal'],
                    ['IP', $log['ip_address']],
                    ['Sumber catatan', $log['sumber'] ?? '-'],
                ],
                'blocks' => [
                    ['Deskripsi', $log['description']],
                    ['Nilai lama', audit_value_text($log['old_value'] ?? ''), 'pre'],
                    ['Nilai baru', audit_value_text($log['new_value'] ?? ''), 'pre'],
                    ['Perangkat', $log['user_agent'] ?? ''],
                ],
            ];
        ?>
        <tr<?= adm_doc_attr($auditDoc) ?>>
            <td class="muted"><?= $row_num ?></td>
            <td style="white-space:nowrap"><button type="button" class="lap-struk-open mono" aria-haspopup="dialog" title="Lihat rincian aktivitas"><?= date('d/m/Y H:i:s', strtotime($log['created_at'])) ?></button></td>
            <td style="font-weight:500"><?= htmlspecialchars($log['username']) ?></td>
            <td><span class="badge badge-neutral" style="font-size:10.5px"><?= htmlspecialchars(str_replace('_',' ',$log['role'])) ?></span></td>
            <td><span class="badge badge-navy" style="font-size:10.5px"><?= ucfirst(htmlspecialchars($log['module'])) ?></span></td>
            <td class="mono" style="font-size:12px"><?= htmlspecialchars($log['action']) ?></td>
            <td style="max-width:260px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($log['description']) ?></td>
            <td class="mono" style="font-size:11.5px;color:var(--text-3)"><?= htmlspecialchars($log['ip_address']) ?></td>
            <td>
                <span class="badge badge-<?= $log['status']==='success'?'success':'danger' ?>">
                    <?= $log['status']==='success'?'Sukses':'Gagal' ?>
                </span>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
    </div>

    <!-- Pagination -->
    <?php if ($audit['total_pages'] > 1): ?>
    <div class="card-footer">
        <div class="pagination">
            <?php if ($current_page > 1): ?>
            <a href="?tab=audit&page=<?= $current_page-1 ?>&<?= http_build_query(array_diff_key($_GET, ['tab'=>1,'page'=>1])) ?>" aria-label="Halaman sebelumnya">‹</a>
            <?php endif; ?>
            <?php for ($p = max(1, $current_page-2); $p <= min($audit['total_pages'], $current_page+2); $p++): ?>
            <?php if ($p === $current_page): ?>
            <span class="active"><?= $p ?></span>
            <?php else: ?>
            <a href="?tab=audit&page=<?= $p ?>&<?= http_build_query(array_diff_key($_GET, ['tab'=>1,'page'=>1])) ?>"><?= $p ?></a>
            <?php endif; ?>
            <?php endfor; ?>
            <?php if ($current_page < $audit['total_pages']): ?>
            <a href="?tab=audit&page=<?= $current_page+1 ?>&<?= http_build_query(array_diff_key($_GET, ['tab'=>1,'page'=>1])) ?>" aria-label="Halaman berikutnya">›</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

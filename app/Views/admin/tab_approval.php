<?php
/**
 * APPROVAL CENTER TAB
 */
$current_status = $_GET['status'] ?? 'pending';
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Approval Center</h1>
        <p>Permintaan void, hapus dokumen, dan opname berselisih yang menunggu persetujuan. Aksi yang disetujui dijalankan otomatis saat halaman pemohon terbuka.</p>
    </div>
</div>

<!-- Sub tabs -->
<div class="sub-tabs">
    <a href="admin.php?tab=approval&status=pending"  class="sub-tab <?= $current_status==='pending' ?'active':'' ?>"><?= render_icon('clock', '', 14) ?> Menunggu</a>
    <a href="admin.php?tab=approval&status=approved" class="sub-tab <?= $current_status==='approved'?'active':'' ?>"><?= render_icon('check', '', 14) ?> Disetujui</a>
    <a href="admin.php?tab=approval&status=rejected" class="sub-tab <?= $current_status==='rejected'?'active':'' ?>"><?= render_icon('close', '', 14) ?> Ditolak</a>
    <a href="admin.php?tab=approval&status=cancelled" class="sub-tab <?= $current_status==='cancelled'?'active':'' ?>">Dibatalkan</a>
</div>

<div class="card">
    <?php if (empty($approval_data)): ?>
    <div class="empty-state">
        <div class="empty-icon"><?= render_icon($current_status === 'pending' ? 'check' : 'clipboard', '', 28) ?></div>
        <p><?= $current_status==='pending' ? 'Tidak ada permintaan yang menunggu persetujuan.' : 'Tidak ada data.' ?></p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
    <table class="data-table apr-table">
        <thead>
            <tr>
                <th>No. permintaan</th>
                <th>Permintaan</th>
                <th>Pemohon</th>
                <?php if ($current_status !== 'pending'): ?><th>Keputusan dan hasil</th><?php endif; ?>
                <?php if ($current_status === 'pending'): ?><th>Aksi</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($approval_data as $row):
            $label_map = ['pending'=>'Menunggu','approved'=>'Disetujui','rejected'=>'Ditolak','cancelled'=>'Dibatalkan'];
            $kind_map  = ['void_kasir'=>'Void kasir','void_vm'=>'Batal penjualan VM','hapus_dokumen'=>'Hapus dokumen','opname_selisih'=>'Opname berselisih'];
            $hasil = '';
            if ($row['status'] === 'approved') {
                $hasil = ['ok' => 'Sudah dijalankan', 'failed' => 'Gagal dijalankan: ' . ($row['exec_message'] ?? ''), 'running' => 'Sedang dijalankan'][$row['exec_status'] ?? '']
                         ?? 'Menunggu pemohon membuka aplikasi';
            }
            $apDoc = [
                'title' => 'Permintaan ' . $row['approval_number'],
                'meta'  => [
                    ['Jenis', $kind_map[$row['reference_type'] ?? ''] ?? ucfirst((string)$row['type'])],
                    ['Pemohon', $row['requested_by_name'] . ' (' . approval_portal_label((string)($row['portal'] ?? '')) . ')'],
                    ['Diminta', date('d/m/Y H:i', strtotime($row['requested_at']))],
                    ['Status', $label_map[$row['status']] ?? $row['status']],
                    ['Diputuskan oleh', $row['approved_by_name'] ?? ''],
                    ['Hasil', $hasil],
                ],
                'blocks' => [['Permintaan', $row['description']], ['Alasan', $row['alasan'] ?? ''], ['Rincian', $row['old_value'] ?? '', 'pre'], ['Catatan admin', $row['notes_admin'] ?? '']],
            ];
        ?>
        <tr<?= adm_doc_attr($apDoc) ?>>
            <td data-label="No. permintaan">
                <button type="button" class="lap-struk-open mono" aria-haspopup="dialog" title="Lihat rincian permintaan"><?= htmlspecialchars($row['approval_number']) ?></button><br>
                <span class="badge badge-navy"><?= htmlspecialchars($kind_map[$row['reference_type'] ?? ''] ?? ucfirst((string)$row['type'])) ?></span>
            </td>
            <td data-label="Permintaan">
                <?= htmlspecialchars($row['description']) ?>
                <?php if (($row['alasan'] ?? '') !== ''): ?><br><span class="muted">Alasan: <?= htmlspecialchars($row['alasan']) ?></span><?php endif; ?>
            </td>
            <td data-label="Pemohon">
                <?= htmlspecialchars($row['requested_by_name']) ?> <span class="muted">(<?= htmlspecialchars(approval_portal_label((string)($row['portal'] ?? ''))) ?>)</span><br>
                <span class="muted"><?= date('d/m/Y H:i', strtotime($row['requested_at'])) ?></span>
            </td>
            <?php if ($current_status !== 'pending'): ?>
            <td data-label="Keputusan">
                <?php if (($row['approved_by_name'] ?? '') !== ''): ?><?= htmlspecialchars($row['approved_by_name']) ?><br><?php endif; ?>
                <?= htmlspecialchars($hasil !== '' ? $hasil : ($label_map[$row['status']] ?? '')) ?>
            </td>
            <?php endif; ?>
            <?php if ($current_status === 'pending'): ?>
            <td data-label="Aksi">
                <div class="apr-actions">
                    <button type="button" class="btn btn-success btn-sm" data-id="<?= (int)$row['id'] ?>" data-desc="<?= htmlspecialchars($row['description'], ENT_QUOTES) ?>" onclick="openApprovalModal(this.dataset.id, 'approve', this.dataset.desc)">Setujui</button>
                    <button type="button" class="btn btn-danger btn-sm" data-id="<?= (int)$row['id'] ?>" data-desc="<?= htmlspecialchars($row['description'], ENT_QUOTES) ?>" onclick="openApprovalModal(this.dataset.id, 'reject', this.dataset.desc)">Tolak</button>
                </div>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Modal Approval -->
<div class="modal-overlay" id="modal-approval">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-approval-title">
        <div class="modal-header">
            <h3 id="modal-approval-title">Konfirmasi Approval</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-approval')" aria-label="Tutup"><?= render_icon('close', '', 15) ?></button>
        </div>
        <div class="modal-body">
            <p style="margin-bottom:16px;color:var(--text-2)" id="modal-approval-desc"></p>
            <input type="hidden" id="approval-id">
            <input type="hidden" id="approval-action">
            <div class="form-group">
                <label class="form-label">Catatan Administrator</label>
                <textarea class="form-control" id="approval-notes" rows="3" placeholder="Tambahkan catatan (opsional)..."></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('modal-approval')">Batal</button>
            <button type="button" class="btn btn-primary" id="btn-confirm-approval" onclick="submitApproval()">Konfirmasi</button>
        </div>
    </div>
</div>

<script>
function openApprovalModal(id, action, desc) {
    document.getElementById('approval-id').value = id;
    document.getElementById('approval-action').value = action;
    document.getElementById('modal-approval-desc').textContent = desc;
    const title = action === 'approve' ? 'Setujui Permintaan' : 'Tolak Permintaan';
    document.getElementById('modal-approval-title').textContent = title;
    const btn = document.getElementById('btn-confirm-approval');
    btn.className = 'btn ' + (action === 'approve' ? 'btn-success' : 'btn-danger');
    btn.textContent = action === 'approve' ? 'Setujui' : 'Tolak';
    document.getElementById('modal-approval').classList.add('open');
    document.getElementById('approval-notes').focus();
}

async function submitApproval() {
    const btn    = document.getElementById('btn-confirm-approval');
    const label  = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Memproses...';

    const res = await adminPost({
        action:      'approval_action',
        approval_id: document.getElementById('approval-id').value,
        action_type: document.getElementById('approval-action').value,
        notes_admin: document.getElementById('approval-notes').value
    });

    btn.disabled = false;
    btn.textContent = label;
    showToast(res.message, res.success ? 'success' : 'danger');
    if (res.success) {
        closeModal('modal-approval');
        setTimeout(() => location.reload(), 1200);
    }
}
</script>

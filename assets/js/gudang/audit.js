/**
 * Portal Gudang. Pop-up jejak audit dan planogram refill VM.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// 7B. AUDIT TRAIL MODAL (OLD VS NEW VALUE DIFF)
function openAuditDiffModal(logId) {
    const body = document.getElementById('auditDiffBody');
    body.innerHTML = '<div style="text-align:center; padding:20px; color:var(--text-muted);">Memuat rincian perbandingan data audit...</div>';
    openModal('modal-audit-diff');

    fetch('gudang.php?action=ajax_get_audit_diff&log_id=' + logId)
        .then(res => res.json())
        .then(data => {
            if (!data.status) {
                body.innerHTML = '<div style="text-align:center; padding:20px; color:var(--accent-rose);">' + escapeHtml(data.message) + '</div>';
                return;
            }

            let oldValFormatted = '<span style="color:var(--text-muted); font-size:12px;">Tidak ada nilai lama (Entitas Baru).</span>';
            let newValFormatted = '<span style="color:var(--text-muted); font-size:12px;">Tidak ada nilai baru (Penghapusan).</span>';

            if (data.old_value) {
                try {
                    const objOld = JSON.parse(data.old_value);
                    if (typeof objOld === 'object' && objOld !== null) {
                        oldValFormatted = '<table class="data-table" style="font-size:12px;"><tbody>';
                        for (const [k, v] of Object.entries(objOld)) {
                            const valStr = (typeof v === 'object') ? JSON.stringify(v) : (v !== null ? v : '-');
                            oldValFormatted += `<tr><td style="font-weight:700; width:130px; color:var(--text-muted);">${escapeHtml(k)}</td><td style="font-family:var(--font-mono);">${escapeHtml(valStr)}</td></tr>`;
                        }
                        oldValFormatted += '</tbody></table>';
                    } else {
                        oldValFormatted = `<pre style="white-space:pre-wrap; font-size:11px; margin:0;">${escapeHtml(data.old_value)}</pre>`;
                    }
                } catch (e) {
                    oldValFormatted = `<pre style="white-space:pre-wrap; font-size:11px; margin:0;">${escapeHtml(data.old_value)}</pre>`;
                }
            }

            if (data.new_value) {
                try {
                    const objNew = JSON.parse(data.new_value);
                    if (typeof objNew === 'object' && objNew !== null) {
                        newValFormatted = '<table class="data-table" style="font-size:12px;"><tbody>';
                        for (const [k, v] of Object.entries(objNew)) {
                            const valStr = (typeof v === 'object') ? JSON.stringify(v) : (v !== null ? v : '-');
                            newValFormatted += `<tr><td style="font-weight:700; width:130px; color:var(--text-muted);">${escapeHtml(k)}</td><td style="font-family:var(--font-mono); font-weight:700; color:var(--primary);">${escapeHtml(valStr)}</td></tr>`;
                        }
                        newValFormatted += '</tbody></table>';
                    } else {
                        newValFormatted = `<pre style="white-space:pre-wrap; font-size:11px; margin:0;">${escapeHtml(data.new_value)}</pre>`;
                    }
                } catch (e) {
                    newValFormatted = `<pre style="white-space:pre-wrap; font-size:11px; margin:0;">${escapeHtml(data.new_value)}</pre>`;
                }
            }

            const html = `
            <div style="background:var(--bg-main); padding:14px 18px; border-radius:var(--radius-sm); border:1px solid var(--border-color); margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                    <div style="font-size:14px; font-weight:800; color:var(--text-primary);">${escapeHtml(data.data_info)}</div>
                    <span class="badge badge-blue">${escapeHtml(data.modul)} · ${escapeHtml(data.aktivitas)}</span>
                </div>
                <div style="font-size:12px; color:var(--text-secondary); display:flex; gap:16px; flex-wrap:wrap;">
                    <span>${GUDANG.icons.user} Petugas: <strong>${escapeHtml(data.user)}</strong></span>
                    <span>Waktu: <strong>${escapeHtml(data.waktu)}</strong></span>
                    <span>${GUDANG.icons.globe} IP: <code>${escapeHtml(data.ip || '-')}</code></span>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:14px;">
                <div style="background:var(--bg-main); padding:14px; border-radius:var(--radius-sm); border:1px solid var(--border-color); min-width:0; overflow-x:auto;">
                    <div style="font-size:12px; font-weight:800; color:var(--accent-rose); margin-bottom:10px; display:flex; align-items:center; gap:6px;">
                        <span style="display:inline-flex; transform:rotate(180deg);">${GUDANG.icons.arrowRight}</span> Nilai Lama (Old Value)
                    </div>
                    ${oldValFormatted}
                </div>
                <div style="background:var(--bg-main); padding:14px; border-radius:var(--radius-sm); border:1px solid var(--border-color); min-width:0; overflow-x:auto;">
                    <div style="font-size:12px; font-weight:800; color:var(--color-success); margin-bottom:10px; display:flex; align-items:center; gap:6px;">
                        ${GUDANG.icons.arrowRight} Nilai Baru (New Value)
                    </div>
                    ${newValFormatted}
                </div>
            </div>
            `;
            body.innerHTML = html;
        })
        .catch(err => {
            body.innerHTML = '<div style="text-align:center; padding:20px; color:var(--accent-rose);">Gagal memuat log diff: ' + escapeHtml(err) + '</div>';
        });
}

// Planogram VM Refill
function changePlanogramVM(vmId) {
    window.location.href = 'gudang.php?tab=dropout&vm_planogram_id=' + vmId;
}

function openRefillSlotModal(vmId, slotNum, slotCode, prodId, prodName, curStock) {
    document.getElementById('refill_vm_id').value = vmId;
    document.getElementById('refill_slot_number').value = slotNum;
    document.getElementById('refillSlotCode').innerText = slotCode;
    document.getElementById('refill_cur_stock').value = curStock + ' botol';
    const prodSel = document.getElementById('refill_prod_id');
    if (prodId > 0) prodSel.value = prodId;
    openModal('modal-refill-slot-vm');
}

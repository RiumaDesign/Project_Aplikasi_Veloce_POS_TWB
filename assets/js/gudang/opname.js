/**
 * Portal Gudang. Tab Stock opname: selisih langsung per gudang.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

// 10. Tab 8: Stock Opname Live Variance (Dual-Track: Reguler & QRIS)
function calculateOpnameRowDual(input) {
    const row = input.closest('tr');
    const sysCash = parseInt(row.querySelector('.sys-qty-cash')?.value || '0');
    const physCashInput = row.querySelector('.phys-qty-cash');
    const physCash = parseInt(physCashInput?.value || '0');
    const diffCash = physCash - sysCash;

    const sysQris = parseInt(row.querySelector('.sys-qty-qris')?.value || '0');
    const physQrisInput = row.querySelector('.phys-qty-qris');
    const physQris = parseInt(physQrisInput?.value || '0');
    const diffQris = physQris - sysQris;

    const totalDiff = diffCash + diffQris;

    // Badge Reguler
    const badgeCash = row.querySelector('.badge-diff-cash');
    if (badgeCash) {
        if (diffCash === 0) {
            badgeCash.className = 'badge badge-green badge-diff-cash';
            badgeCash.innerText = '0';
        } else if (diffCash < 0) {
            badgeCash.className = 'badge badge-red badge-diff-cash';
            badgeCash.innerText = diffCash;
        } else {
            badgeCash.className = 'badge badge-blue badge-diff-cash';
            badgeCash.innerText = '+' + diffCash;
        }
    }

    // Badge QRIS
    const badgeQris = row.querySelector('.badge-diff-qris');
    if (badgeQris) {
        if (diffQris === 0) {
            badgeQris.className = 'badge badge-green badge-diff-qris';
            badgeQris.innerText = '0';
        } else if (diffQris < 0) {
            badgeQris.className = 'badge badge-red badge-diff-qris';
            badgeQris.innerText = diffQris;
        } else {
            badgeQris.className = 'badge badge-blue badge-diff-qris';
            badgeQris.innerText = '+' + diffQris;
        }
    }

    // Total Selisih Badge
    const badgeTotal = row.querySelector('.badge-diff-total');
    if (badgeTotal) {
        if (totalDiff === 0) {
            badgeTotal.className = 'badge badge-green badge-diff-total';
            badgeTotal.innerText = '0 (Klop)';
        } else if (totalDiff < 0) {
            badgeTotal.className = 'badge badge-red badge-diff-total';
            badgeTotal.innerText = totalDiff + ' (Minus)';
        } else {
            badgeTotal.className = 'badge badge-blue badge-diff-total';
            badgeTotal.innerText = '+' + totalDiff + ' (Surplus)';
        }
    }

    updateOpnameSummaryBadgeDual();
}

function calculateOpnameRow(input) {
    calculateOpnameRowDual(input);
}

function updateOpnameSummaryBadgeDual() {
    const rows = document.querySelectorAll('.opname-row');
    let selisihCount = 0;
    rows.forEach(r => {
        const badgeCash = r.querySelector('.badge-diff-cash');
        const badgeQris = r.querySelector('.badge-diff-qris');
        const isCashDiff = badgeCash && badgeCash.innerText.trim() !== '0';
        const isQrisDiff = badgeQris && badgeQris.innerText.trim() !== '0';
        if (isCashDiff || isQrisDiff) {
            selisihCount++;
        }
    });

    const sumBadge = document.getElementById('badgeOpnameLiveVariance');
    if (sumBadge) {
        if (selisihCount === 0) {
            sumBadge.className = 'badge badge-green';
            sumBadge.innerText = 'Semua Item Klop (0 Selisih)';
        } else {
            sumBadge.className = 'badge badge-yellow';
            sumBadge.innerText = `${selisihCount} SKU Berselisih`;
        }
    }
}

function copySystemToPhysical() {
    const rows = document.querySelectorAll('.opname-row');
    rows.forEach(r => {
        const sysCash = r.querySelector('.sys-qty-cash');
        const physCash = r.querySelector('.phys-qty-cash');
        if (sysCash && physCash && !physCash.disabled && !physCash.readOnly) {
            physCash.value = sysCash.value;
        }

        const sysQris = r.querySelector('.sys-qty-qris');
        const physQris = r.querySelector('.phys-qty-qris');
        if (sysQris && physQris && !physQris.disabled && !physQris.readOnly) {
            physQris.value = sysQris.value;
        }

        calculateOpnameRowDual(physCash || physQris);
    });
}

function validateOpnameForm(e) {
    if (e) e.preventDefault();
    const form = document.getElementById('opnameForm');
    customConfirm('Apakah Anda yakin ingin menyelesaikan Stock Opname ini? Selisih stok fisik akan langsung mengoreksi sistem.', { title: 'Selesaikan Stock Opname', type: 'warning', okText: 'Ya, Selesaikan' }).then(function(ok) {
        if (ok) { form.removeAttribute('data-confirm'); form.submit(); }
    });
    return false;
}

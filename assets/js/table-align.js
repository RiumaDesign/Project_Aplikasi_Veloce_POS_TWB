/**
 * Perataan judul kolom tabel = perataan isi kolomnya.
 * Banyak tabel meratakan angka ke kanan (atau status ke tengah) di sel isi, tetapi judul kolomnya tetap rata kiri,
 * sehingga judul dan isi tidak sejajar. Skrip ini membaca perataan sel isi (beberapa baris pertama) per kolom
 * dan menerapkannya ke judul kolom yang sama. Dipakai bersama oleh portal Admin, Gudang, dan Kasir.
 * Tabel yang berubah setelah halaman dimuat (live/AJAX) ikut diperbarui lewat MutationObserver.
 */
(function () {
    'use strict';

    const SAMPLE_ROWS = 6;

    function normAlign(el) {
        const a = window.getComputedStyle(el).textAlign;
        if (a === 'right' || a === 'end' || a === '-webkit-right') return 'right';
        if (a === 'center' || a === '-webkit-center') return 'center';
        return 'left';
    }

    // Peta kolom -> sel untuk satu baris, memperhitungkan colspan
    function cellsByColumn(row) {
        const map = [];
        let col = 0;
        for (const cell of row.cells) {
            const span = Math.max(1, cell.colSpan || 1);
            if (span === 1) map[col] = cell;
            col += span;
        }
        return map;
    }

    function alignTable(table) {
        if (!table.tHead || table.dataset.alignHeaders === 'off') return;
        const bodyRows = [];
        for (const tb of table.tBodies) {
            for (const r of tb.rows) {
                if (r.cells.length === 1 && r.cells[0].colSpan > 1) continue; // baris kosong / pesan
                bodyRows.push(r);
                if (bodyRows.length >= SAMPLE_ROWS) break;
            }
            if (bodyRows.length >= SAMPLE_ROWS) break;
        }
        if (!bodyRows.length) return;

        // Perataan per kolom hanya bila semua sel contoh sepakat
        const colAlign = [];
        bodyRows.forEach((r, ri) => {
            cellsByColumn(r).forEach((cell, ci) => {
                if (!cell) return;
                const a = normAlign(cell);
                if (ri === 0 || colAlign[ci] === undefined) colAlign[ci] = a;
                else if (colAlign[ci] !== a) colAlign[ci] = null;
            });
        });

        for (const hr of table.tHead.rows) {
            cellsByColumn(hr).forEach((th, ci) => {
                if (!th) return;
                const a = colAlign[ci];
                if (!a) return;
                if (th.dataset.alignAuto === undefined && th.style.textAlign === '' && normAlign(th) === a) return;
                th.style.textAlign = a;
                th.dataset.alignAuto = a;
            });
        }
    }

    function alignAll(root) {
        (root || document).querySelectorAll('table').forEach(t => {
            try { alignTable(t); } catch (e) { /* abaikan tabel bermasalah */ }
        });
    }
    window.alignTableHeaders = alignAll;

    let pending = false;
    function schedule() {
        if (pending) return;
        pending = true;
        requestAnimationFrame(() => { pending = false; alignAll(document); });
    }

    function start() {
        alignAll(document);
        if (window.MutationObserver) {
            new MutationObserver(muts => {
                for (const m of muts) {
                    const t = m.target;
                    if (t.nodeType === 1 && (t.closest && t.closest('table') || (t.querySelector && t.querySelector('table')))) { schedule(); return; }
                    for (const n of m.addedNodes) {
                        if (n.nodeType === 1 && (n.tagName === 'TABLE' || n.tagName === 'TR' || (n.querySelector && n.querySelector('table')))) { schedule(); return; }
                    }
                }
            }).observe(document.body, { childList: true, subtree: true });
        }
        // Tabel di panel yang semula tersembunyi (tab/modal) tetap terbaca karena perataan dihitung dari CSS, bukan ukuran.
        window.addEventListener('load', schedule);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();

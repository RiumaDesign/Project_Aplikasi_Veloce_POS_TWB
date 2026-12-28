/**
 * Tampilan kartu di HP untuk tabel lebar (table.m-cards). Dipakai bersama portal Admin, Gudang, dan Kasir.
 * Di layar ≤640px CSS (admin.css / gudang.css / cashier.css) mengubah tiap baris menjadi kartu: satu sel judul,
 * sel lain "nama kolom : nilai". Skrip ini hanya menandai sel:
 *   data-label = judul kolomnya (colspan/rowspan dan judul dua tingkat diperhitungkan, mis. "Gudang Reguler · Fisik"),
 *   .m-title   = kolom judul kartu (atribut tabel data-m-title, hitungan dari 1, default 1),
 *   .m-hide    = kolom yang tidak ditampilkan di kartu (data-m-hide, dipisah koma),
 *   .m-actions = kolom berjudul "Aksi" yang berisi tombol (tombol dijajarkan di bawah kartu),
 *   .m-full    = sel yang membentang selebar tabel (pesan kosong).
 * Baris dan tabel yang ditambahkan belakangan (pembaruan live, "Muat lebih banyak", isi pop-up yang dimuat ulang)
 * ikut ditandai lewat MutationObserver.
 * Isi sel tidak diubah, jadi ekspor PDF/CSV, pencarian, dan klik baris tetap sama.
 */
(function () {
    'use strict';

    // Judul per kolom dari semua baris thead (rowspan dan colspan diperhitungkan)
    function headerLabels(table) {
        const grid = [];
        const rows = Array.from(table.tHead.rows);
        rows.forEach((row, r) => {
            grid[r] = grid[r] || [];
            let c = 0;
            for (const th of row.cells) {
                while (grid[r][c] !== undefined) c++;
                const cs = Math.max(1, th.colSpan || 1), rs = Math.max(1, th.rowSpan || 1);
                const text = th.textContent.replace(/\s+/g, ' ').trim();
                for (let i = 0; i < rs; i++) {
                    grid[r + i] = grid[r + i] || [];
                    for (let j = 0; j < cs; j++) grid[r + i][c + j] = text;
                }
                c += cs;
            }
        });
        const width = Math.max.apply(null, grid.map(g => g.length));
        const labels = [];
        for (let c = 0; c < width; c++) {
            const parts = [];
            grid.forEach(g => { const t = g[c]; if (t && parts[parts.length - 1] !== t) parts.push(t); });
            labels[c] = parts.join(' · ');
        }
        return labels;
    }

    function labelTable(table) {
        if (!table.tHead || !table.tHead.rows.length) return;
        const heads = headerLabels(table);
        const total = heads.length;
        const titleCol = parseInt(table.dataset.mTitle || '1', 10) - 1;
        const hide = (table.dataset.mHide || '').split(',').map(x => parseInt(x, 10) - 1).filter(x => x >= 0);
        const sections = Array.from(table.tBodies);
        if (table.tFoot) sections.push(table.tFoot);
        sections.forEach(sec => {
            for (const row of sec.rows) {
                let col = 0;
                for (const cell of row.cells) {
                    const span = Math.max(1, cell.colSpan || 1);
                    if (span >= total) {
                        cell.classList.add('m-full');
                    } else if (col <= titleCol && titleCol < col + span) {
                        cell.classList.add('m-title');
                    } else if (span === 1 && hide.includes(col)) {
                        cell.classList.add('m-hide');
                    } else {
                        const label = heads[col] || '';
                        if (label === 'Aksi' && cell.querySelector('button, a, form')) cell.classList.add('m-actions');
                        if (cell.dataset.label !== label) cell.dataset.label = label;
                    }
                    col += span;
                }
            }
        });
    }

    function watch(table) {
        if (table.dataset.mInit) return;
        table.dataset.mInit = '1';
        labelTable(table);
        let queued = false;
        new MutationObserver(() => {
            if (queued) return;
            queued = true;
            setTimeout(() => { queued = false; labelTable(table); }, 0);
        }).observe(table, { childList: true, subtree: true });
    }

    function init() {
        document.querySelectorAll('table.m-cards').forEach(watch);
        // Tabel yang baru muncul setelah halaman dimuat (mis. isi pop-up yang dimuat ulang) ikut ditandai
        let queued = false;
        new MutationObserver(() => {
            if (queued) return;
            queued = true;
            setTimeout(() => { queued = false; document.querySelectorAll('table.m-cards:not([data-m-init])').forEach(watch); }, 0);
        }).observe(document.body, { childList: true, subtree: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

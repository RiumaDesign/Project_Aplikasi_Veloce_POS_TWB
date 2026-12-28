/**
 * Portal Admin. Pop-up rincian bersama (#modal-adm-doc), desainnya sama dengan rincian struk.
 * Elemen apa pun dengan atribut data-adm-doc (JSON) bisa diklik untuk membukanya:
 *   { title, meta: [[label, nilai]], blocks: [[label, teks, 'pre'?]] }
 * Atribut dibuat di server lewat adm_doc_attr() (app/Helpers/format.php).
 */
(function () {
    'use strict';
    var modal = document.getElementById('modal-adm-doc');
    if (!modal) return;
    var body = document.getElementById('modal-adm-doc-body');
    var title = document.getElementById('modal-adm-doc-title');
    var closeBtn = document.getElementById('modal-adm-doc-close');
    var lastFocus = null;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    function close() {
        modal.classList.remove('open');
        if (lastFocus && document.contains(lastFocus)) lastFocus.focus();
    }

    function show(doc, opener) {
        lastFocus = opener || document.activeElement;
        title.textContent = doc.title || 'Rincian';
        body.textContent = '';
        var meta = el('dl', 'lap-struk-meta');
        (doc.meta || []).forEach(function (p) {
            var w = el('div');
            w.appendChild(el('dt', '', p[0]));
            w.appendChild(el('dd', '', p[1] === null || p[1] === undefined || p[1] === '' ? '-' : String(p[1])));
            meta.appendChild(w);
        });
        body.appendChild(meta);
        (doc.blocks || []).forEach(function (b) {
            if (b[1] === null || b[1] === undefined || b[1] === '') return;
            var sec = el('div', 'adm-doc-block');
            sec.appendChild(el('div', 'adm-doc-block-label', b[0]));
            sec.appendChild(el(b[2] === 'pre' ? 'pre' : 'p', 'adm-doc-block-text', String(b[1])));
            body.appendChild(sec);
        });
        modal.classList.add('open');
        closeBtn.focus();
    }

    closeBtn.addEventListener('click', close);
    modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('open')) close(); });

    document.addEventListener('click', function (e) {
        var host = e.target.closest('[data-adm-doc]');
        if (!host || modal.contains(e.target)) return;
        // tautan dan tombol lain di dalam baris tetap bekerja seperti biasa
        var inner = e.target.closest('a, button, input, select, label');
        if (inner && host.contains(inner) && !inner.classList.contains('lap-struk-open')) return;
        var doc;
        try { doc = JSON.parse(host.getAttribute('data-adm-doc')); } catch (err) { return; }
        show(doc, host.querySelector('.lap-struk-open'));
    });

    window.admDoc = { show: show, close: close };
})();

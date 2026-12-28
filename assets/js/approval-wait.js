/**
 * Pemantau persetujuan (approval) untuk Portal Gudang dan Kasir.
 *
 * Menampilkan kartu kecil di pojok kanan bawah selama ada permintaan milik pengguna ini yang menunggu
 * persetujuan admin, dan menanyakan statusnya ke server tiap beberapa detik. Begitu disetujui, server
 * menjalankan aksinya pada permintaan itu juga; hasilnya ditampilkan, lalu halaman dimuat ulang.
 * Konfigurasi dari server: window.APPROVAL_WAIT = { endpoint: 'gudang.php' | 'cashier.php', csrf: '...' }.
 */
(function () {
    'use strict';
    var cfg = window.APPROVAL_WAIT;
    if (!cfg || !cfg.endpoint) return;
    var INTERVAL = 4000;
    var box = null, timer = null, busy = false;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    function ensureBox() {
        if (box) return box;
        box = el('div', 'apw');
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');
        document.body.appendChild(box);
        return box;
    }

    function render(open, done) {
        if (!open.length && !done.length) {
            if (box) { box.remove(); box = null; }
            return;
        }
        var b = ensureBox();
        b.textContent = '';
        done.forEach(function (d) {
            var item = el('div', 'apw-item ' + (d.ok ? 'is-ok' : 'is-bad'));
            item.appendChild(el('div', 'apw-title', d.description));
            item.appendChild(el('div', 'apw-text', d.message));
            b.appendChild(item);
        });
        open.forEach(function (o) {
            var item = el('div', 'apw-item');
            item.appendChild(el('div', 'apw-title', o.description));
            item.appendChild(el('div', 'apw-text', o.status === 'approved'
                ? 'Disetujui, sedang dijalankan...'
                : 'Menunggu persetujuan admin · ' + o.number));
            if (o.status === 'pending') {
                var btn = el('button', 'apw-cancel', 'Batalkan permintaan');
                btn.type = 'button';
                btn.addEventListener('click', function () { cancel(o.id, btn); });
                item.appendChild(btn);
            }
            b.appendChild(item);
        });
    }

    function schedule(ms) {
        clearTimeout(timer);
        timer = setTimeout(poll, ms);
    }

    function poll() {
        if (busy) return;
        busy = true;
        fetch(cfg.endpoint + '?action=approval_poll', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (res) {
                busy = false;
                if (!res) { schedule(INTERVAL * 3); return; }
                var open = res.open || [], done = res.done || [];
                render(open, done);
                if (done.length) {
                    // Beri waktu membaca hasilnya, lalu muat ulang supaya data di halaman ikut berubah
                    setTimeout(function () { window.location.reload(); }, 3500);
                    return;
                }
                if (open.length) schedule(INTERVAL);
            })
            .catch(function () { busy = false; schedule(INTERVAL * 3); });
    }

    function cancel(id, btn) {
        btn.disabled = true;
        var body = new URLSearchParams({ action: 'approval_cancel', id: String(id), csrf_token: cfg.csrf || '' });
        fetch(cfg.endpoint + '?action=approval_cancel', { method: 'POST', body: body, headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function () { poll(); })
            .catch(function () { btn.disabled = false; });
    }

    window.approvalWait = { refresh: function () { schedule(300); } };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', poll); else poll();
})();

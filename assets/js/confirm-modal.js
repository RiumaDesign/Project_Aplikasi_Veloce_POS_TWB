/**
 * VELOCE POS: Custom Confirm Modal
 * Replaces native window.confirm() which is blocked in Chrome embedded contexts.
 * Provides both:
 *   - window.customConfirm(message)  → Promise<boolean>   (async usage in JS)
 *   - window.customPrompt(message, { inputLabel, minLength }) → Promise<string|null> (pengganti prompt())
 *   - data-confirm="..." on forms    → intercepts submit automatically
 */

(function () {
    'use strict';

    // Ikon SVG dialog (path sama dengan config/icons.php: trash, warning, help-circle)
    function gcmSvg(path) {
        return '<svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">' + path + '</svg>';
    }
    const GCM_ICONS = {
        danger:  { color: '#ef4444', svg: gcmSvg('<path d="M5 7H19L18 21H6L5 7ZM3 4H21V6H3V4ZM9 2H15V3H9V2ZM9 9V18H11V9H9ZM13 9V18H15V9H13Z"/>') },
        warning: { color: '#f59e0b', svg: gcmSvg('<path d="M12 2L1 21H23L12 2ZM12 8C12.55 8 13 8.45 13 9V14C13 14.55 12.55 15 12 15C11.45 15 11 14.55 11 14V9C11 8.45 11.45 8 12 8ZM12 17C12.69 17 13.25 17.56 13.25 18.25C13.25 18.94 12.69 19.5 12 19.5C11.31 19.5 10.75 18.94 10.75 18.25C10.75 17.56 11.31 17 12 17Z"/>') },
        info:    { color: '#818cf8', svg: gcmSvg('<path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z"/>') }
    };
    function setGcmIcon(el, kind) {
        const ic = GCM_ICONS[kind] || GCM_ICONS.info;
        el.innerHTML = ic.svg;
        el.style.color = ic.color;
    }

    // ─── Inject modal HTML + CSS once ────────────────────────────────────────
    function injectConfirmModal() {
        if (document.getElementById('globalConfirmModal')) return;

        const style = document.createElement('style');
        style.textContent = `
            #globalConfirmOverlay {
                display: none;
                position: fixed;
                inset: 0;
                z-index: 99999;
                background: rgba(0,0,0,0.55);
                backdrop-filter: blur(4px);
                -webkit-backdrop-filter: blur(4px);
                align-items: center;
                justify-content: center;
            }
            #globalConfirmOverlay.active {
                display: flex;
            }
            #globalConfirmModal {
                background: #1e293b;
                border: 1px solid rgba(255,255,255,0.12);
                border-radius: 16px;
                padding: 28px 32px 24px;
                max-width: 440px;
                width: calc(100vw - 40px);
                box-shadow: 0 25px 60px rgba(0,0,0,0.6);
                animation: confirmSlideIn 0.2s ease;
                font-family: 'Inter', 'Outfit', system-ui, sans-serif;
            }
            @keyframes confirmSlideIn {
                from { transform: scale(0.92) translateY(-12px); opacity: 0; }
                to   { transform: scale(1) translateY(0);        opacity: 1; }
            }
            #globalConfirmModal .gcm-icon {
                width: 48px;
                height: 48px;
                border-radius: 50%;
                background: rgba(239,68,68,0.15);
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 16px;
                font-size: 22px;
            }
            #globalConfirmModal .gcm-title {
                font-size: 16px;
                font-weight: 700;
                color: #f1f5f9;
                text-align: center;
                margin-bottom: 10px;
            }
            #globalConfirmModal .gcm-message {
                font-size: 14px;
                color: #94a3b8;
                text-align: center;
                line-height: 1.6;
                margin-bottom: 24px;
            }
            #globalConfirmModal .gcm-actions {
                display: flex;
                gap: 12px;
            }
            #globalConfirmModal .gcm-btn {
                flex: 1;
                padding: 10px 16px;
                border-radius: 10px;
                border: none;
                font-size: 14px;
                font-weight: 600;
                cursor: pointer;
                transition: all 0.18s ease;
            }
            #globalConfirmModal .gcm-btn:focus-visible {
                outline: 3px solid #93c5fd;
                outline-offset: 2px;
            }
            #globalConfirmModal .gcm-btn-cancel {
                background: rgba(255,255,255,0.07);
                color: #94a3b8;
                border: 1px solid rgba(255,255,255,0.12);
            }
            #globalConfirmModal .gcm-btn-cancel:hover {
                background: rgba(255,255,255,0.12);
                color: #f1f5f9;
            }
            #globalConfirmModal .gcm-btn-ok {
                background: #ef4444;
                color: #fff;
            }
            #globalConfirmModal .gcm-btn-ok:hover {
                background: #dc2626;
                transform: translateY(-1px);
                box-shadow: 0 4px 14px rgba(239,68,68,0.4);
            }
            /* Light-mode adaptation */
            body.light-mode #globalConfirmModal {
                background: #fff;
                border-color: rgba(0,0,0,0.12);
            }
            body.light-mode #globalConfirmModal .gcm-title { color: #1e293b; }
            body.light-mode #globalConfirmModal .gcm-message { color: #64748b; }

            /* Isian teks (customPrompt), mis. alasan void */
            #globalConfirmModal .gcm-field {
                margin: -8px 0 20px;
                text-align: left;
            }
            #globalConfirmModal .gcm-field[hidden] { display: none; }
            #globalConfirmModal .gcm-field label {
                display: block;
                font-size: 13px;
                font-weight: 600;
                color: #f1f5f9;
                margin-bottom: 6px;
            }
            #globalConfirmModal .gcm-field textarea {
                width: 100%;
                box-sizing: border-box;
                min-height: 84px;
                resize: vertical;
                padding: 10px 12px;
                border-radius: 10px;
                border: 1px solid rgba(255,255,255,0.2);
                background: #0f172a;
                color: #f1f5f9;
                font: inherit;
                font-size: 14px;
                line-height: 1.5;
            }
            #globalConfirmModal .gcm-field textarea:focus-visible {
                outline: 3px solid #93c5fd;
                outline-offset: 1px;
            }
            #globalConfirmModal .gcm-field textarea[aria-invalid="true"] {
                border-color: #fca5a5;
            }
            #globalConfirmModal .gcm-hint {
                font-size: 12px;
                color: #94a3b8;
                margin-top: 6px;
            }
            #globalConfirmModal .gcm-error {
                font-size: 12.5px;
                font-weight: 600;
                color: #fca5a5;
                margin-top: 6px;
            }
            #globalConfirmModal .gcm-error[hidden] { display: none; }
            body.light-mode #globalConfirmModal .gcm-field label { color: #1e293b; }
            body.light-mode #globalConfirmModal .gcm-field textarea { background: #fff; color: #0f172a; border-color: #cbd5e1; }
            body.light-mode #globalConfirmModal .gcm-hint { color: #64748b; }
            body.light-mode #globalConfirmModal .gcm-error { color: #b91c1c; }
        `;
        document.head.appendChild(style);

        const overlay = document.createElement('div');
        overlay.id = 'globalConfirmOverlay';
        overlay.innerHTML = `
            <div id="globalConfirmModal" role="alertdialog" aria-modal="true" aria-labelledby="gcmTitle" aria-describedby="gcmMessage">
                <div class="gcm-icon" aria-hidden="true" style="color:${GCM_ICONS.warning.color};">${GCM_ICONS.warning.svg}</div>
                <div class="gcm-title" id="gcmTitle">Konfirmasi</div>
                <div class="gcm-message" id="gcmMessage"></div>
                <div class="gcm-field" id="gcmField" hidden>
                    <label for="gcmInput" id="gcmInputLabel">Alasan</label>
                    <textarea id="gcmInput" rows="3" aria-describedby="gcmHint gcmError"></textarea>
                    <div class="gcm-hint" id="gcmHint"></div>
                    <div class="gcm-error" id="gcmError" role="alert" hidden></div>
                </div>
                <div class="gcm-actions">
                    <button type="button" class="gcm-btn gcm-btn-cancel" id="gcmBtnCancel">Batal</button>
                    <button type="button" class="gcm-btn gcm-btn-ok" id="gcmBtnOk">Ya, Lanjutkan</button>
                </div>
            </div>`;
        document.body.appendChild(overlay);
    }

    // ─── Core promise-based dialog ────────────────────────────────────────────
    // withInput = false: resolve(true|false)            (customConfirm)
    // withInput = true : resolve(teks yang diisi | null) (customPrompt)
    function openDialog(message, options, withInput) {
        options = options || {};
        return new Promise(function (resolve) {
            injectConfirmModal();

            const overlay  = document.getElementById('globalConfirmOverlay');
            const msgEl    = document.getElementById('gcmMessage');
            const titleEl  = document.getElementById('gcmTitle');
            const btnOk    = document.getElementById('gcmBtnOk');
            const btnCancel= document.getElementById('gcmBtnCancel');
            const modal    = document.getElementById('globalConfirmModal');
            const field    = document.getElementById('gcmField');
            const input    = document.getElementById('gcmInput');
            const labelEl  = document.getElementById('gcmInputLabel');
            const hintEl   = document.getElementById('gcmHint');
            const errorEl  = document.getElementById('gcmError');
            const minLength = withInput ? Math.max(0, parseInt(options.minLength, 10) || 0) : 0;

            // Dialog dengan isian bukan sekadar peringatan: role dialog biasa.
            modal.setAttribute('role', withInput ? 'dialog' : 'alertdialog');
            field.hidden = !withInput;
            input.value = '';
            input.removeAttribute('aria-invalid');
            errorEl.hidden = true;
            errorEl.textContent = '';
            if (withInput) {
                labelEl.textContent = options.inputLabel || 'Keterangan';
                input.placeholder   = options.placeholder || '';
                input.maxLength     = parseInt(options.maxLength, 10) || 500;
                hintEl.textContent  = options.hint || (minLength > 0 ? 'Minimal ' + minLength + ' karakter.' : '');
                input.required      = minLength > 0;
            }

            // Set content
            msgEl.textContent  = message;
            titleEl.textContent = options.title || 'Konfirmasi Aksi';
            btnOk.textContent   = options.okText || 'Ya, Lanjutkan';
            btnCancel.textContent = options.cancelText || 'Batal';

            // Danger vs info styling
            const icon = modal.querySelector('.gcm-icon');
            // Warna tombol OK dipilih agar teks putih tetap kontras (>= 4.5:1)
            if (options.type === 'danger') {
                setGcmIcon(icon, 'danger');
                btnOk.style.background = '#b91c1c';
            } else if (options.type === 'warning') {
                setGcmIcon(icon, 'warning');
                btnOk.style.background = '#b45309';
            } else {
                setGcmIcon(icon, 'info');
                btnOk.style.background = '#4f46e5';
            }

            const previousFocus = document.activeElement;
            overlay.classList.add('active');
            if (withInput) {
                input.focus();
            } else {
                btnOk.focus();
            }

            let settled = false;

            // Satu jalur penutupan untuk semua cara (klik OK/Batal, Escape, Enter, klik luar):
            // listener keydown dan onclick selalu dilepas di sini agar tidak menumpuk.
            function close(result) {
                if (settled) return;
                settled = true;
                overlay.classList.remove('active');
                document.removeEventListener('keydown', onKey, true);
                btnOk.onclick = null;
                btnCancel.onclick = null;
                overlay.onclick = null;
                if (previousFocus && typeof previousFocus.focus === 'function' && document.body.contains(previousFocus)) {
                    previousFocus.focus();
                }
                resolve(result);
            }

            // OK: untuk dialog berisian, isian divalidasi dulu; dialog tetap terbuka bila belum valid.
            function submit() {
                if (!withInput) {
                    close(true);
                    return;
                }
                const value = input.value.trim();
                if (value.length < minLength) {
                    errorEl.textContent = value.length === 0
                        ? (options.inputLabel || 'Keterangan') + ' wajib diisi.'
                        : (options.inputLabel || 'Keterangan') + ' minimal ' + minLength + ' karakter (sekarang ' + value.length + ').';
                    errorEl.hidden = false;
                    input.setAttribute('aria-invalid', 'true');
                    input.focus();
                    return;
                }
                close(value);
            }

            const cancelResult = withInput ? null : false;
            btnOk.onclick = submit;
            btnCancel.onclick = function () { close(cancelResult); };

            function onKey(e) {
                if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    close(cancelResult);
                    return;
                }
                if (e.key === 'Enter') {
                    const active = document.activeElement;
                    // Di textarea, Enter membuat baris baru; Ctrl/Cmd+Enter mengirim.
                    if (withInput && active === input) {
                        if (e.ctrlKey || e.metaKey) {
                            e.preventDefault();
                            e.stopPropagation();
                            submit();
                        }
                        return;
                    }
                    // Enter hanya berarti OK bila fokus ada di tombol OK atau tidak di tombol mana pun.
                    // Bila fokus di "Batal", biarkan Enter mengklik "Batal" seperti biasa.
                    const onButton = active && active.tagName === 'BUTTON';
                    if (!onButton || active === btnOk) {
                        e.preventDefault();
                        e.stopPropagation();
                        submit();
                    }
                    return;
                }
                if (e.key === 'Tab') {
                    // Jaga fokus tetap di dalam dialog (isian bila ada, lalu Batal dan OK)
                    const order = withInput ? [input, btnCancel, btnOk] : [btnCancel, btnOk];
                    const idx = order.indexOf(document.activeElement);
                    e.preventDefault();
                    if (idx === -1) {
                        order[0].focus();
                    } else {
                        const next = (idx + (e.shiftKey ? -1 : 1) + order.length) % order.length;
                        order[next].focus();
                    }
                }
            }
            document.addEventListener('keydown', onKey, true);

            // Click outside
            overlay.onclick = function(e) {
                if (e.target === overlay) close(cancelResult);
            };
        });
    }

    window.customConfirm = function (message, options) {
        return openDialog(message, options, false);
    };

    /**
     * Dialog konfirmasi dengan isian teks (pengganti prompt()).
     * options: title, okText, cancelText, type, inputLabel, placeholder, hint, minLength, maxLength.
     * Resolve: teks yang sudah di-trim, atau null bila dibatalkan.
     */
    window.customPrompt = function (message, options) {
        return openDialog(message, options, true);
    };

    // ─── Auto-intercept forms with data-confirm attribute ─────────────────────
    // Handles: <form data-confirm="Are you sure?">
    document.addEventListener('submit', function (e) {
        const form = e.target;
        const msg  = form.getAttribute('data-confirm');
        if (!msg) return; // no interception needed

        e.preventDefault();
        e.stopImmediatePropagation();

        const isDelete = msg.toLowerCase().includes('hapus') || msg.toLowerCase().includes('delete');
        const isRestore = msg.toLowerCase().includes('pulihkan') || msg.toLowerCase().includes('restore');

        window.customConfirm(msg, {
            title: isDelete ? 'Hapus Data' : (isRestore ? 'Pulihkan Database' : 'Konfirmasi Aksi'),
            type: isDelete ? 'danger' : (isRestore ? 'warning' : 'info'),
            okText: isDelete ? 'Ya, Hapus' : (isRestore ? 'Ya, Pulihkan' : 'Ya, Lanjutkan')
        }).then(function (confirmed) {
            if (confirmed) {
                // Remove the listener temporarily and submit
                form.removeAttribute('data-confirm');
                form.submit();
            }
        });
    }, true); // use capture to run before other submit handlers

})();

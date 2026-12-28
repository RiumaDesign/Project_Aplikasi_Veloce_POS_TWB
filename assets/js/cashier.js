/**
 * VELOCE POS: CASHIER & SALES REGISTER ENGINE
 * PT Taman Wisata Borobudur
 * Kasir tanpa PPN dan tanpa diskon: total = jumlah (qty x harga produk).
 */

(function () {
    'use strict';

    // State Variables
    let cart = [];
    let activeCategory = 'all';
    let searchQuery = '';
    let currentPaymentMethod = 'tunai';
    let selectedCashReceived = 0;
    let lastFocusedBeforeModal = null;

    const CONFIRM_LABEL_CASH = 'Selesaikan Transaksi & Cetak Struk';
    const CONFIRM_LABEL_QRIS = 'Pembayaran QRIS di EDC sudah berhasil';

    // References to DOM Elements
    const dom = {
        appWrapper: document.getElementById('posAppWrapper'),
        sidebar: document.getElementById('posSidebar'),
        sidebarBackdrop: document.getElementById('sidebarBackdrop'),
        btnToggleSidebar: document.getElementById('btnToggleSidebar'),
        liveClock: document.getElementById('liveClockDisplay'),

        searchInput: document.getElementById('posSearchInput'),
        categoryPills: document.querySelectorAll('.pos-category-pill'),
        productCards: document.querySelectorAll('.pos-product-card'),
        
        // Cart
        cartItemsContainer: document.getElementById('posCartItemsList'),
        cartCountBadge: document.getElementById('posCartCountText'),
        cartTotalPayment: document.getElementById('posCartTotalPayment'),
        productsNoResult: document.getElementById('posProductsNoResult'),
        networkStatus: document.getElementById('posNetworkStatus'),
        btnMethodTunai: document.getElementById('btnMethodTunai'),
        btnMethodQris: document.getElementById('btnMethodQris'),
        btnLanjutPembayaran: document.getElementById('btnLanjutPembayaran'),
        cartSection: document.getElementById('posCartSection'),
        cartBar: document.getElementById('posCartBar'),
        cartBarCount: document.getElementById('posCartBarCount'),
        cartBarTotal: document.getElementById('posCartBarTotal'),
        cartSheetClose: document.getElementById('posCartSheetClose'),
        cartSheetBackdrop: document.getElementById('posCartSheetBackdrop'),

        // Checkout Modal
        checkoutModal: document.getElementById('checkoutModal'),
        checkoutTotalDisplay: document.getElementById('checkoutTotalDisplay'),
        checkoutMethodDisplay: document.getElementById('checkoutMethodDisplay'),
        cashInput: document.getElementById('cashReceivedInput'),
        changeBox: document.getElementById('posChangeBox'),
        changeDisplay: document.getElementById('posChangeDisplay'),
        btnConfirmCheckout: document.getElementById('btnConfirmCheckout'),
        btnDenomsContainer: document.getElementById('denomGrid'),
        qrisFrame: document.getElementById('posQrisFrame'),
        cashFrame: document.getElementById('posCashFrame'),
        
        // Receipt Modal
        receiptModal: document.getElementById('receiptModal'),
        receiptPaper: document.getElementById('receiptPaper'),
        btnPrintReceipt: document.getElementById('btnPrintReceipt'),
        btnNewSale: document.getElementById('btnNewSale'),
        
        // History & Shift Modals
        historyModal: document.getElementById('historyModal'),
        openShiftModal: document.getElementById('openShiftModal'),
        closeShiftModal: document.getElementById('closeShiftModal')
    };

    // Configuration injected from PHP
    const cfg = window.POS_CONFIG || {
        csrfToken: '',
        outletId: 0,
        outletCode: '',
        outletName: '',
        sessionId: 0,
        isShiftOpen: false,
        cashierName: 'Kasir'
    };

    function init() {
        // 1. Sidebar Toggle & Persistence
        let isCollapsedSaved = false;
        try { isCollapsedSaved = localStorage.getItem('pos_sidebar_collapsed') === 'true'; } catch (e) { /* storage diblokir */ }
        if (isCollapsedSaved && window.innerWidth > 1024) {
            dom.appWrapper?.classList.add('sidebar-collapsed');
        }

        if (dom.btnToggleSidebar) {
            dom.btnToggleSidebar.addEventListener('click', toggleSidebar);
        }

        if (dom.sidebarBackdrop) {
            dom.sidebarBackdrop.addEventListener('click', () => {
                dom.appWrapper?.classList.remove('mobile-sidebar-open');
            });
        }

        // 2. Live Indonesian Clock & status jaringan perangkat
        startLiveClock();
        startNetworkStatus();

        // 3. Search Bar
        if (dom.searchInput) {
            dom.searchInput.addEventListener('input', function (e) {
                searchQuery = e.target.value.toLowerCase().trim();
                filterProducts();
            });

            dom.searchInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    // Jika ada satu produk yang cocok, otomatis tambahkan ke keranjang
                    const visibleCards = Array.from(dom.productCards).filter(c => c.style.display !== 'none' && !c.classList.contains('out-of-stock') && c.dataset.restricted !== '1');
                    if (visibleCards.length > 0) {
                        const pid = parseInt(visibleCards[0].dataset.id, 10);
                        if (pid > 0) {
                            addToCart(pid);
                            dom.searchInput.value = '';
                            searchQuery = '';
                            filterProducts();
                        }
                    }
                }
            });
        }

        // 4. Vendor Category Pills
        dom.categoryPills.forEach(pill => {
            pill.addEventListener('click', function () {
                dom.categoryPills.forEach(p => p.classList.remove('active'));
                this.classList.add('active');
                activeCategory = this.dataset.vendor || this.dataset.category || 'all';
                filterProducts();
            });
        });

        // 5. Product Add Buttons
        document.querySelectorAll('.pos-btn-add-product').forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                const card = this.closest('.pos-product-card');
                if (!card) return;
                const pid = parseInt(card.dataset.id, 10);
                if (pid > 0) addToCart(pid);
            });
        });

        // Click card also adds to cart
        dom.productCards.forEach(card => {
            card.addEventListener('click', function () {
                const pid = parseInt(this.dataset.id, 10);
                if (pid > 0) addToCart(pid);
            });
        });

        // Panel keranjang dari bawah (layar <= 1024px)
        if (dom.cartBar) dom.cartBar.addEventListener('click', openCartSheet);
        if (dom.cartSheetClose) dom.cartSheetClose.addEventListener('click', closeCartSheet);
        if (dom.cartSheetBackdrop) dom.cartSheetBackdrop.addEventListener('click', closeCartSheet);
        // Kembali ke layar lebar: panel samping biasa, tutup mode panel bawah
        if (window.matchMedia) {
            const mq = window.matchMedia(SHEET_MEDIA);
            const onChange = () => { if (!mq.matches) closeCartSheet(false); };
            if (mq.addEventListener) mq.addEventListener('change', onChange);
            else if (mq.addListener) mq.addListener(onChange);
        }

        // 6. Payment Method Buttons in Cart
        if (dom.btnMethodTunai) {
            dom.btnMethodTunai.addEventListener('click', () => switchPaymentMethod('tunai'));
        }
        if (dom.btnMethodQris) {
            dom.btnMethodQris.addEventListener('click', () => switchPaymentMethod('qris'));
        }

        // 7. Lanjut Pembayaran Button
        if (dom.btnLanjutPembayaran) {
            dom.btnLanjutPembayaran.addEventListener('click', openPaymentModal);
        }

        // 8. Cash Received Input
        if (dom.cashInput) {
            dom.cashInput.addEventListener('input', function () {
                selectedCashReceived = parseFloat(this.value) || 0;
                calculateChange();
            });
        }

        // 9. Confirm Checkout
        if (dom.btnConfirmCheckout) {
            dom.btnConfirmCheckout.addEventListener('click', submitCheckout);
        }

        // 10. Thermal Receipt Actions
        if (dom.btnPrintReceipt) {
            dom.btnPrintReceipt.addEventListener('click', () => window.print());
        }
        if (dom.btnNewSale) {
            dom.btnNewSale.addEventListener('click', () => {
                closeModal(dom.receiptModal);
                clearCart();
                if (dom.searchInput) dom.searchInput.focus();
            });
        }

        // 11. Keyboard Shortcuts
        document.addEventListener('keydown', function (e) {
            if (e.key === 'F2' || (e.key === '/' && document.activeElement !== dom.searchInput && document.activeElement.tagName !== 'INPUT')) {
                e.preventDefault();
                dom.searchInput?.focus();
            }
            if (e.key === 'F4') {
                e.preventDefault();
                if (cart.length > 0) {
                    customConfirm('Kosongkan keranjang belanja?', { title: 'Reset Keranjang', type: 'warning', okText: 'Ya, Kosongkan' }).then(function(ok) {
                        if (ok) clearCart();
                    });
                }
            }
            if (e.key === 'F8') {
                e.preventDefault();
                switchPaymentMethod('tunai');
                if (cart.length > 0) openPaymentModal();
            }
            if (e.key === 'F9') {
                e.preventDefault();
                if (cart.length > 0) openPaymentModal();
            }
            if (e.key === 'Escape') {
                const openModals = document.querySelectorAll('.pos-modal-backdrop.open');
                openModals.forEach(m => {
                    if (m.dataset.forced === 'true') return;
                    closeModal(m);
                });
                // Panel keranjang ditutup hanya bila tidak ada modal di atasnya (satu Escape = satu lapis)
                if (openModals.length === 0 && isCartSheetOpen()) {
                    closeCartSheet();
                }
            }
        });

        renderCart();

        // Fokus ke field pertama modal yang sudah terbuka saat halaman dimuat (mis. Buka Shift)
        const initiallyOpen = document.querySelector('.pos-modal-backdrop.open');
        if (initiallyOpen) focusFirstField(initiallyOpen);
    }

    /**
     * Toggle Sidebar (Collapse on Desktop / Off-Canvas on Mobile)
     */
    function toggleSidebar() {
        if (!dom.appWrapper) return;
        if (window.innerWidth <= 1024) {
            dom.appWrapper.classList.toggle('mobile-sidebar-open');
        } else {
            dom.appWrapper.classList.toggle('sidebar-collapsed');
            const isCollapsed = dom.appWrapper.classList.contains('sidebar-collapsed');
            try { localStorage.setItem('pos_sidebar_collapsed', isCollapsed ? 'true' : 'false'); } catch (e) { /* storage diblokir */ }
        }
    }

    /**
     * Start Real-Time Indonesian Clock
     */
    function startLiveClock() {
        if (!dom.liveClock) return;
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        function update() {
            const now = new Date();
            const day = now.getDate();
            const month = months[now.getMonth()];
            const year = now.getFullYear();
            const hours = String(now.getHours()).padStart(2, '0');
            const mins = String(now.getMinutes()).padStart(2, '0');
            dom.liveClock.textContent = `${day} ${month} ${year}  ${hours}:${mins}`;
        }

        update();
        setInterval(update, 10000);
    }

    /**
     * Status jaringan perangkat dari navigator.onLine (bukan status server)
     */
    function startNetworkStatus() {
        const el = dom.networkStatus;
        if (!el) return;
        const textEl = el.querySelector('.pos-status-text');

        function update() {
            const online = navigator.onLine;
            el.classList.toggle('offline', !online);
            if (textEl) textEl.textContent = online ? 'Online' : 'Offline';
            el.title = online ? 'Perangkat tersambung ke jaringan' : 'Perangkat tidak tersambung ke jaringan. Transaksi tidak bisa dikirim.';
            el.hidden = false;
        }

        update();
        window.addEventListener('online', update);
        window.addEventListener('offline', update);
    }

    /**
     * Filter Grid Produk
     */
    function filterProducts() {
        let visibleCount = 0;
        dom.productCards.forEach(card => {
            const vendor = (card.dataset.vendor || card.dataset.category || '').toLowerCase();
            const name = (card.dataset.name || '').toLowerCase();
            const id = card.dataset.id || '';

            const matchVendor = (activeCategory === 'all' || vendor === activeCategory.toLowerCase() || vendor.includes(activeCategory.toLowerCase()));
            const matchSearch = (!searchQuery || name.includes(searchQuery) || vendor.includes(searchQuery) || id.includes(searchQuery));

            if (matchVendor && matchSearch) {
                card.style.display = 'flex';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        if (dom.productsNoResult) {
            dom.productsNoResult.hidden = !(dom.productCards.length > 0 && visibleCount === 0);
        }
    }

    /**
     * Tambah Produk ke Keranjang
     */
    function addToCart(productId) {
        const card = document.querySelector(`.pos-product-card[data-id="${productId}"]`);
        if (!card) return;

        if (card.dataset.restricted === '1') {
            showToast(`${card.dataset.name || 'Produk ini'} tidak dijual di outlet ini.`, 'warning');
            return;
        }

        const maxStock = parseInt(card.dataset.stock, 10) || 0;
        if (maxStock <= 0) {
            showToast('Stok produk di outlet ini telah habis!', 'warning');
            return;
        }

        const existing = cart.find(i => i.productId === productId);
        if (existing) {
            if (existing.qty + 1 > maxStock) {
                showToast(`Stok maksimal tercapai (${maxStock} item)!`, 'warning');
                return;
            }
            existing.qty += 1;
        } else {
            const name = card.dataset.name || 'Produk';
            const unit = card.dataset.unit || 'Pcs';
            const image = card.dataset.image || 'assets/img/products/air_mineral.svg';
            // Satu harga untuk Tunai maupun QRIS (sama dengan CashierController::processSale)
            const price = parseFloat(card.dataset.price) || 0;

            cart.push({
                productId: productId,
                name: name,
                unit: unit,
                image: image,
                price: price,
                qty: 1,
                maxStock: maxStock
            });
        }

        renderCart();
    }

    /**
     * Ubah Kuantitas Item
     */
    window.posUpdateQty = function (productId, delta) {
        const item = cart.find(i => i.productId === productId);
        if (!item) return;

        const next = item.qty + delta;
        if (next <= 0) {
            posRemoveItem(productId);
            return;
        }

        if (next > item.maxStock) {
            showToast(`Stok tidak mencukupi (Maksimal ${item.maxStock} item)`, 'warning');
            return;
        }

        item.qty = next;
        renderCart();
    };

    /**
     * Input Manual Kuantitas
     */
    window.posSetQty = function (productId, value) {
        const item = cart.find(i => i.productId === productId);
        if (!item) return;

        let parsed = parseInt(value, 10);
        if (isNaN(parsed) || parsed <= 0) parsed = 1;
        if (parsed > item.maxStock) {
            parsed = item.maxStock;
            showToast(`Disesuaikan ke batas stok maksimal: ${item.maxStock}`, 'warning');
        }

        item.qty = parsed;
        renderCart();
    };

    /**
     * Hapus Item
     */
    window.posRemoveItem = function (productId) {
        cart = cart.filter(i => i.productId !== productId);
        renderCart();
    };

    /**
     * Kosongkan Keranjang
     */
    function clearCart() {
        cart = [];
        renderCart();
    }

    /**
     * Ganti Metode Pembayaran
     */
    function switchPaymentMethod(method) {
        currentPaymentMethod = method;
        if (dom.btnMethodTunai && dom.btnMethodQris) {
            const isTunai = (method === 'tunai');
            dom.btnMethodTunai.classList.toggle('active', isTunai);
            dom.btnMethodQris.classList.toggle('active', !isTunai);
            dom.btnMethodTunai.setAttribute('aria-pressed', isTunai ? 'true' : 'false');
            dom.btnMethodQris.setAttribute('aria-pressed', isTunai ? 'false' : 'true');
        }
        renderCart();
    }

    /**
     * Panel keranjang dari bawah (layar <= 1024px).
     * Di layar lebar keranjang tetap panel samping, fungsi ini tidak berpengaruh.
     */
    const SHEET_MEDIA = '(max-width: 1024px)';
    let cartSheetReturnFocus = null;

    function isSheetMode() {
        return !!(window.matchMedia && window.matchMedia(SHEET_MEDIA).matches);
    }

    function isCartSheetOpen() {
        return !!dom.appWrapper && dom.appWrapper.classList.contains('cart-sheet-open');
    }

    function openCartSheet() {
        if (!dom.appWrapper || !isSheetMode() || cart.length === 0) return;
        cartSheetReturnFocus = document.activeElement;
        dom.appWrapper.classList.add('cart-sheet-open');
        if (dom.cartSheetBackdrop) dom.cartSheetBackdrop.hidden = false;
        if (dom.cartBar) dom.cartBar.setAttribute('aria-expanded', 'true');
        if (dom.cartSheetClose) dom.cartSheetClose.focus();
    }

    function closeCartSheet(restoreFocus = true) {
        if (!dom.appWrapper || !isCartSheetOpen()) return;
        dom.appWrapper.classList.remove('cart-sheet-open');
        if (dom.cartSheetBackdrop) dom.cartSheetBackdrop.hidden = true;
        if (dom.cartBar) dom.cartBar.setAttribute('aria-expanded', 'false');
        if (restoreFocus) {
            const target = (dom.cartBar && !dom.cartBar.hidden) ? dom.cartBar : cartSheetReturnFocus;
            if (target && typeof target.focus === 'function') target.focus();
        }
    }

    /**
     * Bilah ringkasan + badge jumlah di kartu produk, mengikuti isi keranjang
     */
    function syncCartIndicators(totalQty, grandTotal) {
        const hasItems = cart.length > 0;
        if (dom.appWrapper) dom.appWrapper.classList.toggle('cart-has-items', hasItems);
        if (dom.cartBar) {
            dom.cartBar.hidden = !hasItems;
            if (dom.cartBarCount) dom.cartBarCount.textContent = `${totalQty} item`;
            if (dom.cartBarTotal) dom.cartBarTotal.textContent = `Rp${formatNumber(grandTotal)}`;
            dom.cartBar.setAttribute('aria-label', `Lihat keranjang: ${totalQty} item, total Rp${formatNumber(grandTotal)}`);
        }
        if (!hasItems) closeCartSheet(false);

        dom.productCards.forEach(card => {
            const item = cart.find(i => i.productId === parseInt(card.dataset.id, 10));
            let badge = card.querySelector('.pos-card-qty-badge');
            card.classList.toggle('in-cart', !!item);
            if (!item) {
                if (badge) badge.remove();
                return;
            }
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'pos-card-qty-badge';
                card.appendChild(badge);
            }
            badge.innerHTML = `<span aria-hidden="true">×${item.qty}</span><span class="pos-sr-only">${item.qty} di keranjang</span>`;
        });
    }

    /**
     * Render Ulang Keranjang Belanja
     */
    function renderCart() {
        if (!dom.cartItemsContainer) return;

        if (cart.length === 0) {
            syncCartIndicators(0, 0);
            dom.cartItemsContainer.innerHTML = `
                <div style="text-align:center; padding: 24px 10px; color:var(--text-muted);">
                    <div style="opacity:0.3; margin-bottom:8px; line-height:0;"><svg width="32" height="32" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path d="M1 2C0.45 2 0 2.45 0 3C0 3.55 0.45 4 1 4H2.68L4.76 14.4C4.94 15.33 5.76 16 6.71 16H18C18.55 16 19 15.55 19 15C19 14.45 18.55 14 18 14H6.71L6.31 12H19.29C20.19 12 20.97 11.39 21.2 10.52L22.95 3.96C23.13 3.28 22.62 2.6 21.92 2.6H4.2L3.64 0.6C3.52 0.25 3.19 0 2.82 0H1C0.45 0 0 0.45 0 1C0 1.55 0.45 2 1 2ZM6 18C4.9 18 4 18.9 4 20C4 21.1 4.9 22 6 22C7.1 22 8 21.1 8 20C8 18.9 7.1 18 6 18ZM17 18C15.9 18 15 18.9 15 20C15 21.1 15.9 22 17 22C18.1 22 19 21.1 19 20C19 18.9 18.1 18 17 18Z"/></svg></div>
                    <strong style="font-size:13.5px; color:var(--text-secondary); display:block;">Keranjang Kosong</strong>
                    <span style="font-size:12px;">Pilih produk di katalog untuk menambahkan</span>
                </div>
            `;
            if (dom.cartCountBadge) dom.cartCountBadge.textContent = '0 item';
            if (dom.cartTotalPayment) dom.cartTotalPayment.textContent = 'Rp0';
            if (dom.btnLanjutPembayaran) dom.btnLanjutPembayaran.disabled = true;
            return;
        }

        let totalQty = 0;
        let subtotal = 0;
        let html = '';

        cart.forEach(item => {
            const price = item.price;
            const lineTotal = price * item.qty;
            totalQty += item.qty;
            subtotal += lineTotal;

            html += `
                <div class="pos-cart-item-row">
                    <div class="pos-cart-thumb">
                        <img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.name)}">
                    </div>
                    <div class="pos-cart-item-details">
                        <div class="pos-cart-item-name">${escapeHtml(item.name)}</div>
                        <div class="pos-cart-item-sub">Rp${formatNumber(price)} × ${item.qty}</div>
                    </div>
                    <div class="pos-cart-item-right">
                        <div class="pos-cart-item-total">Rp${formatNumber(lineTotal)}</div>
                        <div class="pos-cart-stepper-box">
                            <div class="pos-cart-stepper-inner">
                                <button type="button" class="pos-stepper-btn" onclick="posUpdateQty(${item.productId}, -1)" aria-label="Kurangi jumlah ${escapeHtml(item.name)}">−</button>
                                <input type="text" class="pos-stepper-qty" value="${item.qty}" inputmode="numeric" onchange="posSetQty(${item.productId}, this.value)" aria-label="Jumlah ${escapeHtml(item.name)}">
                                <button type="button" class="pos-stepper-btn" onclick="posUpdateQty(${item.productId}, 1)" aria-label="Tambah jumlah ${escapeHtml(item.name)}">+</button>
                            </div>
                            <button type="button" class="pos-btn-trash" onclick="posRemoveItem(${item.productId})" title="Hapus" aria-label="Hapus ${escapeHtml(item.name)} dari keranjang">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="3 6 5 6 21 6"></polyline>
                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });

        dom.cartItemsContainer.innerHTML = html;

        // Tanpa PPN dan tanpa diskon: total = subtotal (sama dengan perhitungan server)
        const grandTotal = subtotal;

        if (dom.cartCountBadge) dom.cartCountBadge.textContent = `${totalQty} item`;
        if (dom.cartTotalPayment) dom.cartTotalPayment.textContent = `Rp${formatNumber(grandTotal)}`;

        if (dom.btnLanjutPembayaran) dom.btnLanjutPembayaran.disabled = false;
        syncCartIndicators(totalQty, grandTotal);
    }

    /**
     * Hitung Grand Total
     */
    function getGrandTotal() {
        let subtotal = 0;
        cart.forEach(item => {
            subtotal += item.price * item.qty;
        });
        return subtotal;
    }

    /**
     * Buka Modal Pembayaran
     */
    function openPaymentModal() {
        if (cart.length === 0) return;
        // Belum ada shift: pembayaran belum bisa, tampilkan lagi pop-up Buka shift
        if (!cfg.isShiftOpen) {
            showToast('Buka shift dulu sebelum menerima pembayaran.', 'warning');
            openModal(document.getElementById('openShiftModal'));
            return;
        }

        const total = getGrandTotal();
        if (dom.checkoutTotalDisplay) {
            dom.checkoutTotalDisplay.textContent = `Rp${formatNumber(total)}`;
        }
        if (dom.checkoutMethodDisplay) {
            dom.checkoutMethodDisplay.textContent = currentPaymentMethod === 'qris' ? 'Metode: QRIS (mesin EDC)' : 'Metode: Tunai';
        }

        // Tampilkan frame pembayaran sesuai metode
        if (currentPaymentMethod === 'tunai') {
            if (dom.cashFrame) dom.cashFrame.style.display = 'block';
            if (dom.qrisFrame) dom.qrisFrame.style.display = 'none';
            setConfirmLabel(CONFIRM_LABEL_CASH);

            generateFastDenominations(total);
            selectedCashReceived = total;
            if (dom.cashInput) dom.cashInput.value = total;
            calculateChange();
            openModal(dom.checkoutModal);
            if (dom.cashInput) dom.cashInput.select();
        } else {
            // QRIS dibayar di mesin EDC fisik: tidak ada input nominal, cukup konfirmasi
            if (dom.cashFrame) dom.cashFrame.style.display = 'none';
            if (dom.qrisFrame) dom.qrisFrame.style.display = 'block';
            setConfirmLabel(CONFIRM_LABEL_QRIS);
            selectedCashReceived = total;
            if (dom.btnConfirmCheckout) dom.btnConfirmCheckout.disabled = false;
            openModal(dom.checkoutModal);
            if (dom.btnConfirmCheckout) dom.btnConfirmCheckout.focus();
        }
    }

    function setConfirmLabel(label) {
        if (dom.btnConfirmCheckout) dom.btnConfirmCheckout.textContent = label;
    }

    /**
     * Hitung Kembalian Uang Tunai
     */
    function calculateChange() {
        if (currentPaymentMethod !== 'tunai') return;
        const total = getGrandTotal();
        const change = selectedCashReceived - total;

        if (dom.changeDisplay) {
            dom.changeDisplay.textContent = `Rp${formatNumber(Math.abs(change))}`;
        }

        if (change >= 0) {
            if (dom.changeBox) {
                dom.changeBox.style.background = 'var(--status-green-bg)';
                dom.changeBox.style.color = 'var(--status-green-text)';
                dom.changeBox.style.borderColor = 'var(--status-green-border)';
                dom.changeBox.querySelector('.change-title').textContent = 'Kembalian:';
            }
            if (dom.btnConfirmCheckout) dom.btnConfirmCheckout.disabled = false;
        } else {
            if (dom.changeBox) {
                dom.changeBox.style.background = 'var(--status-red-bg)';
                dom.changeBox.style.color = 'var(--status-red-text)';
                dom.changeBox.style.borderColor = 'var(--status-red-border)';
                dom.changeBox.querySelector('.change-title').textContent = 'Kurang Bayar:';
            }
            if (dom.btnConfirmCheckout) dom.btnConfirmCheckout.disabled = true;
        }
    }

    /**
     * Generate Tombol Cepat Pecahan Uang
     */
    function generateFastDenominations(total) {
        if (!dom.btnDenomsContainer) return;

        const denoms = [total];
        const standards = [10000, 20000, 50000, 100000, 200000];

        standards.forEach(d => {
            if (d >= total && !denoms.includes(d)) denoms.push(d);
        });

        const next10k = Math.ceil(total / 10000) * 10000;
        if (next10k > total && !denoms.includes(next10k)) denoms.push(next10k);

        denoms.sort((a, b) => a - b);
        const topDenoms = denoms.slice(0, 6);

        let html = '';
        topDenoms.forEach(val => {
            const isExact = (val === total);
            const label = isExact ? `Uang Pas (Rp${formatNumber(val)})` : `Rp${formatNumber(val)}`;
            html += `<button type="button" class="pos-denom-pill ${isExact ? 'active' : ''}" data-val="${val}">${label}</button>`;
        });

        dom.btnDenomsContainer.innerHTML = html;
        dom.btnDenomsContainer.querySelectorAll('.pos-denom-pill').forEach(btn => {
            btn.addEventListener('click', function () {
                dom.btnDenomsContainer.querySelectorAll('.pos-denom-pill').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                selectedCashReceived = parseFloat(this.dataset.val) || 0;
                if (dom.cashInput) dom.cashInput.value = selectedCashReceived;
                calculateChange();
            });
        });
    }

    /**
     * Submit Checkout ke Server
     */
    function submitCheckout() {
        if (cart.length === 0) return;

        const payload = {
            action: 'checkout_sale',
            csrf_token: cfg.csrfToken,
            outlet_id: cfg.outletId,
            session_id: cfg.sessionId,
            payment_method: currentPaymentMethod,
            cash_received: currentPaymentMethod === 'tunai' ? selectedCashReceived : 0,
            customer_name: 'Pelanggan Umum',
            notes: currentPaymentMethod === 'qris' ? 'Pembayaran QRIS di mesin EDC' : 'Pembayaran Tunai',
            // Harga tidak dikirim: server selalu memakai harga dari database
            items: cart.map(i => ({
                product_id: i.productId,
                qty: i.qty
            }))
        };

        const confirmLabel = currentPaymentMethod === 'qris' ? CONFIRM_LABEL_QRIS : CONFIRM_LABEL_CASH;
        if (dom.btnConfirmCheckout) {
            dom.btnConfirmCheckout.disabled = true;
            dom.btnConfirmCheckout.textContent = 'Memproses...';
        }

        fetch('cashier.php?action=checkout_sale', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload)
        })
        .then(res => {
            if (!res.ok) throw new Error('Server merespons ' + res.status);
            return res.json();
        })
        .then(res => {
            if (dom.btnConfirmCheckout) {
                dom.btnConfirmCheckout.disabled = false;
                dom.btnConfirmCheckout.textContent = confirmLabel;
            }

            if (res.status && res.receipt) {
                closeModal(dom.checkoutModal);
                renderThermalReceipt(res.receipt);
                openModal(dom.receiptModal);

                // Update live stock pada kartu produk
                if (res.receipt.items) {
                    res.receipt.items.forEach(it => {
                        const card = document.querySelector(`.pos-product-card[data-id="${it.product_id}"]`);
                        if (card) {
                            const curr = parseInt(card.dataset.stock, 10) || 0;
                            updateCardStock(card, Math.max(0, curr - it.qty));
                        }
                    });
                }

                // Update omzet di header card jika ada
                const omzetEl = document.getElementById('statOmzetDisplay');
                if (omzetEl && res.receipt.total) {
                    const currOmzet = parseFloat(omzetEl.dataset.val || 0);
                    const newOmzet = currOmzet + parseFloat(res.receipt.total);
                    omzetEl.dataset.val = newOmzet;
                    omzetEl.textContent = 'Rp' + formatNumber(newOmzet);
                }

                // Update total transaksi di header card jika ada
                const trxEl = document.getElementById('statTrxDisplay');
                if (trxEl) {
                    const currTrx = parseInt(trxEl.textContent, 10) || 0;
                    trxEl.textContent = currTrx + 1;
                }

                showToast(res.message || 'Transaksi berhasil!', 'success');
            } else {
                showToast(res.message || 'Gagal memproses transaksi!', 'danger');
            }
        })
        .catch(err => {
            if (dom.btnConfirmCheckout) {
                dom.btnConfirmCheckout.disabled = false;
                dom.btnConfirmCheckout.textContent = confirmLabel;
            }
            showToast('Gagal menghubungi server (' + err.message + '). Cek menu Riwayat Transaksi sebelum mengulang transaksi.', 'danger');
        });
    }

    /**
     * Perbarui stok di kartu produk setelah transaksi.
     * Sama dengan markup server (app/Views/cashier/catalog.php): badge "Stok: N satuan",
     * kelas low bila stok <= min_stock produk di outlet ini, dan stok 0 = out-of-stock dengan tombol nonaktif.
     */
    function updateCardStock(card, stock) {
        card.dataset.stock = stock;
        const minStock = parseInt(card.dataset.minStock, 10) || 0;
        const unit = card.dataset.unit || '';

        const badge = card.querySelector('.pos-card-stock-badge');
        if (badge) {
            badge.textContent = `Stok: ${stock} ${unit}`.trim();
            badge.className = 'pos-card-stock-badge ' + (stock <= minStock ? 'low' : 'ok');
        }

        const isOut = stock <= 0;
        card.classList.toggle('out-of-stock', isOut);
        const addBtn = card.querySelector('.pos-btn-add-product');
        if (addBtn && card.dataset.restricted !== '1') {
            addBtn.disabled = isOut;
            addBtn.textContent = isOut ? 'Stok habis' : '+ Tambah';
        }
    }

    /**
     * Render Kertas Struk Thermal 58mm / 80mm
     */
    function renderThermalReceipt(receipt) {
        if (!dom.receiptPaper) return;

        let itemsHtml = '';
        if (receipt.items && receipt.items.length > 0) {
            receipt.items.forEach(it => {
                itemsHtml += `
                    <div style="margin-bottom: 4px;">
                        <div style="font-weight: bold;">${escapeHtml(it.product_name)}</div>
                        <div style="display:flex; justify-content:space-between; color:#475569;">
                            <span>${it.qty} x ${formatNumber(it.unit_price)}</span>
                            <span>${formatNumber(it.line_total)}</span>
                        </div>
                    </div>
                `;
            });
        }

        const isQris = (receipt.payment_method === 'QRIS');
        const isReprint = !!receipt.is_reprint;

        // Struk cetak ulang tidak menampilkan uang diterima/kembalian karena nilainya tidak disimpan
        let paymentHtml = '';
        if (!isReprint) {
            paymentHtml = `
                <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
                    <span>${isQris ? 'Dibayar QRIS (EDC):' : 'Tunai Diterima:'}</span>
                    <span>Rp${formatNumber(receipt.cash_received || receipt.total)}</span>
                </div>
                ${!isQris ? `
                    <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
                        <span>Kembalian:</span>
                        <span>Rp${formatNumber(receipt.change || 0)}</span>
                    </div>
                ` : ''}
            `;
        }

        dom.receiptPaper.innerHTML = `
            <div style="text-align:center; margin-bottom:10px;">
                <h4 style="margin:0; font-size:14px; font-weight:900;">PT TAMAN WISATA BOROBUDUR</h4>
                <div style="font-weight:bold; font-size:12px; margin-top:2px;">${escapeHtml(receipt.outlet_name)}</div>
                ${isReprint ? '<div style="font-weight:bold; font-size:11px; margin-top:4px;">CETAK ULANG</div>' : ''}
                <div style="font-size:10.5px; color:#475569;">Jl. Badrawati, Kawasan Borobudur, Magelang</div>
            </div>
            
            <div style="border-top:1px dashed #64748b; margin:6px 0;"></div>
            
            <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
                <span>No. struk:</span>
                <span style="font-weight:bold;">${escapeHtml(receipt.invoice_no)}</span>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
                <span>Waktu:</span>
                <span>${escapeHtml(receipt.date_time)}</span>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
                <span>Kasir:</span>
                <span>${escapeHtml(receipt.cashier_name)}</span>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
                <span>Metode:</span>
                <span style="font-weight:bold;">${escapeHtml(receipt.payment_method)}</span>
            </div>
            
            <div style="border-top:1px dashed #64748b; margin:6px 0;"></div>
            
            ${itemsHtml}
            
            <div style="border-top:1px double #000; border-bottom:1px double #000; height:3px; margin:6px 0;"></div>
            
            <div style="display:flex; justify-content:space-between; font-size:14px; font-weight:bold; margin:4px 0;">
                <span>TOTAL:</span>
                <span>Rp${formatNumber(receipt.total)}</span>
            </div>
            ${paymentHtml}

            <div style="border-top:1px dashed #64748b; margin:6px 0;"></div>
            
            <div style="text-align:center; font-size:10px; color:#475569; margin-top:8px;">
                <div>Terima Kasih Atas Kunjungan Anda</div>
                <div style="margin-top:2px;">Pesona Keindahan Warisan Dunia Candi Borobudur</div>
            </div>
        `;
    }

    /**
     * Cetak Ulang Struk (Reprint)
     */
    window.posReprintInvoice = function (invoiceNo) {
        fetch(`cashier.php?action=get_receipt&invoice_no=${encodeURIComponent(invoiceNo)}`)
            .then(res => res.json())
            .then(res => {
                if (res.status && res.receipt) {
                    if (dom.historyModal) closeModal(dom.historyModal);
                    renderThermalReceipt(res.receipt);
                    openModal(dom.receiptModal);
                } else {
                    showToast(res.message || 'Gagal mengambil data struk', 'danger');
                }
            })
            .catch(err => showToast('Kesalahan jaringan: ' + err.message, 'danger'));
    };

    /**
     * Batalkan Transaksi (Void)
     */
    const VOID_REASON_MIN = 5; // sama dengan validasi server di CashierController::voidInvoice

    window.posVoidInvoice = function (invoiceNo) {
        window.customPrompt(
            `Transaksi ${invoiceNo} akan dibatalkan dan stoknya dikembalikan ke outlet. Tindakan ini tercatat di audit log.`,
            {
                title: 'Void Transaksi',
                type: 'danger',
                okText: 'Ya, Void Transaksi',
                cancelText: 'Batal',
                inputLabel: 'Alasan pembatalan',
                placeholder: 'Contoh: pelanggan batal membeli, salah input produk',
                hint: `Wajib diisi untuk audit, minimal ${VOID_REASON_MIN} karakter.`,
                minLength: VOID_REASON_MIN,
                maxLength: 255
            }
        ).then(function (reason) {
            if (reason === null) return;

            const form = new FormData();
            form.append('action', 'void_invoice');
            form.append('csrf_token', cfg.csrfToken);
            form.append('invoice_no', invoiceNo);
            form.append('reason', reason);

            fetch('cashier.php?action=void_invoice', { method: 'POST', body: form })
                .then(res => {
                    if (!res.ok) throw new Error('Server merespons ' + res.status);
                    return res.json();
                })
                .then(res => {
                    if (res.status && res.pending) {
                        // Void menunggu persetujuan: halaman tidak dimuat ulang, pemantau approval yang melanjutkan
                        showToast(res.message, 'info');
                        if (window.approvalWait) window.approvalWait.refresh();
                    } else if (res.status) {
                        showToast(res.message, 'success');
                        setTimeout(() => window.location.reload(), 800);
                    } else {
                        showToast(res.message || 'Gagal membatalkan transaksi', 'danger');
                    }
                })
                .catch(err => showToast('Kesalahan jaringan: ' + err.message, 'danger'));
        });
    };

    // Riwayat Transaksi selalu terbaru: isi modal dirender server saat halaman dimuat, jadi setiap kali dibuka
    // isinya diambil ulang dari halaman yang sama (tanpa endpoint baru). Tombol Struk/Void memakai delegasi klik di bawah.
    window.posRefreshHistory = function () {
        const modal = document.getElementById('historyModal');
        const body = modal && modal.querySelector('.pos-modal-body');
        if (!body) return Promise.resolve();
        body.setAttribute('aria-busy', 'true');
        return fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.text(); })
            .then(html => {
                const fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('#historyModal .pos-modal-body');
                if (fresh) body.innerHTML = fresh.innerHTML;
            })
            .catch(() => { /* tetap tampilkan isi lama bila gagal memuat */ })
            .finally(() => body.removeAttribute('aria-busy'));
    };

    // Tombol Struk/Void di Riwayat Transaksi: nomor invoice dibaca dari data-attribute,
    // bukan disisipkan ke string JavaScript di atribut onclick.
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-invoice-action]');
        if (!btn) return;
        const invoiceNo = btn.getAttribute('data-invoice-no') || '';
        if (!invoiceNo) return;
        if (btn.getAttribute('data-invoice-action') === 'reprint') {
            window.posReprintInvoice(invoiceNo);
        } else if (btn.getAttribute('data-invoice-action') === 'void') {
            window.posVoidInvoice(invoiceNo);
        }
    });

    // Modal Helpers
    function isVisible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function focusFirstField(modal) {
        const fields = Array.from(modal.querySelectorAll('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])')).filter(isVisible);
        if (fields.length > 0) {
            fields[0].focus();
            return;
        }
        const buttons = Array.from(modal.querySelectorAll('.pos-modal-body button:not([disabled]), .pos-modal-footer button:not([disabled]), .pos-modal-body a[href]')).filter(isVisible);
        const target = buttons[0] || modal.querySelector('.pos-modal-close-btn');
        if (target) target.focus();
    }

    function openModal(el) {
        if (!el) return;
        if (el.id === 'historyModal' && window.posRefreshHistory) window.posRefreshHistory();
        if (!document.querySelector('.pos-modal-backdrop.open')) {
            lastFocusedBeforeModal = document.activeElement;
        }
        el.classList.add('open');
        focusFirstField(el);
    }

    function closeModal(el) {
        if (!el) return;
        el.classList.remove('open');
        if (!document.querySelector('.pos-modal-backdrop.open') && lastFocusedBeforeModal && document.body.contains(lastFocusedBeforeModal)) {
            lastFocusedBeforeModal.focus();
            lastFocusedBeforeModal = null;
        }
    }
    window.openModal = openModal;
    window.closeModal = closeModal;

    function formatNumber(num) {
        return (parseFloat(num) || 0).toLocaleString('id-ID');
    }

    function escapeHtml(str) {
        return (str || '').replace(/[&<>"']/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    function showToast(msg, type = 'info') {
        const existing = document.getElementById('posToast');
        if (existing) existing.remove();

        const toast = document.createElement('div');
        toast.id = 'posToast';
        toast.setAttribute('role', type === 'danger' ? 'alert' : 'status');
        toast.style.cssText = `
            position: fixed;
            bottom: 24px;
            right: 16px;
            max-width: calc(100vw - 32px);
            padding: 12px 20px;
            border-radius: 10px;
            font-size: 13.5px;
            font-weight: 700;
            color: #fff;
            z-index: 99999;
            box-shadow: 0 10px 25px rgba(0,0,0,0.3);
            display: flex;
            align-items: center;
            gap: 10px;
            animation: modalPop 0.2s ease;
            background: ${type === 'success' ? '#047857' : type === 'danger' ? '#b91c1c' : type === 'warning' ? '#b45309' : '#1d4ed8'};
        `;
        toast.textContent = msg;
        document.body.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }

    window.showToast = showToast;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

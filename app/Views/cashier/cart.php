<?php
/**
 * Cashier View: Cart & Order Register (Right Column)
 * Included by cashier.php
 */
?>
            <!-- ─── 4. CART & ORDER REGISTER (RIGHT COLUMN) ─── -->
            <!-- Layar lebar: panel samping tetap. Layar <= 1024px: panel dari bawah, dibuka lewat bilah ringkasan #posCartBar -->
            <aside class="pos-cart-section" id="posCartSection" aria-labelledby="posCartTitle">
                <!-- Cart Header -->
                <div class="pos-cart-header">
                    <div class="pos-cart-title-box">
                        <span class="pos-cart-title-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <circle cx="9" cy="21" r="1"></circle>
                                <circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            </svg>
                        </span>
                        <span id="posCartTitle">Keranjang</span>
                    </div>
                    <div class="pos-cart-header-right">
                        <div class="pos-cart-count-text" id="posCartCountText">0 item</div>
                        <button type="button" class="pos-cart-sheet-close" id="posCartSheetClose" aria-label="Tutup keranjang">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <line x1="18" y1="6" x2="6" y2="18"></line>
                                <line x1="6" y1="6" x2="18" y2="18"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Cart Items List (Rendered by cashier.js) -->
                <div class="pos-cart-items-list" id="posCartItemsList"></div>

                <!-- Cart Footer & Checkout Breakdown -->
                <div class="pos-cart-footer">
                    <div class="pos-total-line">
                        <div class="pos-total-label">Total Pembayaran</div>
                        <div class="pos-total-amount" id="posCartTotalPayment">Rp0</div>
                    </div>

                    <!-- Payment Method Selector -->
                    <div class="pos-payment-selector">
                        <div class="pos-payment-label">Metode Pembayaran</div>
                        <div class="pos-payment-buttons">
                            <button type="button" class="pos-method-btn active" id="btnMethodTunai" aria-pressed="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="2" y="6" width="20" height="12" rx="2"></rect>
                                    <circle cx="12" cy="12" r="2"></circle>
                                </svg>
                                <span>Tunai</span>
                            </button>
                            <button type="button" class="pos-method-btn" id="btnMethodQris" aria-pressed="false" title="Pelanggan membayar QRIS di mesin EDC">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="3" width="7" height="7"></rect>
                                    <rect x="14" y="3" width="7" height="7"></rect>
                                    <rect x="14" y="14" width="7" height="7"></rect>
                                    <rect x="3" y="14" width="7" height="7"></rect>
                                </svg>
                                <span>QRIS</span>
                            </button>
                        </div>
                    </div>

                    <!-- Lanjut Pembayaran Action Button -->
                    <button type="button" class="pos-btn-checkout" id="btnLanjutPembayaran" disabled>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                            <line x1="2" y1="10" x2="22" y2="10"></line>
                        </svg>
                        <span>Lanjut Pembayaran</span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </button>
                </div>
            </aside>

            <!-- Bilah ringkasan keranjang (hanya layar <= 1024px, muncul setelah ada produk dipilih) -->
            <div class="pos-cart-sheet-backdrop" id="posCartSheetBackdrop" hidden></div>
            <button type="button" class="pos-cart-bar" id="posCartBar" aria-controls="posCartSection" aria-expanded="false" hidden>
                <span class="pos-cart-bar-count" id="posCartBarCount">0 item</span>
                <span class="pos-cart-bar-total" id="posCartBarTotal">Rp0</span>
                <span class="pos-cart-bar-action">
                    Lihat Keranjang
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <polyline points="18 15 12 9 6 15"></polyline>
                    </svg>
                </span>
            </button>

        </div><!-- .pos-content-split -->
    </div><!-- .pos-main-container -->
</div><!-- .pos-app-wrapper -->
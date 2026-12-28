<?php
/**
 * Cashier View: Product Catalog Section (Stat Cards + Search + Product Grid)
 * Included by cashier.php
 */
?>
            <!-- ─── 3. CATALOG & PRODUCT GRID (CENTER) ─── -->
            <section class="pos-catalog-section">

                <?php if (!empty($flashMsg)): ?>
                    <div class="pos-flash <?= $flashType === 'success' ? 'success' : 'error' ?>" role="<?= $flashType === 'success' ? 'status' : 'alert' ?>"><?= htmlspecialchars($flashMsg) ?></div>
                <?php endif; ?>
                <?php if (!empty($outletNotice)): ?>
                    <div class="pos-flash warning" role="alert"><?= htmlspecialchars($outletNotice) ?></div>
                <?php endif; ?>
                <?php if (!empty($isTerasAdem)): ?>
                    <div class="pos-flash warning" role="note">Aturan khusus <?= htmlspecialchars($currentOutlet['name'] ?? 'Teras Adem') ?>: hanya Aqua 600ml yang dijual. Produk lain ditandai "Tidak dijual di outlet ini".</div>
                <?php endif; ?>

                <!-- Upper 3 KPI Stat Cards -->
                <div class="pos-stat-cards-grid">
                    <!-- Card 1: Total Transaksi -->
                    <div class="pos-stat-card">
                        <div class="pos-stat-icon-wrapper blue">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="9" cy="21" r="1"></circle>
                                <circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            </svg>
                        </div>
                        <div class="pos-stat-content">
                            <div class="pos-stat-label">Total Transaksi</div>
                            <div class="pos-stat-value" id="statTrxDisplay"><?= $totalTrxToday ?></div>
                            <div class="pos-stat-subtext">Hari ini</div>
                        </div>
                    </div>

                    <!-- Card 2: Omzet Hari Ini -->
                    <div class="pos-stat-card">
                        <div class="pos-stat-icon-wrapper green">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                                <line x1="2" y1="10" x2="22" y2="10"></line>
                            </svg>
                        </div>
                        <div class="pos-stat-content">
                            <div class="pos-stat-label">Omzet Hari Ini</div>
                            <div class="pos-stat-value" id="statOmzetDisplay" data-val="<?= $omzetToday ?>">Rp<?= number_format($omzetToday, 0, ',', '.') ?></div>
                            <div class="pos-stat-subtext">Hari ini</div>
                        </div>
                    </div>

                    <!-- Card 3: Stok Menipis -->
                    <button type="button" class="pos-stat-card pos-stat-card-btn" onclick="openModal(document.getElementById('stockOutletModal'))" aria-label="Stok menipis atau habis: <?= $stockAlertCount ?> produk (<?= $lowStockCount ?> menipis, <?= $outOfStockCount ?> habis). Lihat stok outlet">
                        <span class="pos-stat-icon-wrapper purple">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                                <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                                <line x1="12" y1="22.08" x2="12" y2="12"></line>
                            </svg>
                        </span>
                        <span class="pos-stat-content">
                            <span class="pos-stat-label">Stok Menipis / Habis</span>
                            <span class="pos-stat-value"><?= $stockAlertCount ?> Produk</span>
                            <span class="pos-stat-subtext"><?= $lowStockCount ?> menipis · <?= $outOfStockCount ?> habis</span>
                        </span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="color:var(--text-muted); flex-shrink:0;">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </button>
                </div>

                <!-- Sticky Search & Category Filter Section -->
                <div class="pos-catalog-sticky-bar">
                    <!-- Search Bar -->
                    <div class="pos-search-card">
                        <svg class="pos-search-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="search" id="posSearchInput" class="pos-search-input" placeholder="Cari nama produk, vendor, atau ID produk" aria-label="Cari produk" autocomplete="off" <?= $isShiftOpen ? 'autofocus' : '' ?>>
                    </div>

                    <!-- Category Filter Pills per Vendor -->
                    <div class="pos-category-container">
                        <?php foreach ($vendorCategories as $idx => $v): ?>
                            <button type="button" class="pos-category-pill <?= $idx === 0 ? 'active' : '' ?>"
                                    data-vendor="<?= $idx === 0 ? 'all' : htmlspecialchars($v) ?>"
                                    data-category="<?= $idx === 0 ? 'all' : htmlspecialchars($v) ?>">
                                <?= $idx === 0 ? 'Semua Vendor' : htmlspecialchars($v) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Product Cards Grid -->
                <?php if (empty($products)): ?>
                    <div class="pos-empty-state">
                        <strong>Belum ada produk aktif</strong>
                        <span>Produk muncul di sini setelah admin gudang menambahkan produk aktif ke master data.</span>
                    </div>
                <?php endif; ?>
                <div class="pos-empty-state" id="posProductsNoResult" hidden>
                    <strong>Produk tidak ditemukan</strong>
                    <span>Tidak ada produk yang cocok dengan pencarian atau vendor yang dipilih. Ubah kata kunci atau pilih Semua Vendor.</span>
                </div>
                <div class="pos-products-grid" id="posProductsGrid">
                    <?php foreach ($products as $prod):
                        $stock = (int)$prod['stock_outlet'];
                        $isOutOfStock = ($stock <= 0);
                        // Ambang stok menipis = min_stock produk di outlet ini (cashier.js memakai rumus yang sama)
                        $isLowStock   = ($stock <= (int)$prod['min_stock']);
                        $isRestricted = !empty($prod['restricted_in_outlet']);
                        $imgSrc       = !empty($prod['gambar']) ? $prod['gambar'] : 'assets/img/products/air_mineral.svg';
                    ?>
                        <div class="pos-product-card <?= $isOutOfStock ? 'out-of-stock' : '' ?> <?= $isRestricted ? 'restricted' : '' ?>"
                             data-id="<?= (int)$prod['id'] ?>"
                             data-min-stock="<?= (int)$prod['min_stock'] ?>"
                             data-restricted="<?= $isRestricted ? '1' : '0' ?>"
                             data-name="<?= htmlspecialchars($prod['nama']) ?>"
                             data-vendor="<?= htmlspecialchars($prod['vendor'] ?? '') ?>"
                             data-category="<?= htmlspecialchars($prod['vendor'] ?? '') ?>"
                             data-unit="<?= htmlspecialchars($prod['satuan'] ?? 'Botol') ?>"
                             data-image="<?= htmlspecialchars($imgSrc) ?>"
                             data-price="<?= (int)$prod['harga_jual'] ?>"
                             data-stock="<?= $stock ?>">

                            <div class="pos-card-image-box">
                                <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($prod['nama']) ?>">
                            </div>

                            <div class="pos-card-info">
                                <div style="font-size:11px; font-weight:700; color:var(--brand-text); text-transform:uppercase; letter-spacing:0.3px;">
                                    <?= htmlspecialchars($prod['vendor'] ?? 'Distributor') ?>
                                </div>
                                <h3 class="pos-card-title"><?= htmlspecialchars($prod['nama']) ?></h3>
                                <div class="pos-card-price">Rp<?= number_format((int)$prod['harga_jual'], 0, ',', '.') ?></div>
                                <div class="pos-card-stock-badge <?= $isLowStock ? 'low' : 'ok' ?>">
                                    Stok: <?= $stock ?> <?= htmlspecialchars($prod['satuan'] ?? '') ?>
                                </div>
                            </div>

                            <?php if ($isRestricted): ?>
                                <button type="button" class="pos-btn-add-product" disabled>
                                    Tidak dijual di outlet ini
                                </button>
                            <?php else: ?>
                                <button type="button" class="pos-btn-add-product" <?= $isOutOfStock ? 'disabled' : '' ?>>
                                    <?= $isOutOfStock ? 'Stok habis' : '+ Tambah' ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Bottom Information Banner -->
                <div class="pos-bottom-banner">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <div>
                        Stok otomatis diperbarui setelah transaksi selesai. Pastikan produk yang dipilih sesuai dengan stok yang tersedia di outlet.
                    </div>
                </div>

            </section>
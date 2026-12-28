<?php
/**
 * Cashier View: All Modals
 * - Modal Checkout (pembayaran)
 * - Modal Struk Thermal
 * - Modal Ganti Outlet
 * - Modal Buka Shift
 * - Modal Tutup Shift (kondisional)
 * - Modal Riwayat Transaksi
 * - Modal Stok Outlet
 * - Modal Laporan Shift
 * Included by cashier.php
 */
?>

<!-- ════════════ MODAL: PEMBAYARAN & CHECKOUT ════════════ -->
<div class="pos-modal-backdrop" id="checkoutModal">
    <div class="pos-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="checkoutModalTitle">
        <div class="pos-modal-header">
            <h3 class="pos-modal-title" id="checkoutModalTitle">Penyelesaian Transaksi</h3>
            <button type="button" class="pos-modal-close-btn" aria-label="Tutup" onclick="closeModal(document.getElementById('checkoutModal'))">&times;</button>
        </div>

        <div class="pos-modal-body">
            <div style="background:var(--info-bg); border:1px solid var(--info-border); border-radius:var(--radius-lg); padding:16px; text-align:center; margin-bottom:18px;">
                <div style="font-size:12px; font-weight:700; color:var(--info-text); text-transform:uppercase;">Total Tagihan</div>
                <div id="checkoutTotalDisplay" style="font-size:30px; font-weight:900; color:var(--info-text-strong); margin-top:2px;">Rp0</div>
                <div id="checkoutMethodDisplay" style="font-size:12.5px; font-weight:700; color:var(--info-text); margin-top:4px;">Metode: Tunai</div>
            </div>

            <!-- Mode Tunai -->
            <div id="posCashFrame">
                <div class="pos-form-group">
                    <label for="cashReceivedInput">Uang Tunai Diterima (Rp)</label>
                    <input type="number" id="cashReceivedInput" class="pos-form-control" style="font-size:18px; font-weight:800;" min="0" step="1000" placeholder="0" inputmode="numeric">
                </div>
                <div class="pos-form-group">
                    <label style="font-size:11.5px; color:var(--text-muted);">Pilihan Uang Pas &amp; Pecahan Cepat:</label>
                    <div class="pos-fast-denoms" id="denomGrid"></div>
                </div>
                <div id="posChangeBox" aria-live="polite" style="background:var(--status-green-bg); border:1px solid var(--status-green-border); color:var(--status-green-text); border-radius:var(--radius-md); padding:12px 16px; display:flex; justify-content:space-between; align-items:center; margin-top:14px;">
                    <span class="change-title" style="font-size:14px; font-weight:700;">Kembalian:</span>
                    <strong id="posChangeDisplay" style="font-size:22px; font-weight:900;">Rp0</strong>
                </div>
            </div>

            <!-- Mode QRIS: pembayaran dilakukan di mesin EDC fisik -->
            <div id="posQrisFrame" style="display:none;">
                <div style="background:var(--bg-subtle); border:1px solid var(--border-color); border-radius:var(--radius-md); padding:14px 16px; font-size:13.5px; color:var(--text-primary); line-height:1.55;">
                    <strong style="display:block; margin-bottom:4px;">Pembayaran QRIS di mesin EDC</strong>
                    <span style="color:var(--text-secondary);">Minta pelanggan membayar total tagihan dengan QRIS di mesin EDC outlet. Tekan tombol konfirmasi hanya setelah mesin EDC menyatakan pembayaran berhasil.</span>
                </div>
            </div>
        </div>

        <div class="pos-modal-footer">
            <button type="button" class="pos-btn-icon" style="width:auto; padding:10px 16px; font-weight:600;" onclick="closeModal(document.getElementById('checkoutModal'))">Batal</button>
            <button type="button" class="pos-btn-checkout" id="btnConfirmCheckout" style="width:auto; padding:10px 22px;">
                Selesaikan Transaksi &amp; Cetak Struk
            </button>
        </div>
    </div>
</div>

<!-- ════════════ MODAL: STRUK THERMAL ════════════ -->
<div class="pos-modal-backdrop" id="receiptModal">
    <div class="pos-modal-dialog" style="max-width:360px;" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle">
        <div class="pos-modal-header">
            <h3 class="pos-modal-title" id="receiptModalTitle">Struk Pembayaran</h3>
            <button type="button" class="pos-modal-close-btn" aria-label="Tutup" onclick="closeModal(document.getElementById('receiptModal'))">&times;</button>
        </div>
        <div class="pos-modal-body" style="background:var(--bg-muted); padding:14px;">
            <div class="pos-thermal-receipt" id="receiptPaper"></div>
        </div>
        <div class="pos-modal-footer" style="justify-content:space-between;">
            <button type="button" class="pos-btn-icon" id="btnNewSale" style="width:auto; padding:8px 14px; font-weight:700;">
                + Transaksi Baru
            </button>
            <button type="button" class="pos-btn-checkout" id="btnPrintReceipt" style="width:auto; padding:8px 18px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:4px;">
                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                    <rect x="6" y="14" width="12" height="8"></rect>
                </svg>
                Cetak Struk
            </button>
        </div>
    </div>
</div>

<!-- ════════════ MODAL: GANTI OUTLET ════════════ -->
<div class="pos-modal-backdrop" id="switchOutletModal">
    <div class="pos-modal-dialog" style="max-width:540px;" role="dialog" aria-modal="true" aria-labelledby="switchOutletModalTitle">
        <div class="pos-modal-header">
            <div>
                <h3 class="pos-modal-title" id="switchOutletModalTitle">Pilih Titik Penjualan / Outlet Kasir</h3>
                <div style="font-size:12px; color:var(--text-muted); margin-top:2px;">Beralih antar Outlet Fisik dan Vending Machine (VM)</div>
            </div>
            <button type="button" class="pos-modal-close-btn" aria-label="Tutup" onclick="closeModal(document.getElementById('switchOutletModal'))">&times;</button>
        </div>
        <div class="pos-modal-body" style="max-height:65vh; overflow-y:auto; display:flex; flex-direction:column; gap:16px;">
            <?php
            $retailList = array_filter($assignedOutlets, fn($x) => ($x['type'] ?? '') === 'outlet');
            $vmList     = array_filter($assignedOutlets, fn($x) => ($x['type'] ?? '') === 'vm');
            ?>

            <?php if ($isShiftOpen): ?>
                <div class="pos-flash warning" role="note">
                    Shift <?= htmlspecialchars($activeShift['session_code']) ?> masih terbuka di <?= htmlspecialchars($activeShift['outlet_name'] ?? 'outlet ini') ?>. Tutup shift terlebih dahulu untuk pindah outlet.
                </div>
            <?php endif; ?>

            <!-- Kelompok Outlet Fisik -->
            <div>
                <div style="font-size:11.5px; font-weight:800; color:var(--text-secondary); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                    <span>Outlet Ritel Fisik</span>
                    <span style="font-size:11px; color:var(--text-muted); font-weight:600;">(<?= count($retailList) ?> Lokasi)</span>
                </div>
                <div style="display:flex; flex-direction:column; gap:8px;">
                    <?php foreach ($retailList as $o):
                        $isActive = ((int)$o['id'] === $selectedOutletId);
                        $isLocked = $isShiftOpen && !$isActive;
                        $optTag   = $isLocked ? 'span' : 'a';
                    ?>
                        <<?= $optTag ?> <?= $isLocked ? 'class="pos-outlet-option-locked" aria-disabled="true"' : 'href="cashier.php?outlet_id=' . (int)$o['id'] . '"' ?>
                           style="display:flex; align-items:center; justify-content:space-between; padding:12px 14px; border-radius:10px; border:1px solid <?= $isActive ? 'var(--brand-primary)' : 'var(--border-color)' ?>; background:<?= $isActive ? 'var(--info-bg)' : 'var(--bg-card)' ?>; text-decoration:none; transition:all 0.15s ease;">
                            <div>
                                <div style="font-size:13.5px; font-weight:700; color:<?= $isActive ? 'var(--brand-text)' : 'var(--text-primary)' ?>;">
                                    <?= htmlspecialchars($o['name']) ?>
                                </div>
                                <div style="font-size:11.5px; color:var(--text-muted); font-family:var(--font-mono); margin-top:1px;">
                                    <?= htmlspecialchars($o['code']) ?> &middot; Stok Tunai
                                </div>
                            </div>
                            <?php if ($isActive): ?>
                                <span style="padding:3px 10px; border-radius:999px; font-size:11px; font-weight:700; background:var(--brand-fill); color:var(--text-on-brand);">Aktif</span>
                            <?php elseif ($isLocked): ?>
                                <span style="font-size:12px; color:var(--text-muted);">Tutup shift dulu</span>
                            <?php else: ?>
                                <span style="font-size:12px; color:var(--text-muted);">Beralih &rarr;</span>
                            <?php endif; ?>
                        </<?= $optTag ?>>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Kelompok Vending Machine -->
            <div>
                <div style="font-size:11.5px; font-weight:800; color:var(--text-secondary); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                    <span>Vending Machine (VM)</span>
                    <span style="font-size:11px; color:var(--text-muted); font-weight:600;">(<?= count($vmList) ?> Mesin)</span>
                </div>
                <div style="display:grid; grid-template-columns:repeat(2, 1fr); gap:8px;">
                    <?php foreach ($vmList as $o):
                        $isActive = ((int)$o['id'] === $selectedOutletId);
                        $isLocked = $isShiftOpen && !$isActive;
                        $optTag   = $isLocked ? 'span' : 'a';
                    ?>
                        <<?= $optTag ?> <?= $isLocked ? 'class="pos-outlet-option-locked" aria-disabled="true"' : 'href="cashier.php?outlet_id=' . (int)$o['id'] . '"' ?>
                           style="display:flex; align-items:center; justify-content:space-between; padding:10px 12px; border-radius:10px; border:1px solid <?= $isActive ? 'var(--brand-primary)' : 'var(--border-color)' ?>; background:<?= $isActive ? 'var(--info-bg)' : 'var(--bg-card)' ?>; text-decoration:none; transition:all 0.15s ease;">
                            <div>
                                <div style="font-size:13px; font-weight:700; color:<?= $isActive ? 'var(--brand-text)' : 'var(--text-primary)' ?>;">
                                    <?= htmlspecialchars($o['name']) ?>
                                </div>
                                <div style="font-size:11px; color:var(--text-muted); font-family:var(--font-mono);">
                                    <?= htmlspecialchars($o['code']) ?>
                                </div>
                            </div>
                            <?php if ($isActive): ?>
                                <span style="padding:2px 8px; border-radius:999px; font-size:10px; font-weight:700; background:var(--brand-fill); color:var(--text-on-brand);">Aktif</span>
                            <?php elseif (!$isLocked): ?>
                                <span style="font-size:11px; color:var(--text-muted);" aria-hidden="true">&rarr;</span>
                            <?php endif; ?>
                        </<?= $optTag ?>>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ════════════ MODAL: BUKA SHIFT ════════════ -->
<div class="pos-modal-backdrop <?= !$isShiftOpen ? 'open' : '' ?>" id="openShiftModal">
    <div class="pos-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="openShiftModalTitle">
        <div class="pos-modal-header">
            <h3 class="pos-modal-title" id="openShiftModalTitle">Buka shift kasir</h3>
            <button type="button" class="pos-modal-close-btn" aria-label="Tutup" onclick="closeModal(document.getElementById('openShiftModal'))">&times;</button>
        </div>
        <form action="cashier.php?action=open_shift" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <div class="pos-modal-body">
                <div class="pos-form-group">
                    <label for="openShiftOutlet">Titik Penjualan / Lokasi</label>
                    <select name="outlet_id" id="openShiftOutlet" class="pos-form-control" required>
                        <?php foreach ($assignedOutlets as $o): ?>
                            <option value="<?= (int)$o['id'] ?>" <?= (int)$o['id'] === $selectedOutletId ? 'selected' : '' ?>>
                                <?= htmlspecialchars($o['code'] . ' · ' . $o['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pos-form-group">
                    <label for="openShiftCash">Saldo Awal Modal Kas di Laci (Rp)</label>
                    <input type="number" name="opening_cash" id="openShiftCash" class="pos-form-control" value="100000" min="0" step="1000" required>
                </div>
                <div class="pos-form-group">
                    <label for="openShiftQris">Saldo Awal QRIS (Rp)</label>
                    <input type="number" name="opening_qris" id="openShiftQris" class="pos-form-control" value="0" min="0" step="1000" required>
                </div>
                <div class="pos-form-group">
                    <label for="openShiftNotes">Catatan Pembukaan Shift (Opsional)</label>
                    <input type="text" name="notes" id="openShiftNotes" class="pos-form-control" placeholder="Shift 1 Pagi">
                </div>
            </div>
            <div class="pos-modal-footer pos-open-shift-footer">
                <?php if (!$isShiftOpen): ?>
                <!-- Belum ada shift: kasir boleh keluar, atau menutup pop-up ini untuk melihat halaman kasir dulu -->
                <button type="button" class="pos-btn-ghost pos-btn-logout" onclick="customConfirm('Keluar dari sesi POS kasir?',{title:'Konfirmasi Keluar',type:'warning',okText:'Ya, Keluar'}).then(function(ok){if(ok)document.getElementById('posLogoutForm').submit();});">Keluar</button>
                <?php endif; ?>
                <button type="button" class="pos-btn-ghost" onclick="closeModal(document.getElementById('openShiftModal'))">Nanti saja</button>
                <button type="submit" class="pos-btn-checkout" style="width:auto; padding:10px 20px;">Buka shift</button>
            </div>
        </form>
    </div>
</div>

<!-- ════════════ MODAL: TUTUP SHIFT ════════════ -->
<?php if ($isShiftOpen):
    $openCash = (float)$activeShift['opening_cash'];
    $cSales   = (float)$activeShift['total_cash_sales'];
    $openQris = (float)$activeShift['opening_qris'];
    $qSales   = (float)$activeShift['total_qris_sales'];
    // Rumus sama dengan CashierController::closeShift (nilai ekspektasi)
    $expCash  = $openCash + $cSales;
    $expQris  = $openQris + $qSales;
?>
<div class="pos-modal-backdrop" id="closeShiftModal">
    <div class="pos-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="closeShiftModalTitle">
        <div class="pos-modal-header">
            <h3 class="pos-modal-title" id="closeShiftModalTitle">Tutup Shift &amp; Rekonsiliasi Kas</h3>
            <button type="button" class="pos-modal-close-btn" aria-label="Tutup" onclick="closeModal(document.getElementById('closeShiftModal'))">&times;</button>
        </div>
        <form action="cashier.php?action=close_shift" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="session_id" value="<?= (int)$activeShift['id'] ?>">
            <input type="hidden" name="outlet_id" value="<?= $selectedOutletId ?>">

            <div class="pos-modal-body">
                <div style="background:var(--bg-subtle); border:1px solid var(--border-color); border-radius:var(--radius-md); padding:12px; margin-bottom:14px; font-size:13px;">
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                        <span>Modal Awal Kas:</span>
                        <strong>Rp<?= number_format($openCash, 0, ',', '.') ?></strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px; color:var(--status-green-text);">
                        <span>Penjualan Tunai:</span>
                        <strong>+ Rp<?= number_format($cSales, 0, ',', '.') ?></strong>
                    </div>
                    <div style="border-top:1px dashed var(--border-strong); margin:6px 0;"></div>
                    <div style="display:flex; justify-content:space-between; font-weight:800;">
                        <span>Ekspektasi Kas Laci:</span>
                        <span style="color:var(--brand-text);">Rp<?= number_format($expCash, 0, ',', '.') ?></span>
                    </div>
                    <div style="border-top:1px solid var(--border-color); margin:10px 0 6px;"></div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                        <span>Saldo Awal QRIS:</span>
                        <strong>Rp<?= number_format($openQris, 0, ',', '.') ?></strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px; color:var(--info-text-strong);">
                        <span>Penjualan QRIS:</span>
                        <strong>+ Rp<?= number_format($qSales, 0, ',', '.') ?></strong>
                    </div>
                    <div style="border-top:1px dashed var(--border-strong); margin:6px 0;"></div>
                    <div style="display:flex; justify-content:space-between; font-weight:800;">
                        <span>Ekspektasi Settlement QRIS:</span>
                        <span style="color:var(--brand-text);">Rp<?= number_format($expQris, 0, ',', '.') ?></span>
                    </div>
                </div>

                <div class="pos-form-group">
                    <label for="closeShiftCash">Fisik Uang Kas di Laci (Rp)</label>
                    <input type="number" name="closing_cash" id="closeShiftCash" class="pos-form-control" value="<?= $expCash ?>" min="0" step="100" required>
                </div>
                <div class="pos-form-group">
                    <label for="closeShiftQris">Settlement QRIS / EDC (Rp)</label>
                    <input type="number" name="closing_qris" id="closeShiftQris" class="pos-form-control" value="<?= $expQris ?>" min="0" step="100" required>
                </div>
                <div class="pos-form-group">
                    <label for="closeShiftNotes">Catatan Penutupan</label>
                    <input type="text" name="notes" id="closeShiftNotes" class="pos-form-control" placeholder="Opsional (cth: serah terima laci)">
                </div>
            </div>
            <div class="pos-modal-footer">
                <button type="button" class="pos-btn-icon" style="width:auto; padding:8px 14px;" onclick="closeModal(document.getElementById('closeShiftModal'))">Batal</button>
                <button type="submit" class="pos-btn-checkout" style="width:auto; padding:10px 20px; background:#b91c1c;">Tutup Shift Sekarang</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ════════════ MODAL: RIWAYAT TRANSAKSI ════════════ -->
<div class="pos-modal-backdrop" id="historyModal">
    <div class="pos-modal-dialog" style="max-width:680px;" role="dialog" aria-modal="true" aria-labelledby="historyModalTitle">
        <div class="pos-modal-header">
            <h3 class="pos-modal-title" id="historyModalTitle">Riwayat Transaksi · <?= htmlspecialchars($currentOutlet['name'] ?? 'Outlet') ?></h3>
            <button type="button" class="pos-modal-close-btn" aria-label="Tutup" onclick="closeModal(document.getElementById('historyModal'))">&times;</button>
        </div>
        <div class="pos-modal-body">
            <?php if (empty($recentInvoices)): ?>
                <div style="text-align:center; padding:30px; color:var(--text-muted);">Belum ada transaksi penjualan di outlet ini.</div>
            <?php else: ?>
                <div style="font-size:12px; color:var(--text-muted); margin-bottom:8px;">Menampilkan maksimal 30 transaksi terakhir di outlet ini. Tombol Void hanya muncul untuk transaksi dari shift Anda yang sedang terbuka.</div>
                <div class="pos-table-scroll">
                <table class="m-cards" data-m-title="1" style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="border-bottom:2px solid var(--border-color); text-align:left; color:var(--text-muted);">
                            <th style="padding:8px;">No. struk</th>
                            <th style="padding:8px;">Waktu</th>
                            <th style="padding:8px;">Metode</th>
                            <th style="padding:8px; text-align:right;">Total</th>
                            <th style="padding:8px; text-align:center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentInvoices as $inv):
                            // Aturan sama dengan CashierController::voidInvoice: super_admin bebas,
                            // selain itu hanya invoice dari shift terbuka milik user di outlet shift tersebut.
                            $canVoid = ($userRole ?? '') === 'super_admin'
                                || (!empty($activeShift)
                                    && (int)$inv['session_id'] === (int)$activeShift['id']
                                    && (int)$inv['location_id'] === (int)$activeShift['outlet_id']);
                        ?>
                            <tr style="border-bottom:1px solid var(--border-row);">
                                <td style="padding:8px; font-weight:700; color:var(--brand-text);"><?= htmlspecialchars($inv['invoice_no']) ?></td>
                                <td style="padding:8px; color:var(--text-muted); white-space:nowrap;"><?= date('d/m/Y H:i', strtotime($inv['transaction_time'])) ?></td>
                                <td style="padding:8px;">
                                    <span style="padding:2px 8px; border-radius:4px; font-size:11px; font-weight:700; background:<?= $inv['payment_method'] === 'tunai' ? 'var(--status-green-bg)' : 'var(--info-bg)' ?>; color:<?= $inv['payment_method'] === 'tunai' ? 'var(--status-green-text)' : 'var(--info-text-strong)' ?>;">
                                        <?= strtoupper($inv['payment_method']) ?>
                                    </span>
                                </td>
                                <td style="padding:8px; text-align:right; font-weight:800;">Rp<?= number_format((float)$inv['grand_total'], 0, ',', '.') ?></td>
                                <td style="padding:8px; text-align:center;">
                                    <span class="pos-row-actions">
                                        <button type="button" class="pos-btn-icon pos-btn-text" data-invoice-action="reprint" data-invoice-no="<?= htmlspecialchars($inv['invoice_no'], ENT_QUOTES) ?>" aria-label="Cetak ulang struk <?= htmlspecialchars($inv['invoice_no'], ENT_QUOTES) ?>">Struk</button>
                                        <?php if ($canVoid): ?>
                                        <button type="button" class="pos-btn-icon pos-btn-text" style="color:var(--status-red-text);" data-invoice-action="void" data-invoice-no="<?= htmlspecialchars($inv['invoice_no'], ENT_QUOTES) ?>" aria-label="Void transaksi <?= htmlspecialchars($inv['invoice_no'], ENT_QUOTES) ?>">Void</button>
                                        <?php endif; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ════════════ MODAL: STOK OUTLET ════════════ -->
<div class="pos-modal-backdrop" id="stockOutletModal">
    <div class="pos-modal-dialog" style="max-width:600px;" role="dialog" aria-modal="true" aria-labelledby="stockOutletModalTitle">
        <div class="pos-modal-header">
            <h3 class="pos-modal-title" id="stockOutletModalTitle">Monitoring Stok · <?= htmlspecialchars($currentOutlet['name'] ?? 'Outlet') ?></h3>
            <button type="button" class="pos-modal-close-btn" aria-label="Tutup" onclick="closeModal(document.getElementById('stockOutletModal'))">&times;</button>
        </div>
        <div class="pos-modal-body">
            <div class="pos-table-scroll">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="border-bottom:2px solid var(--border-color); text-align:left; color:var(--text-muted);">
                        <th style="padding:8px;">Produk</th>
                        <th style="padding:8px;">Kategori</th>
                        <th style="padding:8px; text-align:right;">Harga</th>
                        <th style="padding:8px; text-align:center;">Stok</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="4" style="padding:24px 8px; text-align:center; color:var(--text-muted);">Belum ada produk aktif untuk outlet ini.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($products as $p): ?>
                        <tr style="border-bottom:1px solid var(--border-row);">
                            <td style="padding:8px; font-weight:700;"><?= htmlspecialchars($p['nama']) ?></td>
                            <td style="padding:8px; color:var(--text-muted);"><?= htmlspecialchars($p['sub_kategori']) ?></td>
                            <td style="padding:8px; text-align:right;">Rp<?= number_format((int)$p['harga_jual'], 0, ',', '.') ?></td>
                            <td style="padding:8px; text-align:center;">
                                <span class="pos-card-stock-badge <?= (int)$p['stock_outlet'] <= (int)$p['min_stock'] ? 'low' : 'ok' ?>">
                                    <?= (int)$p['stock_outlet'] ?> <?= htmlspecialchars($p['satuan']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
</div>

<!-- ════════════ MODAL: LAPORAN / REKAP SHIFT ════════════ -->
<div class="pos-modal-backdrop" id="shiftRecapModal">
    <div class="pos-modal-dialog" style="max-width:680px;" role="dialog" aria-modal="true" aria-labelledby="shiftRecapModalTitle">
        <div class="pos-modal-header">
            <h3 class="pos-modal-title" id="shiftRecapModalTitle">Laporan Shift Kasir</h3>
            <button type="button" class="pos-modal-close-btn" aria-label="Tutup" onclick="closeModal(document.getElementById('shiftRecapModal'))">&times;</button>
        </div>
        <div class="pos-modal-body">
            <?php if ($isShiftOpen): ?>
                <div style="background:var(--bg-subtle); border:1px solid var(--border-color); border-radius:var(--radius-md); padding:12px; margin-bottom:16px; font-size:13px;">
                    <div style="font-weight:800; margin-bottom:8px;">Shift aktif: <?= htmlspecialchars($activeShift['session_code']) ?></div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                        <span>Dibuka</span>
                        <strong><?= date('d/m/Y H:i', strtotime($activeShift['opened_at'])) ?></strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                        <span>Jumlah transaksi</span>
                        <strong><?= (int)($activeShift['trx_count'] ?? 0) ?></strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                        <span>Modal awal kas</span>
                        <strong>Rp<?= number_format((float)$activeShift['opening_cash'], 0, ',', '.') ?></strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                        <span>Penjualan tunai</span>
                        <strong>Rp<?= number_format((float)$activeShift['total_cash_sales'], 0, ',', '.') ?></strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                        <span>Penjualan QRIS</span>
                        <strong>Rp<?= number_format((float)$activeShift['total_qris_sales'], 0, ',', '.') ?></strong>
                    </div>
                    <div style="border-top:1px dashed var(--border-strong); margin:6px 0;"></div>
                    <div style="display:flex; justify-content:space-between; font-weight:800;">
                        <span>Total penjualan</span>
                        <span>Rp<?= number_format((float)$activeShift['total_sales'], 0, ',', '.') ?></span>
                    </div>
                </div>
            <?php else: ?>
                <div style="padding:12px; margin-bottom:16px; font-size:13px; color:var(--text-muted); background:var(--bg-subtle); border:1px solid var(--border-color); border-radius:var(--radius-md);">Belum ada shift yang terbuka.</div>
            <?php endif; ?>

            <div style="font-size:12.5px; font-weight:800; color:var(--text-secondary); margin-bottom:8px;">Riwayat shift Anda</div>
            <?php if ($shiftHistoryError !== ''): ?>
                <div role="alert" style="padding:12px; font-size:13px; color:var(--status-red-text); background:var(--status-red-bg); border:1px solid var(--status-red-border); border-radius:var(--radius-md);"><?= htmlspecialchars($shiftHistoryError) ?></div>
            <?php elseif (empty($shiftHistory)): ?>
                <div style="text-align:center; padding:24px; color:var(--text-muted); font-size:13px;">Belum ada riwayat shift.</div>
            <?php else: ?>
                <div class="pos-table-scroll">
                <table class="m-cards" data-m-title="1" style="width:100%; border-collapse:collapse; font-size:12.5px;">
                    <thead>
                        <tr style="border-bottom:2px solid var(--border-color); text-align:left; color:var(--text-muted);">
                            <th style="padding:8px;">Kode shift</th>
                            <th style="padding:8px;">Outlet</th>
                            <th style="padding:8px;">Dibuka</th>
                            <th style="padding:8px;">Status</th>
                            <th style="padding:8px; text-align:right;">Tunai</th>
                            <th style="padding:8px; text-align:right;">QRIS</th>
                            <th style="padding:8px; text-align:right;">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($shiftHistory as $sh): ?>
                            <tr style="border-bottom:1px solid var(--border-row);">
                                <td style="padding:8px; font-weight:700; white-space:nowrap;"><?= htmlspecialchars($sh['session_code']) ?></td>
                                <td style="padding:8px;"><?= htmlspecialchars($sh['outlet_name'] ?? '-') ?></td>
                                <td style="padding:8px; color:var(--text-muted); white-space:nowrap;"><?= date('d/m/Y H:i', strtotime($sh['opened_at'])) ?></td>
                                <td style="padding:8px;"><?= $sh['status'] === 'closed' ? 'Ditutup' : 'Terbuka' ?></td>
                                <td style="padding:8px; text-align:right; white-space:nowrap;">Rp<?= number_format((float)$sh['total_cash_sales'], 0, ',', '.') ?></td>
                                <td style="padding:8px; text-align:right; white-space:nowrap;">Rp<?= number_format((float)$sh['total_qris_sales'], 0, ',', '.') ?></td>
                                <td style="padding:8px; text-align:right; font-weight:800; white-space:nowrap;">Rp<?= number_format((float)$sh['total_sales'], 0, ',', '.') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ════════════ SCRIPTS ════════════ -->
<script>
    window.POS_CONFIG = {
        csrfToken:   <?= json_encode($csrfToken) ?>,
        outletId:    <?= (int)$selectedOutletId ?>,
        outletCode:  <?= json_encode($currentOutlet['code'] ?? 'OUT') ?>,
        outletName:  <?= json_encode($currentOutlet['name'] ?? 'Outlet Ritel') ?>,
        sessionId:   <?= (int)($activeShift['id'] ?? 0) ?>,
        isShiftOpen: <?= $isShiftOpen ? 'true' : 'false' ?>,
        cashierName: <?= json_encode($userName) ?>
    };
</script>
<script src="assets/js/confirm-modal.js?v=<?= filemtime(APP_ROOT . '/assets/js/confirm-modal.js') ?>"></script>
<script>window.APPROVAL_WAIT = { endpoint: 'cashier.php', csrf: <?= json_encode($csrfToken) ?> };</script>
<script src="assets/js/approval-wait.js?v=<?= (int)@filemtime(APP_ROOT . '/assets/js/approval-wait.js') ?>"></script>
<script src="assets/js/table-align.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/table-align.js") ?>"></script>
<script src="assets/js/table-cards.js?v=<?= (int)@filemtime(APP_ROOT . "/assets/js/table-cards.js") ?>"></script>
<script src="assets/js/cashier.js?v=<?= filemtime(APP_ROOT . '/assets/js/cashier.js') ?>"></script>
</body>
</html>
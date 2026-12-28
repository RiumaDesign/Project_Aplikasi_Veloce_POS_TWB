/**
 * Portal Gudang. Dasar: escapeHtml, tema, sidebar, dan pop-up.
 * Nilai dari server dibaca lewat window.GUDANG (lihat app/Views/gudang/scripts.php).
 */

function escapeHtml(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}

// 1. Inisialisasi Tema (Corporate Clean Enterprise)
function initTheme() {
    const savedTheme = localStorage.getItem('twb_gudang_theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
    updateThemeIcon(savedTheme);
}

function toggleTheme() {
    const curTheme = document.documentElement.getAttribute('data-theme') || 'light';
    const nextTheme = (curTheme === 'dark') ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', nextTheme);
    localStorage.setItem('twb_gudang_theme', nextTheme);
    updateThemeIcon(nextTheme);
}

function updateThemeIcon(theme) {
    const iconBtn = document.getElementById('themeToggleBtn');
    if (!iconBtn) return;
    const isDark = (theme === 'dark');
    const moon = document.getElementById('themeIconMoon');
    const sun = document.getElementById('themeIconSun');
    // Mode gelap aktif: tampilkan ikon matahari (aksi berikutnya = mode terang), dan sebaliknya.
    if (moon) moon.style.display = isDark ? 'none' : 'inline-flex';
    if (sun) sun.style.display = isDark ? 'inline-flex' : 'none';
    const label = isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap';
    iconBtn.setAttribute('aria-label', label);
    iconBtn.setAttribute('title', label);
}

// Sidebar Toggle & Collapsible Control
function initGudangSidebar() {
    const isCollapsed = localStorage.getItem('gudang_sidebar_collapsed') === 'true';
    const layout = document.getElementById('gudangAppLayout');
    if (layout && isCollapsed && window.innerWidth > 1024) {
        layout.classList.add('gudang-sidebar-collapsed');
    }
}

function toggleGudangSidebar() {
    const layout = document.getElementById('gudangAppLayout');
    const sidebar = document.getElementById('gudangSidebar');
    const backdrop = document.getElementById('gudangSidebarBackdrop');
    if (!layout || !sidebar) return;

    if (window.innerWidth <= 1024) {
        // Mobile / Tablet Drawer Mode
        const isOpen = sidebar.classList.contains('mobile-open');
        if (isOpen) {
            sidebar.classList.remove('mobile-open');
            if (backdrop) backdrop.classList.remove('mobile-open');
        } else {
            sidebar.classList.add('mobile-open');
            if (backdrop) backdrop.classList.add('mobile-open');
        }
    } else {
        // Desktop Collapse Mode
        layout.classList.toggle('gudang-sidebar-collapsed');
        const nowCollapsed = layout.classList.contains('gudang-sidebar-collapsed');
        localStorage.setItem('gudang_sidebar_collapsed', nowCollapsed ? 'true' : 'false');
    }
}

function toggleNavGroup(groupId) {
    const group = document.getElementById(groupId);
    if (group) {
        group.classList.toggle('open');
    }
}

function initLiveClock() {
    const clockEl = document.getElementById('gdLiveClock');
    if (!clockEl) return;
    function updateClock() {
        const now = new Date();
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const day = String(now.getDate()).padStart(2, '0');
        const month = months[now.getMonth()];
        const year = now.getFullYear();
        const hours = String(now.getHours()).padStart(2, '0');
        const mins = String(now.getMinutes()).padStart(2, '0');
        clockEl.textContent = `${day} ${month} ${year} ${hours}:${mins}`;
    }
    updateClock();
    setInterval(updateClock, 30000);
}

document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initGudangSidebar();
    initLiveClock();
});

// 2. Modal Utilities
let lastModalTrigger = null;

function openModal(id) {
    const m = document.getElementById(id);
    if (!m) return;
    lastModalTrigger = document.activeElement;
    const dialog = m.querySelector('.modal-dialog');
    if (dialog && !dialog.getAttribute('aria-label')) {
        const heading = dialog.querySelector('h3');
        if (heading) dialog.setAttribute('aria-label', heading.textContent.trim());
    }
    m.classList.add('show');
    const focusTarget = m.querySelector('input:not([type=hidden]):not([readonly]), select, textarea, .modal-close-btn');
    if (focusTarget) setTimeout(() => focusTarget.focus(), 30);
}

function closeModal(id) {
    const m = document.getElementById(id);
    if (!m) return;
    m.classList.remove('show');
    if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
        lastModalTrigger.focus();
        lastModalTrigger = null;
    }
}

document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || document.querySelector('#globalConfirmOverlay.active')) return;
    const open = document.querySelectorAll('.modal-backdrop.show');
    if (open.length) closeModal(open[open.length - 1].id);
});

<?php
/**
 * Sesi PHP yang aman (satu cookie untuk ketiga portal).
 */

if (!function_exists('initializeSecureSession')) {
    function initializeSecureSession(): void {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $isSecure = (!empty($_SERVER['HTTPS']) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'));
        session_set_cookie_params([
            'lifetime' => 0, // cookie sesi browser; batas diam tiap portal tetap dicek di server (mis. session_timeout_minutes admin)
            'path' => '/',
            'domain' => '',
            'secure' => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        // Sesi lama: login Kasir dulu juga mengisi kunci gudang_* (role kasir). Kunci itu dibuang agar
        // kasir tidak terbaca sebagai sesi portal Gudang.
        if (($_SESSION['gudang_role'] ?? '') === 'kasir') {
            portal_clear('gudang');
        }
    }
}

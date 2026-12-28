<?php
/**
 * Token CSRF untuk semua form POST.
 */

if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        initializeSecureSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('validate_csrf_token')) {
    function validate_csrf_token(?string $token): bool {
        return is_string($token) && $token !== '' && hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token);
    }
}

<?php
/**
 * Pembaca konfigurasi lingkungan: variabel lingkungan server lebih diutamakan, lalu file .env di akar proyek.
 */

function appEnv(string $key, $default = null) {
    $value = getenv($key);
    if ($value === false || $value === '') {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }

    if ($value === null || $value === '') {
        return $default;
    }

    return $value;
}

$projectRoot = dirname(__DIR__);  // akar proyek (folder di atas config/)
if (file_exists($projectRoot . '/.env')) {
    $envLines = file($projectRoot . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($envLines) {
        foreach ($envLines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            [$key, $value] = array_pad(explode('=', $trimmed, 2), 2, '');
            $key = trim($key);
            $value = trim($value);
            // Variabel lingkungan yang sudah diset (server, CLI, pengujian) lebih diutamakan daripada .env
            if ($key !== '' && getenv($key) === false) {
                $_ENV[$key] = $value;
                putenv($key . '=' . $value);
            }
        }
    }
}

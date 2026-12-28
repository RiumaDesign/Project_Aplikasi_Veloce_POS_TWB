<?php
/**
 * Pemeriksaan kesehatan untuk hosting: 200 bila aplikasi terhubung ke basis data, 503 bila tidak
 * (ditangani config/database.php). Tidak menampilkan data apa pun.
 */
require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/database.php';

$conn->query('SELECT 1 FROM users LIMIT 1');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo 'ok';

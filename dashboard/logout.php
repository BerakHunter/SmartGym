<?php
/* Keluar: hapus sesi login lalu kembali ke halaman login */
require __DIR__ . '/inc/fungsi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_periksa();
    $_SESSION = [];
    session_destroy();
}
alihkan('login.php');

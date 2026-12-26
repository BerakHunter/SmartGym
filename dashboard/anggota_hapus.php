<?php
/* Hapus anggota (POST). Riwayat kunjungannya tetap ada, tercatat sebagai kartu tidak terdaftar. */
require __DIR__ . '/inc/fungsi.php';
wajib_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_periksa();
    $id = (int) ($_POST['id'] ?? 0);
    if ($id && db_ubah('DELETE FROM anggota WHERE id = ?', [$id])) {
        pesan_set('Anggota dihapus.');
    }
}
alihkan('anggota.php');

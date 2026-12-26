<?php
/* Ganti password akun yang sedang login */
require __DIR__ . '/inc/fungsi.php';
wajib_login();

$galat = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_periksa();
    $lama = $_POST['password_lama'] ?? '';
    $baru = $_POST['password'] ?? '';
    $ulang = $_POST['password_ulang'] ?? '';
    $akun = db_satu('SELECT * FROM pengguna WHERE id = ?', [pengguna_login()['id']]);

    if (!$akun || !password_verify($lama, $akun['password_hash'])) {
        $galat[] = 'Password lama salah.';
    }
    if (strlen($baru) < 8) {
        $galat[] = 'Password baru minimal 8 karakter.';
    }
    if ($baru !== $ulang) {
        $galat[] = 'Ulangi password baru dengan benar.';
    }
    if (!$galat) {
        db_ubah('UPDATE pengguna SET password_hash = ? WHERE id = ?', [password_hash($baru, PASSWORD_DEFAULT), (int) $akun['id']]);
        pesan_set('Password berhasil diganti.');
        alihkan('index.php');
    }
}

$judul = 'Ganti Password';
$menu_aktif = 'akun';
require __DIR__ . '/inc/atas.php';
?>
<div class="kepala"><div><h1>Ganti Password</h1><p class="sub">Akun <?= e(pengguna_login()['email']) ?></p></div></div>
<?php if ($galat): ?><div class="alert alert-err"><ul><?php foreach ($galat as $g): ?><li><?= e($g) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form class="kartu" style="max-width:480px" method="post" action="akun.php">
    <?= csrf_input() ?>
    <div class="form-baris"><label for="lama">Password lama</label><input id="lama" type="password" name="password_lama" required autocomplete="current-password"></div>
    <div class="form-baris"><label for="baru">Password baru (min. 8 karakter)</label><input id="baru" type="password" name="password" required autocomplete="new-password"></div>
    <div class="form-baris"><label for="ulang">Ulangi password baru</label><input id="ulang" type="password" name="password_ulang" required autocomplete="new-password"></div>
    <div style="display:flex;gap:8px"><button class="tombol">Simpan</button><a href="index.php" class="tombol garis">Batal</a></div>
</form>
<?php require __DIR__ . '/inc/bawah.php';

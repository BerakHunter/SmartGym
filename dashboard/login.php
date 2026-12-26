<?php
/*
 * Halaman login pengelola.
 * Alur: tampilkan form -> terima email & password -> batasi 5 percobaan gagal per menit
 *       -> cocokkan dengan password_hash di tabel pengguna -> simpan sesi -> ke dashboard.
 */
require __DIR__ . '/inc/fungsi.php';

if (pengguna_login()) {
    alihkan('index.php');
}

$galat = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_periksa();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '-';
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $gagal_terakhir = db_nilai(
        'SELECT COUNT(*) FROM login_gagal WHERE ip = ? AND waktu >= ?',
        [$ip, date('Y-m-d H:i:s', time() - 60)]
    );

    if ($gagal_terakhir >= 5) {
        $galat = 'Terlalu banyak percobaan. Tunggu 1 menit lalu coba lagi.';
    } else {
        $pengguna = db_satu('SELECT * FROM pengguna WHERE email = ?', [$email]);
        if ($pengguna && password_verify($password, $pengguna['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['pengguna'] = ['id' => (int) $pengguna['id'], 'nama' => $pengguna['nama'], 'email' => $pengguna['email']];
            db_ubah('DELETE FROM login_gagal WHERE ip = ?', [$ip]);
            alihkan('index.php');
        }
        db_ubah('INSERT INTO login_gagal (ip, waktu) VALUES (?, NOW())', [$ip]);
        $galat = 'Email atau password salah.';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — Smart Gym ARB GYM</title>
    <style>
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:16px; background:#0F172A; font-family:'Segoe UI',Inter,system-ui,Arial,sans-serif; color:#0F172A; }
        .kotak { width:100%; max-width:400px; background:#fff; border-radius:16px; padding:32px; display:flex; flex-direction:column; gap:18px; }
        h1 { margin:0; font-size:24px; }
        p { margin:0; color:#475569; font-size:14px; }
        label { font-size:13px; font-weight:600; display:block; margin-bottom:6px; }
        input[type=email], input[type=password] { width:100%; min-height:44px; padding:0 12px; border:1px solid #CBD5E1; border-radius:10px; font:inherit; font-size:14px; }
        button { min-height:44px; border:0; border-radius:10px; background:#2563EB; color:#fff; font:inherit; font-weight:600; font-size:15px; cursor:pointer; }
        .galat { background:#FFEDD5; color:#7C2D12; padding:10px 12px; border-radius:10px; font-size:14px; }
    </style>
</head>
<body>
<form class="kotak" method="post" action="login.php">
    <?= csrf_input() ?>
    <div>
        <h1>SMART GYM</h1>
        <p>ARB GYM · Masuk sebagai pengelola</p>
    </div>
    <?php if ($galat): ?><div class="galat"><?= e($galat) ?></div><?php endif; ?>
    <div><label for="email">Email</label><input id="email" type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username"></div>
    <div><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
    <button type="submit">Masuk</button>
</form>
</body>
</html>

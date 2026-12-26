<?php
/*
 * Data alat yang dipantau kamera. ID alat dipakai sebagai alat_id di config.json program deteksi.
 * POST aksi=tambah (nama, lokasi) | aksi=hapus (id)
 */
require __DIR__ . '/inc/fungsi.php';
wajib_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_periksa();
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'tambah') {
        $nama = trim($_POST['nama'] ?? '');
        $lokasi = trim($_POST['lokasi'] ?? '');
        if ($nama === '' || mb_strlen($nama) > 100 || mb_strlen($lokasi) > 100) {
            pesan_set('Nama alat wajib diisi (maks. 100 karakter).', 'galat');
        } else {
            db_ubah('INSERT INTO alat (nama, lokasi) VALUES (?, ?)', [$nama, $lokasi ?: null]);
            pesan_set('Alat ditambahkan dengan ID ' . db_id_terakhir() . '.');
        }
    } elseif ($aksi === 'hapus') {
        db_ubah('DELETE FROM alat WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
        pesan_set('Alat dihapus beserta riwayat sesinya.');
    }
    alihkan('alat.php');
}

$alat = db_semua(
    'SELECT a.*, COUNT(s.id) AS jumlah_sesi FROM alat a LEFT JOIN sesi_penggunaan s ON s.alat_id = a.id
     GROUP BY a.id ORDER BY a.id'
);

$judul = 'Alat Gym';
$menu_aktif = 'alat';
require __DIR__ . '/inc/atas.php';
?>
<div class="kepala">
    <div>
        <h1>Alat Gym</h1>
        <p class="sub">Daftar alat yang dipantau kamera. ID alat dipakai sebagai <code>alat_id</code> di config.json program deteksi.</p>
    </div>
</div>
<div class="grid-2">
    <div class="kartu">
        <h2>Alat yang Dipantau</h2>
        <div class="tabel-wrap">
            <table>
                <thead><tr><th>ID</th><th>Nama</th><th>Lokasi</th><th class="kanan">Sesi tercatat</th><th class="kanan">Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($alat as $a): ?>
                    <tr>
                        <td><span class="lencana l-nonaktif"><?= (int) $a['id'] ?></span></td>
                        <td style="font-weight:500"><?= e($a['nama']) ?></td>
                        <td><?= e($a['lokasi'] ?: '-') ?></td>
                        <td class="kanan"><?= (int) $a['jumlah_sesi'] ?></td>
                        <td class="kanan">
                            <form method="post" action="alat.php" onsubmit="return confirm('Hapus alat ini beserta riwayat sesinya?')">
                                <?= csrf_input() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <button class="tombol bahaya kecil">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$alat): ?><tr><td colspan="5" class="catatan">Belum ada alat.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <form class="kartu" method="post" action="alat.php" style="align-self:start">
        <?= csrf_input() ?><input type="hidden" name="aksi" value="tambah">
        <h2>Tambah Alat</h2>
        <div class="form-baris"><label for="nama">Nama alat</label><input id="nama" name="nama" placeholder="mis. Treadmill" required maxlength="100"></div>
        <div class="form-baris"><label for="lokasi">Lokasi (opsional)</label><input id="lokasi" name="lokasi" placeholder="mis. Area kardio" maxlength="100"></div>
        <div><button class="tombol">Tambah</button></div>
    </form>
</div>
<?php require __DIR__ . '/inc/bawah.php';

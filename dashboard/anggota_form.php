<?php
/*
 * Tambah / ubah anggota.
 *   anggota_form.php           -> tambah (opsional ?uid=... dari Riwayat Kunjungan)
 *   anggota_form.php?id=5      -> ubah anggota id 5
 */
require __DIR__ . '/inc/fungsi.php';
wajib_login();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$galat = [];

if ($id) {
    $data = db_satu('SELECT * FROM anggota WHERE id = ?', [$id]);
    if (!$data) {
        pesan_set('Anggota tidak ditemukan.', 'galat');
        alihkan('anggota.php');
    }
} else {
    $data = [
        'nama' => '', 'no_hp' => '', 'status' => 'aktif',
        'uid_kartu' => rapikan_uid($_GET['uid'] ?? ''),
        'tanggal_mulai' => date('Y-m-d'),
        'tanggal_berakhir' => date('Y-m-d', strtotime('+1 month')),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_periksa();
    $data = [
        'nama' => trim($_POST['nama'] ?? ''),
        'uid_kartu' => rapikan_uid($_POST['uid_kartu'] ?? ''),
        'no_hp' => trim($_POST['no_hp'] ?? ''),
        'status' => ($_POST['status'] ?? '') === 'nonaktif' ? 'nonaktif' : 'aktif',
        'tanggal_mulai' => $_POST['tanggal_mulai'] ?? '',
        'tanggal_berakhir' => $_POST['tanggal_berakhir'] ?? '',
    ];

    // Validasi
    if ($data['nama'] === '' || mb_strlen($data['nama']) > 100) {
        $galat[] = 'Nama wajib diisi (maks. 100 karakter).';
    }
    if (strlen($data['uid_kartu']) < 8 || strlen($data['uid_kartu']) > 32) {
        $galat[] = 'UID kartu minimal 8 karakter heksadesimal, contoh B62EFE06.';
    } elseif (db_nilai('SELECT COUNT(*) FROM anggota WHERE uid_kartu = ? AND id <> ?', [$data['uid_kartu'], $id])) {
        $galat[] = 'UID kartu sudah dipakai anggota lain.';
    }
    if (mb_strlen($data['no_hp']) > 20) {
        $galat[] = 'No. HP maks. 20 karakter.';
    }
    if (!tanggal_valid($data['tanggal_mulai']) || !tanggal_valid($data['tanggal_berakhir'])) {
        $galat[] = 'Tanggal mulai dan berakhir wajib diisi.';
    } elseif ($data['tanggal_berakhir'] < $data['tanggal_mulai']) {
        $galat[] = 'Tanggal berakhir tidak boleh sebelum tanggal mulai.';
    }

    // Simpan
    if (!$galat) {
        $nilai = [$data['nama'], $data['uid_kartu'], $data['no_hp'] ?: null, $data['status'], $data['tanggal_mulai'], $data['tanggal_berakhir']];
        if ($id) {
            db_ubah(
                'UPDATE anggota SET nama = ?, uid_kartu = ?, no_hp = ?, status = ?, tanggal_mulai = ?, tanggal_berakhir = ? WHERE id = ?',
                array_merge($nilai, [$id])
            );
            pesan_set('Data anggota diperbarui.');
        } else {
            db_ubah(
                'INSERT INTO anggota (nama, uid_kartu, no_hp, status, tanggal_mulai, tanggal_berakhir) VALUES (?, ?, ?, ?, ?, ?)',
                $nilai
            );
            // Kunjungan lama dari kartu ini (saat belum terdaftar) dihubungkan ke anggota baru
            db_ubah('UPDATE kunjungan SET anggota_id = ? WHERE uid_terbaca = ? AND anggota_id IS NULL', [db_id_terakhir(), $data['uid_kartu']]);
            pesan_set('Anggota ditambahkan.');
        }
        alihkan('anggota.php');
    }
}

$judul = $id ? 'Ubah Anggota' : 'Tambah Anggota';
$menu_aktif = 'anggota';
require __DIR__ . '/inc/atas.php';
?>
<div class="kepala"><div><h1><?= $judul ?></h1><p class="sub">Isi data anggota dan masa berlaku membership</p></div></div>
<?php if ($galat): ?><div class="alert alert-err"><ul><?php foreach ($galat as $g): ?><li><?= e($g) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form class="kartu" style="max-width:640px" method="post" action="anggota_form.php">
    <?= csrf_input() ?>
    <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
    <div class="form-baris"><label for="nama">Nama</label>
        <input id="nama" name="nama" value="<?= e($data['nama']) ?>" required maxlength="100"></div>
    <div class="form-baris"><label for="uid">UID Kartu RFID</label>
        <input id="uid" name="uid_kartu" class="mono" value="<?= e($data['uid_kartu']) ?>" placeholder="mis. B62EFE06" required>
        <span class="bantuan">Tempelkan kartu baru ke unit akses, lalu klik “daftarkan” di Riwayat Kunjungan agar UID terisi otomatis.</span></div>
    <div class="form-baris"><label for="hp">No. HP</label>
        <input id="hp" name="no_hp" value="<?= e($data['no_hp']) ?>" maxlength="20"></div>
    <div class="grid-2" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
        <div class="form-baris"><label for="mulai">Tanggal Mulai</label>
            <input id="mulai" type="date" name="tanggal_mulai" value="<?= e($data['tanggal_mulai']) ?>" required></div>
        <div class="form-baris"><label for="akhir">Tanggal Berakhir</label>
            <input id="akhir" type="date" name="tanggal_berakhir" value="<?= e($data['tanggal_berakhir']) ?>" required></div>
    </div>
    <div class="form-baris"><label for="status">Status Keanggotaan</label>
        <select id="status" name="status">
            <option value="aktif" <?= $data['status'] === 'aktif' ? 'selected' : '' ?>>Aktif</option>
            <option value="nonaktif" <?= $data['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
        </select></div>
    <div style="display:flex;gap:8px">
        <button class="tombol">Simpan</button>
        <a href="anggota.php" class="tombol garis">Batal</a>
    </div>
</form>
<?php require __DIR__ . '/inc/bawah.php';

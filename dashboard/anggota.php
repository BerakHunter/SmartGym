<?php
/*
 * Daftar anggota: cari nama/UID, filter status, 15 data per halaman.
 */
require __DIR__ . '/inc/fungsi.php';
wajib_login();

$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$halaman = max(1, (int) ($_GET['hal'] ?? 1));
$per_hal = 15;
$hari_ini = date('Y-m-d');

// Susun kondisi WHERE sesuai pencarian dan filter
$kondisi = [];
$params = [];
if ($q !== '') {
    $kondisi[] = '(nama LIKE ? OR uid_kartu LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($status === 'aktif') {
    $kondisi[] = "status = 'aktif' AND tanggal_mulai <= ? AND tanggal_berakhir >= ?";
    $params[] = $hari_ini;
    $params[] = $hari_ini;
} elseif ($status === 'kedaluwarsa') {
    $kondisi[] = "status = 'aktif' AND tanggal_berakhir < ?";
    $params[] = $hari_ini;
} elseif ($status === 'nonaktif') {
    $kondisi[] = "status = 'nonaktif'";
} else {
    $status = '';
}
$where = $kondisi ? 'WHERE ' . implode(' AND ', $kondisi) : '';

$total = (int) db_nilai("SELECT COUNT(*) FROM anggota $where", $params);
$jumlah_hal = max(1, (int) ceil($total / $per_hal));
$halaman = min($halaman, $jumlah_hal);
$anggota = db_semua(
    "SELECT * FROM anggota $where ORDER BY nama LIMIT ? OFFSET ?",
    array_merge($params, [$per_hal, ($halaman - 1) * $per_hal])
);

/** Bangun URL halaman ini dengan parameter yang diubah */
function url_anggota($ubah)
{
    $p = array_merge(['q' => $_GET['q'] ?? '', 'status' => $_GET['status'] ?? '', 'hal' => 1], $ubah);
    return 'anggota.php?' . http_build_query(array_filter($p, 'strlen'));
}

$judul = 'Data Anggota';
$menu_aktif = 'anggota';
require __DIR__ . '/inc/atas.php';
?>
<div class="kepala">
    <div>
        <h1>Data Anggota</h1>
        <p class="sub">Kelola anggota, UID kartu RFID, dan masa berlaku membership</p>
    </div>
    <a href="anggota_form.php" class="tombol">+ Tambah Anggota</a>
</div>

<div class="kartu">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
        <div class="pil" role="group" aria-label="Filter status">
            <?php foreach (['' => 'Semua', 'aktif' => 'Aktif', 'kedaluwarsa' => 'Kedaluwarsa', 'nonaktif' => 'Nonaktif'] as $v => $l): ?>
                <a href="<?= e(url_anggota(['status' => $v])) ?>" class="<?= $status === $v ? 'aktif' : '' ?>"><?= $l ?></a>
            <?php endforeach; ?>
        </div>
        <form method="get" style="display:flex;gap:8px;flex:0 1 340px">
            <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
            <label for="q" class="sr-only">Cari anggota</label>
            <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau UID kartu" style="flex:1;min-width:0">
            <button class="tombol garis">Cari</button>
        </form>
    </div>

    <div class="tabel-wrap">
        <table style="min-width:760px">
            <thead><tr><th>Nama</th><th>UID Kartu</th><th>No. HP</th><th>Masa Berlaku</th><th>Status</th><th class="kanan">Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($anggota as $a): $label = status_tampil($a); ?>
                <tr>
                    <td><div class="nama-sel"><span class="avatar"><?= e(inisial($a['nama'])) ?></span><?= e($a['nama']) ?></div></td>
                    <td class="mono"><?= e($a['uid_kartu']) ?></td>
                    <td><?= e($a['no_hp'] ?: '-') ?></td>
                    <td><?= format_tanggal($a['tanggal_mulai']) ?> – <?= format_tanggal($a['tanggal_berakhir']) ?></td>
                    <td><span class="lencana <?= kelas_status($label) ?>"><?= $label ?></span></td>
                    <td class="kanan" style="white-space:nowrap">
                        <a href="anggota_form.php?id=<?= (int) $a['id'] ?>" class="tombol garis kecil">Ubah</a>
                        <form action="anggota_hapus.php" method="post" style="display:inline" onsubmit="return confirm('Hapus anggota ini?')">
                            <?= csrf_input() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <button class="tombol bahaya kecil">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$anggota): ?>
                <tr><td colspan="6" class="catatan" style="text-align:center;padding:24px">Tidak ada anggota yang cocok.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px">
        <span class="catatan">Menampilkan <?= count($anggota) ?> dari <?= $total ?> anggota · Kartu baru: tempelkan ke unit akses, lalu klik “daftarkan” di Riwayat Kunjungan</span>
        <?php if ($jumlah_hal > 1): ?>
            <nav class="halaman" aria-label="Halaman">
                <?php for ($i = 1; $i <= $jumlah_hal; $i++): ?>
                    <?php if ($i === $halaman): ?><span class="aktif"><?= $i ?></span>
                    <?php else: ?><a href="<?= e(url_anggota(['hal' => $i])) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/bawah.php';

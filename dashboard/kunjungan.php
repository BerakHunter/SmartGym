<?php
/*
 * Riwayat kunjungan (diterima & ditolak) dengan filter tanggal dan status.
 * kunjungan.php?ekspor=csv  -> unduh data sesuai filter sebagai file CSV (bisa dibuka Excel).
 */
require __DIR__ . '/inc/fungsi.php';
wajib_login();

$dari = tanggal_valid($_GET['dari'] ?? '') ? $_GET['dari'] : date('Y-m-d', strtotime('-6 days'));
$sampai = tanggal_valid($_GET['sampai'] ?? '') ? $_GET['sampai'] : date('Y-m-d');
$status = in_array($_GET['status'] ?? '', ['diterima', 'ditolak'], true) ? $_GET['status'] : '';
$halaman = max(1, (int) ($_GET['hal'] ?? 1));
$per_hal = 25;

$where = 'WHERE k.waktu BETWEEN ? AND ?';
$params = [$dari . ' 00:00:00', $sampai . ' 23:59:59'];
if ($status) {
    $where .= ' AND k.status_validasi = ?';
    $params[] = $status;
}
$sql_dasar = "FROM kunjungan k LEFT JOIN anggota a ON a.id = k.anggota_id $where";

// ---- Ekspor CSV
if (($_GET['ekspor'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="riwayat_kunjungan_' . $dari . '_sd_' . $sampai . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // BOM agar Excel membaca UTF-8
    fputcsv($out, ['Waktu', 'Nama', 'UID', 'Unit', 'Status', 'Keterangan'], ';');
    foreach (db_semua("SELECT k.*, a.nama $sql_dasar ORDER BY k.waktu DESC", $params) as $k) {
        fputcsv($out, [$k['waktu'], $k['nama'] ?? '(tidak terdaftar)', $k['uid_terbaca'], $k['device_id'], $k['status_validasi'], $k['keterangan']], ';');
    }
    fclose($out);
    exit;
}

$total = (int) db_nilai("SELECT COUNT(*) $sql_dasar", $params);
$jumlah_hal = max(1, (int) ceil($total / $per_hal));
$halaman = min($halaman, $jumlah_hal);
$kunjungan = db_semua(
    "SELECT k.*, a.nama $sql_dasar ORDER BY k.waktu DESC, k.id DESC LIMIT ? OFFSET ?",
    array_merge($params, [$per_hal, ($halaman - 1) * $per_hal])
);

/** URL halaman ini dengan filter yang sama */
function url_kunjungan($ubah)
{
    global $dari, $sampai, $status;
    $p = array_merge(['dari' => $dari, 'sampai' => $sampai, 'status' => $status], $ubah);
    return 'kunjungan.php?' . http_build_query(array_filter($p, 'strlen'));
}

$judul = 'Riwayat Kunjungan';
$menu_aktif = 'kunjungan';
require __DIR__ . '/inc/atas.php';
?>
<div class="kepala">
    <div>
        <h1>Riwayat Kunjungan</h1>
        <p class="sub">Semua percobaan akses masuk, baik diterima maupun ditolak</p>
    </div>
</div>
<div class="kartu">
    <form method="get" style="display:flex;flex-wrap:wrap;align-items:flex-end;gap:12px">
        <div class="form-baris"><label for="dari">Dari</label><input id="dari" type="date" name="dari" value="<?= e($dari) ?>"></div>
        <div class="form-baris"><label for="sampai">Sampai</label><input id="sampai" type="date" name="sampai" value="<?= e($sampai) ?>"></div>
        <div class="form-baris"><label for="st">Status</label>
            <select id="st" name="status">
                <option value="">Semua</option>
                <option value="diterima" <?= $status === 'diterima' ? 'selected' : '' ?>>Diterima</option>
                <option value="ditolak" <?= $status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
            </select></div>
        <button class="tombol garis">Tampilkan</button>
        <a href="<?= e(url_kunjungan(['ekspor' => 'csv'])) ?>" class="tombol garis">Ekspor CSV</a>
    </form>
    <div class="tabel-wrap">
        <table style="min-width:760px">
            <thead><tr><th>Waktu</th><th>Nama</th><th>UID</th><th>Unit</th><th>Status</th><th>Keterangan</th></tr></thead>
            <tbody>
            <?php foreach ($kunjungan as $k): ?>
                <tr>
                    <td><?= format_waktu($k['waktu']) ?></td>
                    <td><?= e($k['nama'] ?? '(tidak terdaftar)') ?></td>
                    <td class="mono"><?= e($k['uid_terbaca']) ?>
                        <?php if (!$k['anggota_id']): ?><a href="anggota_form.php?uid=<?= e(urlencode($k['uid_terbaca'])) ?>" style="font-family:inherit;font-size:12px;margin-left:6px">daftarkan</a><?php endif; ?></td>
                    <td><?= e($k['device_id']) ?></td>
                    <td><span class="lencana l-<?= e($k['status_validasi']) ?>"><?= $k['status_validasi'] === 'diterima' ? 'Diterima' : 'Ditolak' ?></span></td>
                    <td class="catatan"><?= e($k['keterangan']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$kunjungan): ?>
                <tr><td colspan="6" class="catatan" style="text-align:center;padding:24px">Tidak ada data pada periode ini.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px">
        <span class="catatan"><?= $total ?> kunjungan</span>
        <?php if ($jumlah_hal > 1): ?>
            <nav class="halaman" aria-label="Halaman">
                <?php if ($halaman > 1): ?><a href="<?= e(url_kunjungan(['hal' => $halaman - 1])) ?>">‹ Sebelumnya</a><?php endif; ?>
                <span class="aktif"><?= $halaman ?> / <?= $jumlah_hal ?></span>
                <?php if ($halaman < $jumlah_hal): ?><a href="<?= e(url_kunjungan(['hal' => $halaman + 1])) ?>">Berikutnya ›</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/bawah.php';

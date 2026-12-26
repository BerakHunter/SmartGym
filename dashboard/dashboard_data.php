<?php
/*
 * Data dashboard dalam format JSON. Dipanggil halaman index.php setiap DASHBOARD_REFRESH_DETIK.
 * Parameter: ?hari=1|7|30  (periode data)
 *
 * Rumus per alat j pada periode terpilih:
 *   F_j = n_j (jumlah sesi)            D_j = jumlah durasi sesi
 *   U_j = D_j / T_op x 100%            P_j = D_j / total D semua alat x 100%
 *   T_op = (jam tutup - jam buka) x jumlah hari
 */
require __DIR__ . '/inc/fungsi.php';
header('Content-Type: application/json; charset=utf-8');

if (!pengguna_login()) {
    http_response_code(401);
    echo json_encode(['pesan' => 'Sesi login berakhir']);
    exit;
}

$hari = (int) ($_GET['hari'] ?? 7);
if (!in_array($hari, [1, 7, 30], true)) {
    $hari = 7;
}
$tgl_awal = date('Y-m-d', strtotime('-' . ($hari - 1) . ' days'));
$awal = $tgl_awal . ' 00:00:00';
$akhir = date('Y-m-d') . ' 23:59:59';
$hari_ini = date('Y-m-d');

// ---- 1. Ringkasan keanggotaan
$ringkasan = [
    'total_anggota' => (int) db_nilai('SELECT COUNT(*) FROM anggota'),
    'anggota_aktif' => (int) db_nilai(
        "SELECT COUNT(*) FROM anggota WHERE status = 'aktif' AND tanggal_mulai <= ? AND tanggal_berakhir >= ?",
        [$hari_ini, $hari_ini]
    ),
    'kedaluwarsa' => (int) db_nilai(
        "SELECT COUNT(*) FROM anggota WHERE status = 'aktif' AND tanggal_berakhir < ?",
        [$hari_ini]
    ),
    'nonaktif' => (int) db_nilai("SELECT COUNT(*) FROM anggota WHERE status = 'nonaktif'"),
    'kunjungan_hari_ini' => (int) db_nilai(
        "SELECT COUNT(*) FROM kunjungan WHERE DATE(waktu) = ? AND status_validasi = 'diterima'",
        [$hari_ini]
    ),
    'ditolak_hari_ini' => (int) db_nilai(
        "SELECT COUNT(*) FROM kunjungan WHERE DATE(waktu) = ? AND status_validasi = 'ditolak'",
        [$hari_ini]
    ),
];

// ---- 2. Grafik riwayat kunjungan per hari
$per_hari = [];
foreach (db_semua(
    'SELECT DATE(waktu) AS tgl, status_validasi, COUNT(*) AS jml FROM kunjungan
     WHERE waktu BETWEEN ? AND ? GROUP BY DATE(waktu), status_validasi',
    [$awal, $akhir]
) as $b) {
    $per_hari[$b['tgl']][$b['status_validasi']] = (int) $b['jml'];
}
$grafik = ['label' => [], 'diterima' => [], 'ditolak' => []];
for ($i = $hari - 1; $i >= 0; $i--) {
    $tgl = date('Y-m-d', strtotime("-$i days"));
    $grafik['label'][] = date('d/m', strtotime($tgl));
    $grafik['diterima'][] = $per_hari[$tgl]['diterima'] ?? 0;
    $grafik['ditolak'][] = $per_hari[$tgl]['ditolak'] ?? 0;
}

// ---- 3. Statistik penggunaan alat
$t_op = max(1, strtotime(JAM_TUTUP) - strtotime(JAM_BUKA)) * $hari;   // detik
$agregat = [];
foreach (db_semua(
    'SELECT alat_id, COUNT(*) AS frekuensi, SUM(durasi) AS total FROM sesi_penggunaan
     WHERE waktu_mulai BETWEEN ? AND ? GROUP BY alat_id',
    [$awal, $akhir]
) as $b) {
    $agregat[$b['alat_id']] = $b;
}
$total_semua = 0;
foreach ($agregat as $b) {
    $total_semua += (int) $b['total'];
}
$total_semua = max(1, $total_semua);

$alat = [];
foreach (db_semua('SELECT id, nama FROM alat ORDER BY id') as $a) {
    $d = (int) ($agregat[$a['id']]['total'] ?? 0);
    $alat[] = [
        'id' => (int) $a['id'],
        'nama' => $a['nama'],
        'frekuensi' => (int) ($agregat[$a['id']]['frekuensi'] ?? 0),   // F_j
        'total_durasi_menit' => round($d / 60, 1),                     // D_j
        'tingkat_penggunaan' => round($d / $t_op * 100, 1),            // U_j (%)
        'proporsi' => round($d / $total_semua * 100, 1),               // P_j (%)
    ];
}
/** Urutkan alat dari total durasi terbesar */
function urut_durasi($x, $y)
{
    return $y['total_durasi_menit'] <=> $x['total_durasi_menit'];
}
usort($alat, 'urut_durasi');

// ---- 4. Status perangkat
$perangkat = [];
foreach (db_semua('SELECT device_id, jenis, last_seen FROM perangkat ORDER BY jenis, device_id') as $p) {
    $perangkat[] = [
        'nama' => $p['device_id'],
        'jenis' => $p['jenis'],
        'online' => perangkat_online($p['last_seen']),
        'terakhir' => waktu_lalu($p['last_seen']),
    ];
}

// ---- 5. Kunjungan terbaru
$terbaru = [];
foreach (db_semua(
    'SELECT k.waktu, k.uid_terbaca, k.status_validasi, k.keterangan, a.nama
     FROM kunjungan k LEFT JOIN anggota a ON a.id = k.anggota_id
     ORDER BY k.waktu DESC, k.id DESC LIMIT 10'
) as $k) {
    $terbaru[] = [
        'waktu' => date('d/m H:i:s', strtotime($k['waktu'])),
        'nama' => $k['nama'] ?? '(tidak terdaftar)',
        'uid' => $k['uid_terbaca'],
        'status' => $k['status_validasi'],
        'keterangan' => $k['keterangan'],
    ];
}

echo json_encode([
    'diperbarui' => date('H:i:s'),
    'ringkasan' => $ringkasan,
    'kunjungan' => $grafik,
    'alat' => $alat,
    'perangkat' => $perangkat,
    'terbaru' => $terbaru,
], JSON_UNESCAPED_UNICODE);

<?php
/*
 * Dashboard pemantauan (halaman utama setelah login).
 * Angka dan grafik dimuat dari dashboard_data.php lalu diperbarui otomatis (near real-time).
 */
require __DIR__ . '/inc/fungsi.php';
wajib_login();

$judul = 'Dashboard';
$menu_aktif = 'dashboard';
$sidebar_tambahan = '<div class="perangkat" aria-live="polite">
    <span class="menu-judul" style="padding:0">STATUS PERANGKAT</span>
    <div id="daftarPerangkat" style="display:flex;flex-direction:column;gap:8px"><span class="nilai">memuat...</span></div>
</div>';
$kpi = [
    ['total_anggota', 'Total Anggota', 'terdaftar di sistem', '#334155'],
    ['anggota_aktif', 'Membership Aktif', 'masih dalam masa berlaku', 'var(--aksen)'],
    ['kedaluwarsa', 'Kedaluwarsa', 'masa berlaku habis', 'var(--tolak)'],
    ['nonaktif', 'Nonaktif', 'dinonaktifkan admin', '#94A3B8'],
    ['kunjungan_hari_ini', 'Kunjungan Hari Ini', 'akses diterima', 'var(--aksen)'],
    ['ditolak_hari_ini', 'Ditolak Hari Ini', 'kartu/status tidak valid', 'var(--tolak)'],
];
ob_start();
?>
<script src="assets/chart.umd.min.js"></script>
<script>
const URL_DATA = "dashboard_data.php";
const REFRESH = <?= (int) DASHBOARD_REFRESH_DETIK ?> * 1000;
const AKSEN = '#2563EB', TOLAK = '#EA580C';
let hari = 7;
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const inisial = n => n.startsWith('(') ? '?' : n.split(' ').map(s => s[0]).join('').slice(0, 2);
Chart.defaults.font.family = "'Segoe UI', Inter, system-ui, Arial, sans-serif";

const gKunjungan = new Chart(document.getElementById('grafikKunjungan'), {
    type: 'bar',
    data: { labels: [], datasets: [
        { label: 'Diterima', data: [], backgroundColor: AKSEN, borderRadius: 4 },
        { label: 'Ditolak',  data: [], backgroundColor: TOLAK, borderRadius: 4 },
    ]},
    options: { maintainAspectRatio: false, scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } } }
});
const gAlat = new Chart(document.getElementById('grafikAlat'), {
    type: 'bar',
    data: { labels: [], datasets: [{ label: 'Menit', data: [], backgroundColor: AKSEN, borderRadius: 6 }] },
    options: { maintainAspectRatio: false, indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true } } }
});

async function muat() {
    try {
        const r = await fetch(URL_DATA + '?hari=' + hari, { headers: { Accept: 'application/json' } });
        if (r.status === 401) { location.href = 'login.php'; return; }
        const d = await r.json();
        for (const [k, v] of Object.entries(d.ringkasan)) document.getElementById(k).textContent = v;
        document.getElementById('diperbarui').textContent = d.diperbarui;
        document.getElementById('daftarPerangkat').innerHTML = d.perangkat.map(p => `
            <div class="baris"><span>${esc(p.nama)}</span>
            <span style="display:flex;align-items:center;gap:6px;color:${p.online ? '#93C5FD' : '#FDBA74'}">
            <span style="width:8px;height:8px;border-radius:50%;background:${p.online ? '#60A5FA' : '#FB923C'}"></span>
            ${p.online ? 'Online' : 'Offline'}</span></div>
            ${p.online ? '' : '<div style="font-size:11px;color:#94A3B8;margin-top:-6px">terakhir ' + esc(p.terakhir) + '</div>'}`).join('')
            || '<span style="color:#94A3B8">Belum ada perangkat terhubung</span>';
        document.getElementById('judulKunjungan').textContent = 'Riwayat Kunjungan · ' + (hari === 1 ? 'hari ini' : hari + ' hari');

        gKunjungan.data.labels = d.kunjungan.label;
        gKunjungan.data.datasets[0].data = d.kunjungan.diterima;
        gKunjungan.data.datasets[1].data = d.kunjungan.ditolak;
        gKunjungan.update();

        gAlat.data.labels = d.alat.map(a => a.nama);
        gAlat.data.datasets[0].data = d.alat.map(a => a.total_durasi_menit);
        gAlat.update();

        document.getElementById('tabelAlat').innerHTML = d.alat.map(a => `
            <tr><td style="font-weight:500">${esc(a.nama)}</td><td class="kanan">${a.frekuensi} sesi</td>
            <td class="kanan">${a.total_durasi_menit} mnt</td><td class="kanan">${a.tingkat_penggunaan}%</td>
            <td class="kanan" style="font-weight:600">${a.proporsi}%</td></tr>`).join('')
            || '<tr><td colspan="5" class="catatan">Belum ada data alat</td></tr>';

        document.getElementById('tabelTerbaru').innerHTML = d.terbaru.map(k => `
            <tr><td><div class="nama-sel"><span class="avatar">${esc(inisial(k.nama))}</span>
                <div><div>${esc(k.nama)}</div><div class="catatan">${esc(k.waktu)} · UID ${esc(k.uid)}</div></div></div></td>
            <td class="kanan"><span class="lencana l-${k.status}">${k.status === 'diterima' ? 'Diterima' : 'Ditolak'}</span>
                ${k.keterangan ? '<div class="catatan" style="margin-top:4px">' + esc(k.keterangan) + '</div>' : ''}</td></tr>`).join('')
            || '<tr><td class="catatan">Belum ada kunjungan</td></tr>';
    } catch (e) { console.error('Gagal memuat data dashboard', e); }
}

document.querySelectorAll('.segmen button').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('.segmen button').forEach(x => x.classList.remove('aktif'));
    b.classList.add('aktif');
    hari = parseInt(b.dataset.hari, 10);
    muat();
}));
muat();
setInterval(muat, REFRESH);   // near real-time
</script>
<?php
$skrip_tambahan = ob_get_clean();
require __DIR__ . '/inc/atas.php';
?>
<div class="kepala">
    <div>
        <h1>Dashboard</h1>
        <p class="sub">Ringkasan keanggotaan, kunjungan, dan penggunaan alat ARB GYM</p>
    </div>
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:14px">
        <div class="segmen" role="group" aria-label="Periode">
            <button type="button" data-hari="1">Hari ini</button>
            <button type="button" data-hari="7" class="aktif">7 hari</button>
            <button type="button" data-hari="30">30 hari</button>
        </div>
        <span class="sub" style="margin:0;font-size:13px">Diperbarui otomatis · <span id="diperbarui">-</span></span>
    </div>
</div>

<section class="grid-kpi" aria-label="Ringkasan">
    <?php foreach ($kpi as $k): ?>
        <div class="kpi">
            <div class="label"><?= $k[1] ?><span class="titik" style="background:<?= $k[3] ?>"></span></div>
            <div class="angka" id="<?= $k[0] ?>">-</div>
            <div class="ket"><?= $k[2] ?></div>
        </div>
    <?php endforeach; ?>
</section>

<section class="grid-2">
    <div class="kartu">
        <h2 id="judulKunjungan">Riwayat Kunjungan</h2>
        <div style="position:relative;height:260px"><canvas id="grafikKunjungan" role="img" aria-label="Grafik kunjungan diterima dan ditolak per hari"></canvas></div>
    </div>
    <div class="kartu">
        <h2>Total Durasi Penggunaan per Alat (menit)</h2>
        <div style="position:relative;height:260px"><canvas id="grafikAlat" role="img" aria-label="Grafik total durasi penggunaan per alat"></canvas></div>
        <p class="catatan">Alat dengan durasi tertinggi menjadi prioritas perawatan dan pertimbangan penambahan unit.</p>
    </div>
</section>

<section class="grid-2">
    <div class="kartu">
        <h2>Statistik Penggunaan Alat</h2>
        <div class="tabel-wrap">
            <table style="min-width:520px">
                <thead><tr><th>Alat</th><th class="kanan">Frekuensi (F<sub>j</sub>)</th><th class="kanan">Durasi (D<sub>j</sub>)</th><th class="kanan">Tingkat (U<sub>j</sub>)</th><th class="kanan">Proporsi (P<sub>j</sub>)</th></tr></thead>
                <tbody id="tabelAlat"></tbody>
            </table>
        </div>
        <p class="catatan">U<sub>j</sub> = D<sub>j</sub> / T<sub>op</sub> × 100% (jam operasional <?= e(JAM_BUKA) ?>–<?= e(JAM_TUTUP) ?>) · P<sub>j</sub> = D<sub>j</sub> / ΣD × 100%</p>
    </div>
    <div class="kartu">
        <div style="display:flex;justify-content:space-between;align-items:center"><h2>Kunjungan Terbaru</h2><a href="kunjungan.php" style="font-size:13px">Lihat semua</a></div>
        <table><tbody id="tabelTerbaru"></tbody></table>
    </div>
</section>
<?php require __DIR__ . '/inc/bawah.php';

"""
Uji logika zona, sesi, dan antrean (procedural).
Jalankan:  python uji_logika.py
"""
import os
import tempfile

from antrean import (antrean_buka, antrean_jumlah, antrean_jumlah_gagal, antrean_pindah_ke_gagal,
                     antrean_selesai, antrean_tambah, antrean_terdepan)
from sesi import alat_terisi, buat_status_alat, perbarui_status, rasio_zona, tutup_paksa

HASIL = {"lolos": 0, "gagal": 0}


def periksa(nama, kondisi):
    if kondisi:
        HASIL["lolos"] += 1
        print(f"  LOLOS  {nama}")
    else:
        HASIL["gagal"] += 1
        print(f"  GAGAL  {nama}")


def jalankan_pola(pola, t_min=10, t_jeda=5):
    """Simulasikan kehadiran per detik, kembalikan daftar sesi yang selesai."""
    st = buat_status_alat("Treadmill", t_min, t_jeda)
    hasil = []
    for t, hadir in enumerate(pola):
        sesi = perbarui_status(st, hadir, t)
        if sesi:
            hasil.append(sesi)
    return hasil


def uji_zona():
    print("Zona (R_j):")
    periksa("kotak penuh di dalam zona = 1.0", abs(rasio_zona((10, 10, 20, 20), (0, 0, 100, 100)) - 1.0) < 1e-9)
    periksa("setengah kotak di zona = 0.5", abs(rasio_zona((0, 0, 10, 10), (5, 0, 100, 100)) - 0.5) < 1e-9)
    periksa("kotak di luar zona = 0", rasio_zona((0, 0, 10, 10), (50, 50, 60, 60)) == 0.0)
    periksa("confidence rendah diabaikan", not alat_terisi([((10, 10, 20, 20), 0.3)], (0, 0, 100, 100), 0.5, 0.5))
    periksa("confidence cukup dihitung", alat_terisi([((10, 10, 20, 20), 0.8)], (0, 0, 100, 100), 0.5, 0.5))


def uji_sesi():
    print("Sesi (T_min = 10 dtk, T_jeda = 5 dtk):")
    periksa("melintas 5 dtk tidak tercatat", jalankan_pola([True] * 5 + [False] * 10) == [])
    hasil = jalankan_pola([True] * 30 + [False] * 10)
    periksa("pemakaian 30 dtk = 1 sesi, durasi 29", len(hasil) == 1 and hasil[0]["durasi"] == 29)
    hasil = jalankan_pola([True] * 20 + [False] * 3 + [True] * 20 + [False] * 10)
    periksa("jeda 3 dtk tidak memutus sesi", len(hasil) == 1 and hasil[0]["durasi"] == 42)
    periksa("jeda 8 dtk = 2 sesi", len(jalankan_pola([True] * 15 + [False] * 8 + [True] * 15 + [False] * 8)) == 2)
    st = buat_status_alat("Bench", 10, 5)
    for t in range(20):
        perbarui_status(st, True, t)
    sesi = tutup_paksa(st)
    periksa("sesi aktif ditutup saat program berhenti", sesi is not None and sesi["durasi"] == 19)


def uji_antrean():
    print("Antrean SQLite:")
    path = os.path.join(tempfile.mkdtemp(), "uji.db")
    db = antrean_buka(path)
    data = {"alat_id": 1, "waktu_mulai": "2026-12-01 08:00:00", "waktu_selesai": "2026-12-01 08:10:00", "durasi": 600}
    antrean_tambah(db, dict(data, kode_sesi="a"))
    antrean_tambah(db, dict(data, kode_sesi="b"))
    antrean_tambah(db, dict(data, kode_sesi="b"))
    periksa("kode sesi sama tidak disimpan dua kali", antrean_jumlah(db) == 2)
    id_, d = antrean_terdepan(db)
    periksa("dikirim urut dari yang terlama", d["kode_sesi"] == "a")
    antrean_selesai(db, id_)
    db.close()
    db = antrean_buka(path)
    periksa("data tetap ada setelah program dibuka ulang", antrean_jumlah(db) == 1)
    id_, d = antrean_terdepan(db)
    antrean_pindah_ke_gagal(db, id_, d, "alat_id tidak ada")
    periksa("data yang ditolak server dipindah ke tabel gagal", antrean_jumlah(db) == 0 and antrean_jumlah_gagal(db) == 1)


if __name__ == "__main__":
    uji_zona()
    uji_sesi()
    uji_antrean()
    print(f"\nHasil: {HASIL['lolos']} lolos, {HASIL['gagal']} gagal")
    raise SystemExit(1 if HASIL["gagal"] else 0)

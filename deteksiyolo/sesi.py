"""
Logika zona & sesi penggunaan alat (procedural, tanpa class).

Aturan (sesuai BAB II 2.5):
  R_j = |B ∩ Z_j| / |B|          rasio luas kotak orang B yang berada di zona alat Z_j
  Orang dianggap berada di alat j bila  confidence >= c_min  dan  R_j >= r_min
  Sesi DIMULAI setelah kehadiran terus-menerus >= T_min detik
  Sesi BERAKHIR setelah ketidakhadiran terus-menerus >= T_jeda detik
  d = t_selesai - t_mulai  (t_selesai = saat terakhir orang terlihat)

Status satu alat disimpan dalam dictionary:
  {"alat": nama, "t_min": .., "t_jeda": .., "hadir_sejak": None, "terakhir_hadir": None, "aktif": False}
Sesi yang selesai berupa dictionary:
  {"alat": nama, "waktu_mulai": t, "waktu_selesai": t, "durasi": detik}
"""


def rasio_zona(box, zona):
    """box & zona = (x1, y1, x2, y2). Mengembalikan |B ∩ Z| / |B|."""
    bx1, by1, bx2, by2 = box
    zx1, zy1, zx2, zy2 = zona
    luas_b = max(0.0, bx2 - bx1) * max(0.0, by2 - by1)
    if luas_b == 0:
        return 0.0
    ix = max(0.0, min(bx2, zx2) - max(bx1, zx1))
    iy = max(0.0, min(by2, zy2) - max(by1, zy1))
    return (ix * iy) / luas_b


def alat_terisi(deteksi, zona, r_min, c_min):
    """deteksi = list (box, conf). True bila ada orang yang memenuhi syarat di zona."""
    for box, conf in deteksi:
        if conf >= c_min and rasio_zona(box, zona) >= r_min:
            return True
    return False


def buat_status_alat(nama, t_min, t_jeda):
    """Status awal satu alat: kosong."""
    return {"alat": nama, "t_min": t_min, "t_jeda": t_jeda,
            "hadir_sejak": None, "terakhir_hadir": None, "aktif": False}


def buat_sesi(st):
    mulai, selesai = st["hadir_sejak"], st["terakhir_hadir"]
    return {"alat": st["alat"], "waktu_mulai": mulai, "waktu_selesai": selesai, "durasi": selesai - mulai}


def reset_status(st):
    st["hadir_sejak"] = None
    st["terakhir_hadir"] = None
    st["aktif"] = False


def perbarui_status(st, hadir, t):
    """
    Dipanggil setiap frame diproses.
    Mengembalikan dictionary sesi bila sebuah sesi baru selesai, selain itu None.
    """
    if hadir:
        if st["hadir_sejak"] is None:              # orang mulai terdeteksi
            st["hadir_sejak"] = t
        st["terakhir_hadir"] = t
        if not st["aktif"] and t - st["hadir_sejak"] >= st["t_min"]:
            st["aktif"] = True                     # kehadiran >= T_min -> sesi dimulai
        return None

    if st["hadir_sejak"] is None:                  # alat memang kosong
        return None

    if t - st["terakhir_hadir"] >= st["t_jeda"]:   # tidak hadir >= T_jeda
        sesi = buat_sesi(st) if st["aktif"] else None   # calon sesi < T_min dibuang (hanya lewat)
        reset_status(st)
        return sesi
    return None                                    # jeda singkat: sesi belum berakhir


def tutup_paksa(st):
    """Dipanggil saat program berhenti / kamera mati lama agar sesi aktif tidak hilang."""
    sesi = buat_sesi(st) if st["aktif"] and st["hadir_sejak"] is not None else None
    reset_status(st)
    return sesi

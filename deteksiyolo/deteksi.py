"""
SMART GYM — Pemantauan penggunaan alat dengan YOLOv8n (procedural, tanpa class)
------------------------------------------------------------------------------
  1. Membaca video MJPEG dari ESP32-CAM (atau webcam/HP/file video untuk uji)
  2. YOLOv8n (pretrained COCO) mendeteksi kelas 'person'
  3. Menghitung R_j tiap zona alat dan menentukan sesi (T_min, T_jeda)
  4. Sesi yang selesai disimpan ke antrean SQLite lalu dikirim ke POST /api/sesi.php
  5. Heartbeat ke POST /api/heartbeat.php tiap 60 detik (status Online di dashboard)

Privasi: frame hanya diproses di memori. Tidak ada gambar yang disimpan,
         tidak ada pengenalan wajah atau identitas.

Jalankan:  python deteksi.py [config.json]
"""
import json
import logging
import os
import signal
import sys
import threading
import time
from datetime import datetime
from logging.handlers import RotatingFileHandler

import cv2
import requests
from ultralytics import YOLO

from antrean import (antrean_buka, antrean_jumlah, antrean_jumlah_gagal, antrean_pindah_ke_gagal,
                     antrean_selesai, antrean_tambah, antrean_tandai_percobaan, antrean_terdepan)
from sesi import alat_terisi, buat_status_alat, perbarui_status, tutup_paksa

VERSI = "1.2.0"
DIR = os.path.dirname(os.path.abspath(__file__))
CONFIG = sys.argv[1] if len(sys.argv) > 1 else os.path.join(DIR, "config.json")

# ================================================================ konfigurasi
with open(CONFIG, encoding="utf-8") as f:
    CFG = json.load(f)

WAJIB = ["stream_url", "model", "c_min", "r_min", "t_min_detik", "t_jeda_detik", "zona"]
kurang = [k for k in WAJIB if k not in CFG]
if kurang:
    sys.exit(f"config tidak lengkap, kurang: {', '.join(kurang)}")
if CFG.get("kirim_ke_server", True):
    if len(CFG.get("device_token", "")) < 16:
        sys.exit("device_token di config kosong atau kurang dari 16 karakter")
    if not CFG.get("api_base"):
        sys.exit("api_base di config belum diisi, contoh: http://192.168.1.3/smartgym/api")

DEVICE_ID = CFG.get("device_id", "deteksi-1")
KAMERA_ID = CFG.get("kamera_id", "kamera-1")
API_BASE = CFG.get("api_base", "").rstrip("/")
ZONA = CFG["zona"]
BATAS_KAMERA_HILANG = CFG.get("batas_kamera_hilang_detik", 60)

# ================================================================ log ke file
os.makedirs(os.path.join(DIR, "logs"), exist_ok=True)
log = logging.getLogger("smartgym")
log.setLevel(logging.INFO)
_format = logging.Formatter("%(asctime)s [%(levelname)s] %(message)s", "%Y-%m-%d %H:%M:%S")
_file = RotatingFileHandler(os.path.join(DIR, "logs", "deteksi.log"), maxBytes=2_000_000, backupCount=5, encoding="utf-8")
_file.setFormatter(_format)
_layar = logging.StreamHandler()
_layar.setFormatter(_format)
log.addHandler(_file)
log.addHandler(_layar)

# ================================================================ data bersama antar-thread
DB = antrean_buka(os.path.join(DIR, CFG.get("file_antrean", "antrean.db")))
STATUS_ALAT = {z["alat_id"]: buat_status_alat(z["nama"], CFG["t_min_detik"], CFG["t_jeda_detik"]) for z in ZONA}
BERHENTI = threading.Event()
STATISTIK = {"fps": 0.0, "frame_terakhir": 0.0}
VIDEO = {"frame": None, "waktu": 0.0, "kunci": threading.Lock()}


def iso(t):
    return datetime.fromtimestamp(t).strftime("%Y-%m-%d %H:%M:%S")


def header_api():
    return {"X-Device-Token": CFG.get("device_token", ""), "Accept": "application/json"}


# ================================================================ simpan & kirim sesi
def simpan_sesi(alat_id, sesi):
    log.info(f"[SESI] {sesi['alat']}: {iso(sesi['waktu_mulai'])} - {iso(sesi['waktu_selesai'])} "
             f"({round(sesi['durasi'])} dtk)")
    if not CFG.get("kirim_ke_server", True):
        return
    antrean_tambah(DB, {
        "kode_sesi": f"{DEVICE_ID}-{alat_id}-{int(sesi['waktu_mulai'])}",
        "alat_id": alat_id,
        "waktu_mulai": iso(sesi["waktu_mulai"]),
        "waktu_selesai": iso(sesi["waktu_selesai"]),
        "durasi": round(sesi["durasi"]),
    })


def pekerja_kirim():
    """Thread: kirim antrean satu per satu ke server; bila gagal, coba lagi makin jarang."""
    jeda = 2
    while not BERHENTI.is_set():
        item = antrean_terdepan(DB)
        if item is None:
            BERHENTI.wait(1)
            continue
        id_, data = item
        try:
            r = requests.post(f"{API_BASE}/sesi.php", json=data, headers=header_api(), timeout=10)
            if r.status_code in (200, 201):
                antrean_selesai(DB, id_)
                jeda = 2
                continue
            if r.status_code == 422:
                log.error(f"[API] sesi ditolak validasi, dipindah ke tabel gagal: {r.text}")
                antrean_pindah_ke_gagal(DB, id_, data, r.text)
                continue
            if r.status_code == 401:
                log.error("[API] token perangkat salah. Samakan device_token dengan DEVICE_TOKEN di config.php")
            else:
                log.warning(f"[API] gagal kirim sesi, kode {r.status_code}")
        except requests.RequestException as e:
            log.warning(f"[API] server tidak terjangkau: {e.__class__.__name__}")
        antrean_tandai_percobaan(DB, id_)
        BERHENTI.wait(jeda)
        jeda = min(jeda * 2, 60)


def pekerja_heartbeat():
    """Thread: lapor status program deteksi (dan kamera bila video terbaca) tiap 60 detik."""
    while not BERHENTI.is_set():
        kamera_ok = time.time() - STATISTIK["frame_terakhir"] < 10
        info = {"versi": VERSI, "fps": round(STATISTIK["fps"], 1), "antrean": antrean_jumlah(DB),
                "gagal": antrean_jumlah_gagal(DB), "kamera_ok": kamera_ok}
        try:
            requests.post(f"{API_BASE}/heartbeat.php", headers=header_api(), timeout=10,
                          json={"device_id": DEVICE_ID, "jenis": "deteksi", "info": info})
            if kamera_ok:
                requests.post(f"{API_BASE}/heartbeat.php", headers=header_api(), timeout=10,
                              json={"device_id": KAMERA_ID, "jenis": "kamera", "info": {"sumber": "stream terbaca"}})
        except requests.RequestException:
            log.warning("[HEARTBEAT] server tidak terjangkau")
        BERHENTI.wait(CFG.get("heartbeat_detik", 60))


# ================================================================ pembaca video
def pekerja_video(url):
    """Thread: baca video terus-menerus, simpan hanya frame terbaru di VIDEO."""
    while not BERHENTI.is_set():
        cap = cv2.VideoCapture(url)          # URL stream, nomor webcam, atau path file video
        if not cap.isOpened():
            log.warning("[CAM] video tidak terbuka, coba lagi 5 dtk")
            BERHENTI.wait(5)
            continue
        log.info("[CAM] video terhubung")
        while not BERHENTI.is_set():
            ok, frame = cap.read()
            if not ok:
                log.warning("[CAM] video terputus, menyambung ulang")
                break
            with VIDEO["kunci"]:
                VIDEO["frame"], VIDEO["waktu"] = frame, time.time()
        cap.release()
        BERHENTI.wait(2)


def ambil_frame():
    """Salinan frame terbaru dan waktunya: (frame, waktu) atau (None, 0)."""
    with VIDEO["kunci"]:
        if VIDEO["frame"] is None:
            return None, 0.0
        return VIDEO["frame"].copy(), VIDEO["waktu"]


# ================================================================ deteksi & tampilan
def deteksi_orang(model, frame):
    """Jalankan YOLOv8n, kembalikan list (box, confidence) kelas person."""
    hasil = model.predict(frame, classes=[0], conf=CFG["c_min"], imgsz=CFG.get("imgsz", 640), verbose=False)[0]
    return [(tuple(b.xyxy[0].tolist()), float(b.conf[0])) for b in hasil.boxes]


def proses_zona(deteksi, t):
    """Perbarui status setiap alat; simpan sesi yang selesai."""
    for z in ZONA:
        hadir = alat_terisi(deteksi, z["kotak"], CFG["r_min"], CFG["c_min"])
        sesi = perbarui_status(STATUS_ALAT[z["alat_id"]], hadir, t)
        if sesi:
            simpan_sesi(z["alat_id"], sesi)


def tutup_semua_sesi():
    for z in ZONA:
        sesi = tutup_paksa(STATUS_ALAT[z["alat_id"]])
        if sesi:
            simpan_sesi(z["alat_id"], sesi)


def tampilkan(frame, deteksi):
    """Jendela pemantauan (hanya bila tampilkan_jendela = true). False bila tombol q ditekan."""
    for (x1, y1, x2, y2), c in deteksi:
        cv2.rectangle(frame, (int(x1), int(y1)), (int(x2), int(y2)), (255, 140, 0), 2)
        cv2.putText(frame, f"person {c:.2f}", (int(x1), int(y1) - 5), cv2.FONT_HERSHEY_SIMPLEX, 0.5, (255, 140, 0), 1)
    for z in ZONA:
        st = STATUS_ALAT[z["alat_id"]]
        if st["aktif"]:
            warna, teks = (0, 0, 255), "DIPAKAI"
        elif st["hadir_sejak"] is not None:
            warna, teks = (0, 200, 255), "terdeteksi"
        else:
            warna, teks = (0, 200, 0), "kosong"
        x1, y1, x2, y2 = z["kotak"]
        cv2.rectangle(frame, (x1, y1), (x2, y2), warna, 2)
        cv2.putText(frame, f'{z["nama"]}: {teks}', (x1 + 4, y1 + 18), cv2.FONT_HERSHEY_SIMPLEX, 0.55, warna, 2)
    cv2.imshow("Smart Gym - Pemantauan Alat", frame)
    return cv2.waitKey(1) & 0xFF != ord("q")


def minta_berhenti(*_):
    BERHENTI.set()


# ================================================================ program utama
def main():
    log.info(f"Smart Gym deteksi v{VERSI} mulai, config: {CONFIG}, {len(ZONA)} zona")
    signal.signal(signal.SIGINT, minta_berhenti)
    signal.signal(signal.SIGTERM, minta_berhenti)

    path_model = os.path.join(DIR, CFG["model"])
    model = YOLO(path_model if os.path.exists(path_model) else CFG["model"])

    threading.Thread(target=pekerja_video, args=(CFG["stream_url"],), daemon=True).start()
    if CFG.get("kirim_ke_server", True):
        threading.Thread(target=pekerja_kirim, daemon=True).start()
        threading.Thread(target=pekerja_heartbeat, daemon=True).start()
        log.info(f"Antrean tersimpan: {antrean_jumlah(DB)} sesi menunggu dikirim")
    else:
        log.info("Mode uji: sesi tidak dikirim ke server (kirim_ke_server = false)")

    jendela = CFG.get("tampilkan_jendela", False)
    jeda = CFG.get("proses_tiap_detik", 0.5)
    kamera_hilang_sejak = None
    jumlah_frame, t_fps = 0, time.time()

    while not BERHENTI.is_set():
        t0 = time.time()
        frame, waktu_frame = ambil_frame()

        # Kamera tidak mengirim frame baru: bekukan sesi, tutup bila terlalu lama
        if frame is None or t0 - waktu_frame > 5:
            if kamera_hilang_sejak is None:
                kamera_hilang_sejak = t0
            elif t0 - kamera_hilang_sejak > BATAS_KAMERA_HILANG:
                tutup_semua_sesi()
                kamera_hilang_sejak = t0
            BERHENTI.wait(0.5)
            continue
        kamera_hilang_sejak = None
        STATISTIK["frame_terakhir"] = waktu_frame

        try:
            deteksi = deteksi_orang(model, frame)
        except Exception as e:                    # galat model tidak boleh menghentikan program
            log.exception(f"[YOLO] gagal memproses frame: {e}")
            BERHENTI.wait(1)
            continue

        proses_zona(deteksi, waktu_frame)

        jumlah_frame += 1
        if time.time() - t_fps >= 10:
            STATISTIK["fps"] = jumlah_frame / (time.time() - t_fps)
            jumlah_frame, t_fps = 0, time.time()

        if jendela and not tampilkan(frame, deteksi):
            break

        BERHENTI.wait(max(0.0, jeda - (time.time() - t0)))

    log.info("Menghentikan program, menutup sesi yang masih berjalan")
    BERHENTI.set()
    tutup_semua_sesi()
    log.info(f"{antrean_jumlah(DB)} sesi tersimpan di antrean dan akan dikirim saat program berjalan lagi")
    if jendela:
        cv2.destroyAllWindows()


if __name__ == "__main__":
    main()

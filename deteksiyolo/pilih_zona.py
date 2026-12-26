"""
Alat bantu menentukan zona alat (Z_j) langsung dari tampilan ESP32-CAM.
Cara pakai:  python pilih_zona.py
  - Seret kotak di sekitar area alat, tekan ENTER/SPASI untuk menyimpan satu zona
  - Ketik nama alat & ID alat (sama dengan ID di menu Alat pada dashboard)
  - Ulangi untuk alat lain; tekan ESC pada jendela seleksi untuk selesai
Hasil langsung ditulis ke config.json (bagian "zona").
"""
import json
import cv2

import sys
CONFIG = sys.argv[1] if len(sys.argv) > 1 else "config.json"
with open(CONFIG, encoding="utf-8") as f:
    cfg = json.load(f)

cap = cv2.VideoCapture(cfg["stream_url"])
for _ in range(15):                    # lewati beberapa frame awal (webcam sering gelap di awal)
    ok, frame = cap.read()
cap.release()
if not ok:
    raise SystemExit("Tidak bisa membaca stream. Cek stream_url (IP ESP32-CAM, angka webcam, atau path video)")

zona = []
while True:
    tampil = frame.copy()
    for z in zona:
        x1, y1, x2, y2 = z["kotak"]
        cv2.rectangle(tampil, (x1, y1), (x2, y2), (0, 200, 0), 2)
        cv2.putText(tampil, z["nama"], (x1 + 4, y1 + 18), cv2.FONT_HERSHEY_SIMPLEX, 0.6, (0, 200, 0), 2)
    x, y, w, h = cv2.selectROI("Pilih zona alat (ESC = selesai)", tampil, showCrosshair=False)
    if w == 0 or h == 0:
        break
    nama = input("Nama alat: ").strip()
    alat_id = int(input("ID alat (dari dashboard): ").strip())
    zona.append({"alat_id": alat_id, "nama": nama, "kotak": [int(x), int(y), int(x + w), int(y + h)]})

cv2.destroyAllWindows()
if zona:
    cfg["zona"] = zona
    with open(CONFIG, "w", encoding="utf-8") as f:
        json.dump(cfg, f, indent=2, ensure_ascii=False)
    print(f"{len(zona)} zona disimpan ke {CONFIG}")

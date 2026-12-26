"""
Antrean pengiriman sesi yang tersimpan di file SQLite (procedural, tanpa class).
Sesi yang belum berhasil dikirim tetap tersimpan walaupun program dihentikan,
laptop mati, atau server sedang tidak bisa dihubungi.

Pemakaian:
  db = antrean_buka("antrean.db")
  antrean_tambah(db, data)
  item = antrean_terdepan(db)      # (id, data) atau None
  antrean_selesai(db, id)
"""
import json
import sqlite3
import threading
import time

_kunci = threading.Lock()   # satu kunci untuk semua akses antrean (dipakai beberapa thread)


def antrean_buka(path="antrean.db"):
    db = sqlite3.connect(path, check_same_thread=False)
    db.execute("PRAGMA journal_mode=WAL")
    db.execute(
        "CREATE TABLE IF NOT EXISTS antrean ("
        " id INTEGER PRIMARY KEY AUTOINCREMENT,"
        " kode_sesi TEXT UNIQUE,"
        " payload TEXT NOT NULL,"
        " percobaan INTEGER DEFAULT 0,"
        " dibuat REAL NOT NULL)"
    )
    db.execute(
        "CREATE TABLE IF NOT EXISTS gagal ("
        " id INTEGER PRIMARY KEY AUTOINCREMENT,"
        " payload TEXT NOT NULL, alasan TEXT, waktu REAL NOT NULL)"
    )
    db.commit()
    return db


def antrean_tambah(db, data):
    """Simpan sesi. Sesi dengan kode_sesi yang sama hanya disimpan sekali."""
    with _kunci:
        db.execute(
            "INSERT OR IGNORE INTO antrean (kode_sesi, payload, dibuat) VALUES (?, ?, ?)",
            (data.get("kode_sesi"), json.dumps(data), time.time()),
        )
        db.commit()


def antrean_terdepan(db):
    """Sesi tertua yang belum terkirim: (id, data) atau None."""
    with _kunci:
        baris = db.execute("SELECT id, payload FROM antrean ORDER BY id LIMIT 1").fetchone()
    if baris is None:
        return None
    return baris[0], json.loads(baris[1])


def antrean_selesai(db, id_):
    with _kunci:
        db.execute("DELETE FROM antrean WHERE id = ?", (id_,))
        db.commit()


def antrean_tandai_percobaan(db, id_):
    with _kunci:
        db.execute("UPDATE antrean SET percobaan = percobaan + 1 WHERE id = ?", (id_,))
        db.commit()


def antrean_pindah_ke_gagal(db, id_, data, alasan):
    """Data yang ditolak server (mis. alat_id salah) dipindah agar antrean tidak macet."""
    with _kunci:
        db.execute("INSERT INTO gagal (payload, alasan, waktu) VALUES (?, ?, ?)",
                   (json.dumps(data), alasan[:500], time.time()))
        db.execute("DELETE FROM antrean WHERE id = ?", (id_,))
        db.commit()


def antrean_jumlah(db):
    with _kunci:
        return db.execute("SELECT COUNT(*) FROM antrean").fetchone()[0]


def antrean_jumlah_gagal(db):
    with _kunci:
        return db.execute("SELECT COUNT(*) FROM gagal").fetchone()[0]

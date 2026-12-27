"""Klien eksternal Python: contoh pemakaian API secara singkat.

Pakai: python klien/klien_python.py   (server API harus sudah menyala)
"""
import os
import re
import sys
from pathlib import Path

import requests

ENV = Path(__file__).resolve().parent.parent / "api" / ".env"


def konfigurasi(nama, bawaan=""):
    """Ambil dari environment; bila kosong, baca api/.env di komputer yang sama."""
    if os.environ.get(nama):
        return os.environ[nama]
    cocok = re.search(rf"^{nama}=(.+)$", ENV.read_text("utf-8"), re.M) if ENV.exists() else None
    return cocok.group(1).strip() if cocok else bawaan


ALAMAT = konfigurasi("API_URL", "http://127.0.0.1:8000")
KEPALA = {"X-API-Key": konfigurasi("API_KEY_ADMIN")}


def kirim(metode, path, body=None):
    try:
        r = requests.request(metode, ALAMAT + path, json=body, headers=KEPALA, timeout=(2, 5))
    except requests.Timeout:
        sys.exit(f"{metode} {path}: timeout. Hasil di server belum pasti, periksa dulu sebelum mengulang.")
    except requests.ConnectionError:
        sys.exit(f"{metode} {path}: server tidak terjangkau.")
    print(f"\n> {metode} {ALAMAT}{path}\n  status : {r.status_code}\n  respons: {r.text}")
    return r


if __name__ == "__main__":
    r = kirim("POST", "/api/v1/artikel", {"judul": "Artikel dari Klien Python", "konten": "Dikirim lewat requests.", "kategori": "Info Karakter"})
    if r.status_code != 201:
        sys.exit("POST gagal, contoh dihentikan.")
    id_ = r.json()["data"]["id"]
    kirim("GET", f"/api/v1/artikel/{id_}")
    kirim("PATCH", f"/api/v1/artikel/{id_}", {"status": "publish"})
    kirim("DELETE", f"/api/v1/artikel/{id_}")
    kirim("GET", f"/api/v1/audit-log?resource_id={id_}")

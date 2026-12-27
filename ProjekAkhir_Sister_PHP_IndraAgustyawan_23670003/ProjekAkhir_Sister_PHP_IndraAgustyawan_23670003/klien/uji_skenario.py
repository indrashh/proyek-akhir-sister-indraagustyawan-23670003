"""Uji menyeluruh API. Menyalakan servernya sendiri dengan database dan kunci sementara,
jadi data di api/storage/curata.sqlite tidak tersentuh. Hasil ditulis ke folder bukti/.

Pakai: python klien/uji_skenario.py
"""
import json
import os
import secrets
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import threading
import time
from datetime import datetime
from pathlib import Path

import requests

AKAR = Path(__file__).resolve().parent.parent
BUKTI = AKAR / "bukti"
PORT, PORT_RUSAK, PORT_MATI = 8088, 8089, 8090
URL = f"http://127.0.0.1:{PORT}"
API = "/api/v1/artikel"
ADMIN, PEMBACA = secrets.token_hex(24), secrets.token_hex(24)
SAMARAN = {ADMIN: "<KUNCI_ADMIN>", PEMBACA: "<KUNCI_PEMBACA>"}
TMP = Path(tempfile.mkdtemp(prefix="uji_curata_"))
DB = TMP / "uji.sqlite"

hasil = []          # baris tabel skenario
berkas_log = None   # berkas log yang sedang ditulis


def tulis(teks=""):
    print(teks)
    berkas_log.write(teks + "\n")


def buka_log(nama, judul):
    global berkas_log
    if berkas_log:
        berkas_log.close()
    berkas_log = open(BUKTI / nama, "w", encoding="utf-8")
    tulis(f"=== {judul} ===\nDijalankan {datetime.now():%Y-%m-%d %H:%M:%S}, klien Python {sys.version.split()[0]} (requests {requests.__version__})")


def lingkungan(db, log):
    return {**os.environ, "APP_ENV": "development", "DB_PATH": str(db), "LOG_PATH": str(log),
            "API_KEY_ADMIN": ADMIN, "API_KEY_PEMBACA": PEMBACA}


def nyalakan(port=PORT, db=DB, log=TMP / "server.log"):
    p = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", "api/public", "api/public/index.php"],
                         cwd=AKAR, env=lingkungan(db, log), stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    for _ in range(50):
        try:
            requests.get(f"http://127.0.0.1:{port}/api/v1/health", timeout=2)
            return p
        except requests.RequestException:
            time.sleep(0.1)
    p.kill()
    raise RuntimeError(f"Server di port {port} tidak menyala")


def matikan(p):
    p.kill()
    p.wait()


def kirim(metode, path, *, kunci=ADMIN, body=None, mentah=None, header=None, timeout=5, dasar=URL):
    """Mengirim satu request dan mencatatnya. Mengembalikan Response, atau exception bila tak ada respons."""
    h = dict(header or {})
    if kunci:
        h["X-API-Key"] = kunci
    if body is not None:
        mentah = json.dumps(body, ensure_ascii=False)
        h.setdefault("Content-Type", "application/json")
    tulis(f"\n> {metode} {dasar}{path}")
    for k, v in h.items():
        tulis(f"> {k}: {SAMARAN.get(v, v)}")
    if mentah is not None:
        tulis(f"> body: {mentah if len(mentah) < 600 else mentah[:60] + f'... ({len(mentah)} byte)'}")
    mulai = time.perf_counter()
    try:
        r = requests.request(metode, dasar + path, data=mentah.encode() if mentah is not None else None, headers=h, timeout=timeout)
    except requests.RequestException as e:
        tulis(f"< TIDAK ADA RESPONS: {type(e).__name__} setelah {time.perf_counter() - mulai:.2f} detik (timeout klien {timeout} detik)")
        return e
    tulis(f"< HTTP {r.status_code} {r.reason} ({time.perf_counter() - mulai:.3f} detik)")
    for k in ("Content-Type", "Allow", "Location", "WWW-Authenticate", "Idempotency-Replayed", "X-Request-Id"):
        if k in r.headers:
            tulis(f"< {k}: {r.headers[k]}")
    tulis(f"< {r.text}")
    return r


def cek(skenario, harapan, nyata, lulus=None):
    lulus = harapan == nyata if lulus is None else lulus
    hasil.append({"no": len(hasil) + 1, "skenario": skenario, "harapan": str(harapan), "hasil": str(nyata), "lulus": lulus})
    tulis(f"[{'LULUS' if lulus else 'GAGAL'}] {skenario}: harapan {harapan}, hasil {nyata}")


def status(r):
    return r.status_code if isinstance(r, requests.Response) else type(r).__name__


def tampilkan_tabel(sql, param=()):
    """Membaca langsung berkas SQLite, tidak lewat API."""
    with sqlite3.connect(DB) as c:
        kursor = c.execute(sql, param)
        tulis(f"\nsqlite> {sql} {param or ''}")
        tulis(" | ".join(k[0] for k in kursor.description))
        baris = kursor.fetchall()
        for b in baris:
            tulis(" | ".join("NULL" if x is None else str(x) for x in b))
    c.close()
    return baris


ARTIKEL = {"judul": "Kenapa Alur Lambat Bisa Menarik", "konten": "Tempo pelan memberi ruang bagi karakter.", "kategori": "Review Anime", "status": "draft"}


def uji_kontrak():
    buka_log("01_kontrak_http.log", "KONTRAK HTTP, VALIDASI, DAN AKSES")
    cek("GET health tanpa kunci", 200, status(kirim("GET", "/api/v1/health", kunci=None)))
    r = kirim("GET", API + "?per_halaman=2")
    cek("GET daftar artikel", 200, status(r))
    r = kirim("POST", API, body=ARTIKEL)
    cek("POST artikel valid", 201, status(r))
    id_ = r.json()["data"]["id"]
    satu = f"{API}/{id_}"
    cek("GET satu artikel", 200, status(kirim("GET", satu)))
    cek("PUT ganti seluruh isi", 200, status(kirim("PUT", satu, body={**ARTIKEL, "judul": "Judul Diganti PUT"})))
    cek("PATCH ubah status saja", 200, status(kirim("PATCH", satu, body={"status": "publish"})))
    cek("DELETE artikel", 200, status(kirim("DELETE", satu)))
    cek("GET artikel yang sudah dihapus", 404, status(kirim("GET", satu)))
    cek("DELETE diulang", 404, status(kirim("DELETE", satu)))
    cek("Endpoint tidak dikenal", 404, status(kirim("GET", "/api/v1/tidak-ada")))
    cek("Tanpa X-API-Key", 401, status(kirim("POST", API, kunci=None, body=ARTIKEL)))
    cek("X-API-Key salah", 401, status(kirim("GET", API, kunci="kunci-salah")))
    cek("Kunci pembaca mencoba POST", 403, status(kirim("POST", API, kunci=PEMBACA, body=ARTIKEL)))
    cek("Kunci pembaca membuka draft (ID 4)", 404, status(kirim("GET", f"{API}/4", kunci=PEMBACA)))
    cek("DELETE pada koleksi", 405, status(kirim("DELETE", API)))
    cek("Content-Type text/plain", 415, status(kirim("POST", API, mentah="judul=abc", header={"Content-Type": "text/plain"})))
    cek("JSON rusak", 400, status(kirim("POST", API, mentah='{"judul": "abc",', header={"Content-Type": "application/json"})))
    cek("JSON bukan objek", 400, status(kirim("POST", API, mentah="[1,2]", header={"Content-Type": "application/json"})))
    cek("Field wajib tidak lengkap", 400, status(kirim("POST", API, body={"judul": "Tanpa konten"})))
    cek("Tipe data salah", 400, status(kirim("POST", API, body={**ARTIKEL, "judul": 123})))
    cek("Kategori dan status di luar aturan", 400, status(kirim("POST", API, body={**ARTIKEL, "kategori": "Olahraga", "status": "arsip"})))
    cek("Field asing (mencoba mengisi id)", 400, status(kirim("POST", API, body={**ARTIKEL, "id": 1})))
    cek("Parameter query salah", 400, status(kirim("GET", API + "?halaman=abc")))
    cek("Body lebih dari 1 MB", 413, status(kirim("POST", API, body={**ARTIKEL, "konten": "x" * 1_100_000})))
    with sqlite3.connect(DB) as c:
        jumlah = c.execute("SELECT COUNT(*) FROM artikels").fetchone()[0]
    c.close()
    cek("Jumlah artikel tetap 4 setelah semua request gagal", 4, jumlah)


def uji_persistensi(server):
    buka_log("02_persistensi.log", "PERSISTENSI SETELAH SERVER DIMATIKAN DAN DINYALAKAN LAGI")
    a = kirim("POST", API, body={**ARTIKEL, "judul": "Uji Persistensi A"}).json()["data"]["id"]
    b = kirim("POST", API, body={**ARTIKEL, "judul": "Uji Persistensi B"}).json()["data"]["id"]
    kirim("PATCH", f"{API}/{a}", body={"judul": "Uji Persistensi A (diubah)", "status": "publish"})
    kirim("DELETE", f"{API}/{b}")
    sebelum = kirim("GET", f"{API}/{a}").json()
    pid_lama = server.pid
    matikan(server)
    tulis(f"\n--- Proses server PID {pid_lama} dihentikan ---")
    cek("Server mati", "ConnectionError", status(kirim("GET", f"{API}/{a}", timeout=3)))
    server = nyalakan()
    tulis(f"\n--- Server dinyalakan lagi, PID baru {server.pid} ---")
    r = kirim("GET", f"{API}/{a}")
    cek("CREATE dan UPDATE tetap utuh", "identik", "identik" if r.json() == sebelum else "berbeda")
    cek("DELETE tetap terhapus", 404, status(kirim("GET", f"{API}/{b}")))
    tampilkan_tabel("SELECT id, judul, kategori, status, updated_at FROM artikels ORDER BY id")
    tampilkan_tabel("SELECT id, waktu, aksi, resource_id, aktor, status, http_status, ringkasan FROM audit_log WHERE resource_id IN (?, ?) ORDER BY id", (a, b))
    return server


def hitung(judul):
    return kirim("GET", API + "?cari=" + requests.utils.quote(judul)).json()["meta"]["total"]


def uji_gangguan():
    buka_log("03_gangguan.log", "PARTIAL FAILURE, TIMEOUT, DAN RETRY")
    tulis("\n--- A. Port tujuan mati ---")
    r = kirim("GET", API, dasar=f"http://127.0.0.1:{PORT_MATI}", timeout=5)
    cek("Port tujuan mati", "ConnectionError", status(r))

    tulis("\n--- B. POST timeout: klien menyerah 1,5 detik, server menunda respons 3 detik ---")
    lambat = {"X-Simulasi-Tunda": "3"}
    r = kirim("POST", API, body={**ARTIKEL, "judul": "Retry Ceroboh"}, header=lambat, timeout=1.5)
    cek("Klien timeout", "ReadTimeout", status(r))
    cek("Data tetap tersimpan walau klien melihat gagal", 1, hitung("Retry Ceroboh"))
    kirim("POST", API, body={**ARTIKEL, "judul": "Retry Ceroboh"})
    cek("Retry tanpa Idempotency-Key membuat data ganda", 2, hitung("Retry Ceroboh"))

    tulis("\n--- C. Skenario sama, memakai Idempotency-Key ---")
    idem = {"Idempotency-Key": secrets.token_hex(12)}
    body = {**ARTIKEL, "judul": "Retry Aman"}
    kirim("POST", API, body=body, header={**idem, **lambat}, timeout=1.5)
    r = kirim("POST", API, body=body, header=idem)
    cek("Retry dengan kunci sama", 201, status(r))
    cek("Data tetap satu", 1, hitung("Retry Aman"))
    cek("Kunci sama, isi berbeda", 409, status(kirim("POST", API, body={**body, "judul": "Isi Lain"}, header=idem)))

    tulis("\n--- D. Satu request lambat menahan request lain (php -S satu proses) ---")
    t = threading.Thread(target=lambda: requests.get(URL + API, headers={"X-API-Key": ADMIN, "X-Simulasi-Tunda": "3"}, timeout=10))
    normal = kirim("GET", "/api/v1/health", kunci=None).elapsed.total_seconds()
    t.start()
    time.sleep(0.3)
    tertahan = kirim("GET", "/api/v1/health", kunci=None, timeout=10).elapsed.total_seconds()
    t.join()
    cek("Request ringan ikut tertahan", "lebih dari 2 detik", f"{normal:.3f} menjadi {tertahan:.2f} detik", tertahan > 2)

    tulis("\n--- E. Berkas database rusak ---")
    rusak, log = TMP / "rusak.sqlite", TMP / "rusak.log"
    rusak.write_bytes(b"ini bukan berkas sqlite " * 100)
    s = nyalakan(PORT_RUSAK, rusak, log)
    try:
        log.write_text("", "utf-8")
        r = kirim("POST", API, body=ARTIKEL, dasar=f"http://127.0.0.1:{PORT_RUSAK}")
    finally:
        matikan(s)
    cek("Error database", 500, status(r))
    bocor = any(k in r.text.lower() for k in ("sqlite", "pdo", "select", "index.php"))
    cek("Respons 500 tidak membocorkan detail internal", "tidak bocor", "bocor" if bocor else "tidak bocor")
    tulis("\nIsi log server untuk kejadian yang sama:")
    tulis(log.read_text("utf-8").replace(str(AKAR), "<proyek>").replace(AKAR.as_posix(), "<proyek>").strip())


def rekam_tabel():
    buka_log("05_isi_tabel.log", "REKAMAN TABEL artikels DAN audit_log (dibaca langsung dari SQLite)")
    tampilkan_tabel("SELECT id, judul, slug, kategori, status, created_at, updated_at FROM artikels ORDER BY id")
    tampilkan_tabel("SELECT id, waktu, request_id, aksi, resource, resource_id, aktor, status, http_status, ringkasan FROM audit_log ORDER BY id")
    with sqlite3.connect(DB) as c:
        jumlah = dict(c.execute("SELECT status, COUNT(*) FROM audit_log GROUP BY status").fetchall())
    c.close()
    cek("audit_log memuat SUKSES, GAGAL, dan DIULANG", "DIULANG, GAGAL, SUKSES", ", ".join(sorted(jumlah)))


def main():
    BUKTI.mkdir(exist_ok=True)
    subprocess.run(["php", "api/database/init.php"], cwd=AKAR, env=lingkungan(DB, TMP / "server.log"), check=True)
    server = nyalakan()
    try:
        uji_kontrak()
        server = uji_persistensi(server)
        uji_gangguan()
        buka_log("04_klien_php.log", "KLIEN PHP cURL")
        p = subprocess.run(["php", "klien/klien_php.php"], cwd=AKAR, capture_output=True, text=True, encoding="utf-8",
                           env={**lingkungan(DB, TMP / "klien.log"), "API_URL": URL})
        tulis(p.stdout + p.stderr)
        cek("Klien PHP selesai dan data retry tetap satu", "ya", "ya" if p.returncode == 0 and "tersimpan: 1\n" in p.stdout else "tidak")
        rekam_tabel()
    finally:
        matikan(server)
        berkas_log.close()
        shutil.rmtree(TMP, ignore_errors=True)
    (BUKTI / "hasil_uji.json").write_text(json.dumps(hasil, ensure_ascii=False, indent=1), "utf-8")
    lulus = sum(h["lulus"] for h in hasil)
    print(f"\nLULUS {lulus} dari {len(hasil)}")
    sys.exit(lulus != len(hasil))


if __name__ == "__main__":
    main()

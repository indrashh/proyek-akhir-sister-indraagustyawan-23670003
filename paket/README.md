# Curata Pedia API

Layanan RESTful API berbasis JSON untuk domain artikel, dikembangkan dari aplikasi web Laravel **Curata Pedia**. API ini memakai PHP biasa dengan PDO SQLite, tanpa Composer dan tanpa folder dependensi.

## Kebutuhan
- PHP 8.2 atau lebih baru dengan ekstensi `pdo_sqlite`, `mbstring`, dan `curl`
- Python 3.9 atau lebih baru (untuk klien Python)
- Postman Desktop

## Menjalankan server
Jalankan dari folder ini (folder yang memuat README):

```
php api/database/init.php
php -S 127.0.0.1:8000 -t api/public api/public/index.php
```

Perintah pertama membuat `api/.env` berisi API key acak, tabel, dan 4 artikel awal. Cek dengan membuka http://127.0.0.1:8000/api/v1/health.

Untuk mengembalikan data awal: `php api/database/init.php --reset`

## Menjalankan klien
Buka terminal kedua, biarkan server tetap menyala:

```
pip install -r klien/requirements.txt
python klien/klien_python.py
php klien/klien_php.php
```

Klien membaca kunci dari `api/.env`. Untuk komputer lain, isi environment variable `API_URL` dan `API_KEY_ADMIN`.

## Uji menyeluruh
```
python klien/uji_skenario.py
```
Skrip ini menyalakan servernya sendiri di port 8088 dan 8089 dengan database sementara, menjalankan 40 pemeriksaan, lalu menulis ulang log di folder `bukti/`.

## Postman
1. Klik **Import**, pilih `postman/Curata_Pedia_API.postman_collection.json`.
2. Buka tab **Variables** pada koleksi. Isi `api_key_admin` dan `api_key_pembaca` dari `api/.env`.
3. Jalankan request 01 sampai 14 berurutan. ID artikel dari request 02 tersimpan otomatis.
4. Untuk simulasi timeout, atur **Settings > General > Request timeout** menjadi 3000 ms lalu kirim request 15. Kembalikan ke 0 setelah selesai.

## Endpoint
| Metode | URI | Akses | Sukses |
|---|---|---|---|
| GET | `/api/v1/health` | publik | 200 |
| GET | `/api/v1/artikel` | admin, pembaca | 200 |
| POST | `/api/v1/artikel` | admin | 201 |
| GET | `/api/v1/artikel/{id}` | admin, pembaca | 200 |
| PUT | `/api/v1/artikel/{id}` | admin | 200 |
| PATCH | `/api/v1/artikel/{id}` | admin | 200 |
| DELETE | `/api/v1/artikel/{id}` | admin | 200 |
| GET | `/api/v1/audit-log` | admin | 200 |

Pembaca hanya melihat artikel berstatus `publish`. Query daftar: `halaman`, `per_halaman`, `status`, `kategori`, `cari`. Query audit: `resource_id`, `limit`.

## Struktur
```
api/public/index.php     pintu masuk: routing, urutan pemeriksaan, penanganan error
api/src/                 logika bisnis, validasi, autentikasi, audit, database
api/database/            schema.sql, seed.sql, init.php
klien/                   klien PHP cURL, klien Python, skrip uji
postman/                 koleksi Postman
bukti/                   log hasil uji
laporan/                 laporan analisis
```

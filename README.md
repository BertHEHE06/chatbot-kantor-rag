# Chatbot Kantor

Chatbot internal untuk tanya aturan perusahaan/HR, data penjualan, dan gaji sesuai hak akses. Berjalan penuh di komputer sendiri (model lokal, tanpa layanan cloud).

Status: prototype dengan **data dummy**. Belum boleh dipakai dengan data asli sebelum bagian "Wajib sebelum data asli" diselesaikan.

## Isi folder

| Folder | Isi |
|---|---|
| `web` | Aplikasi Laravel: login, hak akses, database, tampilan chat, Excel |
| `ai` | Layanan Python (FastAPI): memahami pertanyaan dan mencari di SOP |
| `docs` | PDF SOP (tidak ikut Git) |

## Yang dibutuhkan

- PHP 8.3 dengan ekstensi `zip` aktif, dan Composer
- MySQL (misalnya dari Laragon)
- Node.js dan npm
- Python 3.12
- Ollama
- RAM 16 GB

## Pemasangan baru

Langkah ini hanya untuk komputer yang **belum** pernah dipasangi. Di komputer yang sudah jalan, jangan menimpa `.env`.

### 1. Model

```
ollama pull qwen3.5:9b
ollama pull bge-m3
```

Environment variable Windows yang dipakai (tutup dan buka lagi Ollama setelah mengubahnya):

| Nama | Nilai | Gunanya |
|---|---|---|
| `OLLAMA_NO_CLOUD` | `1` | Mematikan fitur cloud |
| `OLLAMA_KEEP_ALIVE` | `60m` | Model tetap di memori 60 menit, pertanyaan tidak lambat karena memuat ulang |

Untuk membebaskan memori: `ollama stop qwen3.5:9b`.

### 2. Database

Buat database kosong bernama `chatbot_kantor`.

### 3. Laravel

Dari folder `web`:

```
composer install
npm install
npm run build
copy .env.example .env
php artisan key:generate
```

Isi `DB_PASSWORD` di `.env`, lalu:

```
php artisan migrate --seed
```

### 4. Python

Dari folder `ai`:

```
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements.txt
```

Taruh PDF SOP (PDF berisi teks, bukan hasil scan) di folder `docs`, lalu buat indeksnya:

```
.\.venv\Scripts\python.exe indeks.py
```

Jangan memasukkan dokumen yang berisi data gaji atau data pribadi.

## Menyalakan

1. MySQL (Laragon) dan Ollama.
2. Terminal pertama, dari folder `ai`:
   ```
   .\.venv\Scripts\python.exe -m uvicorn main:app --port 8100
   ```
3. Terminal kedua, dari folder `web`:
   ```
   php artisan serve --port=8002
   ```
4. Buka `http://127.0.0.1:8002`.

Setelah mengubah `main.py`, `prompts.py`, atau `pintas.py`, restart uvicorn. Setelah mengubah class Tailwind di file blade, jalankan `npm run build` lalu refresh browser.

## Hak akses

| Role | SOP | Penjualan dan Excel | Gaji |
|---|---|---|---|
| Staff Sales | Ya | Seluruh tim sales | Milik sendiri |
| Manager Sales | Ya | Seluruh tim sales | Staff Sales dan milik sendiri |
| Staff IT | Ya | Tidak | Milik sendiri |
| Manager IT | Ya | Tidak | Staff IT dan milik sendiri |
| HR | Ya | Tidak | Semua |
| Admin | Tidak memakai chat | - | - |

Hak akses dicek di kode Laravel. Model tidak menyentuh database dan tidak melihat angka penjualan atau gaji.

## Akun dummy

Password semua akun: `password123`, domain `@contoh.test`.

`staff.sales`, `staff.sales2`, `staff.sales3`, `manager.sales`, `staff.it`, `staff.it2`, `staff.it3`, `manager.it`, `hr`, `admin`

## Contoh pertanyaan penjualan

- `penjualan bulan lalu`
- `detail transaksi bulan 9`
- `penjualan bulan 6-7`
- `penjualan per penjual bulan lalu`
- `penjualan citra bulan lalu`, lalu `kalau bulan ini?`

Tabel di chat menampilkan 10 baris per halaman, maksimal 500 baris. File Excel berisi semuanya, dalam tiga sheet: Rekap, Per Penjual, Detail.

## Batasan yang diketahui

- Satu pertanyaan berisi satu topik dan satu nama penjual.
- Kalimat relatif seperti "2 bulan setelah Juli" bisa dibaca sebagai satu bulan.
- Kolom Excel tidak bisa diubah lewat chat.
- Grafik, rincian per bulan, dan halaman upload dokumen belum ada.
- Jawaban butuh puluhan detik di komputer tanpa GPU, dan diproses satu per satu.

## Tes

Dari folder `web`:

```
php artisan test
```

Uji dengan model sungguhan, dari folder `ai` saat uvicorn dan Ollama menyala, satu per satu: `uji_sop.py`, `uji_sales.py`, `uji_gaji.py`, `uji_konteks.py`.

## Wajib sebelum data asli

1. Database diberi password.
2. Aplikasi memakai akun MySQL sendiri, bukan `root`, dengan hak seperlunya.
3. Semua akun dummy dan `password123` diganti.
4. `APP_DEBUG=false`.
5. Ollama dan FastAPI hanya di `127.0.0.1`. Hanya Laravel yang terbuka ke jaringan, lewat HTTPS dan web server (Apache atau Nginx), bukan `php artisan serve`.
6. Akses dan backup MySQL dibatasi, karena riwayat chat tersimpan di sana, termasuk jawaban gaji.
7. Jalankan `composer audit` dan cek lisensi model di ollama.com.

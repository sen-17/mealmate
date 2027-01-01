<div align="center">

# MealMate (Flask)

Aplikasi pemesanan katering harian berbasis paket langganan menggunakan Python Flask dan MySQL, dengan fitur inti lengkap untuk pelanggan dan admin.

![Python](https://img.shields.io/badge/Python-3-3776AB?style=flat-square&logo=python&logoColor=white)
![Flask](https://img.shields.io/badge/Flask-3.x-000000?style=flat-square&logo=flask&logoColor=white)
![MySQL/MariaDB](https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white)

</div>

## Fitur

### Pelanggan
- **Beranda** (`/`): menu hari ini (`Pagi`, `Siang`, `Malam`), daftar paket langganan, dan ringkasan ketersediaan kuota slot terdekat.
- **Menu Harian** (`/menu`): jadwal menu hari ini dan mingguan (Senin–Minggu) beserta daftar paket.
- **Akun**: registrasi dengan nama, email, nomor telepon (`/register`), login (`/login`), logout (`/logout`, POST + CSRF).
- **Pemesanan** (`/pesan/<package_id>`): pilih tanggal mulai (minimal H+1), slot, alamat, catatan; cek kuota real-time via `/api/kuota/<package_id>`.
- **Pembayaran** (`/bayar/<order_id>`): unggah bukti transfer JPG/PNG (maks. 2 MB) untuk pesanan `Belum Dibayar`, atau unggah ulang untuk `Ditolak` selama kuota tersedia dan tanggal mulai belum lewat. Dilengkapi batas waktu pembayaran.
- **Pesanan Saya** (`/pesanan-saya`): riwayat dengan pencarian (kode pesanan/nama paket) dan pagination; detail pesanan di `/pesanan/<order_id>`; pembatalan pesanan `Belum Dibayar` via `POST /pesanan/<order_id>/batal`.
- **Profil** (`/profil`): ubah nama, email (wajib konfirmasi kata sandi dan memaksa logout), nomor telepon, alamat; ubah kata sandi di `/profil/password`.

### Admin (`/admin`)
- **Dashboard**: ringkasan metrik (total pesanan, perlu verifikasi, aktif, total pendapatan `Aktif` + `Selesai`), daftar pesanan menunggu verifikasi, dan pesanan terbaru.
- **Pesanan** (`/admin/pesanan`): pencarian dan filter status/slot dengan pagination; detail di `/admin/pesanan/<order_id>`.
- **Verifikasi pembayaran**: terima (`Aktif`), tolak dengan alasan wajib (`Ditolak`, maks. 255 karakter), atau tandai selesai (`Aktif` → `Selesai`).
- **Master Menu** (`/admin/menu`): tambah/ubah/hapus menu (gambar JPG/PNG/WEBP opsional), pencarian, pagination; proteksi hapus jika menu terkait pesanan aktif.
- **Master Paket** (`/admin/paket`): tambah/ubah/hapus paket langganan (validasi harga, durasi, hari berlaku, nama unik), pencarian, pagination; proteksi hapus jika paket dipakai pesanan aktif.
- **Jadwal & Kuota** (`/admin/jadwal`): atur jadwal menu 14 hari ke depan (tambah/ubah/hapus), pengaturan batas kapasitas kuota per slot (`1`–`10000`, POST `/admin/kuota`).

## Teknologi

- **Backend:** Python 3, Flask (`>=3.0,<4.0`)
- **Database:** MySQL / MariaDB dengan driver `PyMySQL` (`>=1.1.0`)
- **Frontend:** Template Jinja2, Bootstrap 5 & Bootstrap Icons (aset lokal di `static/`)

## Prasyarat & Instalasi

1. **Siapkan database & tabel MySQL**
   Skrip ini membuat database `mealmate_flask`, user `mealmate`, serta seluruh tabelnya:
   ```bash
   # Linux / macOS
   sudo mysql < schema.sql

   # Windows (CMD/PowerShell, atau import schema.sql lewat phpMyAdmin di XAMPP/Laragon)
   mysql -u root -p < schema.sql
   ```
   *(Samakan password user `mealmate` dengan `DB_PASSWORD` di `.env`.)*

2. **Siapkan file environment**
   ```bash
   # Linux / macOS
   cp .env.example .env

   # Windows (CMD)
   copy .env.example .env
   ```
   Sesuaikan nilainya di `.env`:
   ```env
   SECRET_KEY=<kunci-rahasia-anda>
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=mealmate_flask
   DB_USER=mealmate
   DB_PASSWORD=<password-mysql-anda>
   FLASK_DEBUG=0
   ```

3. **Pasang dependensi Python**
   ```bash
   # Linux / macOS
   python3 -m venv .venv
   source .venv/bin/activate
   pip install -r requirements.txt

   # Windows (PowerShell)
   python -m venv .venv
   .venv\Scripts\Activate.ps1
   pip install -r requirements.txt
   ```

4. **Migrasi (khusus database lama), isi data & jalankan server**
   ```bash
   python migrate.py

   # Isi data demo lengkap (akun, 21 menu, 4 paket, jadwal 14 hari, 7 pesanan)
   python seed.py --demo

   # atau kosongkan semua tabel lalu isi ulang data demo
   python seed.py --reset --demo

   python app.py
   ```
   Buka `http://127.0.0.1:5000/` di browser (halaman admin di `/admin`).

   **Opsi `seed.py`:**
   | Perintah | Efek |
   | :--- | :--- |
   | `python seed.py` | Menyiapkan kuota default saja; data demo dilewati. |
   | `python seed.py --demo` | Mengisi data demo secara idempotent (aman dijalankan berulang). |
   | `python seed.py --reset` | Mengosongkan seluruh tabel aplikasi (data demo tidak diisi). |
   | `python seed.py --reset --demo` | Reset total lalu isi ulang data demo. |

## Akun Demo (`seed.py --demo`)

| Peran | Email | Password |
| :--- | :--- | :--- |
| Admin | `admin@mealmate.local` | `admin123` |
| Pelanggan | `nadia@mealmate.local` | `pelanggan123` |
| Pelanggan | `budi@mealmate.local` | `pelanggan123` |
| Pelanggan | `dewi@mealmate.local` | `pelanggan123` |

## Struktur Folder

```text
.
├── app.py              # App factory Flask (filter, CSRF, auto-sync, error handler, blueprint)
├── db.py               # Pemuat .env dan helper koneksi/query MySQL (timezone +07:00)
├── kuota.py            # Logika kuota, tanggal, deadline pembayaran, sinkronisasi status
├── validasi.py         # Validasi form/upload gambar, helper pagination
├── keamanan.py         # CSRF token, decorator login/admin, redirect aman
├── migrate.py          # Migrasi kolom idempoten (users.phone_number, users.address, packages.image)
├── routes/             # Blueprint: auth.py, customer.py, admin.py
├── seed.py             # Seed data: --demo (21 menu, 4 paket, jadwal 14 hari, 7 pesanan), --reset
├── schema.sql          # Skema database mealmate_flask (6 tabel)
├── requirements.txt    # Dependensi Python (Flask, PyMySQL)
├── .env.example        # Contoh konfigurasi environment
├── templates/          # Template HTML Jinja2 (customer + admin/)
└── static/             # Aset CSS, JS, font, gambar menu, dan unggahan bukti bayar
```

## Ringkasan Basis Data

Database `mealmate_flask` terdiri dari 6 tabel: `users`, `menus`, `packages`, `daily_menus`, `slot_quotas`, dan `orders`.

```mermaid
erDiagram
    users ||--o{ orders : "memiliki"
    packages ||--o{ orders : "dipesan pada"
    menus ||--o{ daily_menus : "dijadwalkan di"

    users {
        int user_id PK
        string email UK
        string phone_number
        text address
        enum role
    }
    menus {
        int menu_id PK
        string menu_name
        text description
        string image
    }
    packages {
        int package_id PK
        int price
        int duration_days
        enum applicable_days
        string image
    }
    daily_menus {
        int daily_menu_id PK
        date menu_date
        enum slot
        int menu_id FK
    }
    slot_quotas {
        enum slot PK
        int max_portions
    }
    orders {
        int order_id PK
        int user_id FK
        int package_id FK
        date start_date
        date end_date
        enum applicable_days
        enum slot
        enum status
        string payment_proof
        string rejection_reason
    }
```

## Alur Status Pesanan

```mermaid
stateDiagram-v2
    [*] --> Belum_Dibayar : Checkout pelanggan
    Belum_Dibayar : Belum Dibayar
    Menunggu_Verifikasi : Menunggu Verifikasi
    Aktif : Aktif
    Selesai : Selesai
    Dibatalkan : Dibatalkan
    Ditolak : Ditolak

    Belum_Dibayar --> Menunggu_Verifikasi : Unggah bukti bayar
    Belum_Dibayar --> Dibatalkan : Dibatalkan pelanggan / otomatis (lewat batas)
    Menunggu_Verifikasi --> Aktif : Admin approve
    Menunggu_Verifikasi --> Ditolak : Admin reject (alasan wajib)
    Ditolak --> Menunggu_Verifikasi : Unggah ulang (jika kuota cukup)
    Aktif --> Selesai : Admin tandai selesai / otomatis setelah end_date
```

## Aturan Bisnis Penting

- **Kuota per slot:** Default `50` porsi (`Pagi`, `Siang`, `Malam`), dapat diubah admin (`1`–`10000`) pada tabel `slot_quotas`. Pesanan berstatus `Belum Dibayar`, `Menunggu Verifikasi`, dan `Aktif` mengunci kuota dengan penguncian transaksi (`SELECT ... FOR UPDATE`).
- **Batas pesanan belum dibayar:** Maksimal **3 pesanan** `Belum Dibayar` per pelanggan (`MAKS_BELUM_DIBAYAR`).
- **Tanggal mulai:** Minimal H+1 (zona waktu WIB / `Asia/Jakarta`); paket `Senin-Jumat` hanya bisa dimulai pada hari kerja.
- **Batas waktu pembayaran:** `min(created_at + 24 jam, start_date 00:00 − 1 detik)`. Pesanan `Belum Dibayar` yang melewati batas atau sudah mencapai tanggal mulai dibatalkan otomatis saat halaman pelanggan/admin diakses.
- **Sinkronisasi otomatis:** Pesanan `Aktif` dengan `end_date < hari ini` otomatis menjadi `Selesai`.
- **Proteksi hapus:** Menu/paket/jadwal yang terkait pesanan berstatus `Menunggu Verifikasi` atau `Aktif` tidak dapat dihapus.
- **CSRF:** Seluruh form `POST`/`PUT`/`PATCH`/`DELETE` wajib menyertakan token `csrf_token` (disimpan di session) dan divalidasi sebelum request diproses.
- **Upload gambar:** Bukti bayar JPG/PNG; gambar menu/paket JPG/PNG/WEBP; divalidasi dari magic bytes (bukan ekstensi), maks. `2 MB`.
- **Validasi akun:** Kata sandi minimal 8 karakter (maks. 72 saat ganti password), nomor telepon 9–15 digit, email unik case-insensitive.

## Keterbatasan Versi Ini

- Belum ada fitur reset kata sandi via email, ulasan menu, halaman About/FAQ, atau verifikasi email.
- Belum ada laporan/ekspor CSV/XLSX, CRUD pelanggan, atau pengelolaan rekening bank (daftar rekening ditulis langsung di `routes/customer.py`).
- Tidak ada fitur pengantaran (deliveries) terpisah.
- `app.py` dijalankan dengan `FLASK_DEBUG=1` hanya untuk pengembangan lokal (default mati).

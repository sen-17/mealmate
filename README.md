<div align="center">

# MealMate (Flask)

Versi sederhana aplikasi pemesanan katering harian berbasis paket langganan menggunakan Python Flask dan MySQL.

![Python](https://img.shields.io/badge/Python-3-3776AB?style=flat-square&logo=python&logoColor=white)
![Flask](https://img.shields.io/badge/Flask-3.x-000000?style=flat-square&logo=flask&logoColor=white)
![MySQL/MariaDB](https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white)

</div>

## Fitur

### Pelanggan
- Melihat menu hari ini (`Pagi`, `Siang`, `Malam`), daftar paket langganan, dan ringkasan ketersediaan kuota slot terdekat pada halaman beranda (`/`).
- Registrasi (`/register`), login (`/login`), dan logout (`/logout`) dengan password ter-hash (`werkzeug.security`).
- Memilih paket, tanggal mulai (minimal H+1), slot, alamat, dan catatan pesanan (`/pesan/<package_id>`), termasuk cek sisa kuota per tanggal lewat `/api/kuota/<package_id>`.
- Mengunggah bukti transfer (JPG/PNG, maks. 2 MB) untuk pesanan `Belum Dibayar`, atau mengunggah ulang untuk pesanan `Ditolak` selama kuota masih tersedia (`/bayar/<order_id>`).
- Melihat riwayat pesanan (`/pesanan-saya`) dan membatalkan pesanan berstatus `Belum Dibayar` (`/batal/<order_id>`).

### Admin (`/admin`)
- Melihat ringkasan metrik (total pesanan, menunggu verifikasi, aktif, dan total pendapatan yang hanya menghitung status `Aktif` dan `Selesai`).
- Memfilter daftar pesanan berdasarkan status dan slot waktu.
- Memverifikasi bukti pembayaran: menyetujui (`Aktif`), menolak dengan alasan (`Ditolak`), atau menandai selesai (`Selesai`).
- Mengatur batas kapasitas kuota per slot (`Pagi`, `Siang`, `Malam`, rentang `1`–`10000`).
- Menambahkan menu baru (gambar JPG/PNG/WEBP opsional) beserta jadwal harian opsional.
- Menambahkan paket langganan baru.

## Teknologi

- **Backend:** Python 3, Flask (`>=3.0,<4.0`)
- **Database:** MySQL / MariaDB dengan driver `PyMySQL` (`>=1.1.0`)
- **Frontend:** Template Jinja2, Bootstrap 5 & Bootstrap Icons (aset lokal di `static/`)

## Prasyarat & Instalasi

1. **Siapkan database & tabel MySQL**
   Skrip ini membuat database `mealmate_flask`, user `mealmate` (dengan password placeholder `ganti_password`), serta seluruh tabelnya:
   ```bash
   # Linux / macOS
   sudo mysql < schema.sql

   # Windows (CMD/PowerShell, atau import schema.sql lewat phpMyAdmin di XAMPP/Laragon)
   mysql -u root -p < schema.sql
   ```
   *(Ganti `'ganti_password'` di `schema.sql` dan samakan dengan `DB_PASSWORD` di `.env`.)*

2. **Siapkan file environment**
   ```bash
   # Linux / macOS
   cp .env.example .env

   # Windows (CMD)
   copy .env.example .env

   # Windows (PowerShell)
   Copy-Item .env.example .env
   ```
   Sesuaikan nilainya di `.env`:
   ```env
   SECRET_KEY=<kunci-rahasia-anda>
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=mealmate_flask
   DB_USER=mealmate
   DB_PASSWORD=<password-mysql-anda>
   ```

3. **Pasang dependensi Python**
   ```bash
   # Linux / macOS
   python3 -m venv .venv
   source .venv/bin/activate
   pip install -r requirements.txt

   # Windows (CMD)
   python -m venv .venv
   .venv\Scripts\activate
   pip install -r requirements.txt

   # Windows (PowerShell)
   python -m venv .venv
   .venv\Scripts\Activate.ps1
   pip install -r requirements.txt
   ```

4. **Isi data awal & jalankan server lokal**
   ```bash
   python seed.py
   python app.py
   ```
   Buka `http://127.0.0.1:5000/` di browser (halaman admin di `/admin`).

## Akun Demo (`seed.py`)

Akun berikut dibuat secara idempotent oleh `seed.py`. Password demo dapat dilihat pada `seed.py`.

| Peran | Email | Password |
| :--- | :--- | :--- |
| Admin | `admin@mealmate.local` | `<lihat seed.py>` |
| Pelanggan | `nadia@mealmate.local` | `<lihat seed.py>` |

## Struktur Folder

```text
.
├── app.py            # Logika kuota slot, helper auth, dan seluruh route Flask
├── db.py             # Pemuat .env dan helper koneksi/query MySQL (PyMySQL)
├── seed.py           # Data awal demo (akun, menu, paket, jadwal 7 hari, 1 pesanan aktif)
├── schema.sql        # Skema database mealmate_flask (6 tabel)
├── requirements.txt  # Dependensi Python (Flask, PyMySQL)
├── .env.example      # Contoh konfigurasi environment
├── templates/        # Template HTML Jinja2
└── static/           # Aset CSS, JS, font, gambar menu, dan unggahan bukti bayar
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
        enum role
    }
    menus {
        int menu_id PK
        string menu_name
    }
    packages {
        int package_id PK
        int price
        int duration_days
        enum applicable_days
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
    Belum_Dibayar --> Dibatalkan : Dibatalkan pelanggan
    Menunggu_Verifikasi --> Aktif : Admin approve
    Menunggu_Verifikasi --> Ditolak : Admin reject
    Ditolak --> Menunggu_Verifikasi : Unggah ulang (jika kuota cukup)
    Aktif --> Selesai : Admin tandai selesai
```

## Aturan Bisnis Penting

- **Kuota per slot:** Default `50` porsi (`Pagi`, `Siang`, `Malam`), dapat diubah admin (`1`–`10000`) pada tabel `slot_quotas`. Pesanan berstatus `Belum Dibayar`, `Menunggu Verifikasi`, dan `Aktif` mengunci kuota dengan penguncian transaksi (`SELECT ... FOR UPDATE`).
- **Batas pesanan belum dibayar:** Maksimal **3 pesanan** `Belum Dibayar` per pelanggan (`MAKS_BELUM_DIBAYAR`).
- **Tanggal mulai:** Minimal H+1 dari hari pemesanan; paket `Senin-Jumat` hanya bisa dimulai pada hari kerja.
- **Pendapatan admin:** `total_pendapatan` pada `/admin` hanya menjumlahkan pesanan berstatus `Aktif` dan `Selesai`.
- **Upload bukti bayar:** Format `.jpg`, `.jpeg`, `.png`, batas ukuran aplikasi `2 MB` (`MAX_CONTENT_LENGTH`).

## Keterbatasan Versi Sederhana

- Belum ada proteksi CSRF pada form `POST`.
- Belum ada fitur reset kata sandi via email, ubah profil, atau ulasan menu.
- Belum ada pembatalan otomatis untuk pesanan lewat 24 jam, penyelesaian otomatis setelah `end_date`, maupun pembatalan pesanan `Aktif` oleh admin.
- Belum ada fitur edit/hapus menu, paket, atau pelanggan, serta belum ada ekspor CSV/XLSX.
- Daftar rekening bank (`REKENING_BANK`) ditulis langsung di `app.py`, bukan di database.
- `app.py` dijalankan dengan `debug=True` (khusus pengembangan lokal).

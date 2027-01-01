import argparse
import struct
import zlib
from datetime import datetime, time, timedelta
from pathlib import Path

from werkzeug.security import generate_password_hash

from db import execute_sql, get_db
from kuota import hari_ini_wib, hitung_tanggal_selesai, sekarang_wib
from validasi import UPLOAD_DIR

PREFIX_BUKTI_DEMO = "demo-proof-"

MENU_DEMO = [
    ("Nasi Uduk Spesial", "Nasi uduk gurih santan dengan telur, bawang goreng, kerupuk, dan sambal kacang.", "nasi-lemak.webp"),
    ("Ayam Bakar Madu", "Ayam bakar berbumbu madu yang manis gurih, disajikan dengan nasi putih dan lalapan.", "nasi-lemak.webp"),
    ("Tumis Buncis Sapi", "Buncis segar ditumis dengan irisan daging sapi, bumbu bawang, dan sedikit saus tiram.", "nasi-lemak.webp"),
    ("Lontong Sayur", "Lontong dengan kuah sayur santan, telur, tahu, dan taburan bawang goreng.", "nasi-lemak.webp"),
    ("Ikan Goreng Kuning", "Ikan goreng berbumbu kunyit yang renyah, dengan nasi hangat dan sambal terasi.", "nasi-lemak.webp"),
    ("Sup Ayam Bening", "Sup ayam kuah bening dengan wortel, kentang, dan seledri, hangat dan ringan.", "nasi-lemak.webp"),
    ("Nasi Kuning Komplit", "Nasi kuning harum dengan ayam suwir, telur dadar, tempe orek, dan kerupuk.", "nasi-lemak.webp"),
    ("Rendang Sapi", "Daging sapi dimasak perlahan dalam bumbu rendang kaya rempah, dengan nasi putih.", "nasi-lemak.webp"),
    ("Capcay Seafood", "Tumis aneka sayuran dengan udang dan cumi dalam kuah kental yang gurih.", "nasi-lemak.webp"),
    ("Bubur Ayam", "Bubur nasi lembut dengan ayam suwir, cakwe, kacang kedelai, dan kerupuk.", "nasi-lemak.webp"),
    ("Ayam Geprek", "Ayam goreng tepung renyah yang digeprek dengan sambal bawang pedas, plus nasi putih.", "nasi-lemak.webp"),
    ("Soto Ayam", "Soto kuah kuning dengan ayam suwir, soun, telur rebus, dan perasan jeruk nipis.", "nasi-lemak.webp"),
    ("Nasi Goreng Kampung", "Nasi goreng dengan teri, sayuran, dan telur mata sapi, berbumbu khas rumahan.", "nasi-lemak.webp"),
    ("Ikan Bakar Jimbaran", "Ikan bakar dengan bumbu Jimbaran segar, disajikan dengan nasi dan plecing kangkung.", "nasi-lemak.webp"),
    ("Fu Yung Hai", "Telur dadar tebal isi sayuran dan udang dengan saus asam manis.", "nasi-lemak.webp"),
    ("Roti Bakar Telur", "Roti bakar renyah dengan isian telur dan keju, cocok untuk sarapan akhir pekan.", "nasi-lemak.webp"),
    ("Mie Goreng Spesial", "Mie goreng dengan telur, sayuran, dan irisan ayam, dibumbui kecap manis.", "nasi-lemak.webp"),
    ("Sate Ayam", "Sate ayam bakar dengan bumbu kacang, lontong, dan acar timun.", "nasi-lemak.webp"),
    ("Pancake Nutella", "Pancake lembut dengan olesan Nutella dan potongan pisang.", "nasi-lemak.webp"),
    ("Nasi Liwet", "Nasi liwet gurih dengan ayam, teri, telur pindang, dan lalapan.", "nasi-lemak.webp"),
    ("Bistik Sapi", "Daging sapi empuk dengan saus kecap bawang, kentang goreng, dan sayuran rebus.", "nasi-lemak.webp"),
]

PAKET_DEMO = [
    (1, "Paket Hemat", "Menu seimbang, harga terjangkau untuk kebutuhan harian kerja mahasiswa dan pekerja.", 125000, "nasi-lemak.webp", 5, "Senin-Jumat"),
    (2, "Paket Standar", "Pilihan terbaik untuk kebutuhan makan harian yang lebih lengkap dan praktis.", 150000, "nasi-lemak.webp", 5, "Senin-Jumat"),
    (3, "Paket Premium", "Menu lebih bervariasi dan bergizi untuk energi sepanjang minggu termasuk akhir pekan.", 185000, "nasi-lemak.webp", 7, "Setiap Hari"),
    (4, "Paket Bulanan Hemat", "Langganan makan harian selama 20 hari kerja dengan harga lebih hemat.", 450000, "nasi-lemak.webp", 20, "Senin-Jumat"),
]

PENGGUNA_DEMO = [
    (1, "Pengelola MealMate", "admin@mealmate.local", "admin123", "081234567890",
     "Jl. Ahmad Yani, Batam Center, Kota Batam", "admin"),
    (2, "Nadia Putri", "nadia@mealmate.local", "pelanggan123", "081298765432",
     "Jl. Melati No 12, RT 03/RW 05, Kel. Sungai Jawi, Kec. Batam Kota, Kota Batam, Kepulauan Riau 29444", "customer"),
    (3, "Budi Santoso", "budi@mealmate.local", "pelanggan123", "087844210963",
     "Jl. Cempaka No. 31, Batam Center, Kota Batam", "customer"),
    (4, "Dewi Anggraini", "dewi@mealmate.local", "pelanggan123", "081234567801",
     "Jl. Melati No. 12, Sekupang, Kota Batam", "customer"),
]


def pastikan_kuota_default():
    for slot in ("Pagi", "Siang", "Malam"):
        execute_sql(
            "INSERT INTO slot_quotas (slot, max_portions) VALUES (%s, 50) ON DUPLICATE KEY UPDATE slot = VALUES(slot)",
            (slot,),
        )


def _hapus_bukti_demo():
    for berkas in Path(UPLOAD_DIR).glob(f"{PREFIX_BUKTI_DEMO}*"):
        try:
            berkas.unlink()
        except OSError:
            pass


def reset_data():
    conn = get_db()
    try:
        with conn.cursor() as cur:
            cur.execute("SET FOREIGN_KEY_CHECKS = 0")
            for tabel in ("orders", "daily_menus", "packages", "menus", "users", "slot_quotas"):
                cur.execute(f"TRUNCATE TABLE {tabel}")
            cur.execute("SET FOREIGN_KEY_CHECKS = 1")
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()
    _hapus_bukti_demo()
    pastikan_kuota_default()
    print("Data lama berhasil di-reset.")


def _buat_png_sederhana(tujuan, lebar=480, tinggi=240):
    baris = b"".join(b"\x00" + bytes([233, 244, 239]) * lebar for _ in range(tinggi))

    def chunk(tipe, data):
        return struct.pack(">I", len(data)) + tipe + data + struct.pack(">I", zlib.crc32(tipe + data) & 0xFFFFFFFF)

    with open(tujuan, "wb") as f:
        f.write(b"\x89PNG\r\n\x1a\n")
        f.write(chunk(b"IHDR", struct.pack(">IIBBBBB", lebar, tinggi, 8, 2, 0, 0, 0)))
        f.write(chunk(b"IDAT", zlib.compress(baris, 9)))
        f.write(chunk(b"IEND", b""))


def _buat_bukti_demo(nomor):
    Path(UPLOAD_DIR).mkdir(parents=True, exist_ok=True)
    nama = f"{PREFIX_BUKTI_DEMO}{nomor}.png"
    _buat_png_sederhana(Path(UPLOAD_DIR) / nama)
    return nama


def _hari_kerja_mundur(tanggal):
    while tanggal.isoweekday() > 5:
        tanggal -= timedelta(days=1)
    return tanggal


def _hari_kerja_maju(tanggal):
    while tanggal.isoweekday() > 5:
        tanggal += timedelta(days=1)
    return tanggal


def _waktu(tanggal, jam, menit=0):
    return datetime.combine(tanggal, time(jam, menit)).strftime("%Y-%m-%d %H:%M:%S")


def seed_demo():
    for user_id, nama, email, sandi, telepon, alamat, peran in PENGGUNA_DEMO:
        execute_sql(
            """
            INSERT INTO users (user_id, name, email, phone_number, address, password_hash, role)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                email = VALUES(email),
                phone_number = VALUES(phone_number),
                address = VALUES(address),
                password_hash = VALUES(password_hash),
                role = VALUES(role)
            """,
            (user_id, nama, email, telepon, alamat, generate_password_hash(sandi), peran),
        )

    for idx, (nama, deskripsi, gambar) in enumerate(MENU_DEMO, start=1):
        execute_sql(
            """
            INSERT INTO menus (menu_id, menu_name, description, image)
            VALUES (%s, %s, %s, %s)
            ON DUPLICATE KEY UPDATE
                menu_name = VALUES(menu_name),
                description = VALUES(description),
                image = VALUES(image)
            """,
            (idx, nama, deskripsi, gambar),
        )

    for package_id, nama, deskripsi, harga, gambar, durasi, hari in PAKET_DEMO:
        execute_sql(
            """
            INSERT INTO packages (package_id, package_name, description, price, image, duration_days, applicable_days)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
            ON DUPLICATE KEY UPDATE
                package_name = VALUES(package_name),
                description = VALUES(description),
                price = VALUES(price),
                image = VALUES(image),
                duration_days = VALUES(duration_days),
                applicable_days = VALUES(applicable_days)
            """,
            (package_id, nama, deskripsi, harga, gambar, durasi, hari),
        )

    for slot in ("Pagi", "Siang", "Malam"):
        execute_sql(
            "INSERT INTO slot_quotas (slot, max_portions) VALUES (%s, 50) ON DUPLICATE KEY UPDATE slot = VALUES(slot)",
            (slot,),
        )

    hari_ini = hari_ini_wib()
    awal_pekan = hari_ini - timedelta(days=hari_ini.isoweekday() - 1)
    indeks_menu = 1
    for offset in range(14):
        tanggal = awal_pekan + timedelta(days=offset)
        for slot in ("Pagi", "Siang", "Malam"):
            execute_sql(
                """
                INSERT INTO daily_menus (menu_date, slot, menu_id) VALUES (%s, %s, %s)
                ON DUPLICATE KEY UPDATE menu_id = VALUES(menu_id)
                """,
                (tanggal, slot, indeks_menu),
            )
            indeks_menu = (indeks_menu % len(MENU_DEMO)) + 1

    sekarang = sekarang_wib()
    mulai1 = _hari_kerja_mundur(hari_ini - timedelta(days=14))
    selesai1 = hitung_tanggal_selesai(mulai1, 5, "Senin-Jumat")
    mulai2 = hari_ini - timedelta(days=10)
    selesai2 = hitung_tanggal_selesai(mulai2, 7, "Setiap Hari")
    mulai3 = _hari_kerja_mundur(hari_ini - timedelta(days=1))
    selesai3 = hitung_tanggal_selesai(mulai3, 5, "Senin-Jumat")
    mulai4 = _hari_kerja_maju(hari_ini + timedelta(days=2))
    selesai4 = hitung_tanggal_selesai(mulai4, 5, "Senin-Jumat")
    mulai5 = hari_ini + timedelta(days=4)
    selesai5 = hitung_tanggal_selesai(mulai5, 7, "Setiap Hari")
    mulai6 = _hari_kerja_mundur(hari_ini - timedelta(days=21))
    selesai6 = hitung_tanggal_selesai(mulai6, 5, "Senin-Jumat")
    mulai7 = _hari_kerja_mundur(hari_ini - timedelta(days=28))
    selesai7 = hitung_tanggal_selesai(mulai7, 5, "Senin-Jumat")

    bukti = {nomor: _buat_bukti_demo(nomor) for nomor in (1, 2, 3, 4, 6, 7)}

    daftar_pesanan = [
        (1, 2, 1, mulai1, selesai1, "Senin-Jumat", "Siang",
         PENGGUNA_DEMO[1][5], "Jangan terlalu pedas", 125000, "Selesai", bukti[1], "",
         _waktu(mulai1 - timedelta(days=1), 9, 15)),
        (2, 3, 3, mulai2, selesai2, "Setiap Hari", "Malam",
         PENGGUNA_DEMO[2][5], "Titip di pos satpam", 185000, "Selesai", bukti[2], "",
         _waktu(mulai2 - timedelta(days=1), 14, 20)),
        (3, 2, 2, mulai3, selesai3, "Senin-Jumat", "Siang",
         PENGGUNA_DEMO[1][5], None, 150000, "Aktif", bukti[3], "",
         _waktu(mulai3 - timedelta(days=1), 10, 30)),
        (4, 4, 1, mulai4, selesai4, "Senin-Jumat", "Pagi",
         PENGGUNA_DEMO[3][5], "Tanpa seledri", 125000, "Menunggu Verifikasi", bukti[4], "",
         (sekarang - timedelta(hours=2)).strftime("%Y-%m-%d %H:%M:%S")),
        (5, 2, 3, mulai5, selesai5, "Setiap Hari", "Siang",
         PENGGUNA_DEMO[1][5], None, 185000, "Belum Dibayar", None, "",
         (sekarang - timedelta(hours=1)).strftime("%Y-%m-%d %H:%M:%S")),
        (6, 3, 2, mulai6, selesai6, "Senin-Jumat", "Pagi",
         PENGGUNA_DEMO[2][5], None, 150000, "Selesai", bukti[6], "",
         _waktu(mulai6 - timedelta(days=1), 16, 0)),
        (7, 2, 1, mulai7, selesai7, "Senin-Jumat", "Pagi",
         PENGGUNA_DEMO[1][5], "Tanpa sambal", 125000, "Selesai", bukti[7], "",
         _waktu(mulai7 - timedelta(days=1), 8, 30)),
    ]

    for (order_id, user_id, package_id, start_date, end_date, applicable_days, slot,
         alamat, catatan, total, status, proof, alasan, created_at) in daftar_pesanan:
        execute_sql(
            """
            INSERT INTO orders (
                order_id, user_id, package_id, start_date, end_date, applicable_days,
                slot, delivery_address, notes, total_price, status,
                payment_proof, rejection_reason, created_at
            ) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                package_id = VALUES(package_id),
                start_date = VALUES(start_date),
                end_date = VALUES(end_date),
                applicable_days = VALUES(applicable_days),
                slot = VALUES(slot),
                delivery_address = VALUES(delivery_address),
                notes = VALUES(notes),
                total_price = VALUES(total_price),
                status = VALUES(status),
                payment_proof = VALUES(payment_proof),
                rejection_reason = VALUES(rejection_reason),
                created_at = VALUES(created_at)
            """,
            (order_id, user_id, package_id, start_date, end_date, applicable_days,
             slot, alamat, catatan, total, status, proof, alasan, created_at),
        )


def main(argv=None):
    parser = argparse.ArgumentParser(
        description="Seed data MealMate Flask: data dasar selalu disiapkan, data demo opsional."
    )
    parser.add_argument(
        "--reset",
        action="store_true",
        help="Kosongkan seluruh tabel aplikasi terlebih dahulu (termasuk data non-demo).",
    )
    parser.add_argument(
        "--demo",
        action="store_true",
        help="Isi data demo lengkap (akun, 21 menu, 4 paket, jadwal 14 hari, 7 pesanan berbagai status).",
    )
    args = parser.parse_args(argv)

    if args.reset:
        reset_data()
    else:
        pastikan_kuota_default()

    if args.demo:
        seed_demo()
        print("Data demo berhasil dimasukkan (termasuk jadwal menu 14 hari dari Senin minggu berjalan).")
        print("  Admin     : admin@mealmate.local / admin123")
        print("  Pelanggan : nadia@mealmate.local / pelanggan123")
        print("  Pelanggan : budi@mealmate.local / pelanggan123")
        print("  Pelanggan : dewi@mealmate.local / pelanggan123")
    else:
        print("Data demo dilewati (jalankan dengan --demo untuk mengisi data demo).")
        print("Contoh: python seed.py --demo  atau  python seed.py --reset --demo")


if __name__ == "__main__":
    main()

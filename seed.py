from datetime import date, timedelta
from werkzeug.security import generate_password_hash

from app import hitung_tanggal_selesai
from db import execute_sql, query_one


def seed_data():
    if not query_one("SELECT user_id FROM users WHERE email = %s", ("admin@mealmate.local",)):
        execute_sql(
            "INSERT INTO users (name, email, password_hash, role) VALUES (%s, %s, %s, 'admin')",
            ("Pengelola MealMate", "admin@mealmate.local", generate_password_hash("admin123")),
        )
    if not query_one("SELECT user_id FROM users WHERE email = %s", ("nadia@mealmate.local",)):
        execute_sql(
            "INSERT INTO users (name, email, password_hash, role) VALUES (%s, %s, %s, 'customer')",
            ("Nadia Putri", "nadia@mealmate.local", generate_password_hash("pelanggan123")),
        )

    for slot in ("Pagi", "Siang", "Malam"):
        execute_sql(
            "INSERT INTO slot_quotas (slot, max_portions) VALUES (%s, 50) ON DUPLICATE KEY UPDATE slot = VALUES(slot)",
            (slot,),
        )

    daftar_menu = [
        ("Nasi Lemak Ayam Rempah", "Nasi gurih santan pandan, ayam goreng rempah, telur rebus, sambal bilis, dan timun segar.", "nasi-lemak.webp"),
        ("Ayam Bakar Madu & Lalapan", "Dada ayam panggang bumbu madu kecap, nasi hangat, tahu tempe bacem, dan sambal terasi.", "nasi-lemak.webp"),
        ("Soto Ayam Lamongan Komplit", "Kuah kaldu kunyit aromatik, suwiran ayam kampung, soun, telur rebus, dan koya gurih.", "nasi-lemak.webp"),
        ("Ikan Dori Sambal Matah", "Fillet dori renyah dengan sambal matah segar, tumis buncis wortel, dan nasi pulen.", "nasi-lemak.webp"),
        ("Capcay Kuah Ayam & Nasi Merah", "Sayuran segar tumis saus tiram dengan potongan fillet ayam dan nasi merah.", "nasi-lemak.webp"),
        ("Beef Teriyaki Bento Bowl", "Irisan daging sapi saus teriyaki manis gurih, salad kol wijen, dan nasi hangat.", "nasi-lemak.webp"),
    ]
    menu_ids = []
    for nama, desc, img in daftar_menu:
        ada = query_one("SELECT menu_id FROM menus WHERE menu_name = %s", (nama,))
        if ada:
            execute_sql("UPDATE menus SET image = %s WHERE menu_id = %s", (img, ada["menu_id"]))
            menu_ids.append(ada["menu_id"])
        else:
            menu_ids.append(
                execute_sql("INSERT INTO menus (menu_name, description, image) VALUES (%s, %s, %s)", (nama, desc, img))
            )

    daftar_paket = [
        ("Paket Hemat 5 Hari", 135000, 5, "Senin-Jumat", "Cocok untuk mahasiswa & pekerja kantor Senin - Jumat. 1 porsi hangat setiap hari kerja."),
        ("Paket Mingguan Penuh", 185000, 7, "Setiap Hari", "Langganan 7 hari berturut-turut termasuk akhir pekan, praktis tanpa repot memasak."),
        ("Paket Bulanan Kerja", 520000, 20, "Senin-Jumat", "20 hari pengantaran Senin - Jumat dengan harga paling ekonomis dan jaminan kuota rutin."),
    ]
    paket_ids = []
    for nama, harga, dur, hari, desc in daftar_paket:
        ada = query_one("SELECT package_id FROM packages WHERE package_name = %s", (nama,))
        if ada:
            paket_ids.append(ada["package_id"])
        else:
            paket_ids.append(
                execute_sql(
                    "INSERT INTO packages (package_name, price, duration_days, applicable_days, description) VALUES (%s, %s, %s, %s, %s)",
                    (nama, harga, dur, hari, desc),
                )
            )

    hari_ini = date.today()
    slots = ["Pagi", "Siang", "Malam"]
    for offset in range(7):
        tgl = hari_ini + timedelta(days=offset)
        for idx, slot in enumerate(slots):
            mid = menu_ids[(offset + idx) % len(menu_ids)]
            execute_sql(
                """
                INSERT INTO daily_menus (menu_date, slot, menu_id) VALUES (%s, %s, %s)
                ON DUPLICATE KEY UPDATE menu_id = VALUES(menu_id)
                """,
                (tgl, slot, mid),
            )

    nadia = query_one("SELECT user_id FROM users WHERE email = %s", ("nadia@mealmate.local",))
    cek_order = query_one("SELECT order_id FROM orders WHERE user_id = %s LIMIT 1", (nadia["user_id"],))
    if not cek_order and paket_ids:
        mulai = hari_ini + timedelta(days=1)
        if mulai.isoweekday() > 5:
            mulai += timedelta(days=(8 - mulai.isoweekday()))
        selesai = hitung_tanggal_selesai(mulai, 5, "Senin-Jumat")
        execute_sql(
            """
            INSERT INTO orders (
                user_id, package_id, start_date, end_date, applicable_days,
                slot, delivery_address, notes, total_price, status
            ) VALUES (%s, %s, %s, %s, 'Senin-Jumat', 'Siang', %s, %s, 135000, 'Aktif')
            """,
            (
                nadia["user_id"],
                paket_ids[0],
                mulai,
                selesai,
                "Jl. Ahmad Yani No. 14, Batam Center",
                "Tidak pakai sambal",
            ),
        )

    print("Seed MealMate Flask selesai!")
    print("  Admin     : admin@mealmate.local / admin123")
    print("  Pelanggan : nadia@mealmate.local / pelanggan123")


if __name__ == "__main__":
    seed_data()

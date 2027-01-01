from db import get_db, load_env

load_env()

TAMBAH_KOLOM = [
    ("users", "phone_number", "ALTER TABLE users ADD COLUMN phone_number VARCHAR(15) NULL AFTER email"),
    ("users", "address", "ALTER TABLE users ADD COLUMN address TEXT NULL AFTER phone_number"),
    ("packages", "image", "ALTER TABLE packages ADD COLUMN image VARCHAR(255) DEFAULT NULL AFTER description"),
]


def migrasi():
    conn = get_db()
    try:
        with conn.cursor() as cur:
            for tabel, kolom, sql in TAMBAH_KOLOM:
                cur.execute(f"SHOW COLUMNS FROM `{tabel}` LIKE %s", (kolom,))
                if cur.fetchone():
                    print(f"= {tabel}.{kolom} sudah ada")
                else:
                    cur.execute(sql)
                    print(f"+ {tabel}.{kolom} ditambahkan")
        conn.commit()
        print("Migrasi MealMate Flask selesai!")
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()


if __name__ == "__main__":
    migrasi()

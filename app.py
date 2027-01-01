import os
from datetime import date, datetime, timedelta
from functools import wraps
from pathlib import Path
from uuid import uuid4

from flask import (
    Flask,
    flash,
    jsonify,
    redirect,
    render_template,
    request,
    session,
    url_for,
)
from werkzeug.security import check_password_hash, generate_password_hash

from db import execute_sql, get_db, load_env, query_all, query_one

load_env()

BASE_DIR = Path(__file__).resolve().parent
UPLOAD_DIR = BASE_DIR / "static" / "uploads"
UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
MENU_IMG_DIR = BASE_DIR / "static" / "img"
MENU_IMG_DIR.mkdir(parents=True, exist_ok=True)

app = Flask(__name__)
app.secret_key = os.environ.get("SECRET_KEY", "mealmate-flask-dev-secret")
app.config["MAX_CONTENT_LENGTH"] = 2 * 1024 * 1024

SLOT_LIST = ["Pagi", "Siang", "Malam"]
SLOT_LABELS = {
    "Pagi": "Pagi (06.00 - 09.00 WIB)",
    "Siang": "Siang (11.00 - 13.00 WIB)",
    "Malam": "Malam (17.00 - 19.00 WIB)",
}
STATUS_MENGUNCI_KUOTA = ("Belum Dibayar", "Menunggu Verifikasi", "Aktif")
MAKS_BELUM_DIBAYAR = 3
EKSTENSI_GAMBAR = {".jpg", ".jpeg", ".png"}
EKSTENSI_GAMBAR_MENU = {".jpg", ".jpeg", ".png", ".webp"}

REKENING_BANK = [
    {"bank": "BCA", "nomor": "8210-4455-9910", "atas_nama": "MealMate Catering Batam"},
    {"bank": "Mandiri", "nomor": "109-00-1884221-7", "atas_nama": "MealMate Catering Batam"},
]

NAMA_BULAN = {
    1: "Januari", 2: "Februari", 3: "Maret", 4: "April",
    5: "Mei", 6: "Juni", 7: "Juli", 8: "Agustus",
    9: "September", 10: "Oktober", 11: "November", 12: "Desember",
}


@app.template_filter("rupiah")
def format_rupiah(angka):
    return f"Rp {int(angka or 0):,}".replace(",", ".")


@app.template_filter("tgl_id")
def format_tanggal_id(nilai):
    if not nilai:
        return "-"
    if isinstance(nilai, str):
        nilai = date.fromisoformat(nilai[:10])
    elif isinstance(nilai, datetime):
        nilai = nilai.date()
    return f"{nilai.day} {NAMA_BULAN[nilai.month]} {nilai.year}"


def hitung_tanggal_selesai(tanggal_mulai, durasi_hari, hari_berlaku):
    sekarang = tanggal_mulai
    sisa = max(1, int(durasi_hari))
    hari_kerja_saja = (hari_berlaku == "Senin-Jumat")

    while True:
        if not hari_kerja_saja or sekarang.isoweekday() <= 5:
            sisa -= 1
            if sisa <= 0:
                return sekarang
        sekarang += timedelta(days=1)


def ambil_daftar_tanggal(tanggal_mulai, durasi_hari, hari_berlaku, tanggal_selesai=None):
    akhir = tanggal_selesai or hitung_tanggal_selesai(tanggal_mulai, durasi_hari, hari_berlaku)
    hari_kerja_saja = (hari_berlaku == "Senin-Jumat")
    hasil = []
    kursor = tanggal_mulai
    while kursor <= akhir:
        if not hari_kerja_saja or kursor.isoweekday() <= 5:
            hasil.append(kursor)
        kursor += timedelta(days=1)
    return hasil


def ambil_kapasitas_slot():
    kapasitas = {"Pagi": 50, "Siang": 50, "Malam": 50}
    baris_list = query_all("SELECT slot, max_portions FROM slot_quotas")
    for baris in baris_list:
        if baris["slot"] in kapasitas:
            kapasitas[baris["slot"]] = int(baris["max_portions"])
    return kapasitas


def hitung_porsi_terpakai(slot, daftar_tanggal, abaikan_order_id=None, conn=None):
    if not daftar_tanggal:
        return {}

    terpakai = {tgl: 0 for tgl in daftar_tanggal}
    tgl_min = min(daftar_tanggal)
    tgl_max = max(daftar_tanggal)

    sql = """
        SELECT order_id, start_date, end_date, applicable_days
        FROM orders
        WHERE slot = %s
          AND status IN ('Belum Dibayar', 'Menunggu Verifikasi', 'Aktif')
          AND start_date <= %s
          AND end_date >= %s
    """
    params = [slot, tgl_max, tgl_min]
    if abaikan_order_id:
        sql += " AND order_id != %s"
        params.append(abaikan_order_id)

    if conn is not None:
        with conn.cursor() as cur:
            cur.execute(sql, tuple(params))
            pesanan_list = cur.fetchall()
    else:
        pesanan_list = query_all(sql, tuple(params))

    for p in pesanan_list:
        hari_kerja_saja = (p["applicable_days"] == "Senin-Jumat")
        kursor = max(p["start_date"], tgl_min)
        akhir = min(p["end_date"], tgl_max)
        while kursor <= akhir:
            if (not hari_kerja_saja or kursor.isoweekday() <= 5) and kursor in terpakai:
                terpakai[kursor] += 1
            kursor += timedelta(days=1)

    return terpakai


def cek_kuota_slot(tanggal_mulai, durasi_hari, hari_berlaku, slot, abaikan_order_id=None, conn=None):
    kapasitas = ambil_kapasitas_slot()
    maks_porsi = kapasitas.get(slot, 50)
    daftar_tgl = ambil_daftar_tanggal(tanggal_mulai, durasi_hari, hari_berlaku)
    terpakai_per_tgl = hitung_porsi_terpakai(slot, daftar_tgl, abaikan_order_id, conn=conn)

    tanggal_penuh = []
    sisa_terkecil = maks_porsi
    for tgl in daftar_tgl:
        dipakai = terpakai_per_tgl.get(tgl, 0)
        sisa = max(0, maks_porsi - dipakai)
        if sisa < sisa_terkecil:
            sisa_terkecil = sisa
        if dipakai >= maks_porsi:
            tanggal_penuh.append({"tanggal": tgl, "dipakai": dipakai, "maks": maks_porsi})

    tersedia = len(tanggal_penuh) == 0
    pesan = ""
    if not tersedia:
        pertama = tanggal_penuh[0]
        tambahan = f" (dan {len(tanggal_penuh) - 1} tanggal lain)" if len(tanggal_penuh) > 1 else ""
        pesan = (
            f"Kuota slot {slot} penuh pada {format_tanggal_id(pertama['tanggal'])}{tambahan} "
            f"({pertama['dipakai']}/{pertama['maks']} porsi). Silakan pilih slot atau tanggal lain."
        )

    return {
        "tersedia": tersedia,
        "slot": slot,
        "label": SLOT_LABELS[slot],
        "maks_porsi": maks_porsi,
        "sisa_terkecil": sisa_terkecil,
        "tanggal_selesai": daftar_tgl[-1] if daftar_tgl else tanggal_mulai,
        "pesan": pesan,
    }


def ambil_ringkasan_kuota_terdekat(batas_hari=14):
    besok = date.today() + timedelta(days=1)
    daftar_tgl = [besok + timedelta(days=i) for i in range(batas_hari)]
    kapasitas = ambil_kapasitas_slot()
    terpakai_map = {slot: hitung_porsi_terpakai(slot, daftar_tgl) for slot in SLOT_LIST}

    tgl_dipilih = besok
    for tgl in daftar_tgl:
        if any(terpakai_map[s].get(tgl, 0) < kapasitas[s] for s in SLOT_LIST):
            tgl_dipilih = tgl
            break

    info_slot = []
    for slot in SLOT_LIST:
        maks = kapasitas[slot]
        dipakai = terpakai_map[slot].get(tgl_dipilih, 0)
        sisa = max(0, maks - dipakai)
        persen = min(100, int(round((dipakai / max(1, maks)) * 100)))
        info_slot.append({
            "slot": slot,
            "dipakai": dipakai,
            "maks": maks,
            "sisa": sisa,
            "persen": persen,
            "tersedia": sisa > 0,
        })

    return {
        "tanggal": tgl_dipilih,
        "tanggal_label": format_tanggal_id(tgl_dipilih),
        "adalah_besok": (tgl_dipilih == besok),
        "slots": info_slot,
    }


def cari_tanggal_mulai_terdekat(paket):
    besok = date.today() + timedelta(days=1)
    hari_kerja_saja = (paket["applicable_days"] == "Senin-Jumat")
    kursor = besok
    for _ in range(21):
        if not hari_kerja_saja or kursor.isoweekday() <= 5:
            for slot in SLOT_LIST:
                hasil = cek_kuota_slot(kursor, paket["duration_days"], paket["applicable_days"], slot)
                if hasil["tersedia"]:
                    return kursor
        kursor += timedelta(days=1)
    return besok


def wajib_login(fungsi):
    @wraps(fungsi)
    def pembungkus(*args, **kwargs):
        if "user_id" not in session:
            flash("Silakan masuk ke akun Anda terlebih dahulu.", "warning")
            return redirect(url_for("login", next=request.path))
        return fungsi(*args, **kwargs)
    return pembungkus


def wajib_admin(fungsi):
    @wraps(fungsi)
    def pembungkus(*args, **kwargs):
        if session.get("role") != "admin":
            flash("Akses ditolak: halaman ini khusus Admin pengelola.", "danger")
            return redirect(url_for("beranda"))
        return fungsi(*args, **kwargs)
    return pembungkus


@app.route("/")
def beranda():
    hari_ini = date.today()
    menu_hari_ini = query_all(
        """
        SELECT dm.slot, m.menu_name, m.description, m.image
        FROM daily_menus dm
        JOIN menus m ON m.menu_id = dm.menu_id
        WHERE dm.menu_date = %s
        ORDER BY FIELD(dm.slot, 'Pagi', 'Siang', 'Malam')
        """,
        (hari_ini,),
    )
    paket_list = query_all("SELECT * FROM packages ORDER BY duration_days ASC, price ASC")
    ringkasan_kuota = ambil_ringkasan_kuota_terdekat()

    return render_template(
        "home.html",
        hari_ini_label=format_tanggal_id(hari_ini),
        menu_hari_ini=menu_hari_ini,
        paket_list=paket_list,
        ringkasan_kuota=ringkasan_kuota,
        slot_labels=SLOT_LABELS,
    )


@app.route("/register", methods=["GET", "POST"])
def register():
    if "user_id" in session:
        return redirect(url_for("beranda"))

    if request.method == "POST":
        nama = request.form.get("name", "").strip()
        email = request.form.get("email", "").strip().lower()
        password = request.form.get("password", "")
        konfirmasi = request.form.get("confirm_password", "")

        if not nama or not email or not password:
            flash("Semua kolom wajib diisi.", "danger")
        elif len(password) < 6:
            flash("Kata sandi minimal 6 karakter.", "danger")
        elif password != konfirmasi:
            flash("Konfirmasi kata sandi tidak cocok.", "danger")
        elif query_one("SELECT user_id FROM users WHERE email = %s", (email,)):
            flash("Email sudah terdaftar. Silakan masuk atau gunakan email lain.", "danger")
        else:
            pw_hash = generate_password_hash(password)
            user_id = execute_sql(
                "INSERT INTO users (name, email, password_hash, role) VALUES (%s, %s, %s, 'customer')",
                (nama, email, pw_hash),
            )
            session["user_id"] = user_id
            session["user_name"] = nama
            session["role"] = "customer"
            flash(f"Akun berhasil dibuat. Selamat datang, {nama}!", "success")
            return redirect(url_for("beranda"))

    return render_template("register.html")


@app.route("/login", methods=["GET", "POST"])
def login():
    if "user_id" in session:
        return redirect(url_for("beranda"))

    if request.method == "POST":
        email = request.form.get("email", "").strip().lower()
        password = request.form.get("password", "")
        user = query_one("SELECT * FROM users WHERE email = %s", (email,))

        if not user or not check_password_hash(user["password_hash"], password):
            flash("Email atau kata sandi salah.", "danger")
        else:
            session["user_id"] = user["user_id"]
            session["user_name"] = user["name"]
            session["role"] = user["role"]
            flash(f"Selamat datang kembali, {user['name']}!", "success")
            tujuan = request.args.get("next")
            if user["role"] == "admin" and not tujuan:
                return redirect(url_for("admin_panel"))
            return redirect(tujuan or url_for("beranda"))

    return render_template("login.html")


@app.route("/logout", methods=["POST"])
def logout():
    session.clear()
    flash("Anda telah keluar dari akun.", "info")
    return redirect(url_for("beranda"))


@app.route("/pesan/<int:package_id>", methods=["GET", "POST"])
@wajib_login
def pesan_paket(package_id):
    paket = query_one("SELECT * FROM packages WHERE package_id = %s", (package_id,))
    if not paket:
        flash("Paket tidak ditemukan.", "danger")
        return redirect(url_for("beranda"))

    besok = date.today() + timedelta(days=1)
    tanggal_default = cari_tanggal_mulai_terdekat(paket)
    tanggal_terpilih = tanggal_default

    if request.method == "POST":
        raw_tgl = request.form.get("start_date", "")
        slot = request.form.get("slot", "")
        alamat = request.form.get("delivery_address", "").strip()
        catatan = request.form.get("notes", "").strip()

        try:
            tanggal_terpilih = date.fromisoformat(raw_tgl)
        except ValueError:
            tanggal_terpilih = None

        if not tanggal_terpilih or tanggal_terpilih < besok:
            flash("Tanggal mulai minimal adalah besok (H+1).", "danger")
            tanggal_terpilih = tanggal_default
        elif paket["applicable_days"] == "Senin-Jumat" and tanggal_terpilih.isoweekday() > 5:
            flash("Paket ini hanya berlaku hari Senin - Jumat.", "danger")
        elif slot not in SLOT_LIST:
            flash("Slot waktu pengantaran tidak valid.", "danger")
        elif not alamat:
            flash("Alamat pengantaran lengkap wajib diisi.", "danger")
        else:
            conn = get_db()
            try:
                with conn.cursor() as cur:
                    cur.execute("SELECT slot FROM slot_quotas WHERE slot = %s FOR UPDATE", (slot,))
                    cur.execute(
                        "SELECT COUNT(*) AS jml FROM orders WHERE user_id = %s AND status = 'Belum Dibayar'",
                        (session["user_id"],),
                    )
                    jml_belum_bayar = cur.fetchone()["jml"]

                    if jml_belum_bayar >= MAKS_BELUM_DIBAYAR:
                        conn.rollback()
                        flash(
                            f"Anda masih memiliki {MAKS_BELUM_DIBAYAR} pesanan Belum Dibayar. "
                            "Selesaikan pembayaran atau batalkan salah satunya dulu.",
                            "danger",
                        )
                    else:
                        hasil_kuota = cek_kuota_slot(
                            tanggal_terpilih,
                            paket["duration_days"],
                            paket["applicable_days"],
                            slot,
                            conn=conn,
                        )
                        if not hasil_kuota["tersedia"]:
                            conn.rollback()
                            flash(hasil_kuota["pesan"], "danger")
                        else:
                            cur.execute(
                                """
                                INSERT INTO orders (
                                    user_id, package_id, start_date, end_date,
                                    applicable_days, slot, delivery_address, notes,
                                    total_price, status
                                ) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, 'Belum Dibayar')
                                """,
                                (
                                    session["user_id"],
                                    paket["package_id"],
                                    tanggal_terpilih,
                                    hasil_kuota["tanggal_selesai"],
                                    paket["applicable_days"],
                                    slot,
                                    alamat,
                                    catatan,
                                    paket["price"],
                                ),
                            )
                            order_id = cur.lastrowid
                            conn.commit()
                            flash(
                                f"Pesanan #ORD-{order_id:04d} berhasil dibuat! Silakan lakukan transfer & unggah bukti.",
                                "success",
                            )
                            return redirect(url_for("bayar_pesanan", order_id=order_id))
            except Exception:
                conn.rollback()
                raise
            finally:
                conn.close()

    ketersediaan_slot = [
        cek_kuota_slot(tanggal_terpilih, paket["duration_days"], paket["applicable_days"], s)
        for s in SLOT_LIST
    ]

    return render_template(
        "pesan.html",
        paket=paket,
        min_date=besok.isoformat(),
        tanggal_terpilih=tanggal_terpilih.isoformat(),
        tanggal_terpilih_label=format_tanggal_id(tanggal_terpilih),
        ketersediaan_slot=ketersediaan_slot,
    )


@app.route("/api/kuota/<int:package_id>")
@wajib_login
def api_kuota(package_id):
    paket = query_one("SELECT * FROM packages WHERE package_id = %s", (package_id,))
    if not paket:
        return jsonify({"ok": False}), 404
    try:
        tgl = date.fromisoformat(request.args.get("start_date", ""))
    except ValueError:
        return jsonify({"ok": False}), 400

    slots = []
    for s in SLOT_LIST:
        info = cek_kuota_slot(tgl, paket["duration_days"], paket["applicable_days"], s)
        slots.append({
            "slot": info["slot"],
            "label": info["label"],
            "tersedia": info["tersedia"],
            "sisa_terkecil": info["sisa_terkecil"],
            "maks_porsi": info["maks_porsi"],
            "tanggal_selesai_label": format_tanggal_id(info["tanggal_selesai"]),
        })
    return jsonify({"ok": True, "tanggal_label": format_tanggal_id(tgl), "slots": slots})


@app.route("/bayar/<int:order_id>", methods=["GET", "POST"])
@wajib_login
def bayar_pesanan(order_id):
    pesanan = query_one(
        """
        SELECT o.*, p.package_name, p.duration_days
        FROM orders o
        JOIN packages p ON p.package_id = o.package_id
        WHERE o.order_id = %s AND o.user_id = %s
        """,
        (order_id, session["user_id"]),
    )
    if not pesanan:
        flash("Pesanan tidak ditemukan.", "danger")
        return redirect(url_for("pesanan_saya"))

    bisa_unggah = pesanan["status"] in ("Belum Dibayar", "Ditolak")
    pesan_kuota_habis = None

    if pesanan["status"] == "Ditolak":
        cek = cek_kuota_slot(
            pesanan["start_date"],
            pesanan["duration_days"],
            pesanan["applicable_days"],
            pesanan["slot"],
            abaikan_order_id=pesanan["order_id"],
        )
        if not cek["tersedia"]:
            bisa_unggah = False
            pesan_kuota_habis = cek["pesan"]

    if request.method == "POST":
        if not bisa_unggah:
            flash(pesan_kuota_habis or "Pesanan ini tidak dapat menerima unggahan bukti.", "danger")
            return redirect(url_for("pesanan_saya"))

        berkas = request.files.get("payment_proof")
        if not berkas or not berkas.filename:
            flash("Pilih file gambar bukti transfer terlebih dahulu.", "danger")
        else:
            ext = Path(berkas.filename).suffix.lower()
            if ext not in EKSTENSI_GAMBAR:
                flash("Format file harus JPG atau PNG.", "danger")
            else:
                nama_file = f"bukti_{order_id}_{uuid4().hex[:8]}{ext}"
                berkas.save(UPLOAD_DIR / nama_file)
                execute_sql(
                    """
                    UPDATE orders
                    SET payment_proof = %s, status = 'Menunggu Verifikasi', rejection_reason = ''
                    WHERE order_id = %s
                    """,
                    (nama_file, order_id),
                )
                flash("Bukti pembayaran berhasil diunggah. Menunggu verifikasi Admin.", "success")
                return redirect(url_for("pesanan_saya"))

    return render_template(
        "bayar.html",
        pesanan=pesanan,
        bisa_unggah=bisa_unggah,
        pesan_kuota_habis=pesan_kuota_habis,
        rekening_bank=REKENING_BANK,
    )


@app.route("/pesanan-saya")
@wajib_login
def pesanan_saya():
    daftar_pesanan = query_all(
        """
        SELECT o.*, p.package_name
        FROM orders o
        JOIN packages p ON p.package_id = o.package_id
        WHERE o.user_id = %s
        ORDER BY o.created_at DESC
        """,
        (session["user_id"],),
    )
    return render_template("pesanan_saya.html", daftar_pesanan=daftar_pesanan)


@app.route("/batal/<int:order_id>", methods=["POST"])
@wajib_login
def batalkan_pesanan(order_id):
    pesanan = query_one(
        "SELECT order_id, status FROM orders WHERE order_id = %s AND user_id = %s",
        (order_id, session["user_id"]),
    )
    if not pesanan or pesanan["status"] != "Belum Dibayar":
        flash("Hanya pesanan berstatus Belum Dibayar yang bisa dibatalkan.", "danger")
    else:
        execute_sql("UPDATE orders SET status = 'Dibatalkan' WHERE order_id = %s", (order_id,))
        flash(f"Pesanan #ORD-{order_id:04d} berhasil dibatalkan.", "success")
    return redirect(url_for("pesanan_saya"))


@app.route("/admin")
@wajib_login
@wajib_admin
def admin_panel():
    filter_status = request.args.get("status", "Semua")
    filter_slot = request.args.get("slot", "Semua")

    sql = """
        SELECT o.*, u.name AS customer_name, u.email AS customer_email, p.package_name
        FROM orders o
        JOIN users u ON u.user_id = o.user_id
        JOIN packages p ON p.package_id = o.package_id
        WHERE 1=1
    """
    params = []
    if filter_status != "Semua":
        sql += " AND o.status = %s"
        params.append(filter_status)
    if filter_slot in SLOT_LIST:
        sql += " AND o.slot = %s"
        params.append(filter_slot)
    sql += " ORDER BY o.created_at DESC"

    pesanan_list = query_all(sql, tuple(params))
    kapasitas = ambil_kapasitas_slot()
    menu_list = query_all("SELECT * FROM menus ORDER BY menu_id DESC")
    paket_list = query_all("SELECT * FROM packages ORDER BY duration_days ASC")
    ringkasan = query_one(
        """
        SELECT
            COUNT(*) AS total_pesanan,
            COALESCE(SUM(CASE WHEN status = 'Menunggu Verifikasi' THEN 1 ELSE 0 END), 0) AS perlu_verifikasi,
            COALESCE(SUM(CASE WHEN status = 'Aktif' THEN 1 ELSE 0 END), 0) AS sedang_aktif,
            COALESCE(SUM(CASE WHEN status IN ('Aktif', 'Selesai') THEN total_price ELSE 0 END), 0) AS total_pendapatan
        FROM orders
        """
    )

    return render_template(
        "admin.html",
        pesanan_list=pesanan_list,
        kapasitas=kapasitas,
        menu_list=menu_list,
        paket_list=paket_list,
        ringkasan=ringkasan,
        filter_status=filter_status,
        filter_slot=filter_slot,
        hari_ini=date.today().isoformat(),
    )


@app.route("/admin/pesanan/<int:order_id>/status", methods=["POST"])
@wajib_login
@wajib_admin
def admin_ubah_status(order_id):
    aksi = request.form.get("action", "")
    alasan = request.form.get("rejection_reason", "").strip()

    if aksi == "approve":
        execute_sql(
            "UPDATE orders SET status = 'Aktif', rejection_reason = '' WHERE order_id = %s",
            (order_id,),
        )
        flash(f"Pesanan #ORD-{order_id:04d} disetujui menjadi Aktif.", "success")
    elif aksi == "reject":
        execute_sql(
            "UPDATE orders SET status = 'Ditolak', rejection_reason = %s WHERE order_id = %s",
            (alasan or "Bukti transfer tidak sesuai atau tidak terbaca.", order_id),
        )
        flash(f"Pesanan #ORD-{order_id:04d} ditandai Ditolak.", "warning")
    elif aksi == "complete":
        execute_sql("UPDATE orders SET status = 'Selesai' WHERE order_id = %s", (order_id,))
        flash(f"Pesanan #ORD-{order_id:04d} ditandai Selesai.", "success")

    return redirect(url_for("admin_panel"))


@app.route("/admin/kuota", methods=["POST"])
@wajib_login
@wajib_admin
def admin_simpan_kuota():
    for slot in SLOT_LIST:
        nilai = request.form.get(f"quota_{slot}", "").strip()
        if not nilai.isdigit() or not (1 <= int(nilai) <= 10000):
            flash(f"Nilai kuota slot {slot} harus berupa angka 1 - 10.000.", "danger")
            return redirect(url_for("admin_panel"))

    for slot in SLOT_LIST:
        execute_sql(
            """
            INSERT INTO slot_quotas (slot, max_portions) VALUES (%s, %s)
            ON DUPLICATE KEY UPDATE max_portions = VALUES(max_portions)
            """,
            (slot, int(request.form[f"quota_{slot}"])),
        )
    flash("Batas kapasitas kuota slot berhasil diperbarui.", "success")
    return redirect(url_for("admin_panel"))


@app.route("/admin/menu", methods=["POST"])
@wajib_login
@wajib_admin
def admin_tambah_menu():
    nama = request.form.get("menu_name", "").strip()
    deskripsi = request.form.get("description", "").strip()
    slot_jadwal = request.form.get("schedule_slot", "").strip()
    tgl_jadwal = request.form.get("schedule_date", "").strip()

    if not nama:
        flash("Nama menu wajib diisi.", "danger")
        return redirect(url_for("admin_panel"))

    nama_gambar = "nasi-lemak.webp"
    berkas = request.files.get("image")
    if berkas and berkas.filename:
        ext = Path(berkas.filename).suffix.lower()
        if ext not in EKSTENSI_GAMBAR_MENU:
            flash("Format gambar menu harus JPG, PNG, atau WEBP.", "danger")
            return redirect(url_for("admin_panel"))
        nama_gambar = f"menu_{uuid4().hex[:8]}{ext}"
        berkas.save(MENU_IMG_DIR / nama_gambar)

    menu_id = execute_sql(
        "INSERT INTO menus (menu_name, description, image) VALUES (%s, %s, %s)",
        (nama, deskripsi, nama_gambar),
    )
    if slot_jadwal in SLOT_LIST and tgl_jadwal:
        execute_sql(
            """
            INSERT INTO daily_menus (menu_date, slot, menu_id) VALUES (%s, %s, %s)
            ON DUPLICATE KEY UPDATE menu_id = VALUES(menu_id)
            """,
            (tgl_jadwal, slot_jadwal, menu_id),
        )
    flash(f"Menu '{nama}' berhasil ditambahkan.", "success")
    return redirect(url_for("admin_panel"))


@app.route("/admin/paket", methods=["POST"])
@wajib_login
@wajib_admin
def admin_tambah_paket():
    nama = request.form.get("package_name", "").strip()
    harga = request.form.get("price", "").strip()
    durasi = request.form.get("duration_days", "").strip()
    hari = request.form.get("applicable_days", "Senin-Jumat")
    deskripsi = request.form.get("description", "").strip()

    if not nama or not harga.isdigit() or not durasi.isdigit():
        flash("Nama paket, harga, dan durasi hari wajib diisi dengan angka valid.", "danger")
        return redirect(url_for("admin_panel"))

    execute_sql(
        """
        INSERT INTO packages (package_name, price, duration_days, applicable_days, description)
        VALUES (%s, %s, %s, %s, %s)
        """,
        (nama, int(harga), int(durasi), hari, deskripsi),
    )
    flash(f"Paket '{nama}' berhasil ditambahkan.", "success")
    return redirect(url_for("admin_panel"))


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5000, debug=True)

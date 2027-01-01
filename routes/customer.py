import re
from datetime import date, timedelta

from flask import Blueprint, flash, jsonify, redirect, render_template, request, session, url_for
from werkzeug.security import check_password_hash, generate_password_hash

from db import execute_sql, get_db, query_all, query_one
from keamanan import wajib_login
from kuota import (
    MAKS_BELUM_DIBAYAR,
    NAMA_HARI,
    SLOT_LABELS,
    SLOT_LIST,
    ambil_ringkasan_kuota_terdekat,
    cari_tanggal_mulai_terdekat,
    cek_kuota_slot,
    format_tanggal_id,
    format_tanggal_lengkap_id,
    format_waktu_id,
    hari_ini_wib,
    hitung_deadline_bayar,
    sekarang_wib,
)
from validasi import (
    EKSTENSI_BUKTI,
    UPLOAD_DIR,
    email_valid,
    info_pagination,
    normalisasi_hp,
    simpan_gambar,
)

customer_bp = Blueprint("customer", __name__)

REKENING_BANK = [
    {"bank": "BCA", "nomor": "8210-4455-9910", "atas_nama": "MealMate Catering Batam"},
    {"bank": "Mandiri", "nomor": "109-00-1884221-7", "atas_nama": "MealMate Catering Batam"},
]

FITUR_BERANDA = [
    {
        "icon": "bowl.svg",
        "title": "Menu Variatif",
        "desc": "Setiap hari ada pilihan menu lezat dan bergizi, dari masakan rumahan hingga favorit anak muda.",
    },
    {
        "icon": "security.svg",
        "title": "Bahan Berkualitas",
        "desc": "Menggunakan bahan segar dan diolah dengan standar kebersihan yang baik.",
    },
    {
        "icon": "phone.svg",
        "title": "Mudah Digunakan",
        "desc": "Pesan, bayar, dan pantau pesanan semua dari satu aplikasi. Praktis dan cepat.",
    },
    {
        "icon": "clock.svg",
        "title": "On-Time",
        "desc": "Pesanan selalu tepat waktu, sesuai jadwal pengantaran.",
    },
]

LANGKAH_BERANDA = [
    {
        "no": "1",
        "icon": "docs.svg",
        "title": "Pilih Paket Langganan",
        "desc": "Jelajahi pilihan paket katering kami dan temukan durasi yang paling pas untuk kebutuhanmu.",
    },
    {
        "no": "2",
        "icon": "calendar.svg",
        "title": "Atur Jadwal",
        "desc": "Tentukan tanggal dan waktu pemesanan.",
    },
    {
        "no": "3",
        "icon": "card.svg",
        "title": "Lakukan Pembayaran",
        "desc": "Bayar dengan metode yang tersedia.",
    },
    {
        "no": "4",
        "icon": "package.svg",
        "title": "Pesanan Diproses",
        "desc": "Kami masak dengan penuh cinta dan mengirim tepat waktu.",
    },
]


@customer_bp.route("/")
def beranda():
    paket_populer = query_all(
        """
        SELECT p.*, COUNT(o.order_id) AS total_orders
        FROM packages p
        LEFT JOIN orders o ON o.package_id = p.package_id
            AND o.status IN ('Menunggu Verifikasi', 'Aktif', 'Selesai')
        GROUP BY p.package_id, p.package_name, p.price, p.duration_days,
                 p.applicable_days, p.description, p.image
        ORDER BY total_orders DESC, p.price ASC, p.package_id ASC
        LIMIT 4
        """
    )
    return render_template(
        "home.html",
        paket_populer=paket_populer,
        fitur_list=FITUR_BERANDA,
        langkah_list=LANGKAH_BERANDA,
    )


@customer_bp.route("/menu")
def menu():
    hari_ini = hari_ini_wib()
    awal_pekan = hari_ini - timedelta(days=hari_ini.isoweekday() - 1)
    akhir_pekan = awal_pekan + timedelta(days=6)

    baris = query_all(
        """
        SELECT dm.menu_date, dm.slot, m.menu_id, m.menu_name, m.description, m.image
        FROM daily_menus dm
        JOIN menus m ON m.menu_id = dm.menu_id
        WHERE dm.menu_date BETWEEN %s AND %s
        ORDER BY dm.menu_date ASC, FIELD(dm.slot, 'Pagi', 'Siang', 'Malam')
        """,
        (awal_pekan, akhir_pekan),
    )
    peta = {}
    for item in baris:
        peta.setdefault(item["menu_date"], []).append(item)

    weekly_menus = []
    for i in range(7):
        tgl = awal_pekan + timedelta(days=i)
        weekly_menus.append({
            "tanggal": tgl,
            "nama_hari": NAMA_HARI[tgl.isoweekday()],
            "tanggal_label": format_tanggal_lengkap_id(tgl),
            "menus": peta.get(tgl, []),
            "adalah_hari_ini": tgl == hari_ini,
        })

    paket_list = query_all("SELECT * FROM packages ORDER BY duration_days ASC, price ASC")
    ringkasan_kuota = ambil_ringkasan_kuota_terdekat()

    return render_template(
        "menu.html",
        hari_ini_label=format_tanggal_lengkap_id(hari_ini),
        daily_menus=peta.get(hari_ini, []),
        weekly_menus=weekly_menus,
        paket_list=paket_list,
        ringkasan_kuota=ringkasan_kuota,
        slot_labels=SLOT_LABELS,
    )


@customer_bp.route("/pesan/<int:package_id>", methods=["GET", "POST"])
@wajib_login
def pesan_paket(package_id):
    paket = query_one("SELECT * FROM packages WHERE package_id = %s", (package_id,))
    if not paket:
        flash("Paket tidak ditemukan.", "danger")
        return redirect(url_for("customer.beranda"))

    besok = hari_ini_wib() + timedelta(days=1)
    tanggal_default = cari_tanggal_mulai_terdekat(paket)
    tanggal_terpilih = tanggal_default
    alamat = ""
    catatan = ""
    slot_terpilih = "Pagi"

    if request.method == "POST":
        raw_tgl = request.form.get("start_date", "")
        slot = request.form.get("slot", "")
        alamat = (request.form.get("delivery_address") or "").strip()
        catatan = (request.form.get("notes") or "").strip()
        slot_terpilih = slot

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
        elif len(alamat) > 500:
            flash("Alamat pengantaran maksimal 500 karakter.", "danger")
        elif len(catatan) > 500:
            flash("Catatan tambahan maksimal 500 karakter.", "danger")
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
                                f"Pesanan #ORD-{order_id:04d} berhasil dibuat! Silakan periksa rincian dan lanjutkan pembayaran.",
                                "success",
                            )
                            return redirect(url_for("customer.order_detail", order_id=order_id))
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
        alamat=alamat,
        catatan=catatan,
        slot_terpilih=slot_terpilih,
    )


@customer_bp.route("/api/kuota/<int:package_id>")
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


@customer_bp.route("/bayar/<int:order_id>", methods=["GET", "POST"])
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
        return redirect(url_for("customer.pesanan_saya"))

    status = pesanan["status"]
    hari_ini = hari_ini_wib()
    sekarang = sekarang_wib()
    deadline = hitung_deadline_bayar(pesanan["created_at"], pesanan["start_date"])
    bisa_unggah = False
    alasan_tidak = None

    if status == "Belum Dibayar":
        if hari_ini >= pesanan["start_date"] or sekarang > deadline:
            execute_sql(
                "UPDATE orders SET status = 'Dibatalkan' WHERE order_id = %s AND user_id = %s AND status = 'Belum Dibayar'",
                (order_id, session["user_id"]),
            )
            flash("Batas waktu pembayaran telah berakhir. Pesanan otomatis dibatalkan.", "warning")
            return redirect(url_for("customer.order_detail", order_id=order_id))
        bisa_unggah = True
    elif status == "Ditolak":
        if hari_ini >= pesanan["start_date"]:
            alasan_tidak = "Tanggal mulai langganan sudah terlewati sehingga bukti pembayaran tidak dapat diunggah ulang. Silakan buat pesanan baru."
        else:
            cek = cek_kuota_slot(
                pesanan["start_date"],
                pesanan["duration_days"],
                pesanan["applicable_days"],
                pesanan["slot"],
                abaikan_order_id=pesanan["order_id"],
            )
            if not cek["tersedia"]:
                alasan_tidak = cek["pesan"]
            else:
                bisa_unggah = True
    else:
        alasan_tidak = f"Pesanan dengan status {status} tidak memerlukan unggah bukti pembayaran."

    if request.method == "POST":
        if not bisa_unggah:
            flash(alasan_tidak or "Pesanan ini tidak dapat menerima unggahan bukti.", "danger")
            return redirect(url_for("customer.bayar_pesanan", order_id=order_id))

        berkas = request.files.get("payment_proof")
        nama_file, galat = simpan_gambar(berkas, UPLOAD_DIR, f"bukti_{order_id}", EKSTENSI_BUKTI)
        if galat:
            flash(galat, "danger")
        else:
            execute_sql(
                """
                UPDATE orders
                SET payment_proof = %s, status = 'Menunggu Verifikasi', rejection_reason = ''
                WHERE order_id = %s
                """,
                (nama_file, order_id),
            )
            flash("Bukti pembayaran berhasil diunggah. Menunggu verifikasi Admin.", "success")
            return redirect(url_for("customer.order_detail", order_id=order_id))

    return render_template(
        "bayar.html",
        pesanan=pesanan,
        bisa_unggah=bisa_unggah,
        alasan_tidak=alasan_tidak,
        rekening_bank=REKENING_BANK,
        deadline_label=format_waktu_id(deadline),
    )


@customer_bp.route("/pesanan-saya")
@wajib_login
def pesanan_saya():
    uid = session["user_id"]
    q = (request.args.get("q") or "").strip()[:100]
    where = "WHERE o.user_id = %s"
    params = [uid]

    if q:
        bersih = re.sub(r"^#?(?:ORD)?-?", "", q, flags=re.IGNORECASE)
        id_term = bersih.lstrip("0") if bersih.isdigit() else ""
        like = f"%{q}%"
        if id_term:
            where += " AND (CAST(o.order_id AS CHAR) LIKE %s OR p.package_name LIKE %s)"
            params.extend([f"%{id_term}%", like])
        else:
            where += " AND p.package_name LIKE %s"
            params.append(like)

    total = query_one(
        f"SELECT COUNT(*) AS jml FROM orders o JOIN packages p ON p.package_id = o.package_id {where}",
        tuple(params),
    )["jml"]
    pag = info_pagination(total, request.args.get("p", 1), 4)
    daftar_pesanan = query_all(
        f"""
        SELECT o.*, p.package_name, p.image AS package_image
        FROM orders o
        JOIN packages p ON p.package_id = o.package_id
        {where}
        ORDER BY o.created_at DESC, o.order_id DESC
        LIMIT %s OFFSET %s
        """,
        tuple(params + [4, pag["offset"]]),
    )

    return render_template("pesanan_saya.html", daftar_pesanan=daftar_pesanan, q=q, pagination=pag)


@customer_bp.route("/pesanan/<int:order_id>")
@wajib_login
def order_detail(order_id):
    pesanan = query_one(
        """
        SELECT o.*, p.package_name, p.description AS package_description,
               p.duration_days, p.image AS package_image
        FROM orders o
        JOIN packages p ON p.package_id = o.package_id
        WHERE o.order_id = %s AND o.user_id = %s
        """,
        (order_id, session["user_id"]),
    )
    if not pesanan:
        flash("Pesanan tidak ditemukan.", "danger")
        return redirect(url_for("customer.pesanan_saya"))

    deadline_label = None
    if pesanan["status"] == "Belum Dibayar":
        deadline = hitung_deadline_bayar(pesanan["created_at"], pesanan["start_date"])
        deadline_label = format_waktu_id(deadline)

    return render_template(
        "order_detail.html",
        pesanan=pesanan,
        deadline_label=deadline_label,
        slot_labels=SLOT_LABELS,
    )


@customer_bp.route("/pesanan/<int:order_id>/batal", methods=["POST"])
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
    return redirect(url_for("customer.order_detail", order_id=order_id))


@customer_bp.route("/profil", methods=["GET", "POST"])
@wajib_login
def profile():
    user = query_one("SELECT * FROM users WHERE user_id = %s", (session["user_id"],))
    if not user:
        session.clear()
        flash("Akun Anda tidak ditemukan. Silakan login kembali.", "warning")
        return redirect(url_for("auth.login"))

    form = {
        "name": user["name"],
        "email": user["email"],
        "phone_number": user["phone_number"] or "",
        "address": user["address"] or "",
    }

    if request.method == "POST":
        nama = (request.form.get("name") or "").strip()
        email = (request.form.get("email") or "").strip().lower()
        telepon_raw = (request.form.get("phone_number") or "").strip()
        alamat = (request.form.get("address") or "").strip()
        current_password = request.form.get("current_password", "")
        form = {
            "name": nama,
            "email": email,
            "phone_number": telepon_raw,
            "address": alamat,
        }
        telepon = normalisasi_hp(telepon_raw)
        email_berubah = email != (user["email"] or "").lower()

        if not nama:
            flash("Nama lengkap wajib diisi.", "danger")
        elif len(nama) > 100:
            flash("Nama lengkap maksimal 100 karakter.", "danger")
        elif not email_valid(email):
            flash("Format email tidak valid.", "danger")
        elif email_berubah and query_one(
            "SELECT user_id FROM users WHERE LOWER(email) = %s AND user_id != %s",
            (email, session["user_id"]),
        ):
            flash("Email sudah terdaftar.", "danger")
        elif not telepon_raw:
            flash("Nomor telepon wajib diisi.", "danger")
        elif telepon is None:
            flash("Format nomor telepon tidak valid (9-15 digit angka).", "danger")
        elif len(alamat) > 255:
            flash("Alamat maksimal 255 karakter.", "danger")
        elif email_berubah and not current_password:
            flash("Kata sandi wajib diisi untuk mengubah email.", "danger")
        elif email_berubah and not check_password_hash(user["password_hash"], current_password):
            flash("Kata sandi salah.", "danger")
        else:
            execute_sql(
                """
                UPDATE users
                SET name = %s, email = %s, phone_number = %s, address = %s
                WHERE user_id = %s
                """,
                (nama, email, telepon, alamat or None, session["user_id"]),
            )
            if email_berubah:
                session.clear()
                flash("Email berhasil diubah. Silakan login kembali dengan email baru.", "success")
                return redirect(url_for("auth.login"))
            session["user_name"] = nama
            flash("Profil berhasil diperbarui.", "success")
            return redirect(url_for("customer.profile"))

    return render_template("profile.html", form=form, user=user)


@customer_bp.route("/profil/password", methods=["POST"])
@wajib_login
def ubah_password():
    user = query_one("SELECT * FROM users WHERE user_id = %s", (session["user_id"],))
    if not user:
        session.clear()
        flash("Akun Anda tidak ditemukan. Silakan login kembali.", "warning")
        return redirect(url_for("auth.login"))

    lama = request.form.get("old_password", "")
    baru = request.form.get("new_password", "")
    konfirmasi = request.form.get("confirm_password", "")

    berhasil = False
    if not lama:
        flash("Kata sandi lama wajib diisi.", "danger")
    elif not check_password_hash(user["password_hash"], lama):
        flash("Kata sandi lama salah.", "danger")
    elif not baru:
        flash("Kata sandi baru wajib diisi.", "danger")
    elif len(baru) < 8:
        flash("Kata sandi baru minimal 8 karakter.", "danger")
    elif len(baru) > 72:
        flash("Kata sandi baru maksimal 72 karakter.", "danger")
    elif baru == lama:
        flash("Kata sandi baru harus berbeda dari kata sandi lama.", "danger")
    elif baru != konfirmasi:
        flash("Konfirmasi kata sandi tidak cocok.", "danger")
    else:
        execute_sql(
            "UPDATE users SET password_hash = %s WHERE user_id = %s",
            (generate_password_hash(baru), session["user_id"]),
        )
        flash("Kata sandi berhasil diubah.", "success")
        berhasil = True

    if berhasil:
        return redirect(url_for("customer.profile"))
    return redirect(url_for("customer.profile", password=1))

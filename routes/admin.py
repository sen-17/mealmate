import re
from datetime import date, timedelta

from flask import Blueprint, flash, redirect, render_template, request, url_for
from db import execute_sql, get_db, query_all, query_one
from keamanan import wajib_admin, wajib_login
from kuota import (
    SLOT_LABELS,
    SLOT_LIST,
    ambil_kapasitas_slot,
    format_tanggal_lengkap_id,
    hari_ini_wib,
)
from validasi import EKSTENSI_GAMBAR, IMG_DIR, info_pagination, simpan_gambar

admin_bp = Blueprint("admin", __name__, url_prefix="/admin")

DAFTAR_STATUS = [
    "Belum Dibayar",
    "Menunggu Verifikasi",
    "Aktif",
    "Selesai",
    "Ditolak",
    "Dibatalkan",
]
HARI_BERLAKU = ("Senin-Jumat", "Setiap Hari")


def _menu_terkait_order_aktif(menu_id):
    baris = query_one(
        """
        SELECT COUNT(*) AS jml
        FROM daily_menus dm
        JOIN orders o ON o.slot = dm.slot
        JOIN packages p ON p.package_id = o.package_id
        WHERE dm.menu_id = %s
          AND o.status IN ('Menunggu Verifikasi', 'Aktif')
          AND dm.menu_date >= o.start_date
          AND dm.menu_date <= COALESCE(o.end_date, DATE_ADD(o.start_date, INTERVAL (p.duration_days * 2) DAY))
        """,
        (menu_id,),
    )
    return baris["jml"] > 0


def _paket_terkait_order_aktif(package_id):
    baris = query_one(
        """
        SELECT COUNT(*) AS jml
        FROM orders
        WHERE package_id = %s AND status IN ('Menunggu Verifikasi', 'Aktif')
        """,
        (package_id,),
    )
    return baris["jml"] > 0


def _jadwal_terkait_order_aktif(tanggal, slot):
    baris = query_one(
        """
        SELECT COUNT(*) AS jml
        FROM orders o
        JOIN packages p ON p.package_id = o.package_id
        WHERE o.slot = %s
          AND o.status IN ('Menunggu Verifikasi', 'Aktif')
          AND %s >= o.start_date
          AND %s <= COALESCE(o.end_date, DATE_ADD(o.start_date, INTERVAL (p.duration_days * 2) DAY))
        """,
        (slot, tanggal, tanggal),
    )
    return baris["jml"] > 0


def _tanggal_valid(nilai):
    try:
        tgl = date.fromisoformat(nilai)
    except (TypeError, ValueError):
        return None
    if tgl.isoformat() != nilai:
        return None
    if not (2000 <= tgl.year <= 2100):
        return None
    return tgl


def _bilangan_bersih(nilai, maksimum):
    if nilai is None:
        return None
    teks = str(nilai).replace(".", "").replace(",", "").replace(" ", "")
    if not teks or not teks.isdigit():
        return None
    angka = int(teks.lstrip("0") or "0")
    if angka < 1 or angka > maksimum:
        return None
    return angka


@admin_bp.route("/")
@wajib_login
@wajib_admin
def dashboard():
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
    pesanan_pending = query_all(
        """
        SELECT o.*, u.name AS customer_name, u.email AS customer_email, p.package_name
        FROM orders o
        JOIN users u ON u.user_id = o.user_id
        JOIN packages p ON p.package_id = o.package_id
        WHERE o.status = 'Menunggu Verifikasi'
        ORDER BY o.created_at ASC, o.order_id ASC
        LIMIT 5
        """
    )
    pesanan_terbaru = query_all(
        """
        SELECT o.*, u.name AS customer_name, p.package_name
        FROM orders o
        JOIN users u ON u.user_id = o.user_id
        JOIN packages p ON p.package_id = o.package_id
        ORDER BY o.created_at DESC, o.order_id DESC
        LIMIT 5
        """
    )
    hari_ini = hari_ini_wib()
    return render_template(
        "admin/dashboard.html",
        ringkasan=ringkasan,
        pesanan_pending=pesanan_pending,
        pesanan_terbaru=pesanan_terbaru,
        hari_ini_label=format_tanggal_lengkap_id(hari_ini),
    )


@admin_bp.route("/pesanan")
@wajib_login
@wajib_admin
def orders():
    status_filter = (request.args.get("status") or "Semua").strip()
    if status_filter not in DAFTAR_STATUS:
        status_filter = "Semua"
    slot_filter = (request.args.get("slot") or "Semua").strip()
    if slot_filter not in SLOT_LIST:
        slot_filter = "Semua"
    q = (request.args.get("q") or "").strip()[:100]

    where = "WHERE 1=1"
    params = []
    if status_filter != "Semua":
        where += " AND o.status = %s"
        params.append(status_filter)
    if slot_filter != "Semua":
        where += " AND o.slot = %s"
        params.append(slot_filter)
    if q:
        bersih = re.sub(r"^#?(?:ORD)?-?", "", q, flags=re.IGNORECASE)
        id_term = bersih.lstrip("0") if bersih.isdigit() else bersih
        like = f"%{q}%"
        where += (
            " AND (CAST(o.order_id AS CHAR) LIKE %s OR u.name LIKE %s"
            " OR p.package_name LIKE %s OR COALESCE(u.phone_number, '') LIKE %s)"
        )
        params.extend([f"%{id_term or q}%", like, like, like])

    total = query_one(
        f"""
        SELECT COUNT(*) AS jml
        FROM orders o
        JOIN users u ON u.user_id = o.user_id
        JOIN packages p ON p.package_id = o.package_id
        {where}
        """,
        tuple(params),
    )["jml"]
    pag = info_pagination(total, request.args.get("p", 1), 10)
    pesanan_list = query_all(
        f"""
        SELECT o.*, u.name AS customer_name, u.email AS customer_email,
               u.phone_number AS customer_phone, p.package_name
        FROM orders o
        JOIN users u ON u.user_id = o.user_id
        JOIN packages p ON p.package_id = o.package_id
        {where}
        ORDER BY o.created_at DESC, o.order_id DESC
        LIMIT %s OFFSET %s
        """,
        tuple(params + [10, pag["offset"]]),
    )

    return render_template(
        "admin/orders.html",
        pesanan_list=pesanan_list,
        status_filter=status_filter,
        slot_filter=slot_filter,
        q=q,
        pagination=pag,
        daftar_status=DAFTAR_STATUS,
        slot_labels=SLOT_LABELS,
    )


@admin_bp.route("/pesanan/<int:order_id>")
@wajib_login
@wajib_admin
def order_detail(order_id):
    pesanan = query_one(
        """
        SELECT o.*, u.name AS customer_name, u.email AS customer_email,
               u.phone_number AS customer_phone, u.address AS customer_address,
               p.package_name, p.description AS package_description,
               p.duration_days, p.image AS package_image
        FROM orders o
        JOIN users u ON u.user_id = o.user_id
        JOIN packages p ON p.package_id = o.package_id
        WHERE o.order_id = %s
        """,
        (order_id,),
    )
    if not pesanan:
        flash("Pesanan tidak ditemukan.", "danger")
        return redirect(url_for("admin.orders"))
    return render_template(
        "admin/order_detail.html",
        pesanan=pesanan,
        slot_labels=SLOT_LABELS,
    )


@admin_bp.route("/pesanan/<int:order_id>/status", methods=["POST"])
@wajib_login
@wajib_admin
def ubah_status(order_id):
    pesanan = query_one("SELECT * FROM orders WHERE order_id = %s", (order_id,))
    if not pesanan:
        flash("Pesanan tidak ditemukan.", "danger")
        return redirect(url_for("admin.orders"))

    aksi = request.form.get("action", "")
    alasan = (request.form.get("rejection_reason") or "").strip()

    if aksi in ("approve", "reject"):
        if pesanan["status"] != "Menunggu Verifikasi" or not pesanan["payment_proof"]:
            flash("Pesanan ini tidak sedang menunggu verifikasi bukti pembayaran.", "danger")
        elif aksi == "reject" and not alasan:
            flash("Alasan penolakan wajib diisi.", "danger")
        elif len(alasan) > 255:
            flash("Alasan penolakan maksimal 255 karakter.", "danger")
        elif aksi == "approve":
            execute_sql(
                "UPDATE orders SET status = 'Aktif', rejection_reason = '' WHERE order_id = %s",
                (order_id,),
            )
            flash(f"Pesanan #ORD-{order_id:04d} disetujui dan kini berstatus Aktif.", "success")
        else:
            execute_sql(
                "UPDATE orders SET status = 'Ditolak', rejection_reason = %s WHERE order_id = %s",
                (alasan, order_id),
            )
            flash(f"Pesanan #ORD-{order_id:04d} ditolak dengan alasan yang dicatat.", "warning")
    elif aksi == "complete":
        if pesanan["status"] != "Aktif":
            flash("Hanya pesanan berstatus Aktif yang dapat ditandai Selesai.", "danger")
        else:
            execute_sql("UPDATE orders SET status = 'Selesai' WHERE order_id = %s", (order_id,))
            flash(f"Pesanan #ORD-{order_id:04d} ditandai Selesai.", "success")
    else:
        flash("Aksi yang diminta tidak dikenali.", "danger")

    return redirect(url_for("admin.order_detail", order_id=order_id))


@admin_bp.route("/menu")
@wajib_login
@wajib_admin
def menus():
    q = (request.args.get("q") or "").strip()[:100]
    where = ""
    params = []
    if q:
        where = "WHERE menu_name LIKE %s OR description LIKE %s"
        params = [f"%{q}%", f"%{q}%"]

    total = query_one(f"SELECT COUNT(*) AS jml FROM menus {where}", tuple(params))["jml"]
    pag = info_pagination(total, request.args.get("p", 1), 8)
    menu_list = query_all(
        f"SELECT * FROM menus {where} ORDER BY menu_id DESC LIMIT %s OFFSET %s",
        tuple(params + [8, pag["offset"]]),
    )

    menu_edit = None
    edit_id = request.args.get("edit")
    if edit_id and edit_id.isdigit():
        menu_edit = query_one("SELECT * FROM menus WHERE menu_id = %s", (int(edit_id),))

    return render_template(
        "admin/menus.html",
        menu_list=menu_list,
        q=q,
        pagination=pag,
        menu_edit=menu_edit,
    )


@admin_bp.route("/menu/simpan", methods=["POST"])
@wajib_login
@wajib_admin
def menu_simpan():
    raw_id = (request.form.get("menu_id") or "").strip()
    menu_id = int(raw_id) if raw_id.isdigit() else 0
    nama = (request.form.get("menu_name") or "").strip()
    deskripsi = (request.form.get("description") or "").strip()
    berkas = request.files.get("image")

    menu_lama = query_one("SELECT * FROM menus WHERE menu_id = %s", (menu_id,)) if menu_id > 0 else None
    if menu_id > 0 and not menu_lama:
        flash("Data menu tidak ditemukan.", "danger")
        return redirect(url_for("admin.menus"))

    galat = None
    if not nama:
        galat = "Nama menu wajib diisi."
    elif len(nama) > 100:
        galat = "Nama menu maksimal 100 karakter."
    elif not deskripsi:
        galat = "Deskripsi menu wajib diisi."
    elif len(deskripsi) > 5000:
        galat = "Deskripsi menu maksimal 5000 karakter."

    nama_gambar = menu_lama["image"] if menu_lama else "nasi-lemak.webp"
    ada_berkas = berkas is not None and bool(berkas.filename)
    if galat is None and ada_berkas:
        nama_baru, galat_unggah = simpan_gambar(berkas, IMG_DIR, "menu", EKSTENSI_GAMBAR)
        if galat_unggah:
            galat = galat_unggah
        else:
            nama_gambar = nama_baru

    if galat:
        flash(galat, "danger")
        return redirect(url_for("admin.menus"))

    if menu_id > 0:
        execute_sql(
            "UPDATE menus SET menu_name = %s, description = %s, image = %s WHERE menu_id = %s",
            (nama, deskripsi, nama_gambar, menu_id),
        )
        flash(f"Menu '{nama}' berhasil diperbarui.", "success")
    else:
        execute_sql(
            "INSERT INTO menus (menu_name, description, image) VALUES (%s, %s, %s)",
            (nama, deskripsi, nama_gambar),
        )
        flash(f"Menu '{nama}' berhasil ditambahkan.", "success")
    return redirect(url_for("admin.menus"))


@admin_bp.route("/menu/<int:menu_id>/hapus", methods=["POST"])
@wajib_login
@wajib_admin
def menu_hapus(menu_id):
    menu = query_one("SELECT menu_id, menu_name FROM menus WHERE menu_id = %s", (menu_id,))
    if not menu:
        flash("Menu tidak ditemukan.", "danger")
    elif _menu_terkait_order_aktif(menu_id):
        flash("Menu tidak dapat dihapus karena masih termasuk dalam paket langganan aktif.", "danger")
    else:
        execute_sql("DELETE FROM menus WHERE menu_id = %s", (menu_id,))
        flash(f"Menu '{menu['menu_name']}' berhasil dihapus.", "success")
    return redirect(url_for("admin.menus"))


@admin_bp.route("/paket")
@wajib_login
@wajib_admin
def packages():
    q = (request.args.get("q") or "").strip()[:100]
    where = ""
    params = []
    if q:
        where = "WHERE package_name LIKE %s OR description LIKE %s OR applicable_days LIKE %s"
        params = [f"%{q}%", f"%{q}%", f"%{q}%"]

    total = query_one(f"SELECT COUNT(*) AS jml FROM packages {where}", tuple(params))["jml"]
    pag = info_pagination(total, request.args.get("p", 1), 8)
    paket_list = query_all(
        f"SELECT * FROM packages {where} ORDER BY package_id DESC LIMIT %s OFFSET %s",
        tuple(params + [8, pag["offset"]]),
    )

    paket_edit = None
    edit_id = request.args.get("edit")
    if edit_id and edit_id.isdigit():
        paket_edit = query_one("SELECT * FROM packages WHERE package_id = %s", (int(edit_id),))

    return render_template(
        "admin/packages.html",
        paket_list=paket_list,
        q=q,
        pagination=pag,
        paket_edit=paket_edit,
        hari_berlaku=HARI_BERLAKU,
    )


@admin_bp.route("/paket/simpan", methods=["POST"])
@wajib_login
@wajib_admin
def paket_simpan():
    raw_id = (request.form.get("package_id") or "").strip()
    package_id = int(raw_id) if raw_id.isdigit() else 0
    nama = (request.form.get("package_name") or "").strip()
    deskripsi = (request.form.get("description") or "").strip()
    durasi = (request.form.get("duration_days") or "").strip()
    harga_raw = (request.form.get("price") or "").strip()
    hari_berlaku = (request.form.get("applicable_days") or "").strip()
    berkas = request.files.get("image")

    paket_lama = query_one("SELECT * FROM packages WHERE package_id = %s", (package_id,)) if package_id > 0 else None
    if package_id > 0 and not paket_lama:
        flash("Data paket langganan tidak ditemukan.", "danger")
        return redirect(url_for("admin.packages"))

    galat = None
    harga = _bilangan_bersih(harga_raw, 2000000000)
    durasi_angka = _bilangan_bersih(durasi, 365)

    if not nama:
        galat = "Nama paket wajib diisi."
    elif len(nama) > 100:
        galat = "Nama paket maksimal 100 karakter."
    elif query_one(
        """
        SELECT package_id FROM packages
        WHERE LOWER(TRIM(package_name)) = LOWER(TRIM(%s)) AND package_id != %s
        """,
        (nama, package_id),
    ):
        galat = "Nama paket sudah digunakan."
    elif not harga_raw:
        galat = "Harga paket wajib diisi."
    elif harga is None:
        galat = "Harga tidak valid. Masukkan nominal angka 1 - 2.000.000.000."
    elif not durasi:
        galat = "Durasi hari wajib diisi."
    elif durasi_angka is None:
        galat = "Durasi hari harus berupa bilangan bulat 1 - 365."
    elif hari_berlaku not in HARI_BERLAKU:
        galat = "Pilihan hari berlaku tidak valid."
    elif not deskripsi:
        galat = "Deskripsi paket wajib diisi."
    elif len(deskripsi) > 5000:
        galat = "Deskripsi paket maksimal 5000 karakter."

    nama_gambar = (paket_lama["image"] if paket_lama else None) or "nasi-lemak.webp"
    ada_berkas = berkas is not None and bool(berkas.filename)
    if galat is None and ada_berkas:
        nama_baru, galat_unggah = simpan_gambar(berkas, IMG_DIR, "paket", EKSTENSI_GAMBAR)
        if galat_unggah:
            galat = galat_unggah
        else:
            nama_gambar = nama_baru

    if galat:
        flash(galat, "danger")
        return redirect(url_for("admin.packages"))

    if package_id > 0:
        execute_sql(
            """
            UPDATE packages
            SET package_name = %s, description = %s, price = %s,
                duration_days = %s, applicable_days = %s, image = %s
            WHERE package_id = %s
            """,
            (nama, deskripsi, harga, durasi_angka, hari_berlaku, nama_gambar, package_id),
        )
        flash(f"Paket '{nama}' berhasil diperbarui.", "success")
    else:
        execute_sql(
            """
            INSERT INTO packages (package_name, description, price, duration_days, applicable_days, image)
            VALUES (%s, %s, %s, %s, %s, %s)
            """,
            (nama, deskripsi, harga, durasi_angka, hari_berlaku, nama_gambar),
        )
        flash(f"Paket '{nama}' berhasil ditambahkan.", "success")
    return redirect(url_for("admin.packages"))


@admin_bp.route("/paket/<int:package_id>/hapus", methods=["POST"])
@wajib_login
@wajib_admin
def paket_hapus(package_id):
    paket = query_one("SELECT package_id, package_name FROM packages WHERE package_id = %s", (package_id,))
    if not paket:
        flash("Paket langganan tidak ditemukan.", "danger")
    elif _paket_terkait_order_aktif(package_id):
        flash("Paket tidak dapat dihapus karena masih digunakan dalam langganan aktif.", "danger")
    else:
        execute_sql("DELETE FROM packages WHERE package_id = %s", (package_id,))
        flash(f"Paket '{paket['package_name']}' berhasil dihapus.", "success")
    return redirect(url_for("admin.packages"))


@admin_bp.route("/jadwal")
@wajib_login
@wajib_admin
def schedules():
    hari_ini = hari_ini_wib()
    batas = hari_ini + timedelta(days=13)
    total = query_one(
        """
        SELECT COUNT(*) AS jml
        FROM daily_menus dm
        WHERE dm.menu_date BETWEEN %s AND %s
        """,
        (hari_ini, batas),
    )["jml"]
    pag = info_pagination(total, request.args.get("p", 1), 12)
    jadwal = query_all(
        """
        SELECT dm.daily_menu_id, dm.menu_date, dm.slot, dm.menu_id,
               m.menu_name, m.description, m.image
        FROM daily_menus dm
        JOIN menus m ON m.menu_id = dm.menu_id
        WHERE dm.menu_date BETWEEN %s AND %s
        ORDER BY dm.menu_date ASC, FIELD(dm.slot, 'Pagi', 'Siang', 'Malam')
        LIMIT %s OFFSET %s
        """,
        (hari_ini, batas, 12, pag["offset"]),
    )
    semua_menu = query_all("SELECT menu_id, menu_name FROM menus ORDER BY menu_name ASC")

    jadwal_edit = None
    edit_date = (request.args.get("edit_date") or "").strip()
    edit_slot = (request.args.get("edit_slot") or "").strip()
    if edit_date and edit_slot in SLOT_LIST:
        jadwal_edit = query_one(
            """
            SELECT dm.menu_date, dm.slot, dm.menu_id
            FROM daily_menus dm
            WHERE dm.menu_date = %s AND dm.slot = %s
            """,
            (edit_date, edit_slot),
        )

    return render_template(
        "admin/schedules.html",
        jadwal=jadwal,
        semua_menu=semua_menu,
        kapasitas=ambil_kapasitas_slot(),
        hari_ini=hari_ini.isoformat(),
        hari_ini_label=format_tanggal_lengkap_id(hari_ini),
        slot_labels=SLOT_LABELS,
        jadwal_edit=jadwal_edit,
        batas_label=format_tanggal_lengkap_id(batas),
        pagination=pag,
    )


@admin_bp.route("/jadwal/simpan", methods=["POST"])
@wajib_login
@wajib_admin
def jadwal_simpan():
    tanggal_raw = (request.form.get("date") or "").strip()
    slot = (request.form.get("slot") or "").strip()
    raw_menu = (request.form.get("menu_id") or "").strip()
    orig_date = (request.form.get("original_date") or "").strip()
    orig_slot = (request.form.get("original_slot") or "").strip()

    menu_id = int(raw_menu) if raw_menu.isdigit() else 0
    tanggal = _tanggal_valid(tanggal_raw)

    if not tanggal:
        flash("Tanggal penyajian wajib diisi dengan format yang valid.", "danger")
        return redirect(url_for("admin.schedules"))
    if slot not in SLOT_LIST:
        flash("Slot waktu wajib dipilih (Pagi, Siang, atau Malam).", "danger")
        return redirect(url_for("admin.schedules"))
    if menu_id <= 0 or not query_one("SELECT menu_id FROM menus WHERE menu_id = %s", (menu_id,)):
        flash("Menu hidangan wajib dipilih.", "danger")
        return redirect(url_for("admin.schedules"))

    pindah = bool(orig_date) and bool(orig_slot) and (orig_date != tanggal_raw or orig_slot != slot)
    if pindah and _jadwal_terkait_order_aktif(orig_date, orig_slot):
        flash(
            "Jadwal lama tidak dapat diubah tanggal/slot-nya karena terkait pesanan langganan aktif.",
            "danger",
        )
        return redirect(url_for("admin.schedules"))

    conn = get_db()
    try:
        with conn.cursor() as cur:
            if pindah:
                cur.execute(
                    "DELETE FROM daily_menus WHERE menu_date = %s AND slot = %s",
                    (orig_date, orig_slot),
                )
            cur.execute(
                """
                INSERT INTO daily_menus (menu_date, slot, menu_id) VALUES (%s, %s, %s)
                ON DUPLICATE KEY UPDATE menu_id = VALUES(menu_id)
                """,
                (tanggal, slot, menu_id),
            )
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()

    flash("Jadwal menu berhasil disimpan.", "success")
    return redirect(url_for("admin.schedules"))


@admin_bp.route("/jadwal/hapus", methods=["POST"])
@wajib_login
@wajib_admin
def jadwal_hapus():
    tanggal_raw = (request.form.get("date") or "").strip()
    slot = (request.form.get("slot") or "").strip()
    tanggal = _tanggal_valid(tanggal_raw)

    if not tanggal or slot not in SLOT_LIST:
        flash("Data jadwal tidak valid.", "danger")
    elif _jadwal_terkait_order_aktif(tanggal_raw, slot):
        flash("Jadwal tidak dapat dihapus karena masih termasuk dalam paket langganan aktif.", "danger")
    else:
        execute_sql("DELETE FROM daily_menus WHERE menu_date = %s AND slot = %s", (tanggal_raw, slot))
        flash("Jadwal menu berhasil dihapus.", "success")
    return redirect(url_for("admin.schedules"))


@admin_bp.route("/kuota", methods=["POST"])
@wajib_login
@wajib_admin
def simpan_kuota():
    nilai_slot = {}
    for slot in SLOT_LIST:
        nilai = (request.form.get(f"quota_{slot}") or "").strip()
        if not nilai.isdigit() or not (1 <= int(nilai) <= 10000):
            flash(f"Nilai kuota slot {slot} harus berupa angka 1 - 10.000.", "danger")
            return redirect(url_for("admin.schedules"))
        nilai_slot[slot] = int(nilai)

    for slot, nilai in nilai_slot.items():
        execute_sql(
            """
            INSERT INTO slot_quotas (slot, max_portions) VALUES (%s, %s)
            ON DUPLICATE KEY UPDATE max_portions = VALUES(max_portions)
            """,
            (slot, nilai),
        )
    flash("Batas kapasitas kuota slot berhasil diperbarui.", "success")
    return redirect(url_for("admin.schedules"))

from flask import Blueprint, flash, redirect, render_template, request, session, url_for
from werkzeug.security import check_password_hash, generate_password_hash

from db import execute_sql, query_one
from keamanan import aman_redirect
from validasi import email_valid, normalisasi_hp

auth_bp = Blueprint("auth", __name__)


@auth_bp.route("/register", methods=["GET", "POST"])
def register():
    if "user_id" in session:
        return redirect(url_for("customer.beranda"))

    form = {"name": "", "email": "", "phone_number": ""}

    if request.method == "POST":
        nama = (request.form.get("name") or "").strip()
        email = (request.form.get("email") or "").strip().lower()
        telepon_raw = (request.form.get("phone_number") or "").strip()
        password = request.form.get("password", "")
        konfirmasi = request.form.get("confirm_password", "")
        form = {"name": nama, "email": email, "phone_number": telepon_raw}
        telepon = normalisasi_hp(telepon_raw)

        if not nama:
            flash("Nama lengkap wajib diisi.", "danger")
        elif len(nama) > 100:
            flash("Nama lengkap maksimal 100 karakter.", "danger")
        elif not email_valid(email):
            flash("Format email tidak valid.", "danger")
        elif query_one("SELECT user_id FROM users WHERE LOWER(email) = %s", (email,)):
            flash("Email sudah terdaftar. Silakan masuk atau gunakan email lain.", "danger")
        elif not telepon_raw:
            flash("Nomor telepon wajib diisi.", "danger")
        elif telepon is None:
            flash("Format nomor telepon tidak valid (9-15 digit angka).", "danger")
        elif not password:
            flash("Kata sandi wajib diisi.", "danger")
        elif len(password) < 8:
            flash("Kata sandi minimal 8 karakter.", "danger")
        elif password != konfirmasi:
            flash("Konfirmasi kata sandi tidak cocok.", "danger")
        else:
            pw_hash = generate_password_hash(password)
            execute_sql(
                """
                INSERT INTO users (name, email, phone_number, password_hash, role)
                VALUES (%s, %s, %s, %s, 'customer')
                """,
                (nama, email, telepon, pw_hash),
            )
            flash("Pendaftaran akun berhasil! Silakan masuk menggunakan email dan kata sandi Anda.", "success")
            return redirect(url_for("auth.login"))

    return render_template("register.html", form=form)


@auth_bp.route("/login", methods=["GET", "POST"])
def login():
    if "user_id" in session:
        return redirect(url_for("customer.beranda"))

    email_terisi = ""

    if request.method == "POST":
        email = (request.form.get("email") or "").strip().lower()
        password = request.form.get("password", "")
        email_terisi = email
        user = query_one("SELECT * FROM users WHERE email = %s", (email,))

        if not user or not check_password_hash(user["password_hash"], password):
            flash("Email atau kata sandi salah.", "danger")
        else:
            session.clear()
            session["user_id"] = user["user_id"]
            session["user_name"] = user["name"]
            session["role"] = user["role"]
            flash(f"Selamat datang kembali, {user['name']}!", "success")
            tujuan = aman_redirect(request.args.get("next"))
            if user["role"] == "admin" and not tujuan:
                return redirect(url_for("admin.dashboard"))
            return redirect(tujuan or url_for("customer.beranda"))

    return render_template("login.html", email=email_terisi)


@auth_bp.route("/logout", methods=["POST"])
def logout():
    session.clear()
    flash("Anda telah berhasil keluar dari sesi.", "success")
    return redirect(url_for("auth.login"))

import os

from flask import Flask, render_template, request

from db import load_env
from keamanan import csrf_token, periksa_csrf
from kuota import format_tanggal_id, hari_ini_wib, sinkronkan_pesanan
from routes.admin import admin_bp
from routes.auth import auth_bp
from routes.customer import customer_bp


def create_app():
    load_env()

    app = Flask(__name__)
    app.secret_key = os.environ.get("SECRET_KEY", "mealmate-flask-dev-secret")
    app.config["MAX_CONTENT_LENGTH"] = 2 * 1024 * 1024

    @app.template_filter("rupiah")
    def format_rupiah(angka):
        return f"Rp {int(angka or 0):,}".replace(",", ".")

    @app.template_filter("tgl_id")
    def filter_tanggal_id(nilai):
        return format_tanggal_id(nilai)

    @app.context_processor
    def inject_csrf():
        return {"csrf_token": csrf_token, "current_year": hari_ini_wib().year}

    @app.before_request
    def sebelum_request():
        periksa_csrf()
        if request.blueprint in ("customer", "admin"):
            sinkronkan_pesanan()

    @app.errorhandler(400)
    def galat_400(err):
        pesan = getattr(err, "description", None) or "Permintaan tidak valid."
        return render_template(
            "error.html",
            kode=400,
            judul="Permintaan Tidak Valid",
            pesan=pesan,
        ), 400

    @app.errorhandler(404)
    def galat_404(err):
        return render_template(
            "error.html",
            kode=404,
            judul="Halaman Tidak Ditemukan",
            pesan="Halaman yang Anda cari tidak tersedia atau telah dipindahkan.",
        ), 404

    @app.errorhandler(413)
    def galat_413(err):
        return render_template(
            "error.html",
            kode=413,
            judul="Berkas Terlalu Besar",
            pesan="Ukuran berkas yang diunggah melebihi batas maksimal 2 MB.",
        ), 413

    @app.errorhandler(500)
    def galat_500(err):
        return render_template(
            "error.html",
            kode=500,
            judul="Terjadi Kesalahan Server",
            pesan="Maaf, terjadi kendala saat memproses permintaan Anda. Silakan coba lagi beberapa saat lagi.",
        ), 500

    app.register_blueprint(auth_bp)
    app.register_blueprint(customer_bp)
    app.register_blueprint(admin_bp)

    return app


app = create_app()


if __name__ == "__main__":
    debug = os.environ.get("FLASK_DEBUG", "").strip().lower() in ("1", "true", "yes", "on")
    app.run(host="127.0.0.1", port=5000, debug=debug)

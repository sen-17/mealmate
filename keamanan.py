import secrets
from functools import wraps

from flask import abort, flash, redirect, request, session, url_for

_KUNCI_CSRF = "_csrf_token"


def csrf_token():
    token = session.get(_KUNCI_CSRF)
    if not token:
        token = secrets.token_urlsafe(32)
        session[_KUNCI_CSRF] = token
    return token


def periksa_csrf():
    if request.method in ("POST", "PUT", "PATCH", "DELETE"):
        token = session.get(_KUNCI_CSRF)
        dikirim = request.form.get("csrf_token") or request.headers.get("X-CSRFToken")
        if not token or not dikirim or not secrets.compare_digest(token, dikirim):
            abort(
                400,
                description="Token keamanan (CSRF) tidak valid atau sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.",
            )


def aman_redirect(tujuan):
    if tujuan and tujuan.startswith("/") and not tujuan.startswith("//"):
        return tujuan
    return None


def wajib_login(fungsi):
    @wraps(fungsi)
    def pembungkus(*args, **kwargs):
        if "user_id" not in session:
            flash("Silakan masuk ke akun Anda terlebih dahulu.", "warning")
            return redirect(url_for("auth.login", next=request.path))
        return fungsi(*args, **kwargs)
    return pembungkus


def wajib_admin(fungsi):
    @wraps(fungsi)
    def pembungkus(*args, **kwargs):
        if session.get("role") != "admin":
            flash("Akses ditolak: halaman ini khusus Admin pengelola.", "danger")
            return redirect(url_for("customer.beranda"))
        return fungsi(*args, **kwargs)
    return pembungkus

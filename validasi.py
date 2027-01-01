import re
from pathlib import Path
from uuid import uuid4

BASE_DIR = Path(__file__).resolve().parent
STATIC_DIR = BASE_DIR / "static"
UPLOAD_DIR = STATIC_DIR / "uploads"
IMG_DIR = STATIC_DIR / "img"
UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
IMG_DIR.mkdir(parents=True, exist_ok=True)

EKSTENSI_BUKTI = {"jpg", "png"}
EKSTENSI_GAMBAR = {"jpg", "png", "webp"}
POLA_EMAIL = re.compile(r"^[^@\s]+@[^@\s]+\.[^@\s]+$")


def email_valid(nilai):
    return bool(nilai) and len(nilai) <= 120 and bool(POLA_EMAIL.match(nilai))


def normalisasi_hp(raw):
    teks = (raw or "").strip()
    if not teks or not re.match(r"^\+?[0-9\s\-()]+$", teks):
        return None
    digit = re.sub(r"\D", "", teks)
    return digit if 9 <= len(digit) <= 15 else None


def deteksi_format_gambar(berkas):
    if not berkas:
        return None
    stream = berkas.stream
    posisi = stream.tell()
    try:
        kepala = stream.read(12)
    finally:
        stream.seek(posisi)
    if kepala.startswith(b"\xff\xd8\xff"):
        return "jpg"
    if kepala.startswith(b"\x89PNG\r\n\x1a\n"):
        return "png"
    if kepala[:4] == b"RIFF" and kepala[8:12] == b"WEBP":
        return "webp"
    return None


def simpan_gambar(berkas, direktori, prefix, ekstensi_diizinkan=None):
    ekstensi_diizinkan = set(ekstensi_diizinkan or EKSTENSI_BUKTI)
    daftar_format = "/".join(sorted(e.upper() for e in ekstensi_diizinkan))
    if not berkas or not berkas.filename:
        return None, "Silakan pilih berkas gambar terlebih dahulu."
    ekstensi = deteksi_format_gambar(berkas)
    if ekstensi is None or ekstensi not in ekstensi_diizinkan:
        return None, f"Format berkas tidak sesuai ketentuan (wajib {daftar_format}, maksimal 2 MB)."
    nama = f"{prefix}_{uuid4().hex[:8]}.{ekstensi}"
    tujuan = Path(direktori)
    tujuan.mkdir(parents=True, exist_ok=True)
    berkas.stream.seek(0)
    berkas.save(tujuan / nama)
    return nama, None


def info_pagination(total, halaman, per_halaman):
    total = max(0, int(total))
    per_halaman = max(1, int(per_halaman))
    total_halaman = max(1, (total + per_halaman - 1) // per_halaman)
    try:
        halaman = int(halaman)
    except (TypeError, ValueError):
        halaman = 1
    halaman = max(1, min(total_halaman, halaman))
    offset = (halaman - 1) * per_halaman
    return {
        "halaman": halaman,
        "total_halaman": total_halaman,
        "offset": offset,
        "ada_sebelum": halaman > 1,
        "ada_sesudah": halaman < total_halaman,
        "mulai": offset + 1 if total else 0,
        "selesai": min(offset + per_halaman, total),
        "total": total,
        "nomor": list(range(max(1, halaman - 2), min(total_halaman, halaman + 2) + 1)),
    }

from datetime import date, datetime, time, timedelta
from zoneinfo import ZoneInfo

from db import get_db, query_all

WIB = ZoneInfo("Asia/Jakarta")

SLOT_LIST = ["Pagi", "Siang", "Malam"]
SLOT_LABELS = {
    "Pagi": "Pagi (06.00 - 09.00 WIB)",
    "Siang": "Siang (11.00 - 13.00 WIB)",
    "Malam": "Malam (17.00 - 19.00 WIB)",
}
STATUS_MENGUNCI_KUOTA = ("Belum Dibayar", "Menunggu Verifikasi", "Aktif")
MAKS_BELUM_DIBAYAR = 3

NAMA_HARI = {
    1: "Senin",
    2: "Selasa",
    3: "Rabu",
    4: "Kamis",
    5: "Jumat",
    6: "Sabtu",
    7: "Minggu",
}
NAMA_BULAN = {
    1: "Januari", 2: "Februari", 3: "Maret", 4: "April",
    5: "Mei", 6: "Juni", 7: "Juli", 8: "Agustus",
    9: "September", 10: "Oktober", 11: "November", 12: "Desember",
}


def hari_ini_wib():
    return datetime.now(WIB).date()


def sekarang_wib():
    return datetime.now(WIB).replace(tzinfo=None)


def format_tanggal_id(nilai):
    if not nilai:
        return "-"
    if isinstance(nilai, str):
        nilai = date.fromisoformat(nilai[:10])
    elif isinstance(nilai, datetime):
        nilai = nilai.date()
    return f"{nilai.day} {NAMA_BULAN[nilai.month]} {nilai.year}"


def format_tanggal_lengkap_id(nilai):
    if isinstance(nilai, str):
        nilai = date.fromisoformat(nilai[:10])
    elif isinstance(nilai, datetime):
        nilai = nilai.date()
    return f"{NAMA_HARI[nilai.isoweekday()]}, {format_tanggal_id(nilai)}"


def format_waktu_id(nilai):
    if not nilai:
        return "-"
    if isinstance(nilai, str):
        nilai = datetime.fromisoformat(nilai)
    return f"{format_tanggal_id(nilai)}, {nilai.strftime('%H:%M')} WIB"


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
    besok = hari_ini_wib() + timedelta(days=1)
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
    besok = hari_ini_wib() + timedelta(days=1)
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


def hitung_deadline_bayar(created_at, start_date):
    if isinstance(created_at, str):
        created_at = datetime.fromisoformat(created_at)
    if isinstance(start_date, str):
        start_date = date.fromisoformat(start_date)
    elif isinstance(start_date, datetime):
        start_date = start_date.date()
    batas_24_jam = created_at + timedelta(hours=24)
    batas_mulai = datetime.combine(start_date, time.min) - timedelta(seconds=1)
    return min(batas_24_jam, batas_mulai)


def sinkronkan_pesanan():
    conn = get_db()
    try:
        with conn.cursor() as cur:
            cur.execute(
                """
                UPDATE orders
                SET status = 'Dibatalkan'
                WHERE status = 'Belum Dibayar'
                  AND (
                      created_at <= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                      OR start_date <= CURDATE()
                  )
                """
            )
            cur.execute(
                """
                UPDATE orders
                SET status = 'Selesai'
                WHERE status = 'Aktif' AND end_date < CURDATE()
                """
            )
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()

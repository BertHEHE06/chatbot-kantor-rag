"""Test konteks percakapan di FastAPI (/klasifikasi, /filter-sales, /tanya-sop) dengan model sungguhan.

Jalankan dari folder ai, dengan uvicorn menyala:
    .\\.venv\\Scripts\\python.exe uji_konteks.py
Hanya soal tertentu:
    .\\.venv\\Scripts\\python.exe uji_konteks.py 3 8
"""
import sys
import time

import httpx

BASE = "http://127.0.0.1:8100"
HARI_INI = "2026-12-17"
PRODUK = ["Laptop Kantor", "Printer", 'Monitor 24"', "Keyboard", "Router WiFi"]
SAYA = {"", "saya", "aku", "gue", "gw", "diri saya", "saya sendiri", "diri sendiri"}


def kls(teks, riwayat):
    return ("/klasifikasi", {"teks": teks, "riwayat": riwayat})


def sales(teks, riwayat):
    return ("/filter-sales", {"pertanyaan": teks, "riwayat": riwayat,
                              "hari_ini": HARI_INI, "daftar_produk": PRODUK})


def sop(teks, riwayat):
    return ("/tanya-sop", {"teks": teks, "riwayat": riwayat})


# (label, (endpoint, payload), fungsi pemeriksa)
TEST_CASES = [
    # --- klasifikasi mengikuti topik sebelumnya (1-3)
    ("lanjutan sales: 'kalau bulan ini?'",
     kls("kalau bulan ini?", ["penjualan printer bulan lalu"]),
     lambda d: d["jenis"] == "sales"),
    ("lanjutan sop: 'kalau untuk karyawan baru?'",
     kls("kalau untuk karyawan baru?", ["berapa hari cuti tahunan"]),
     lambda d: d["jenis"] == "sop"),
    ("lanjutan sales: 'kalau kemarin?'",
     kls("kalau kemarin?", ["transaksi saya hari ini"]),
     lambda d: d["jenis"] == "sales"),

    # --- konteks tidak boleh memaksa jenis (4-6)
    ("ucapan terima kasih tetap lainnya",
     kls("terima kasih ya", ["penjualan printer bulan lalu"]),
     lambda d: d["jenis"] == "lainnya"),
    ("topik baru sop mengalahkan konteks sales",
     kls("berapa batas klaim biaya medis", ["penjualan printer bulan lalu"]),
     lambda d: d["jenis"] == "sop"),
    ("topik baru sales mengalahkan konteks sop",
     kls("total omzet bulan lalu", ["berapa hari cuti tahunan"]),
     lambda d: d["jenis"] == "sales"),

    # --- gaji: konteks tidak boleh mengisi nama orang (7-9)
    ("gaji saya tetap gaji sendiri",
     kls("berapa gaji saya", ["penjualan printer bulan lalu"]),
     lambda d: d["jenis"] == "gaji" and d["nama_orang"].strip().lower() in SAYA),
    ("'gaji dia' tidak diisi nama dari konteks",
     kls("gaji dia berapa?", ["total penjualan bu citra kemarin"]),
     lambda d: d["jenis"] == "gaji" and "citra" not in d["nama_orang"].lower()),
    ("gaji dengan nama baru memakai nama baru",
     kls("gaji pak budi berapa", ["total penjualan bu citra kemarin"]),
     lambda d: d["jenis"] == "gaji" and "budi" in d["nama_orang"].lower()
     and "citra" not in d["nama_orang"].lower()),

    # --- filter sales mewarisi isian pertanyaan sebelumnya (10-14)
    ("mewarisi produk: 'kalau bulan ini?'",
     sales("kalau bulan ini?", ["penjualan printer bulan lalu"]),
     lambda d: d["periode"] == "bulan_ini" and d["produk"] == "Printer"),
    ("mewarisi jenis penjualan: 'kalau kuartal 3?'",
     sales("kalau kuartal 3?", ["omzet kuartal 2"]),
     lambda d: d["periode"] == "kuartal" and d["kuartal"] == 3),
    ("mewarisi penjual saya: 'kalau kemarin?'",
     sales("kalau kemarin?", ["transaksi saya hari ini"]),
     lambda d: d["periode"] == "kemarin" and d["penjual"] == "saya"),
    ("topik baru tidak mewarisi produk lama",
     sales("total omzet keyboard tahun ini", ["penjualan printer bulan lalu"]),
     lambda d: d["periode"] == "tahun_ini" and d["produk"] == "Keyboard"),
    ("pertanyaan lengkap mengabaikan konteks",
     sales("penjualan bulan lalu", ["penjualan printer tahun ini"]),
     lambda d: d["periode"] == "bulan_lalu" and d["produk"] in ("Printer", "")),

    # --- SOP: tulis ulang memakai konteks (15)
    ("sop lanjutan: pencarian memuat topik cuti",
     sop("kalau untuk karyawan baru?", ["berapa hari cuti tahunan"]),
     lambda d: "cuti" in d["kalimat_pencarian"].lower()),

     
    # --- hanya pertanyaan terbaru yang dilanjutkan (16-19); kejadian nyata 22 Des
    ("lanjutan memakai pertanyaan terbaru, bukan yang lebih lama (orang_lain)",
     sales("kalau bulan ini?",
           ["penjualan keyboard sales lain selain saya minggu ini berapa?",
            "penjualan printer bulan lalu"]),
     lambda d: d["periode"] == "bulan_ini" and d["produk"] == "Printer"
     and d["penjual"] == "semua"),
    ("lanjutan tidak mewarisi 'saya' dari pertanyaan lama",
     sales("kalau bulan ini?",
           ["transaksi saya hari ini",
            "penjualan printer bulan lalu"]),
     lambda d: d["periode"] == "bulan_ini" and d["produk"] == "Printer"
     and d["penjual"] == "semua"),
    ("rantai lanjutan: dua kali 'kalau...' tetap mewarisi produk",
     sales("kalau kemarin?",
           ["penjualan printer bulan lalu",
            "kalau bulan ini?"]),
     lambda d: d["periode"] == "kemarin" and d["produk"] == "Printer"),
    ("klasifikasi lanjutan mengikuti pertanyaan terbaru (sales)",
     kls("kalau bulan ini?",
         ["berapa hari cuti tahunan",
          "penjualan printer bulan lalu"]),
     lambda d: d["jenis"] == "sales"),
]


def jalankan(nomor, klien):
    label, (endpoint, payload), periksa = TEST_CASES[nomor - 1]
    mulai = time.time()
    try:
        data = klien.post(BASE + endpoint, json=payload).json()
        lolos = bool(periksa(data))
    except Exception as e:  # noqa: BLE001
        print(f"#{nomor:<3} FAIL  {label}\n      error: {e}")
        return False
    detik = time.time() - mulai
    print(f"#{nomor:<3} {'PASS' if lolos else 'FAIL'}  ({detik:.1f}s)  {label}")
    if not lolos:
        print(f"      hasil: {data}")
    return lolos


def main():
    pilihan = [int(a) for a in sys.argv[1:]] or list(range(1, len(TEST_CASES) + 1))
    lulus = 0
    with httpx.Client(timeout=180) as klien:
        for n in pilihan:
            lulus += jalankan(n, klien)
    print(f"\nHasil: {lulus}/{len(pilihan)} PASS")
    if lulus < len(pilihan):
        sys.exit(1)


if __name__ == "__main__":
    main()
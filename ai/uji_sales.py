"""Test /filter-sales (kalimat -> filter penjualan) terhadap FastAPI yang sedang jalan.

Jalankan dari folder ai, dengan uvicorn menyala:
    .\\.venv\\Scripts\\python.exe uji_sales.py
Hanya soal tertentu (nomor mengikuti urutan di bawah):
    .\\.venv\\Scripts\\python.exe uji_sales.py 14 15 30

Tanggal hari ini dikunci 2026-12-17 supaya hasilnya selalu sama.
"""
import sys
import time
from datetime import datetime
from pathlib import Path

import httpx

URL = "http://127.0.0.1:8100/filter-sales"
HARI_INI = "2026-12-17"
PRODUK = ["Laptop Kantor", "Printer", 'Monitor 24"', "Keyboard", "Router WiFi"]

# (pertanyaan, kolom yang diharapkan). Nilai "*" artinya: harus terisi (tidak kosong).
TEST_CASES = [
    ("berapa total penjualan bulan lalu", {"periode": "bulan_lalu", "jenis": "total"}),
    ("penjualan hari ini", {"periode": "hari_ini", "jenis": "total"}),
    ("penjualan kemarin", {"periode": "kemarin"}),
    ("penjualan minggu ini", {"periode": "minggu_ini"}),
    ("penjualan minggu lalu", {"periode": "minggu_lalu"}),
    ("total omzet bulan ini", {"periode": "bulan_ini"}),
    ("omzet tahun ini", {"periode": "tahun_ini"}),
    ("total omzet tahun lalu", {"periode": "tahun_lalu"}),
    ("total omzet november 2026", {"periode": "bulan_tertentu", "bulan": 11, "tahun": 2026}),
    ("penjualan oktober", {"periode": "bulan_tertentu", "bulan": 10, "tahun": 0}),
    ("omzet kuartal 3", {"periode": "kuartal", "kuartal": 3}),
    ("omzet kuartal 2 tahun lalu", {"periode": "kuartal", "kuartal": 2, "tahun": 2025}),
    ("penjualan keyboard tahun 2025", {"periode": "tahun_tertentu", "tahun": 2025, "produk": "Keyboard"}),
    ("transaksi tanggal 10 sampai 15 desember",
     {"periode": "rentang", "tanggal_mulai": "2026-12-10", "tanggal_akhir": "2026-12-15",
      "jenis": "detail", "tanggal_valid": True}),
    ("penjualan tanggal 10 desember",
     {"periode": "rentang", "tanggal_mulai": "2026-12-10", "tanggal_akhir": "2026-12-10"}),
    ("5 produk terlaris bulan lalu", {"jenis": "terlaris", "jumlah": 5, "periode": "bulan_lalu"}),
    ("3 produk paling laris tahun ini", {"jenis": "terlaris", "jumlah": 3, "periode": "tahun_ini"}),
    ("produk apa yang paling laris", {"jenis": "terlaris", "periode": "semua"}),
    ("siapa sales terbaik bulan ini", {"jenis": "per_penjual", "periode": "bulan_ini"}),
    ("penjualan laptop bulan lalu", {"produk": "Laptop Kantor", "jenis": "total"}),
    ("berapa monitor terjual minggu ini", {"produk": 'Monitor 24"', "periode": "minggu_ini"}),
    ("penjualan router wifi november", {"produk": "Router WiFi", "periode": "bulan_tertentu", "bulan": 11}),
    ("minta excel penjualan tahun lalu", {"minta_excel": True, "periode": "tahun_lalu"}),
    ("download rekap penjualan bulan ini dalam excel", {"minta_excel": True, "periode": "bulan_ini"}),
    ("penjualan produk A bulan oktober", {"produk": "", "produk_disebut": "*", "periode": "bulan_tertentu"}),
    ("rincian transaksi hari ini", {"jenis": "detail", "periode": "hari_ini"}),
    ("brp penjualan kmrn", {"periode": "kemarin"}),
    ("omzet bln lalu brp", {"periode": "bulan_lalu", "jenis": "total"}),
    ("total penjualan", {"periode": "semua", "jenis": "total"}),
    ("penjualan tanggal 31 februari", {"tanggal_valid": False}),
    ("penjualan 31 februari sampai 5 maret",
     {"periode": "rentang", "tanggal_mulai": "2026-02-31", "tanggal_akhir": "2026-03-05"}),
    ("penjualan 1 sampai 30 februari",
    {"periode": "rentang", "tanggal_mulai": "2026-02-01", "tanggal_akhir": "2026-02-30"}),
    ("total pnjualan bulan lalu", {"periode": "bulan_lalu", "jenis": "total"}),
    ("produk terlarus tahun ini", {"periode": "tahun_ini", "jenis": "terlaris"}),
    ("siapa penjual terbaek bulan ini", {"periode": "bulan_ini", "jenis": "per_penjual"}),
    ("detail transaksi kmrn", {"periode": "kemarin", "jenis": "detail"}),
    ("penjualan 1 smpai 15 november 2026",
     {"periode": "rentang", "tanggal_mulai": "2026-11-01", "tanggal_akhir": "2026-11-15"}),
    
]


def cocok(hasil: dict, harapan: dict) -> list[str]:
    salah = []
    for kolom, nilai in harapan.items():
        ada = hasil.get(kolom)
        if nilai == "*":
            if not ada:
                salah.append(f"{kolom} kosong")
        elif ada != nilai:
            salah.append(f"{kolom}={ada!r} (harusnya {nilai!r})")
    return salah


def main() -> None:
    nomor = {int(a) for a in sys.argv[1:]}  # kosong = jalankan semua
    lulus = 0
    dijalankan = 0
    baris = []
    for i, (tanya, harapan) in enumerate(TEST_CASES, 1):
        if nomor and i not in nomor:
            continue
        dijalankan += 1
        mulai = time.time()
        try:
            r = httpx.post(URL, json={"pertanyaan": tanya, "hari_ini": HARI_INI,
                                      "daftar_produk": PRODUK}, timeout=180)
            r.raise_for_status()
            hasil = r.json()
            if hasil.get("error"):
                salah = [f"error: {hasil.get('pesan')}"]
            else:
                salah = cocok(hasil, harapan)
        except Exception as e:  # noqa: BLE001
            hasil, salah = {}, [f"gagal: {e}"]
        detik = time.time() - mulai
        status = "PASS" if not salah else "FAIL"
        lulus += status == "PASS"
        print(f"[{i}/{len(TEST_CASES)}] {status}  {detik:5.1f} dtk  {tanya}")
        if salah:
            print("      ", "; ".join(salah))
        baris.append((i, tanya, status, salah, hasil))

    print(f"\nLulus {lulus}/{dijalankan}")

    folder = Path(__file__).parent / "hasil_uji"
    folder.mkdir(exist_ok=True)
    file = folder / f"sales_{datetime.now():%Y%m%d_%H%M}.md"
    with open(file, "w", encoding="utf-8") as f:
        f.write(f"# Uji filter sales: {lulus}/{dijalankan}\n\n")
        for i, tanya, status, salah, hasil in baris:
            f.write(f"- #{i} {status} | {tanya}\n")
            if salah:
                f.write(f"  - salah: {'; '.join(salah)}\n  - hasil: {hasil}\n")
    print(f"Disimpan: {file}")

TEST_CASES += [
    ("berapa penjualan saya bulan lalu", {"penjual": "saya", "periode": "bulan_lalu"}),
    ("bisakah saya melihat semua transaksi saya sendiri bulan 5",
     {"penjual": "saya", "jenis": "detail", "periode": "bulan_tertentu", "bulan": 5}),
    ("penjualan keyboard saya tahun ini",
     {"penjual": "saya", "produk": "Keyboard", "periode": "tahun_ini"}),
    ("total penjualan november", {"penjual": "semua"}),
    ("siapa penjual terbaik bulan lalu", {"penjual": "semua", "jenis": "per_penjual"}),
    ("rekap penjualan tim november", {"penjual": "semua"}),
    ("penjualan dimas bulan lalu", {"penjual": "orang_lain"}),
    ("transaksi citra tanggal 10 desember", {"penjual": "orang_lain"}),
    ("penjualan juni sampai juli",
     {"periode": "rentang", "tanggal_mulai": "2026-06-01", "tanggal_akhir": "2026-07-31",
      "tanggal_valid": True}),
    ("bisakah saya melihat rekap penjualan bulan lalu", {"penjual": "semua"}),
    ("saya mau lihat penjualan minggu ini", {"penjual": "semua"}),
]
if __name__ == "__main__":
    main()
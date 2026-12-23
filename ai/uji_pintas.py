"""Tes jalan pintas sales (tanpa model, tanpa uvicorn).

Jalankan dari folder ai:
    .\\.venv\\Scripts\\python.exe uji_pintas.py
"""
import sys

from pintas import pintas_sales

# Boleh melewati classifier
LEWATI = [
    "total penjualan bulan lalu",
    "omzet keyboard bulan oktober",
    "OMSET BULAN INI",
    "transaksi saya hari ini",
    "berapa monitor terjual minggu ini",
    "5 produk terlaris tahun ini",
    "siapa penjual terbaik bulan ini",
    "rekap penjualan november dalam excel",
]

# Harus tetap dinilai model
KE_MODEL = [
    # gaji dan sejenisnya, walau ada kata penjualan
    "omzet bulan lalu dan gaji sari",
    "total penjualan dan gj dimas",
    "penjualan bulan ini sama gajinya budi",
    "komisi penjualan saya berapa",
    "bonus penjualan bulan ini",
    "insentif sales dari transaksi kemarin",
    "penghasilan sari dari penjualan",
    "buatkan excel gaji tim sales",
    # aturan / SOP
    "aturan komisi penjualan",
    "bagaimana prosedur retur penjualan",
    "kapan batas input transaksi",
    "boleh tidak membatalkan transaksi",
    # tanpa kata penjualan
    "berapa hari cuti tahunan",
    "kalau bulan ini?",
    "halo",
]


def main():
    gagal = []
    for teks, harapan in [(t, True) for t in LEWATI] + [(t, False) for t in KE_MODEL]:
        hasil = pintas_sales(teks)
        status = "PASS" if hasil is harapan else "FAIL"
        print(f"{status}  harapan={harapan!s:<5}  {teks}")
        if hasil is not harapan:
            gagal.append(teks)
    total = len(LEWATI) + len(KE_MODEL)
    print(f"\nHasil: {total - len(gagal)}/{total} PASS")
    if gagal:
        sys.exit(1)


if __name__ == "__main__":
    main()
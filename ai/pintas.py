"""Jalan pintas: kenali pertanyaan sales yang jelas tanpa memanggil model.

Sengaja konservatif: bila ragu, hasilnya False dan classifier model yang menilai.
"""
import re

# Harus ada salah satu
KATA_SALES = re.compile(r"\b(penjualan|omzet|omset|transaksi|terjual|terlaris|penjual\s+terbaik)")

# Berbau gaji (awalan kata, supaya "gajinya" dan "upahnya" ikut)
KATA_GAJI = re.compile(
    r"\b(gaji|upah|penghasilan|pendapatan|slip|honor|bonus|tunjangan|insentif|komisi|bayaran)"
    r"|\b(gj|thp)\b"
)

# Berbau aturan / SOP
KATA_SOP = re.compile(
    r"\b(aturan|peraturan|prosedur|ketentuan|kebijakan|boleh|syarat)"
    r"|\b(sop|cuti|lembur|dinas|klaim|reimburse|bagaimana|cara|kapan|batas|jam kerja)\b"
)


def pintas_sales(teks: str) -> bool:
    """True bila kalimat ini pasti soal data penjualan, sehingga classifier boleh dilewati."""
    t = teks.lower()
    if KATA_GAJI.search(t) or KATA_SOP.search(t):
        return False
    return bool(KATA_SALES.search(t))
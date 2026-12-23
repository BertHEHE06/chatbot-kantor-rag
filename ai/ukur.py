"""Ukur waktu tiap panggilan model: muat, baca prompt, tulis jawaban.

Jalankan dari folder ai (Ollama menyala, tidak ada uji lain berjalan):
    .\\.venv\\Scripts\\python.exe ukur.py
"""
import ollama

from main import MODEL, FilterSalesModel, Klasifikasi
from prompts import PROMPT_KLASIFIKASI, PROMPT_SALES

# Sengaja berbeda tiap putaran, seperti pemakaian nyata
PERTANYAAN = [
    "penjualan printer minggu lalu",
    "omzet keyboard bulan oktober",
    "siapa penjual terbaik tahun ini",
]


def ukur(nama, sistem, skema, tanya):
    r = ollama.chat(
        model=MODEL,
        messages=[
            {"role": "system", "content": sistem},
            {"role": "user", "content": tanya},
        ],
        think=False,
        format=skema.model_json_schema(),
        options={"temperature": 0},
    )
    detik = lambda kunci: (r.get(kunci) or 0) / 1e9
    print(
        f"{nama:<12} total {detik('total_duration'):6.1f}s | muat {detik('load_duration'):5.1f}s"
        f" | baca {r.get('prompt_eval_count') or 0:5} token {detik('prompt_eval_duration'):6.1f}s"
        f" | tulis {r.get('eval_count') or 0:4} token {detik('eval_duration'):6.1f}s"
    )


sales = PROMPT_SALES.replace("{hari_ini}", "2026-12-23")
for putaran, tanya in enumerate(PERTANYAAN, start=1):
    print(f"--- putaran {putaran}: {tanya}")
    ukur("klasifikasi", PROMPT_KLASIFIKASI, Klasifikasi, tanya)
    ukur("filter-sales", sales, FilterSalesModel, tanya)
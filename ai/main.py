import math
import re

import ollama
from fastapi import FastAPI
from pydantic import BaseModel

from cari import cari
from pintas import pintas_sales
from prompts import PROMPT_KLASIFIKASI, PROMPT_SALES, PROMPT_SOP, PROMPT_TULIS_ULANG
from typing import Literal
from datetime import datetime

# Satu model untuk dua tugas: menulis ulang pertanyaan dan menjawab dari kutipan SOP.
# MODEL_TULIS bisa diganti model lain bila ingin memisahkan tugas.
MODEL = "qwen3.5:9b"
MODEL_TULIS = MODEL

# Jika potongan terbaik jaraknya lebih dari ini, anggap SOP tidak membahasnya
AMBANG = 0.9

app = FastAPI()


class Pertanyaan(BaseModel):
    teks: str
    riwayat: list[str] = []


class DuaTeks(BaseModel):
    a: str
    b: str


class JawabanSOP(BaseModel):
    jawaban: str
    nomor_kutipan: list[int]


PENGHUBUNG = (
    "kalau", "kalo", "kl ", "bagaimana", "gimana", "gmn",
    "terus", "lalu", "lantas", "berarti",
)


def adalah_lanjutan(teks: str) -> bool:
    """Kalimat lanjutan pendek, misalnya 'kalau bulan ini?' (bukan pertanyaan lengkap)."""
    t = teks.strip().lower()
    return t.startswith(PENGHUBUNG) and len(t.split()) <= 8


def riwayat_bersih(riwayat: list[str]) -> list[str]:
    """Paling banyak 2 pertanyaan sebelumnya, tanpa yang kosong, dipotong 200 karakter.

    Bila yang terbaru sudah pertanyaan lengkap, yang lebih lama dibuang supaya isiannya
    (produk, 'saya', nama orang) tidak terwarisi. Yang lama dipertahankan hanya untuk rantai
    lanjutan ('kalau bulan ini?' lalu 'kalau kemarin?')."""
    bersih = [r.strip()[:200] for r in riwayat if r.strip()][-2:]
    if len(bersih) == 2 and not adalah_lanjutan(bersih[-1]):
        return bersih[-1:]
    return bersih


def dengan_riwayat(teks: str, riwayat: list[str], awalan: str = "") -> str:
    """Pertanyaan sekarang. Bila ada pertanyaan sebelumnya, ditaruh di depan hanya untuk memahami kata rujukan.

    Yang paling baru diberi label sendiri; yang lebih lama hanya cadangan untuk rantai lanjutan."""
    sebelumnya = riwayat_bersih(riwayat)
    if not sebelumnya:
        return awalan + teks
    bagian = [
        "Pertanyaan sebelumnya yang paling baru (hanya untuk memahami kata rujukan): "
        f"{sebelumnya[-1]}"
    ]
    if len(sebelumnya) > 1:
        bagian.append(
            "Sebelum itu (dipakai hanya bila pertanyaan sebelumnya yang paling baru "
            f"juga lanjutan pendek): {sebelumnya[-2]}"
        )
    return "\n".join(bagian) + f"\n\nPertanyaan sekarang: {teks}"


# ---------------------------------------------------------------- dasar

@app.get("/health")
def health():
    return {"status": "ok"}


@app.get("/tes")
def tes():
    r = ollama.chat(
        model=MODEL,
        messages=[{"role": "user", "content": "Jawab satu kalimat: apa ibu kota Indonesia?"}],
        think=False,
        options={"temperature": 0},
    )
    return {"model": MODEL, "jawaban": r["message"]["content"]}


def vektor(teks: str):
    return ollama.embed(model="bge-m3", input=teks)["embeddings"][0]


@app.post("/mirip")
def mirip(d: DuaTeks):
    va, vb = vektor(d.a), vektor(d.b)
    dot = sum(x * y for x, y in zip(va, vb))
    na = math.sqrt(sum(x * x for x in va))
    nb = math.sqrt(sum(y * y for y in vb))
    return {"kemiripan": dot / (na * nb)}


# ---------------------------------------------------------------- tanya SOP


def tulis_ulang(teks: str, riwayat: list[str] | None = None) -> str:
    try:
        r = ollama.chat(
            model=MODEL_TULIS,
            messages=[
                {"role": "system", "content": PROMPT_TULIS_ULANG},
                {"role": "user", "content": dengan_riwayat(teks, riwayat or [])},
            ],
            think=False,
            options={"temperature": 0, "num_predict": 60},
        )
        hasil = r["message"]["content"].strip().split("\n")[0].strip()
        return hasil if hasil else teks
    except Exception:
        return teks


def cari_gabung(asli: str, ulang: str, k: int = 5):
    """Cari dengan pertanyaan asli dan kalimat tulis-ulang, gabungkan,
    ambil jarak terkecil per potongan, urutkan, ambil k teratas."""
    terbaik = {}
    for q in [asli, ulang]:
        for meta, doc, jarak in cari(q, k=k):
            kunci = (meta["nomor"], meta["label"])
            if kunci not in terbaik or jarak < terbaik[kunci][2]:
                terbaik[kunci] = (meta, doc, jarak)
    hasil = sorted(terbaik.values(), key=lambda h: h[2])
    return hasil[:k]


def bersihkan(teks: str) -> str:
    """Buang sisa rujukan seperti 'Kutipan [1]' atau '[2]' dari jawaban."""
    teks = re.sub(r"(?i)\b(kutipan|pasal)\s*\[\d+(?:\s*,\s*\d+)*\]", "", teks)
    teks = re.sub(r"\[\d+(?:\s*,\s*\d+)*\]", "", teks)
    teks = re.sub(r"\s{2,}", " ", teks)
    teks = re.sub(r"\s+([.,;:])", r"\1", teks)
    return teks.strip()


@app.post("/tanya-sop")
def tanya_sop(p: Pertanyaan):
    ulang = tulis_ulang(p.teks, p.riwayat)
    hasil = cari_gabung(p.teks, ulang, k=5)

    dibaca = [f"{m['nomor']} - {m['label']} ({j:.2f})" for m, _, j in hasil]
    terbaik = hasil[0][2] if hasil else 99.0

    if not hasil or terbaik > AMBANG:
        return {
            "jawaban": "Tidak ditemukan di dokumen SOP.",
            "sumber": [],
            "jarak_terbaik": round(terbaik, 3),
            "kalimat_pencarian": ulang,
            "dibaca": dibaca,
        }

    konteks = "\n\n".join(f"[{i}] {doc}" for i, (_, doc, _) in enumerate(hasil, start=1))

    r = ollama.chat(
        model=MODEL,
        messages=[
            {"role": "system", "content": PROMPT_SOP},
            {
                "role": "user",
                "content": f"Kutipan:\n{konteks}\n\n"
                + dengan_riwayat(p.teks, p.riwayat, awalan="Pertanyaan: "),
            },
        ],
        think=False,
        format=JawabanSOP.model_json_schema(),
        options={"temperature": 0},
    )
    out = JawabanSOP.model_validate_json(r["message"]["content"])
    jawaban = bersihkan(out.jawaban)

    if "tidak ditemukan" in jawaban.lower():
        sumber = []
    else:
        nomor = [n for n in out.nomor_kutipan if 1 <= n <= len(hasil)]
        if not nomor:
            nomor = [1]
        sumber = []
        for n in nomor:
            meta = hasil[n - 1][0]
            teks_sumber = f"{meta['nomor']} - {meta['label']}"
            if teks_sumber not in sumber:
                sumber.append(teks_sumber)

    return {
        "jawaban": jawaban,
        "sumber": sumber,
        "jarak_terbaik": round(terbaik, 3),
        "kalimat_pencarian": ulang,
        "dibaca": dibaca,
    }


# ---------------------------------------------------------------- klasifikasi

class Klasifikasi(BaseModel):
    jenis: Literal["sop", "sales", "gaji", "lainnya"]
    nama_orang: str = ""


@app.post("/klasifikasi")
def klasifikasi(p: Pertanyaan):
    # Pertanyaan sales yang jelas tidak perlu dinilai model (hemat sekitar 17 detik)
    if pintas_sales(p.teks):
        return {"jenis": "sales", "nama_orang": "", "pintas": True}

    try:
        r = ollama.chat(
            model=MODEL,
            messages=[
                {"role": "system", "content": PROMPT_KLASIFIKASI},
                {"role": "user", "content": dengan_riwayat(p.teks, p.riwayat)},
            ],
            think=False,
            format=Klasifikasi.model_json_schema(),
            options={"temperature": 0, "num_predict": 80},
        )
        out = Klasifikasi.model_validate_json(r["message"]["content"])
        return {"jenis": out.jenis, "nama_orang": out.nama_orang}
    except Exception:
        # Jika gagal, jatuh ke jalur SOP. Aman: dokumen SOP tidak berisi data gaji.
        return {"jenis": "sop", "nama_orang": "", "error": True}


# ---------------------------------------------------------------- sales

class FilterSalesModel(BaseModel):
    periode: Literal["hari_ini", "kemarin", "minggu_ini", "minggu_lalu", "bulan_ini",
                     "bulan_lalu", "tahun_ini", "tahun_lalu", "bulan_tertentu",
                     "tahun_tertentu", "kuartal", "rentang", "semua"]
    bulan: int
    tahun: int
    kuartal: int
    tanggal_mulai: str
    tanggal_akhir: str
    produk_disebut: str
    jenis: Literal["total", "terlaris", "per_penjual", "detail"]
    jumlah: int
    minta_excel: bool
    penjual: Literal["semua", "saya", "orang_lain"]


class PermintaanSales(BaseModel):
    pertanyaan: str
    riwayat: list[str] = []
    hari_ini: str
    daftar_produk: list[str]


def cocokkan_produk(disebut: str, daftar: list[str]) -> str:
    """Cocokkan kata dari pengguna ke satu produk resmi. Kosong bila tidak ada atau ambigu."""
    kata = disebut.strip().lower()
    if not kata:
        return ""
    cocok = [p for p in daftar if kata == p.lower()]
    if not cocok and len(kata) >= 3:
        cocok = [p for p in daftar if kata in p.lower() or p.lower() in kata]
    return cocok[0] if len(cocok) == 1 else ""


def tanggal_ok(s: str) -> bool:
    try:
        datetime.strptime(s, "%Y-%m-%d")
        return True
    except ValueError:
        return False


@app.post("/filter-sales")
def filter_sales(p: PermintaanSales):
    prompt = PROMPT_SALES.replace("{hari_ini}", p.hari_ini)
    try:
        r = ollama.chat(
            model=MODEL,
            messages=[
                {"role": "system", "content": prompt},
                {"role": "user", "content": dengan_riwayat(p.pertanyaan, p.riwayat)},
            ],
            format=FilterSalesModel.model_json_schema(),
            think=False,
            options={"temperature": 0},
        )
        hasil = FilterSalesModel.model_validate_json(r["message"]["content"]).model_dump()
    except Exception as e:  # noqa: BLE001
        return {"error": True, "pesan": str(e)}

    hasil["produk"] = cocokkan_produk(hasil["produk_disebut"], p.daftar_produk)
    if hasil["periode"] == "rentang":
        hasil["tanggal_valid"] = (
            tanggal_ok(hasil["tanggal_mulai"])
            and tanggal_ok(hasil["tanggal_akhir"])
            and hasil["tanggal_mulai"] <= hasil["tanggal_akhir"]
        )
    else:
        hasil["tanggal_valid"] = True
    hasil["error"] = False
    return hasil
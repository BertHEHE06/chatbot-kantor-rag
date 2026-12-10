import math

import ollama
from fastapi import FastAPI
from pydantic import BaseModel

import re

from cari import cari

app = FastAPI()
MODEL = "qwen3.5:4b"
AMBANG = 0.9  # sementara; disesuaikan nanti dengan 30 pertanyaan uji


class Pertanyaan(BaseModel):
    teks: str


class DuaTeks(BaseModel):
    a: str
    b: str


class JawabanSOP(BaseModel):
    jawaban: str
    nomor_kutipan: list[int]


def vektor(teks: str) -> list[float]:
    return ollama.embed(model="bge-m3", input=teks)["embeddings"][0]


@app.get("/health")
def health():
    return {"status": "ok"}


@app.post("/tes")
def tes(p: Pertanyaan):
    hasil = ollama.chat(
        model=MODEL,
        messages=[{"role": "user", "content": p.teks}],
        think=False,  # setara /set nothink
    )
    return {"jawaban": hasil["message"]["content"]}


@app.post("/mirip")
def mirip(d: DuaTeks):
    va, vb = vektor(d.a), vektor(d.b)
    dot = sum(x * y for x, y in zip(va, vb))
    na = math.sqrt(sum(x * x for x in va))
    nb = math.sqrt(sum(y * y for y in vb))
    return {"dimensi": len(va), "skor": round(dot / (na * nb), 3)}


PROMPT_TULIS_ULANG = """Tulis ulang pertanyaan karyawan berikut menjadi SATU kalimat pencarian yang singkat dan formal untuk mencari di dokumen SOP perusahaan.
Buang nama tempat, nama orang, dan kata waktu seperti besok atau kemarin. Gunakan bahasa baku seperti di dokumen resmi (contoh: "boleh bolos ga?" menjadi "ketentuan ketidakhadiran tanpa keterangan").
Balas hanya dengan kalimat pencariannya, tanpa penjelasan.

Pertanyaan: {pertanyaan}"""


def tulis_ulang(pertanyaan: str) -> str:
    try:
        r = ollama.chat(
            model=MODEL,
            messages=[{
                "role": "user",
                "content": PROMPT_TULIS_ULANG.format(pertanyaan=pertanyaan),
            }],
            think=False,
            options={"temperature": 0, "num_predict": 60},
        )
        hasil = r["message"]["content"].strip().strip('"')
        return hasil or pertanyaan
    except Exception:
        return pertanyaan  # kalau gagal, pakai pertanyaan asli


def cari_gabung(asli: str, ulang: str, k: int = 5):
    """Cari dengan kedua versi; per potongan ambil jarak terdekat."""
    gabung = {}
    for q in {asli, ulang}:
        for meta, doc, jarak in cari(q, k=k):
            kunci = (meta["nomor"], meta["label"])
            if kunci not in gabung or jarak < gabung[kunci][2]:
                gabung[kunci] = (meta, doc, jarak)
    return sorted(gabung.values(), key=lambda h: h[2])[:k]


PROMPT_SOP = """Kamu adalah asisten HR perusahaan. Jawab pertanyaan HANYA berdasarkan kutipan SOP di bawah ini.

Aturan:
- Jawab singkat dan langsung ke yang ditanyakan. Jangan menambahkan penjelasan tentang hal lain.
- Baca SEMUA kutipan dan seluruh isi tabel. Sebutkan angka dan isi tabel apa adanya.
- Jika ada kutipan yang berkaitan dengan topik pertanyaan (syarat, batas, atau persetujuan), jawablah berdasarkan ketentuan itu.
- Jika pertanyaan menyebut angka (misalnya jumlah hari atau menit), bandingkan dengan batas yang tertulis di kutipan, lalu jawab apakah memenuhi atau tidak.
- Hanya jika tidak ada satu pun kutipan yang berkaitan dengan topik pertanyaan, isi jawaban dengan: Tidak ditemukan di dokumen SOP.
- Jangan menyebut nomor kutipan dalam kurung siku di dalam jawaban; cukup sebut nomor pasal bila perlu.
- Jangan menambahkan informasi di luar kutipan.
- Untuk pertanyaan boleh atau tidak boleh: jika kutipan menetapkan satu pilihan atau batas tertentu (misalnya hanya kelas tertentu), sampaikan ketentuan itu dan simpulkan apakah yang ditanyakan sesuai.
- Jangan menambahkan angka atau keterangan yang tidak tertulis di kutipan.
- Contoh: kutipan menyebut "kereta kelas eksekutif", pertanyaan "boleh naik kelas bisnis?". Jawaban yang benar: "Tidak. Ketentuannya kereta kelas eksekutif." Ini bukan "Tidak ditemukan", karena kutipan sudah membahas topiknya.
- Contoh lain: kutipan menyebut "pembelian di atas Rp 1.000.000 memerlukan persetujuan manajer", pertanyaan "boleh beli barang Rp 2.000.000?". Jawaban yang benar: "Boleh, tetapi perlu persetujuan manajer." Jika kutipan membolehkan dengan syarat, jangan jawab "Tidak".
- Jangan menyebut nomor pasal atau nomor kutipan di dalam jawaban. Sumber ditampilkan terpisah.
- Jika pertanyaan menyebut jangka waktu atau jumlah yang sama dengan batas di kutipan, anggap masih diperbolehkan.

Kutipan SOP:
{konteks}

Pertanyaan: {pertanyaan}

Balas dalam JSON dengan dua isian:
- jawaban: jawabanmu.
- nomor_kutipan: daftar nomor kutipan (angka di dalam kurung siku) yang benar-benar kamu pakai untuk menjawab. Kosongkan jika tidak ada."""


def bersihkan(teks: str) -> str:
    """Buang rujukan nomor kutipan internal seperti (Kutipan [1]) atau [2]."""
    teks = re.sub(r"\s*\((?:Kutipan|Pasal)?\s*\[\d+\]\)", "", teks)
    teks = re.sub(r"\s?\[\d+\]", "", teks)
    return re.sub(r"\s{2,}", " ", teks).strip()


@app.post("/tanya-sop")
def tanya_sop(p: Pertanyaan):
    ulang = tulis_ulang(p.teks)
    hasil = cari_gabung(p.teks, ulang)
    terbaik = hasil[0][2]
    dibaca = [f"{m['nomor']} - {m['label']} ({j:.2f})" for m, _, j in hasil]

    # terlalu jauh dari semua potongan: jangan panggil model sama sekali
    if terbaik > AMBANG:
        return {
            "jawaban": "Tidak ditemukan di dokumen SOP.",
            "sumber": [],
            "jarak_terbaik": round(terbaik, 3),
            "kalimat_pencarian": ulang,
            "dibaca": dibaca,
        }

    konteks = "\n\n".join(
        f"[{i}] {doc}" for i, (_, doc, _) in enumerate(hasil, 1)
    )

    balasan = ollama.chat(
        model=MODEL,
        messages=[{
            "role": "user",
            "content": PROMPT_SOP.format(konteks=konteks, pertanyaan=p.teks),
        }],
        think=False,
        format=JawabanSOP.model_json_schema(),
        options={"temperature": 0},
    )
    isi = JawabanSOP.model_validate_json(balasan["message"]["content"])

    dipakai = [hasil[n - 1] for n in dict.fromkeys(isi.nomor_kutipan)
               if 1 <= n <= len(hasil)]
    if "tidak ditemukan" in isi.jawaban.lower():
        dipakai = []
    elif not dipakai:
        dipakai = hasil[:1]  # cadangan: model lupa menyebut nomor

    return {
        "jawaban": bersihkan(isi.jawaban),
        "sumber": [f"{m['nomor']} - {m['label']}" for m, _, _ in dipakai],
        "jarak_terbaik": round(terbaik, 3),
        "kalimat_pencarian": ulang,
        "dibaca": dibaca,
    }
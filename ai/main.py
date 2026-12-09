import math

import ollama
from fastapi import FastAPI
from pydantic import BaseModel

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


PROMPT_SOP = """Kamu adalah asisten HR perusahaan. Jawab pertanyaan HANYA berdasarkan kutipan SOP di bawah ini.

Aturan:
- Jawab singkat dan jelas dalam Bahasa Indonesia.
- Jika kutipan tidak memuat jawabannya, isi jawaban dengan: Tidak ditemukan di dokumen SOP.
- Jangan menambahkan informasi di luar kutipan.

Kutipan SOP:
{konteks}

Pertanyaan: {pertanyaan}

Balas dalam JSON dengan dua isian:
- jawaban: jawabanmu.
- nomor_kutipan: daftar nomor kutipan (angka di dalam kurung siku) yang benar-benar kamu pakai untuk menjawab. Kosongkan jika tidak ada."""


@app.post("/tanya-sop")
def tanya_sop(p: Pertanyaan):
    hasil = cari(p.teks, k=3)
    terbaik = hasil[0][2]

    # terlalu jauh dari semua potongan: jangan panggil model sama sekali
    if terbaik > AMBANG:
        return {
            "jawaban": "Tidak ditemukan di dokumen SOP.",
            "sumber": [],
            "jarak_terbaik": round(terbaik, 3),
        }

    hasil = [h for h in hasil if h[2] <= AMBANG]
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
        "jawaban": isi.jawaban.strip(),
        "sumber": [f"{m['nomor']} - {m['label']}" for m, _, _ in dipakai],
        "jarak_terbaik": round(terbaik, 3),
    }
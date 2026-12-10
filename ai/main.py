import math
import re

import ollama
from fastapi import FastAPI
from pydantic import BaseModel

from cari import cari

# Dua model dengan tugas berbeda:
# - MODEL_TULIS: mengubah pertanyaan staf jadi kalimat pencarian (ringan, cukup model kecil)
# - MODEL: membaca kutipan SOP lalu menyusun jawaban (butuh menalar)
MODEL_TULIS = "qwen3.5:4b"
MODEL = "qwen3.5:9b"

# Jika potongan terbaik jaraknya lebih dari ini, anggap SOP tidak membahasnya
AMBANG = 0.9

app = FastAPI()


class Pertanyaan(BaseModel):
    teks: str


class DuaTeks(BaseModel):
    a: str
    b: str


class JawabanSOP(BaseModel):
    jawaban: str
    nomor_kutipan: list[int]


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

PROMPT_TULIS_ULANG = (
    "Ubah pertanyaan karyawan berikut menjadi SATU frasa pencarian singkat "
    "dalam bahasa Indonesia baku, bergaya judul ketentuan di dokumen SOP, "
    "diawali kata 'Ketentuan'. Jangan berupa kalimat tanya. "
    "Perbaiki salah ketik dan singkatan. Pertahankan kata kunci dan angka "
    "dari pertanyaan. Jangan menambah topik baru. "
    "Jawab hanya dengan frasa itu, tanpa penjelasan."
)


def tulis_ulang(teks: str) -> str:
    try:
        r = ollama.chat(
            model=MODEL_TULIS,
            messages=[
                {"role": "system", "content": PROMPT_TULIS_ULANG},
                {"role": "user", "content": teks},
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


PROMPT_SOP = """Kamu asisten yang menjawab pertanyaan karyawan HANYA dari kutipan dokumen SOP yang diberikan.

Aturan:
- Jawab singkat dan langsung, dalam bahasa Indonesia.
- Baca SEMUA kutipan dan seluruh isi tabel. Sebutkan angka dan isi tabel apa adanya.
- Jika ada kutipan yang berkaitan dengan topik pertanyaan (syarat, batas, persetujuan), jawab dari kutipan itu.
- Jika pertanyaan menyebut angka, bandingkan dengan batas di kutipan. Jika angkanya sama dengan batas, anggap masih diperbolehkan.
- Untuk pertanyaan boleh atau tidak boleh: jika kutipan menetapkan satu pilihan atau batas tertentu (misalnya hanya kelas tertentu), sampaikan ketentuan itu dan simpulkan apakah yang ditanyakan sesuai.
- Jangan menambahkan angka atau keterangan yang tidak tertulis di kutipan.
- Contoh: kutipan menyebut "kereta kelas eksekutif", pertanyaan "boleh naik kelas bisnis?". Jawaban yang benar: "Tidak. Ketentuannya kereta kelas eksekutif." Ini bukan "Tidak ditemukan", karena kutipan sudah membahas topiknya.
- Contoh lain: kutipan menyebut "pembelian di atas Rp 1.000.000 memerlukan persetujuan manajer", pertanyaan "boleh beli barang Rp 2.000.000?". Jawaban yang benar: "Boleh, tetapi perlu persetujuan manajer." Jika kutipan membolehkan dengan syarat, jangan jawab "Tidak".
- Jangan menyebut nomor pasal atau nomor kutipan di dalam jawaban. Sumber ditampilkan terpisah.
- Hanya jika tidak ada satu pun kutipan yang berkaitan dengan topik pertanyaan, jawab persis: "Tidak ditemukan di dokumen SOP."
- Jangan memakai informasi dari luar kutipan.

Keluarkan JSON dengan dua isian:
- jawaban: jawabanmu
- nomor_kutipan: daftar nomor kutipan yang kamu pakai untuk menjawab (kosong jika tidak ditemukan)"""


@app.post("/tanya-sop")
def tanya_sop(p: Pertanyaan):
    ulang = tulis_ulang(p.teks)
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
            {"role": "user", "content": f"Kutipan:\n{konteks}\n\nPertanyaan: {p.teks}"},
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
import re
import sys
from pathlib import Path

import pdfplumber

# folder docs\ ada di ProjectRAG\docs (satu tingkat di atas folder ai\)
DOCS = Path(__file__).resolve().parent.parent / "docs"

RE_BAGIAN = re.compile(r"^\d+\.\s+\S")         # contoh: "2. Cuti Tahunan"
RE_PASAL = re.compile(r"^Pasal\s+(\d+\.\d+)")  # contoh: "Pasal 2.1 Hak cuti."


def baca_pdf(path: Path) -> list[dict]:
    """Baca satu PDF, potong per bagian/pasal."""
    with pdfplumber.open(path) as pdf:
        teks = "\n".join((h.extract_text() or "") for h in pdf.pages)

    m = re.search(r"Nomor dokumen\s+(\S+)", teks)
    nomor = m.group(1) if m else path.stem

    teks = teks.replace("(cid:127)", "-")  # karakter butir yang tidak terbaca
    baris = [b.strip() for b in teks.splitlines() if b.strip()]
    baris = [b for b in baris if "DOKUMEN DUMMY" not in b]  # buang footer

    hasil = []
    bagian = ""
    label = None
    isi = []

    def simpan():
        if label and isi:
            hasil.append({
                "sumber": path.name,
                "nomor": nomor,
                "label": label,
                "teks": "\n".join(isi),
            })

    for b in baris:
        if RE_BAGIAN.match(b):
            simpan()
            bagian = b
            label, isi = bagian, []
        elif RE_PASAL.match(b):
            simpan()
            nomor_pasal = RE_PASAL.match(b).group(1)
            label, isi = f"{bagian} | Pasal {nomor_pasal}", [b]
        elif label:
            isi.append(b)
    simpan()
    return hasil


def baca_semua(folder: Path = DOCS) -> list[dict]:
    semua = []
    for pdf in sorted(folder.glob("*.pdf")):
        semua.extend(baca_pdf(pdf))
    return semua


if __name__ == "__main__":
    folder = Path(sys.argv[1]) if len(sys.argv) > 1 else DOCS
    potongan = baca_semua(folder)
    print(f"Jumlah potongan: {len(potongan)}\n")
    for p in potongan:
        print(f"[{p['nomor']}] {p['label']}")
        print(f"   {len(p['teks'])} karakter | {p['teks'][:70]!r}...")
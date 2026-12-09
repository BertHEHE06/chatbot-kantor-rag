from pathlib import Path

import chromadb
import ollama

from baca_pdf import baca_semua

DB = Path(__file__).resolve().parent / "chroma_db"
EMBED = "bge-m3"


def main():
    potongan = baca_semua()
    # teks yang di-embedding = nomor dokumen + label + isi, supaya konteksnya ikut
    teks = [f"{p['nomor']} | {p['label']}\n{p['teks']}" for p in potongan]
    vektor = ollama.embed(model=EMBED, input=teks)["embeddings"]

    client = chromadb.PersistentClient(path=str(DB))
    try:
        client.delete_collection("sop")  # bangun ulang dari nol
    except Exception:
        pass
    koleksi = client.create_collection("sop")
    koleksi.add(
        ids=[f"{p['nomor']}-{i}" for i, p in enumerate(potongan)],
        embeddings=vektor,
        documents=teks,
        metadatas=[
            {"sumber": p["sumber"], "nomor": p["nomor"], "label": p["label"]}
            for p in potongan
        ],
    )
    print(f"Tersimpan: {koleksi.count()} potongan di {DB}")


if __name__ == "__main__":
    main()
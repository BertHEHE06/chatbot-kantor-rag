import sys

import chromadb
import ollama

from indeks import DB, EMBED


def cari(pertanyaan: str, k: int = 3):
    q = ollama.embed(model=EMBED, input=pertanyaan)["embeddings"]
    koleksi = chromadb.PersistentClient(path=str(DB)).get_collection("sop")
    hasil = koleksi.query(query_embeddings=q, n_results=k)
    return list(zip(hasil["metadatas"][0], hasil["documents"][0],
                    hasil["distances"][0]))


if __name__ == "__main__":
    pertanyaan = " ".join(sys.argv[1:]) or input("Pertanyaan: ")
    for i, (meta, doc, jarak) in enumerate(cari(pertanyaan), 1):
        print(f"\n#{i}  jarak={jarak:.3f}  [{meta['nomor']}] {meta['label']}")
        print("   " + doc.replace("\n", " ")[:160])
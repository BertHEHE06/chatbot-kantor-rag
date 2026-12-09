from fastapi import FastAPI
from pydantic import BaseModel
import ollama
import math

app = FastAPI()
MODEL = "qwen3.5:4b"


class Pertanyaan(BaseModel):
    teks: str

class DuaTeks(BaseModel):
    a: str
    b: str

def vektor(teks: str) -> list[float]:
    return ollama.embed(model="bge-m3", input=teks)["embeddings"][0]

@app.post("/mirip")
def mirip(d: DuaTeks):
    va, vb = vektor(d.a), vektor(d.b)
    dot = sum(x * y for x, y in zip(va, vb))
    na = math.sqrt(sum(x * x for x in va))
    nb = math.sqrt(sum(y * y for y in vb))
    return {"dimensi": len(va), "skor": round(dot / (na * nb), 3)}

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
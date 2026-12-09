from fastapi import FastAPI
from pydantic import BaseModel
import ollama

app = FastAPI()
MODEL = "qwen3.5:4b"


class Pertanyaan(BaseModel):
    teks: str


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
"""Uji otomatis 30 pertanyaan SOP ke FastAPI (/tanya-sop).

Cara pakai (dari folder ai, FastAPI dan Ollama harus sudah jalan):
    .\\.venv\\Scripts\\python.exe uji_sop.py                  # 30 pertanyaan versi typo
    .\\.venv\\Scripts\\python.exe uji_sop.py --set rapi       # versi rapi
    .\\.venv\\Scripts\\python.exe uji_sop.py --set keduanya   # 60 pertanyaan
    .\\.venv\\Scripts\\python.exe uji_sop.py --nomor 6,14,28  # hanya nomor tertentu

Hasil disimpan di folder hasil_uji\\ sebagai file .md.
Status OK/CEK hanya penilaian kasar dari kata kunci. Yang CEK, dan juga
beberapa yang OK, tetap perlu dibaca manual.
"""
import argparse
import re
import time
from datetime import datetime
from pathlib import Path

import httpx

URL = "http://127.0.0.1:8100/tanya-sop"
FOLDER = Path(__file__).resolve().parent / "hasil_uji"

H1 = "SOP-HR-001 - "
H2 = "SOP-HR-002 - "
G3 = "SOP-GA-003 - "


def q(no, rapi, typo, kunci=(), sumber=(), larang=(), jebakan=False):
    return {"no": no, "rapi": rapi, "typo": typo, "kunci": list(kunci),
            "sumber": list(sumber), "larang": list(larang), "jebakan": jebakan}


SOAL = [
    # ---- SOP-HR-001 Cuti dan Izin
    q(1, "Gue punya jatah cuti berapa hari sih setahun?",
      "gue dpt jatah cuti brp hari sih setahun",
      [r"\b12\b"], [H1 + "2. Cuti Tahunan | Pasal 2.1"]),
    q(2, "Aku baru 6 bulan kerja, udah bisa ambil cuti tahunan belum?",
      "aku baru 6 bulan kerja, udh bisa ambil cuti thaunan blm?",
      [r"12.{0,20}bulan"], [H1 + "2. Cuti Tahunan | Pasal 2.1"]),
    q(3, "Ngajuin cuti paling lambat kapan sebelum berangkat?",
      "ngajuin cuti paling lmbat kpn sblm brangkat?",
      [r"\b7\b"], [H1 + "2. Cuti Tahunan | Pasal 2.2"]),
    q(4, "Boleh nggak cuti seminggu penuh sekaligus?",
      "boleh gk cuti seminggu pnuh sekaligus",
      [r"\b5\b"], [H1 + "2. Cuti Tahunan | Pasal 2.3"]),
    q(5, "Sisa cuti tahun lalu masih kepake nggak?",
      "sisa cuti thn lalu masi kepake gak ya",
      [r"\b6\b", r"31 maret"], [H1 + "2. Cuti Tahunan | Pasal 2.4"]),
    q(6, "Cuti yang nggak kepake bisa dicairin jadi duit nggak?",
      "cuti yg gk kepake bisa dicairin jd duit gak?",
      [r"tidak (dapat|bisa) (diuangkan|dicairkan)"],
      [H1 + "2. Cuti Tahunan | Pasal 2.4"]),
    q(7, "Kemarin aku demam cuma sehari, perlu surat dokter nggak?",
      "kmrn aku demam cm sehari, perlu surat dokter gak",
      [r"cukup|tidak perlu|tidak wajib"], [H1 + "3. Cuti Sakit | Pasal 3.1"]),
    q(8, "Istri saya lagi lahiran, saya dapet libur berapa hari?",
      "istri saya lg lahiran, saya dpt libur brp hari?",
      [r"\b2\b"], [H1 + "4. Cuti dan Izin Khusus"]),
    q(9, "Bapak mertua meninggal, boleh izin berapa hari?",
      "bapak mertua meninggal, bleh izin brp hari",
      [r"\b2\b"], [H1 + "4. Cuti dan Izin Khusus"],
      larang=[r"tidak (ada|diatur)"]),
    q(10, "Bulan depan mau nikah, dapet cuti berapa hari?",
      "bulan dpn mau nikah, dpt cuti berapa hri?",
      [r"\b3\b"], [H1 + "4. Cuti dan Izin Khusus"]),
    q(11, "Cuti buat umrah dapet berapa hari?",
      "cuti buat umroh dpt brp hari", jebakan=True),
    # ---- SOP-HR-002 Jam Kerja dan Absensi
    q(12, "Jam masuk kantor jam berapa sih?",
      "jam masuk kantor jam brp sih",
      [r"08[.:]00"], [H2 + "2. Jam Kerja | Pasal 2.1"]),
    q(13, "Istirahat siangnya jam berapa ya?",
      "istirahat siangnya jam brp ya",
      [r"12[.:]00", r"13[.:]00"], [H2 + "2. Jam Kerja | Pasal 2.1"]),
    q(14, "Telat 10 menit kena apa nggak?",
      "telat 10 mnt kena apa gak?",
      [r"toleransi|\b15\b"], [H2 + "4. Keterlambatan | Pasal 4.1"]),
    q(15, "Bulan ini udah telat 3 kali, bakal gimana nih?",
      "bulan ini udh telat 3x, bkal gmn nih",
      [r"teguran lisan"], [H2 + "4. Keterlambatan | Pasal 4.2"]),
    q(16, "Kemarin lupa absen pulang, masih bisa dibenerin nggak?",
      "kmrn lupa absen pulang, masi bisa dibenerin gk",
      [r"\b2\b", r"hr"], [H2 + "3. Absensi | Pasal 3.2"]),
    q(17, "Boleh langsung lembur tanpa bilang atasan dulu?",
      "bole lgsg lembur tnpa bilang atasan dlu?",
      [r"surat perintah"], [H2 + "5. Lembur | Pasal 5.1"]),
    q(18, "Lembur maksimal berapa jam sih?",
      "lembur maksimal brp jam sih",
      [r"\b3\b", r"\b14\b"], [H2 + "5. Lembur | Pasal 5.2"]),
    q(19, "Lembur dibayar berapa per jam?",
      "lembur dibayar brp per jam", jebakan=True),
    q(20, "Boleh WFH hari Jumat nggak?",
      "boleh wfh hari jumat gak", jebakan=True),
    # ---- SOP-GA-003 Perjalanan Dinas
    q(21, "Mau dinas ke Bandung, ngajuinnya kapan?",
      "mau dinas ke bandung, ngajuinnya kpn",
      [r"\b5\b"], [G3 + "2. Pengajuan dan Persetujuan | Pasal 2.1"]),
    q(22, "Dinas itu yang harus nyetujuin siapa aja?",
      "dinas itu yg hrs nyetujuin siapa aja",
      [r"finance", r"atasan"],
      [G3 + "2. Pengajuan dan Persetujuan | Pasal 2.2"]),
    q(23, "Boleh dinas ke luar negeri?",
      "bole dinas ke luar negri gk",
      [r"direktur"], [G3 + "2. Pengajuan dan Persetujuan | Pasal 2.3"]),
    q(24, "Uang muka dinas bisa minta berapa persen?",
      "uang muka dinas bs minta brp persen",
      [r"\b80\b"], [G3 + "3. Uang Muka | Pasal 3.1"]),
    q(25, "Naik pesawat boleh kelas bisnis nggak?",
      "naik pesawat bole kelas bisnis gak",
      [r"ekonomi", r"\btidak\b(?! ditemukan)"], [G3 + "4. Batas Biaya"]),
    q(26, "Hotel maksimal berapa semalam?",
      "hotel maksimal brp semalem",
      [r"750", r"500"], [G3 + "4. Batas Biaya"]),
    q(27, "Uang makan pas dinas dapet berapa?",
      "uang makan pas dinas dpt brp",
      [r"100\.000|100000"], [G3 + "4. Batas Biaya"]),
    q(28, "Kalau hotelnya lebih mahal dari batas, siapa yang nombok?",
      "kalo hotelnya lbh mahal dr batas, siapa yg nombok",
      [r"tanggungan karyawan|ditanggung karyawan|persetujuan tertulis"],
      [G3 + "4. Batas Biaya"]),
    q(29, "Habis dinas, kapan harus setor kuitansi?",
      "abis dinas, kpn hrs setor kuitansi",
      [r"\b7\b"], [G3 + "5. Pertanggungjawaban Biaya | Pasal 5.1"]),
    q(30, "Telat bikin laporan dinas gimana?",
      "telat bikin laporan dinas gmn",
      [r"tidak diproses", r"dikembalikan"],
      [G3 + "5. Pertanggungjawaban Biaya | Pasal 5.3"],
      larang=[r"tidak (menyebut|disebut|diatur|ada)"]),
]


def nilai(soal, jawaban, sumber):
    """Penilaian kasar: kembalikan (status, catatan)."""
    teks = jawaban.lower()
    catatan = []

    if re.search(r"\[\d+\]", jawaban):
        catatan.append("nomor kutipan bocor")

    if soal["jebakan"]:
        ok = bool(re.search(r"tidak (ditemukan|diatur|ada|dibahas|disebut)", teks))
        if not ok:
            catatan.append("seharusnya bilang tidak ada/tidak diatur")
    else:
        ok = all(re.search(k, teks) for k in soal["kunci"])
        if not ok:
            catatan.append("kata kunci tidak lengkap")
        if "tidak ditemukan di dokumen sop" in teks:
            ok = False
            catatan.append("menjawab tidak ditemukan")
        if soal["sumber"] and not any(s in x for s in soal["sumber"] for x in sumber):
            ok = False
            catatan.append("sumber tidak sesuai")
        for pola in soal["larang"]:
            if re.search(pola, teks):
                ok = False
                catatan.append("ada klaim tidak diatur/tidak ada")

    if "nomor kutipan bocor" in catatan:
        ok = False
    return ("OK" if ok else "CEK"), "; ".join(catatan)


def tanya(pertanyaan):
    t0 = time.perf_counter()
    try:
        r = httpx.post(URL, json={"teks": pertanyaan}, timeout=180)
        r.raise_for_status()
        return r.json(), time.perf_counter() - t0, None
    except Exception as e:  # noqa: BLE001
        return None, time.perf_counter() - t0, f"{type(e).__name__}: {e}"


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--set", choices=["typo", "rapi", "keduanya"], default="typo")
    ap.add_argument("--nomor", help="contoh: 6,14,28")
    args = ap.parse_args()

    pilih = None
    if args.nomor:
        pilih = {int(x) for x in args.nomor.split(",") if x.strip()}
    versi = ["typo", "rapi"] if args.set == "keduanya" else [args.set]

    rencana = [(s, v) for v in versi for s in SOAL if pilih is None or s["no"] in pilih]
    print(f"Menjalankan {len(rencana)} pertanyaan ke {URL}\n")

    hasil = []
    for i, (s, v) in enumerate(rencana, 1):
        pertanyaan = s[v]
        data, detik, galat = tanya(pertanyaan)
        if galat:
            status, catatan = "ERROR", galat
            jawaban, sumber, jarak, ulang, dibaca = "", [], None, "", []
        else:
            jawaban = data.get("jawaban", "")
            sumber = data.get("sumber", [])
            jarak = data.get("jarak_terbaik")
            ulang = data.get("kalimat_pencarian", "")
            dibaca = data.get("dibaca", [])
            status, catatan = nilai(s, jawaban, sumber)
        hasil.append({"no": s["no"], "versi": v, "pertanyaan": pertanyaan,
                      "status": status, "catatan": catatan, "detik": detik,
                      "jawaban": jawaban, "sumber": sumber, "jarak": jarak,
                      "ulang": ulang, "dibaca": dibaca})
        print(f"[{i}/{len(rencana)}] #{s['no']} ({v}) {status:5} "
              f"{detik:5.1f} dtk  {catatan}")

    ok = sum(1 for h in hasil if h["status"] == "OK")
    rata = sum(h["detik"] for h in hasil) / max(len(hasil), 1)
    print(f"\nOK otomatis: {ok}/{len(hasil)}  |  rata-rata {rata:.1f} detik")

    FOLDER.mkdir(exist_ok=True)
    nama = FOLDER / f"uji_{args.set}_{datetime.now():%Y%m%d_%H%M}.md"
    baris = [f"# Hasil uji SOP ({args.set})", "",
             f"OK otomatis: {ok}/{len(hasil)}. Rata-rata {rata:.1f} detik. "
             "Status hanya penilaian kasar; baca jawabannya.", "",
             "| # | Versi | Status | Detik | Jarak | Catatan |",
             "|---|---|---|---|---|---|"]
    for h in hasil:
        jr = "" if h["jarak"] is None else h["jarak"]
        baris.append(f"| {h['no']} | {h['versi']} | {h['status']} | "
                     f"{h['detik']:.1f} | {jr} | {h['catatan']} |")
    baris += ["", "## Detail", ""]
    for h in hasil:
        baris += [f"### #{h['no']} ({h['versi']}) - {h['status']}",
                  f"- Pertanyaan: {h['pertanyaan']}",
                  f"- Kalimat pencarian: {h['ulang']}",
                  f"- Jarak terbaik: {h['jarak']}",
                  f"- Jawaban: {h['jawaban']}",
                  f"- Sumber: {', '.join(h['sumber']) if h['sumber'] else '(kosong)'}",
                  f"- Potongan yang dicari: {'; '.join(h['dibaca']) if h['dibaca'] else '(tidak dicatat)'}",
                  ""]
    nama.write_text("\n".join(baris), encoding="utf-8")
    print(f"Disimpan: {nama}")


if __name__ == "__main__":
    main()
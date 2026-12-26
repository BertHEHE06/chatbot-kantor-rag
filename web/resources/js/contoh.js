// Isi kotak chat dari tautan contoh di Dashboard (?tanya=...). Tidak dikirim otomatis.
const kotakTanya = document.getElementById('pertanyaan');
const contohTanya = new URLSearchParams(window.location.search).get('tanya');

if (kotakTanya && contohTanya) {
    kotakTanya.value = contohTanya.slice(0, 500);
    kotakTanya.focus();
}
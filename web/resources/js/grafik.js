import Chart from 'chart.js/auto';

const sumber = document.getElementById('data-grafik');

if (sumber) {
    const data = JSON.parse(sumber.textContent);
    const BIRU = '#257de0';
    const BIRU_MUDA = '#9dc8f7';

    const rupiah = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
    const singkat = n => {
        if (n >= 1e9) return (n / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' M';
        if (n >= 1e6) return (n / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
        return n.toLocaleString('id-ID');
    };

    function buat(id, konfigurasi) {
        const kanvas = document.getElementById(id);
        if (kanvas) new Chart(kanvas, konfigurasi);
    }

    // Batang satu warna; mendatar dipakai untuk daftar nama
    function batang(label, nilai, warna, mendatar) {
        const sumbuAngka = { beginAtZero: true, grid: { color: '#eeeeee' }, border: { display: false }, ticks: { callback: singkat } };
        const sumbuNama = { grid: { display: false } };

        return {
            type: 'bar',
            data: { labels: label, datasets: [{ data: nilai, backgroundColor: warna, borderRadius: 4, maxBarThickness: 36 }] },
            options: {
                indexAxis: mendatar ? 'y' : 'x',
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: c => rupiah(c.raw) } },
                },
                scales: mendatar ? { x: sumbuAngka, y: sumbuNama } : { x: sumbuNama, y: sumbuAngka },
            },
        };
    }

    const warnaTren = data.tren.nilai.map((_, i) => (data.tren.berjalan && i === data.tren.nilai.length - 1 ? BIRU_MUDA : BIRU));
    buat('grafik-tren', batang(data.tren.label, data.tren.nilai, warnaTren, false));
    buat('grafik-penjual', batang(data.penjual.label, data.penjual.nilai, BIRU, true));

    buat('grafik-produk', {
        type: 'doughnut',
        data: {
            labels: data.produk.label,
            datasets: [{ data: data.produk.nilai, backgroundColor: data.produk.warna, borderColor: '#ffffff', borderWidth: 2 }],
        },
        options: {
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: { display: false }, // daftar berwarna di bawah grafik jadi legendanya
                tooltip: { callbacks: { label: c => rupiah(c.raw) } },
            },
        },
    });
}
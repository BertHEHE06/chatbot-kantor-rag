<?php

namespace App\Http\Controllers;

use App\Models\Pesan;
use App\Models\Sale;
use App\Models\Salary;
use App\Models\User;
use App\Support\ExcelBanding;
use App\Support\ExcelSales;
use App\Support\LaporanSales;
use App\Support\PerbandinganSales;
use App\Support\PeriodeSales;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatController extends Controller
{
    private const POLA_KELOMPOK_SAYA = '/\b(staff|staf|tim|bawahan|anak buah)\s+(saya|aku|gue|gw)\b/u';

    public function index()
    {
        Gate::authorize('use-chat');

        // Riwayat selalu dari user yang login (session), bukan dari input request.
        $riwayat = auth()->user()->pesan()->orderByDesc('id')->limit(50)->get()->reverse()->values();

        return view('chat', ['riwayat' => $riwayat]);
    }

    public function kirim(Request $request): JsonResponse
    {
        Gate::authorize('use-chat');

        $data = $request->validate([
            'pertanyaan' => 'required|string|max:500',
        ]);
        $pertanyaan = $data['pertanyaan'];
        $user = $request->user();

        // Konteks diambil SEBELUM pertanyaan ini disimpan, supaya pertanyaan sekarang tidak ikut.
        $riwayat = $this->riwayatKonteks($user);
        $hasil = $this->proses($user, $pertanyaan, $riwayat);

        $pesan = Pesan::create([
            'user_id' => $user->id,
            'pertanyaan' => $pertanyaan,
            'jawaban' => $hasil['jawaban'] ?? $hasil['error'],
            'jenis' => $hasil['jenis'],
            'sumber' => $hasil['sumber'],
            'tabel' => $hasil['tabel'] ?? null,
            'filter' => $hasil['filter'] ?? null,
        ]);

        return response()->json(['pertanyaan' => $pertanyaan, 'pesan_id' => $pesan->id] + $hasil);
    }

    // Unduh Excel dari pesan sales yang tersimpan. Data dibuat ulang dari filter tersimpan,
    // dengan tim dari akun yang login (bukan dari data pesan).
    public function unduhExcel(Request $request, Pesan $pesan): StreamedResponse
    {
        $user = $request->user();

        // Pesan orang lain dijawab 404 (bukan 403) supaya tidak membocorkan bahwa pesan itu ada.
        abort_unless($pesan->user_id === $user->id, 404);
        // Perbandingan tidak punya filter; angkanya tersimpan di tabel pesan.
        $banding = isset($pesan->tabel['angka']);
        abort_unless($pesan->jenis === 'sales' && ($banding || ! empty($pesan->filter)), 404);
        abort_unless(Gate::allows('view-sales'), 403);

        if ($banding) {
            $tabel = $pesan->tabel;

            return $this->kirimExcel(
                ExcelBanding::buat($pesan->jawaban, $tabel['kolom'], $tabel['angka']),
                'perbandingan-' . Str::slug($tabel['kolom'][1]) . '-vs-' . Str::slug($tabel['kolom'][2]) . '.xlsx'
            );
        }

        $filter = $pesan->filter;

        try {
            // "Hari ini" adalah saat pertanyaan diajukan, bukan saat file diunduh.
            $periode = $this->hitungPeriode($filter, $pesan->created_at->toImmutable());
        } catch (InvalidArgumentException) {
            abort(404);
        }

        // Nama hanya untuk judul saat penjual disebut namanya; "saya" tetap ditulis "Anda".
        $namaPenjual = ($filter['penjual'] ?? '') === 'nama'
            ? Str::before(trim((string) User::find($filter['penjual_id'])?->name), ' ')
            : null;

        $excel = ExcelSales::buat(
            $user->team,
            $periode['mulai'],
            $periode['akhir'],
            $periode['label'],
            $filter['produk'] ?? '',
            // "saya" berarti pemilik pesan, yang sudah dipastikan sama dengan user yang login.
            match ($filter['penjual'] ?? 'semua') {
                'saya' => $user->id,
                'nama' => (int) $filter['penjual_id'],
                default => null,
            },
            $namaPenjual,
        );

        return $this->kirimExcel($excel, 'penjualan-' . Str::slug($periode['label']) . '.xlsx');
    }

    private function kirimExcel(Spreadsheet $excel, string $nama): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($excel) {
                (new Xlsx($excel))->save('php://output');
            },
            $nama,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    // Dua pertanyaan terakhir milik user ini yang berjenis sop atau sales, urut lama ke baru. Hanya teks
    // pertanyaan (bukan jawaban), dipotong 200 karakter. Gaji, error, dan lainnya tidak ikut: model tidak
    // boleh menebak target gaji dari percakapan sebelumnya.
    private function riwayatKonteks(User $user): array
    {
        return $user->pesan()
            ->whereIn('jenis', ['sop', 'sales'])
            ->orderByDesc('id')
            ->limit(2)
            ->pluck('pertanyaan')
            ->reverse()
            ->values()
            ->map(fn (string $p) => mb_substr($p, 0, 200))
            ->all();
    }

    // Klasifikasi, routing, dan pengecekan hak akses (selalu di Laravel, bukan di model).
    private function proses(User $user, string $pertanyaan, array $riwayat): array
    {
        try {
            $k = Http::timeout(120)
                ->post(config('services.ai.url') . '/klasifikasi', ['teks' => $pertanyaan, 'riwayat' => $riwayat]);
        } catch (ConnectionException) {
            return $this->hasil('error', error: 'Layanan AI belum menyala. Jalankan FastAPI di port 8100.');
        }

        if ($k->failed()) {
            // Jika classifier gagal, jatuh ke jalur SOP (dokumen SOP tidak berisi data gaji).
            $jenis = 'sop';
            $namaOrang = '';
        } else {
            $jenis = $k['jenis'] ?? 'sop';
            $namaOrang = trim($k['nama_orang'] ?? '');
        }

        return match ($jenis) {
            'gaji' => $this->jalurGaji($user, $pertanyaan, $namaOrang, $riwayat),
            'sales' => $this->jalurSales($user, $pertanyaan, $riwayat),
            'lainnya' => $this->hasil(
                'lainnya',
                jawaban: 'Saya hanya bisa membantu soal aturan perusahaan, penjualan, dan gaji sesuai akses Anda.'
            ),
            default => $this->jalurSop($pertanyaan, $riwayat),
        };
    }

    private function jalurSop(string $pertanyaan, array $riwayat): array
    {
        try {
            $res = Http::timeout(120)
                ->post(config('services.ai.url') . '/tanya-sop', ['teks' => $pertanyaan, 'riwayat' => $riwayat]);
        } catch (ConnectionException) {
            return $this->hasil('error', error: 'Layanan AI belum menyala. Jalankan FastAPI di port 8100.');
        }

        if ($res->failed()) {
            return $this->hasil('error', error: 'Layanan AI mengembalikan error (' . $res->status() . ').');
        }

        return $this->hasil('sop', jawaban: $res['jawaban'], sumber: $res['sumber'] ?? []);
    }

    private function jalurSales(User $user, string $pertanyaan, array $riwayat): array
    {
        if (! Gate::allows('view-sales')) {
            return $this->hasil('sales', jawaban: 'Maaf, Anda tidak memiliki akses ke data penjualan.');
        }

        // Permintaan mengubah isi Excel belum bisa dikerjakan: katakan terus terang, jangan menampilkan data lain.
        $kalimatKecil = mb_strtolower($pertanyaan);
        if (preg_match('/\b(di)?(tambah(i|in|kan)?|ubah|rubah|ganti|hapus|kurangi|edit)\b/u', $kalimatKecil) === 1
            && preg_match('/\b(di)?(excel|exel|eksel|kolom|sheet)(nya)?\b/u', $kalimatKecil) === 1) {
            return $this->hasil('sales', jawaban: 'Isi dan kolom Excel belum bisa diubah lewat chat. '
                . 'Harga satuan dan nama penjual sudah ada di sheet Detail (tab di bagian bawah file Excel). '
                . 'Untuk melihatnya di chat, tanyakan "detail transaksi" beserta bulannya.');
        }

        if (PerbandinganSales::diminta($pertanyaan)) {
            return $this->jalurBanding($user, $pertanyaan);
        }

        // Daftar produk dari database, hanya milik tim user. Model memilih dari daftar ini, tidak mengarang.
        $daftarProduk = Sale::where('team', $user->team)
            ->distinct()->orderBy('product')->pluck('product')->all();

        try {
            $res = Http::timeout(120)->post(config('services.ai.url') . '/filter-sales', [
                'pertanyaan' => $pertanyaan,
                'riwayat' => $riwayat,
                'hari_ini' => now()->toDateString(),
                'daftar_produk' => $daftarProduk,
            ]);
        } catch (ConnectionException) {
            return $this->hasil('error', error: 'Layanan AI belum menyala. Jalankan FastAPI di port 8100.');
        }

        if ($res->failed() || $res->json('error') === true) {
            return $this->hasil('error', error: 'Gagal memahami pertanyaan penjualan. Coba tulis ulang.');
        }

        $filter = $res->json();
        unset($filter['penjual_id']); // id penjual hanya boleh berasal dari Laravel

        // "bulan 6-7" dibaca Laravel dan menimpa tebakan model.
        $filter = array_merge($filter, PeriodeSales::bacaRentangBulan($pertanyaan, now()) ?? []);

        $penjual = $this->pilihPenjual($user, $pertanyaan, $filter['penjual'] ?? 'semua');
        if (isset($penjual['tolak'])) {
            return $this->hasil('sales', jawaban: $penjual['tolak']);
        }

        $filter['penjual'] = $penjual['penjual'];
        $penjualId = $penjual['id'];
        $namaPenjual = $penjual['nama'];

        if ($filter['penjual'] === 'nama') {
            $filter['penjual_id'] = $penjualId;

            // "Penjual terbaik" untuk satu orang tidak ada artinya.
            if (($filter['jenis'] ?? '') === 'per_penjual') {
                $filter['jenis'] = 'total';
            }
        }

        // Model kadang menyalin nama penjual dari konteks ke isian produk.
        if ($namaPenjual !== null && ($filter['produk'] ?? '') === ''
            && Str::contains(mb_strtolower($filter['produk_disebut'] ?? ''), mb_strtolower($namaPenjual))) {
            $filter['produk_disebut'] = '';
        }

        // Produk disebut tapi tidak cocok dengan daftar: tanya balik, jangan menebak.
        if (($filter['produk_disebut'] ?? '') !== '' && ($filter['produk'] ?? '') === '') {
            return $this->hasil('sales', jawaban: 'Produk "' . $filter['produk_disebut']
                . '" tidak ditemukan. Produk yang tersedia: ' . implode(', ', $daftarProduk) . '.');
        }

        // Tanggal rentang yang tidak ada di kalender (31 Februari) dirapikan oleh PeriodeSales
        // dan menghasilkan catatan. Yang benar-benar bukan tanggal melempar error.
        try {
            $periode = $this->hitungPeriode($filter, now());
        } catch (InvalidArgumentException) {
            if (($filter['periode'] ?? '') === 'rentang') {
                return $this->hasil('sales', jawaban: 'Tanggal yang Anda sebut belum valid. Coba tulis lengkap, misalnya "penjualan 1 sampai 15 November 2026".');
            }

            return $this->hasil('sales', jawaban: 'Periode yang Anda sebut belum jelas. Coba sebut bulan dan tahun, misalnya "penjualan November 2026".');
        }

        // "Per penjual" menampilkan semua penjual, kecuali angkanya disebut ("3 penjual terbaik").
        if (($filter['jenis'] ?? '') === 'per_penjual'
            && preg_match('/\b\d+\s+(penjual|orang|sales)\b|\btop\s*\d+/iu', $pertanyaan) !== 1) {
            $filter['jumlah'] = 50;
        }

        // Laravel yang menjalankan query, dengan tim dari akun yang login (bukan dari model).
        // Chat menerima sampai 500 baris; lebih dari itu lengkapnya di Excel.
        $laporan = LaporanSales::buat(
            $filter['jenis'] ?? 'total',
            $user->team,
            $periode['mulai'],
            $periode['akhir'],
            $periode['label'],
            $filter['produk'] ?? '',
            (int) ($filter['jumlah'] ?? 5),
            batasBaris: 500,
            penjualId: $penjualId,
            namaPenjual: $namaPenjual,
        );

        $tabel = null;
        if ($laporan['ada_data']) {
            $tabel = [
                'kolom' => array_column($laporan['kolom'], 'judul'),
                'baris' => LaporanSales::formatBaris($laporan),
                'total_baris' => $laporan['total_baris'],
            ];
        }

        // Diawali "Catatan:" (bukan "Maaf") supaya tampilan chat tidak menganggapnya penolakan akses.
        $kalimat = $periode['catatan'] !== ''
            ? 'Catatan: ' . lcfirst($periode['catatan']) . "\n\n" . $laporan['kalimat']
            : $laporan['kalimat'];

        // Filter disimpan supaya Excel bisa dibuat ulang dengan hasil yang sama.
        $simpanFilter = Arr::only($filter, [
            'periode', 'bulan', 'tahun', 'kuartal', 'tanggal_mulai', 'tanggal_akhir',
            'produk', 'jenis', 'jumlah', 'minta_excel', 'penjual', 'penjual_id',
        ]);

        return $this->hasil('sales', jawaban: $kalimat, tabel: $tabel, filter: $simpanFilter);
    }

    // "bandingkan Oktober dan November": dibaca dan dihitung Laravel, model filter tidak dipakai.
    private function jalurBanding(User $user, string $pertanyaan): array
    {
        $jawab = fn (string $teks) => $this->hasil('sales', jawaban: $teks);
        $contoh = 'misalnya "bandingkan penjualan Oktober dan November".';
        $kalimat = mb_strtolower($pertanyaan);

        $penjual = $this->pilihPenjual($user, $pertanyaan, preg_match('/\b(saya|aku)\b/u', $kalimat) === 1 ? 'saya' : 'semua');
        if (isset($penjual['tolak'])) {
            return $jawab($penjual['tolak']);
        }

        $daftarProduk = Sale::where('team', $user->team)->distinct()->orderBy('product')->pluck('product')->all();

        $asing = PerbandinganSales::kataAsing(
            $kalimat,
            $daftarProduk,
            [Str::before(trim($user->name), ' '), (string) $penjual['nama']]
        );
        if ($asing !== []) {
            return $jawab('Saya belum paham kata "' . implode('", "', $asing) . '" dalam perbandingan. Tulis ' . $contoh);
        }

        $produk = PerbandinganSales::cariProduk($kalimat, $daftarProduk);
        if (count($produk) > 1) {
            return $jawab('Perbandingan baru bisa untuk satu produk atau semua produk.');
        }

        try {
            $bulan = PerbandinganSales::bacaBulan($kalimat, now());
        } catch (InvalidArgumentException) {
            return $jawab('Bulannya belum jelas. Tulis ' . $contoh);
        }
        if (count($bulan) !== 2) {
            return $jawab('Sebutkan dua bulan yang berbeda, ' . $contoh);
        }

        [$lama, $baru] = $bulan;
        $sebut = match ($penjual['penjual']) {
            'saya' => 'Anda',
            'nama' => 'oleh ' . $penjual['nama'],
            default => '',
        };
        $hasil = PerbandinganSales::buat($user->team, $lama, $baru, $produk[0] ?? '', $penjual['id'], $sebut);

        $catatan = $baru['akhir']->greaterThan(now())
            ? "Catatan: {$baru['label']} belum penuh sebulan, datanya baru sampai hari ini.\n\n"
            : '';

        return $this->hasil('sales', jawaban: $catatan . $hasil['kalimat'], tabel: $hasil['tabel']);
    }

    // Penjual mana yang dimaksud. Nama dicari Laravel di kalimat sekarang, bukan dipercaya dari model.
    // Hasil: ['penjual' => semua|saya|nama, 'id' => ?int, 'nama' => ?string] atau ['tolak' => kalimat].
    private function pilihPenjual(User $user, string $pertanyaan, string $dariModel): array
    {
        $tidakDitemukan = ['tolak' => 'Nama penjual tidak ditemukan di tim sales. Tulis nama depannya, misalnya "penjualan [nama] November".'];
        $satuNama = ['tolak' => 'Saat ini baru bisa satu nama penjual per pertanyaan. Tanyakan satu per satu, atau minta "penjualan per penjual".'];
        $milikSaya = ['penjual' => 'saya', 'id' => $user->id, 'nama' => null];

        $kalimat = mb_strtolower($pertanyaan);
        $disebut = User::all()->filter(function (User $u) use ($kalimat) {
            $depan = mb_strtolower(Str::before(trim($u->name), ' '));

            return mb_strlen($depan) >= 3
                && preg_match('/\b' . preg_quote($depan, '/') . '\b/u', $kalimat) === 1;
        })->values();

        if ($disebut->isEmpty()) {
            $sebelumnya = $this->penjualSebelumnya($user, $kalimat);
            if ($sebelumnya !== null) {
                return $sebelumnya;
            }

            return match ($dariModel) {
                'orang_lain' => $tidakDitemukan,
                'saya' => $milikSaya,
                default => ['penjual' => 'semua', 'id' => null, 'nama' => null],
            };
        }

        if (preg_match('/\b(selain|kecuali|tanpa|bukan)\b/u', $kalimat) === 1) {
            return ['tolak' => 'Filter pengecualian penjual (selain atau kecuali) belum tersedia. Coba minta "penjualan per penjual".'];
        }

        if ($disebut->count() > 1) {
            return $satuNama;
        }

        $target = $disebut->first();
        if ($target->id === $user->id) {
            return $milikSaya;
        }

        // "saya dan Citra" = dua orang.
        $denganSaya = preg_match('/\b(saya|aku)\s+dan\b|\bdan\s+(saya|aku)\b/u', $kalimat) === 1
            || ($dariModel === 'saya' && preg_match('/\b(saya|aku|gue|gw)\b/u', $kalimat) === 1);
        if ($denganSaya) {
            return $satuNama;
        }

        if ($target->team !== $user->team) {
            return $tidakDitemukan;
        }

        return ['penjual' => 'nama', 'id' => $target->id, 'nama' => Str::before(trim($target->name), ' ')];
    }

    // Lanjutan tanpa nama ("kalau bulan ini?") memakai penjual dari jawaban tepat sebelumnya.
    // Hanya bila semua katanya soal waktu, produk, atau jenis laporan. Ada kata lain
    // (nama tak dikenal, "semua", "saya") berarti tidak diwarisi.
    private function penjualSebelumnya(User $user, string $kalimat): ?array
    {
        $filter = $user->pesan()->latest('id')->first()?->filter;

        if (($filter['penjual'] ?? '') !== 'nama'
            || preg_match('/^\s*(kalau|kalo|klo|bagaimana|gimana|gmn|terus|trus|lalu|berarti)\b/u', $kalimat) !== 1) {
            return null;
        }

        $boleh = explode(' ', 'kalau kalo klo bagaimana gimana gmn terus trus lalu berarti dan untuk yang di pada '
            . 'dong ya yah deh aja saja juga sekarang penjualan jual detail transaksi produk terlaris total omzet '
            . 'excel download minta tampilkan lihat coba bulan bulannya minggu tahun hari ini kemarin kuartal '
            . 'tanggal sampai januari februari maret april mei juni juli agustus september oktober november '
            . 'desember jan feb mar apr jun jul agu agt sep okt nov des');

        $pecah = fn (string $teks): array => preg_split('/[^\p{L}]+/u', mb_strtolower($teks), -1, PREG_SPLIT_NO_EMPTY);
        $kataProduk = Sale::where('team', $user->team)->distinct()->pluck('product')->flatMap($pecah)->all();

        if (array_diff($pecah($kalimat), $boleh, $kataProduk) !== []) {
            return null;
        }

        $target = User::where('team', $user->team)->find($filter['penjual_id']);

        return $target === null
            ? null
            : ['penjual' => 'nama', 'id' => $target->id, 'nama' => Str::before(trim($target->name), ' ')];
    }

    // Periode dari filter hasil model; dipakai saat menjawab di chat dan saat membuat Excel.
    // Nilai kosong (0, '') dibuang supaya dianggap tidak disebut.
    private function hitungPeriode(array $filter, CarbonInterface $hariIni): array
    {
        $untukPeriode = array_filter(
            Arr::only($filter, ['periode', 'bulan', 'tahun', 'kuartal', 'tanggal_mulai', 'tanggal_akhir']),
            fn ($v) => $v !== null && $v !== '' && $v !== 0
        );

        return PeriodeSales::hitung($untukPeriode, $hariIni);
    }

    private function jalurGaji(User $user, string $pertanyaan, string $namaOrang, array $riwayat = []): array
    {
        // Pesan sama untuk "tidak ketemu" dan "tidak boleh", supaya tidak membocorkan siapa saja yang ada.
        $tolak = $this->hasil('gaji', jawaban: 'Maaf, Anda tidak memiliki akses ke informasi gaji yang diminta.');

        // Nama target hanya boleh berasal dari kalimat sekarang. Nama yang cuma ada di pertanyaan
        // sebelumnya (tebakan model dari konteks, mis. "gaji dia") ditolak.
        if ($this->namaHanyaDariKonteks($namaOrang, $pertanyaan, $riwayat)) {
            return $tolak;
        }

        // "Saya" hanya bisa berarti akun yang login, tidak pernah orang lain.
        $diriSendiri = $this->tentangDiriSendiri($user, $namaOrang, $pertanyaan);
        $timSaya = $this->kelompokSaya($user, $namaOrang, $pertanyaan);
        $targets = $timSaya ?? ($diriSendiri ? collect([$user]) : $this->cariTarget($namaOrang, $pertanyaan));

        // Ditolak jika target tidak ketemu, atau ada SATU saja target yang tidak boleh dilihat.
        if ($targets->isEmpty() || $targets->contains(fn ($t) => Gate::denies('view-salary', $t))) {
            return $tolak;
        }

        // Angka diambil dari MySQL oleh Laravel, model tidak terlibat.
        $gaji = Salary::whereIn('user_id', $targets->pluck('id'))->pluck('amount', 'user_id');
        $tampil = fn (User $t): ?string => $gaji->has($t->id)
            ? LaporanSales::rupiah((int) round((float) $gaji[$t->id]))
            : null;

        if ($targets->count() === 1) {
            $target = $targets->first();
            $sebut = $diriSendiri ? 'Anda' : $target->name;
            $angka = $tampil($target);

            return $this->hasil('gaji', jawaban: $angka === null
                ? "Data gaji {$sebut} belum tersedia."
                : "Gaji {$sebut}: {$angka}.");
        }

        $baris = $targets
            ->sortBy(fn (User $t) => mb_strtolower($t->name))
            ->map(fn (User $t) => [$t->name, $tampil($t) ?? '-'])
            ->values()
            ->all();

        return $this->hasil(
            'gaji',
            jawaban: 'Ada ' . count($baris) . ' orang yang gajinya Anda minta.',
            tabel: ['kolom' => ['Nama', 'Gaji'], 'baris' => $baris, 'total_baris' => count($baris)],
        );
    }

    // Benar bila ada kata di nama_orang yang muncul di pertanyaan sebelumnya tetapi tidak di kalimat sekarang.
    private function namaHanyaDariKonteks(string $namaOrang, string $pertanyaan, array $riwayat): bool
    {
        $konteks = mb_strtolower(implode(' ', $riwayat));
        $kalimat = mb_strtolower($pertanyaan);
        $abaikan = ['pak', 'bapak', 'bu', 'ibu', 'mas', 'mbak', 'dan', 'saya', 'aku', 'gue'];

        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($namaOrang), -1, PREG_SPLIT_NO_EMPTY) as $kata) {
            if (mb_strlen($kata) < 3 || in_array($kata, $abaikan, true)) {
                continue;
            }

            $pola = '/\b' . preg_quote($kata, '/') . '\b/u';

            if (preg_match($pola, $kalimat) !== 1 && preg_match($pola, $konteks) === 1) {
                return true;
            }
        }

        return false;
    }

    // Apakah pertanyaan gaji ini tentang penanya sendiri? Dari isian classifier, atau dari kalimat
    // bila classifier tidak menyebut nama siapa pun. Kalimat yang juga menyebut kelompok (staff it,
    // manager) atau nama orang lain BUKAN gaji sendiri murni: jangan diam-diam menjawab sebagian.
    private function tentangDiriSendiri(User $user, string $namaOrang, string $pertanyaan): bool
    {
        $n = mb_strtolower(trim($namaOrang));
        $kalimat = mb_strtolower($pertanyaan);

        $menyebutSaya = in_array($n, ['saya', 'aku', 'gue', 'gw', 'diri saya', 'saya sendiri', 'diri sendiri'], true)
            || ($n === '' && preg_match('/\b(saya|aku|gue|gw)\b/u', $kalimat) === 1);

        if (! $menyebutSaya) {
            return false;
        }

        return $this->cariKelompok($pertanyaan) === null && ! $this->menyebutOrangLain($user, $kalimat);
    }

    // "staff saya", "tim saya", "bawahan saya": orang di tim penanya sendiri. Hanya manager yang punya
    // bawahan. Kalimat yang juga menyebut hal lain (saya sendiri, nama lain, kelompok lain) tidak dijawab
    // sebagian: hasilnya kosong, sehingga ditolak. Null berarti kalimat tidak memakai pola ini.
    private function kelompokSaya(User $user, string $namaOrang, string $pertanyaan): ?Collection
    {
        $kalimat = mb_strtolower($namaOrang . ' ' . $pertanyaan);

        if (preg_match(self::POLA_KELOMPOK_SAYA, $kalimat) !== 1) {
            return null;
        }

        $sisa = preg_replace(self::POLA_KELOMPOK_SAYA, ' ', $kalimat);

        if (preg_match('/\b(saya|aku|gue|gw)\b/u', $sisa) === 1
            || $this->cariKelompok($sisa) !== null
            || $this->menyebutOrangLain($user, $sisa)
            || $user->role !== 'manager') {
            return collect();
        }

        return User::where('team', $user->team)
            ->where('id', '!=', $user->id)
            ->where('role', 'staff')
            ->get();
    }

    // Apakah kalimat menyebut nama depan user lain (minimal 3 huruf)?
    private function menyebutOrangLain(User $user, string $kalimat): bool
    {
        return User::where('id', '!=', $user->id)->pluck('name')->contains(function (string $nama) use ($kalimat) {
            $depan = mb_strtolower(Str::before(trim($nama), ' '));

            return mb_strlen($depan) >= 3
                && preg_match('/\b' . preg_quote($depan, '/') . '\b/u', $kalimat) === 1;
        });
    }

    private function cariTarget(string $nama, string $pertanyaan): Collection
    {
        // 1. Kelompok dari nama_orang ("staff it"), atau dari kalimat jika nama_orang kosong
        $kelompok = $this->cariKelompok($nama !== '' ? $nama : $pertanyaan);
        if ($kelompok !== null) {
            return $kelompok;
        }

        // 2. Satu orang dari nama: "pak Joko" -> "joko"
        $n = mb_strtolower(trim($nama));
        $n = trim(preg_replace('/^(pak|bapak|bu|ibu|mas|mbak)\s+/i', '', $n));
        if ($n === '') {
            return collect();
        }
        $hasil = User::where('name', 'like', '%' . $n . '%')->limit(2)->get();

        return $hasil->count() === 1 ? $hasil : collect();
    }

    // Kembalikan null jika teks tidak menyebut jabatan/team.
    private function cariKelompok(string $teks): ?Collection
    {
        $n = mb_strtolower($teks);
        $role = null;
        $team = null;

        if (preg_match('/\b(manager|manajer|mgr)\b/', $n)) {
            $role = 'manager';
        } elseif (preg_match('/\b(staff|staf)\b/', $n)) {
            $role = 'staff';
        } elseif (preg_match('/\bhr\b/', $n)) {
            $role = 'hr';
        }
        if (preg_match('/\bsales\b/', $n)) {
            $team = 'sales';
        } elseif (preg_match('/\bit\b/', $n)) {
            $team = 'it';
        }

        if (! $role && ! $team) {
            return null;
        }

        $q = User::query();
        if ($role) {
            $q->where('role', $role);
        }
        if ($team) {
            $q->where('team', $team);
        }

        return $q->limit(50)->get();
    }

    // sumber = null artinya jawaban bukan dari SOP (penjualan, gaji, sapaan, error).
    // tabel dan filter hanya terisi untuk jawaban sales yang berhasil.
    private function hasil(
        string $jenis,
        ?string $jawaban = null,
        ?array $sumber = null,
        ?string $error = null,
        ?array $tabel = null,
        ?array $filter = null,
    ): array {
        return [
            'jawaban' => $jawaban,
            'sumber' => $sumber,
            'jenis' => $jenis,
            'error' => $error,
            'tabel' => $tabel,
            'filter' => $filter,
        ];
    }
}
<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\User;
use App\Support\ExcelSales;
use App\Support\LaporanSales;
use App\Support\PeriodeSales;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PenjualanController extends Controller
{
    private const BARIS_PER_HALAMAN = 10;

    // Urutan warna tetap; warna mengikuti produk, bukan peringkatnya
    private const WARNA = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
    private const WARNA_LAINNYA = '#9ca3af';

    /**
     * Halaman lihat data penjualan. Hanya baca.
     * Data selalu dibatasi ke tim user yang login, apa pun isi filternya.
     */
    public function index(Request $request): View
    {
        Gate::authorize('view-sales');

        $team = $request->user()->team;
        $f = $this->bacaFilter($request, $team);

        $daftarBulan = Sale::where('team', $team)->distinct()->pluck('sale_date')
            ->map(fn ($tanggal) => substr((string) $tanggal, 0, 7))
            ->push(now()->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values()
            ->mapWithKeys(fn ($b) => [$b => CarbonImmutable::parse($b . '-01')->locale('id')->translatedFormat('F Y')]);

        $tab = $request->query('tab') === 'grafik' ? 'grafik' : 'data';

        $query = Sale::where('team', $team)
            ->whereDate('sale_date', '>=', $f['mulai']->toDateString())
            ->whereDate('sale_date', '<=', $f['akhir']->toDateString())
            ->when($f['produk'] !== '', fn ($q) => $q->where('product', $f['produk']))
            ->when($f['penjual'] !== 0, fn ($q) => $q->where('user_id', $f['penjual']));

        $ringkasan = [
            'omzet' => (int) (clone $query)->sum('total'),
            'transaksi' => (clone $query)->count(),
            'unit' => (int) (clone $query)->sum('quantity'),
        ];

        $grafik = $tab === 'grafik' ? $this->grafik(clone $query, $team, $f) : null;

        $transaksi = $query->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->paginate(self::BARIS_PER_HALAMAN)
            ->withQueryString();

        return view('penjualan', [
            ...$f,
            'daftarBulan' => $daftarBulan,
            'tab' => $tab,
            'grafik' => $grafik,
            'ringkasan' => $ringkasan,
            'transaksi' => $transaksi,
            // Dikirim ke tombol Excel supaya isi file sama dengan yang di layar
            'query' => array_filter([
                'bulan' => $f['bulan'],
                'dari' => $f['pakaiTanggal'] ? $f['dari'] : '',
                'sampai' => $f['pakaiTanggal'] ? $f['sampai'] : '',
                'produk' => $f['produk'],
                'penjual' => $f['penjual'],
            ]),
            'rupiah' => fn ($nilai) => LaporanSales::rupiah((int) $nilai),
        ]);
    }

    public function excel(Request $request): StreamedResponse
    {
        Gate::authorize('view-sales');

        $team = $request->user()->team;
        $f = $this->bacaFilter($request, $team);

        $namaPenjual = $f['penjual'] !== 0
            ? Str::before(trim((string) $f['daftarPenjual'][$f['penjual']]), ' ')
            : null;

        $excel = ExcelSales::buat(
            $team,
            $f['mulai'],
            $f['akhir'],
            $f['label'],
            $f['produk'],
            $f['penjual'] !== 0 ? $f['penjual'] : null,
            $namaPenjual,
        );

        return response()->streamDownload(
            function () use ($excel) {
                (new Xlsx($excel))->save('php://output');
            },
            'penjualan-' . Str::slug(str_replace('–', '-', $f['label'])) . '.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    // Data grafik: tren 12 bulan, lalu omzet per produk dan per penjual pada periode yang dipilih
    private function grafik(Builder $periode, string $team, array $f): array
    {
        $hari = CarbonImmutable::now()->startOfDay();
        $akhir = CarbonImmutable::parse($f['akhir']->toDateString())->min($hari);
        $bulanAkhir = $akhir->startOfMonth();

        $perBulan = Sale::where('team', $team)
            ->whereDate('sale_date', '>=', $bulanAkhir->subMonths(11)->toDateString())
            ->whereDate('sale_date', '<=', $bulanAkhir->endOfMonth()->min($hari)->toDateString())
            ->when($f['produk'] !== '', fn ($q) => $q->where('product', $f['produk']))
            ->when($f['penjual'] !== 0, fn ($q) => $q->where('user_id', $f['penjual']))
            ->get(['sale_date', 'total'])
            ->groupBy(fn ($s) => substr((string) $s->sale_date, 0, 7))
            ->map->sum('total');

        $bulan = collect(range(11, 0))->map(fn ($mundur) => $bulanAkhir->subMonths($mundur));

        $baris = $periode->get(['product', 'total', 'user_id']);
        $semuaProduk = $f['daftarProduk']->values();

        $perProduk = $baris
            ->groupBy(fn ($s) => $semuaProduk->search($s->product) < count(self::WARNA) ? $s->product : 'Lainnya')
            ->map(fn ($grup) => (int) $grup->sum('total'))
            ->sortDesc();

        $perPenjual = $baris->groupBy('user_id')
            ->map(fn ($grup) => (int) $grup->sum('total'))
            ->sortDesc();

        return [
            'tren' => [
                'label' => $bulan->map(fn ($b) => $b->locale('id')->translatedFormat('M y'))->all(),
                'nilai' => $bulan->map(fn ($b) => (int) $perBulan->get($b->format('Y-m'), 0))->all(),
                'berjalan' => $bulanAkhir->isSameMonth($hari),
            ],
            'produk' => [
                'label' => $perProduk->keys()->all(),
                'nilai' => $perProduk->values()->all(),
                'warna' => $perProduk->keys()->map(function ($p) use ($semuaProduk) {
                    $i = $semuaProduk->search($p);

                    return $i === false ? self::WARNA_LAINNYA : (self::WARNA[$i] ?? self::WARNA_LAINNYA);
                })->all(),
            ],
            'penjual' => [
                'label' => $perPenjual->keys()->map(fn ($id) => $f['daftarPenjual'][$id] ?? '-')->all(),
                'nilai' => $perPenjual->values()->all(),
            ],
        ];
    }

    /**
     * Baca filter dari URL. Nilai yang tidak dikenal diabaikan.
     * Dipakai halaman dan Excel, supaya keduanya selalu sama.
     */
    private function bacaFilter(Request $request, string $team): array
    {
        $daftarProduk = Sale::where('team', $team)->distinct()->orderBy('product')->pluck('product');

        $daftarPenjual = User::whereIn('id', Sale::where('team', $team)->select('user_id'))
            ->orderBy('name')
            ->pluck('name', 'id');

        $bulan = $request->query('bulan');
        if (! is_string($bulan) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            $bulan = now()->format('Y-m');
        }

        $produk = $request->query('produk');
        $produk = is_string($produk) && $daftarProduk->contains($produk) ? $produk : '';

        $penjual = $request->query('penjual');
        $penjual = is_string($penjual) || is_int($penjual) ? (int) $penjual : 0;
        $penjual = $daftarPenjual->has($penjual) ? $penjual : 0;

        // Tanggal mengalahkan bulan. Salah satu saja: sampai hari ini, atau dari awal bulannya.
        $dari = $this->bacaTanggal($request->query('dari'));
        $sampai = $this->bacaTanggal($request->query('sampai'));
        $pakaiTanggal = $dari !== '' || $sampai !== '';
        $catatan = '';

        $awalBulan = CarbonImmutable::parse($bulan . '-01');
        $mulai = $awalBulan->toDateString();
        $akhir = $awalBulan->endOfMonth()->toDateString();

        if ($pakaiTanggal) {
            $dariDipakai = $dari !== '' ? $dari : CarbonImmutable::parse($sampai)->startOfMonth()->toDateString();
            $sampaiDipakai = $sampai !== '' ? $sampai : now()->toDateString();

            if ($dariDipakai > $sampaiDipakai) {
                $catatan = 'Tanggal Sampai lebih awal dari tanggal Dari, jadi yang ditampilkan data per bulan.';
                $pakaiTanggal = false;
            } else {
                [$mulai, $akhir] = [$dariDipakai, $sampaiDipakai];
            }
        }

        $periode = PeriodeSales::hitung(
            ['periode' => 'rentang', 'tanggal_mulai' => $mulai, 'tanggal_akhir' => $akhir],
            now(),
        );

        return [
            'mulai' => $periode['mulai'],
            'akhir' => $periode['akhir'],
            'label' => $periode['label'],
            'bulan' => $bulan,
            'dari' => $dari,
            'sampai' => $sampai,
            'pakaiTanggal' => $pakaiTanggal,
            'catatan' => $catatan,
            'produk' => $produk,
            'penjual' => $penjual,
            'daftarProduk' => $daftarProduk,
            'daftarPenjual' => $daftarPenjual,
        ];
    }

    // Hanya tanggal yang benar-benar ada, format Y-m-d; selain itu dianggap kosong
    private function bacaTanggal(mixed $nilai): string
    {
        if (! is_string($nilai) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $nilai, $m)) {
            return '';
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $nilai : '';
    }
}
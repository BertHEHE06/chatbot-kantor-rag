<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\User;
use App\Support\LaporanSales;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PenjualanController extends Controller
{
    private const BARIS_PER_HALAMAN = 10;

    /**
     * Halaman lihat data penjualan. Hanya baca.
     * Data selalu dibatasi ke tim user yang login, apa pun isi filternya.
     */
    public function index(Request $request): View
    {
        Gate::authorize('view-sales');

        $team = $request->user()->team;
        $bulanIni = now()->format('Y-m');

        // Isi pilihan filter, hanya dari data tim sendiri
        $daftarBulan = Sale::where('team', $team)->distinct()->pluck('sale_date')
            ->map(fn ($tanggal) => substr((string) $tanggal, 0, 7))
            ->push($bulanIni)
            ->unique()
            ->sortDesc()
            ->values()
            ->mapWithKeys(fn ($b) => [$b => CarbonImmutable::parse($b . '-01')->locale('id')->translatedFormat('F Y')]);

        $daftarProduk = Sale::where('team', $team)->distinct()->orderBy('product')->pluck('product');

        $daftarPenjual = User::whereIn('id', Sale::where('team', $team)->select('user_id'))
            ->orderBy('name')
            ->pluck('name', 'id');

        // Nilai filter dari URL; yang tidak dikenal diabaikan
        $bulan = $request->query('bulan');
        if (! is_string($bulan) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            $bulan = $bulanIni;
        }

        $produk = $request->query('produk');
        $produk = is_string($produk) && $daftarProduk->contains($produk) ? $produk : '';

        $penjual = $request->query('penjual');
        $penjual = is_string($penjual) || is_int($penjual) ? (int) $penjual : 0;
        $penjual = $daftarPenjual->has($penjual) ? $penjual : 0;

        $awal = CarbonImmutable::parse($bulan . '-01');

        $query = Sale::where('team', $team)
            ->whereDate('sale_date', '>=', $awal->toDateString())
            ->whereDate('sale_date', '<=', $awal->endOfMonth()->toDateString())
            ->when($produk !== '', fn ($q) => $q->where('product', $produk))
            ->when($penjual !== 0, fn ($q) => $q->where('user_id', $penjual));

        $ringkasan = [
            'omzet' => (int) (clone $query)->sum('total'),
            'transaksi' => (clone $query)->count(),
            'unit' => (int) (clone $query)->sum('quantity'),
        ];

        $transaksi = $query->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->paginate(self::BARIS_PER_HALAMAN)
            ->withQueryString();

        return view('penjualan', [
            'daftarBulan' => $daftarBulan,
            'daftarProduk' => $daftarProduk,
            'daftarPenjual' => $daftarPenjual,
            'bulan' => $bulan,
            'produk' => $produk,
            'penjual' => $penjual,
            'ringkasan' => $ringkasan,
            'transaksi' => $transaksi,
            'rupiah' => fn ($nilai) => LaporanSales::rupiah((int) $nilai),
        ]);
    }
}
<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\User;
use App\Support\LaporanSales;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $data = [
            'contoh' => $this->contohPertanyaan($user),
            'ringkasan' => null,
            'rupiah' => fn ($nilai) => LaporanSales::rupiah((int) $nilai),
        ];

        // Angka penjualan hanya untuk tim sales
        if (! Gate::allows('view-sales')) {
            return view('dashboard', $data);
        }

        $hari = CarbonImmutable::now()->startOfDay();
        $awalBulan = $hari->startOfMonth();

        // Dibandingkan dengan tanggal yang sama bulan lalu; di akhir bulan, bulan lalu penuh
        $awalLalu = $awalBulan->subMonth();
        $akhirLalu = $hari->isLastOfMonth() ? $awalLalu->endOfMonth() : $hari->subMonthNoOverflow();

        $antara = fn (CarbonImmutable $mulai, CarbonImmutable $akhir) => Sale::where('team', $user->team)
            ->whereDate('sale_date', '>=', $mulai->toDateString())
            ->whereDate('sale_date', '<=', $akhir->toDateString());

        $omzet = (int) $antara($awalBulan, $hari)->sum('total');
        $lalu = (int) $antara($awalLalu, $akhirLalu)->sum('total');

        $terbaru = Sale::where('team', $user->team)
            ->whereDate('sale_date', '<=', $hari->toDateString())
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return view('dashboard', [
            ...$data,
            'ringkasan' => [
                'omzet' => $omzet,
                'transaksi' => $antara($awalBulan, $hari)->count(),
                'unit' => (int) $antara($awalBulan, $hari)->sum('quantity'),
                'persen' => $lalu === 0 ? null : (int) round(($omzet - $lalu) / $lalu * 100),
            ],
            'pembanding' => $awalLalu->day . '–' . $akhirLalu->day . ' ' . $awalLalu->locale('id')->translatedFormat('F'),
            'terbaru' => $terbaru,
            'namaPenjual' => User::whereIn('id', $terbaru->pluck('user_id'))->pluck('name', 'id'),
        ]);
    }

    // Hanya contoh yang memang boleh ditanyakan user ini; hak akses tetap dicek lagi saat chat
    private function contohPertanyaan(User $user): array
    {
        if (! Gate::allows('use-chat')) {
            return [];
        }

        $contoh = ['Berapa jatah cuti tahunan?'];

        if (Gate::allows('view-sales')) {
            $contoh[] = $user->role === 'manager' ? 'Siapa penjual terbaik bulan ini?' : 'Total penjualan saya bulan ini';
        }

        $contoh[] = 'Gaji saya berapa?';

        if ($user->role === 'manager') {
            $contoh[] = 'Gaji semua staff saya';
        }
        if ($user->role === 'hr') {
            $contoh[] = 'Gaji semua staff sales';
        }

        return $contoh;
    }
}
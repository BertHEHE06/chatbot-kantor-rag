<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LaporanSales
{
    private const TANPA_PENJUAL = '(tanpa penjual)';

    private const KOLOM_PRODUK = [
        ['kunci' => 'produk', 'judul' => 'Produk', 'tipe' => 'teks'],
        ['kunci' => 'unit', 'judul' => 'Unit', 'tipe' => 'angka'],
        ['kunci' => 'omzet', 'judul' => 'Omzet', 'tipe' => 'rupiah'],
    ];

    private const KOLOM_PENJUAL_RINGKAS = [
        ['kunci' => 'penjual', 'judul' => 'Penjual', 'tipe' => 'teks'],
        ['kunci' => 'unit', 'judul' => 'Unit', 'tipe' => 'angka'],
        ['kunci' => 'omzet', 'judul' => 'Omzet', 'tipe' => 'rupiah'],
    ];

    private const KOLOM_PENJUAL = [
        ['kunci' => 'penjual', 'judul' => 'Penjual', 'tipe' => 'teks'],
        ['kunci' => 'transaksi', 'judul' => 'Transaksi', 'tipe' => 'angka'],
        ['kunci' => 'unit', 'judul' => 'Unit', 'tipe' => 'angka'],
        ['kunci' => 'omzet', 'judul' => 'Omzet', 'tipe' => 'rupiah'],
    ];

    private const KOLOM_DETAIL = [
        ['kunci' => 'tanggal', 'judul' => 'Tanggal', 'tipe' => 'tanggal'],
        ['kunci' => 'produk', 'judul' => 'Produk', 'tipe' => 'teks'],
        ['kunci' => 'jumlah', 'judul' => 'Jumlah', 'tipe' => 'angka'],
        ['kunci' => 'harga', 'judul' => 'Harga satuan', 'tipe' => 'rupiah'],
        ['kunci' => 'total', 'judul' => 'Total', 'tipe' => 'rupiah'],
        ['kunci' => 'penjual', 'judul' => 'Penjual', 'tipe' => 'teks'],
    ];

    /**
     * Susun laporan penjualan dari MySQL. Semua angka dihitung di sini, bukan oleh model.
     *
     * @param  string  $jenis  total | terlaris | per_penjual | detail
     * @param  ?CarbonInterface  $mulai  null bersama $akhir berarti seluruh data
     * @param  ?int  $batasBaris  batas baris yang dikembalikan; null = semua (untuk Excel)
     * @param  ?int  $penjualId  id user penjual; null = seluruh tim. Hanya mempersempit, tim tetap dipaksa.
     * @return array{kalimat: string, kolom: array, baris: array, total_baris: int, ada_data: bool}
     */
    public static function buat(
        string $jenis,
        string $team,
        ?CarbonInterface $mulai,
        ?CarbonInterface $akhir,
        string $label,
        string $produk = '',
        int $jumlah = 5,
        ?int $batasBaris = 10,
        ?int $penjualId = null,
        ?string $namaPenjual = null,
    ): array {
        if (! in_array($jenis, ['total', 'terlaris', 'per_penjual', 'detail'], true)) {
            throw new InvalidArgumentException("Jenis laporan tidak dikenal: {$jenis}");
        }
        $jumlah = max(1, min($jumlah, 50));
        $sebut = ($produk !== '' ? ' ' . $produk : '') . ($penjualId !== null ? ' ' . ($namaPenjual ?? 'Anda') : '');

        $ringkas = self::dasar($team, $mulai, $akhir, $produk, $penjualId)
            ->selectRaw('count(*) as transaksi, coalesce(sum(sales.quantity), 0) as unit, coalesce(sum(sales.total), 0) as omzet')
            ->first();
        $transaksi = (int) $ringkas->transaksi;
        $unit = (int) $ringkas->unit;
        $omzet = (int) $ringkas->omzet;

        if ($transaksi === 0) {
            return [
                'kalimat' => "Tidak ada data penjualan{$sebut} {$label}.",
                'kolom' => [],
                'baris' => [],
                'total_baris' => 0,
                'ada_data' => false,
            ];
        }

        [$kolom, $baris] = match ($jenis) {
            'total' => $produk === ''
                ? [self::KOLOM_PRODUK, self::perProduk($team, $mulai, $akhir, $produk, false, $jumlah, $penjualId)]
                : [self::KOLOM_PENJUAL_RINGKAS, self::perPenjual($team, $mulai, $akhir, $produk, null, $penjualId)],
            'terlaris' => [self::KOLOM_PRODUK, self::perProduk($team, $mulai, $akhir, $produk, true, $jumlah, $penjualId)],
            'per_penjual' => [self::KOLOM_PENJUAL, self::perPenjual($team, $mulai, $akhir, $produk, $jumlah, $penjualId)],
            'detail' => [self::KOLOM_DETAIL, self::detail($team, $mulai, $akhir, $produk, $batasBaris, $penjualId)],
        };

        $kalimat = match ($jenis) {
            'total' => "Total penjualan{$sebut} {$label}: " . self::rupiah($omzet)
                . " dari {$transaksi} transaksi ({$unit} unit).",
            'terlaris' => "Produk terlaris{$sebut} {$label} adalah {$baris[0]['produk']} dengan {$baris[0]['unit']} unit terjual.",
            'per_penjual' => "Penjual terbaik{$sebut} {$label} adalah {$baris[0]['penjual']} dengan omzet "
                . self::rupiah($baris[0]['omzet']) . '.',
            'detail' => "Ada {$transaksi} transaksi{$sebut} {$label} dengan total " . self::rupiah($omzet) . '.',
        };

        $totalBaris = $jenis === 'detail' ? $transaksi : count($baris);
        if ($batasBaris !== null) {
            $baris = array_slice($baris, 0, $batasBaris);
        }

        return [
            'kalimat' => $kalimat,
            'kolom' => $kolom,
            'baris' => $baris,
            'total_baris' => $totalBaris,
            'ada_data' => true,
        ];
    }

    /** Ubah baris mentah menjadi teks siap tampil (rupiah, titik ribuan, tanggal d/m/Y). */
    public static function formatBaris(array $hasil): array
    {
        $keluar = [];
        foreach ($hasil['baris'] as $baris) {
            $sel = [];
            foreach ($hasil['kolom'] as $kolom) {
                $nilai = $baris[$kolom['kunci']];
                $sel[] = match ($kolom['tipe']) {
                    'rupiah' => self::rupiah((int) $nilai),
                    'angka' => number_format((int) $nilai, 0, ',', '.'),
                    'tanggal' => CarbonImmutable::parse($nilai)->format('d/m/Y'),
                    default => (string) $nilai,
                };
            }
            $keluar[] = $sel;
        }

        return $keluar;
    }

    public static function rupiah(int $angka): string
    {
        return 'Rp ' . number_format($angka, 0, ',', '.');
    }

    private static function dasar(string $team, ?CarbonInterface $mulai, ?CarbonInterface $akhir, string $produk, ?int $penjualId): Builder
    {
        $q = DB::table('sales')
            ->leftJoin('users', 'users.id', '=', 'sales.user_id')
            ->where('sales.team', $team);

        if ($mulai !== null && $akhir !== null) {
            $q->whereBetween('sales.sale_date', [$mulai->toDateString(), $akhir->toDateString()]);
        }
        if ($produk !== '') {
            $q->where('sales.product', $produk);
        }
        if ($penjualId !== null) {
            $q->where('sales.user_id', $penjualId);
        }

        return $q;
    }

    private static function perProduk(string $team, ?CarbonInterface $mulai, ?CarbonInterface $akhir, string $produk, bool $urutUnit, int $jumlah, ?int $penjualId): array
    {
        $q = self::dasar($team, $mulai, $akhir, $produk, $penjualId)
            ->selectRaw('sales.product as produk, sum(sales.quantity) as unit, sum(sales.total) as omzet')
            ->groupBy('sales.product');

        if ($urutUnit) {
            $q->orderByDesc('unit')->orderByDesc('omzet')->orderBy('produk')->limit($jumlah);
        } else {
            $q->orderByDesc('omzet')->orderBy('produk');
        }

        return $q->get()->map(fn ($r) => [
            'produk' => (string) $r->produk,
            'unit' => (int) $r->unit,
            'omzet' => (int) $r->omzet,
        ])->all();
    }

    private static function perPenjual(string $team, ?CarbonInterface $mulai, ?CarbonInterface $akhir, string $produk, ?int $jumlah, ?int $penjualId): array
    {
        $q = self::dasar($team, $mulai, $akhir, $produk, $penjualId)
            ->selectRaw(
                'coalesce(users.name, ?) as penjual, count(*) as transaksi, sum(sales.quantity) as unit, sum(sales.total) as omzet',
                [self::TANPA_PENJUAL]
            )
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('omzet')
            ->orderBy('penjual');

        if ($jumlah !== null) {
            $q->limit($jumlah);
        }

        // Rekap per penjual untuk satu produk tidak butuh kolom transaksi (lihat KOLOM_PENJUAL_RINGKAS).
        return $q->get()->map(function ($r) use ($jumlah) {
            $baris = [
                'penjual' => (string) $r->penjual,
                'transaksi' => (int) $r->transaksi,
                'unit' => (int) $r->unit,
                'omzet' => (int) $r->omzet,
            ];
            if ($jumlah === null) {
                unset($baris['transaksi']);
            }

            return $baris;
        })->all();
    }

    private static function detail(string $team, ?CarbonInterface $mulai, ?CarbonInterface $akhir, string $produk, ?int $batas, ?int $penjualId): array
    {
        $q = self::dasar($team, $mulai, $akhir, $produk, $penjualId)
            ->selectRaw(
                'sales.sale_date as tanggal, sales.product as produk, sales.quantity as jumlah, sales.unit_price as harga, sales.total as total, coalesce(users.name, ?) as penjual',
                [self::TANPA_PENJUAL]
            )
            ->orderByDesc('sales.sale_date')
            ->orderByDesc('sales.id');

        if ($batas !== null) {
            $q->limit($batas);
        }

        return $q->get()->map(fn ($r) => [
            'tanggal' => (string) $r->tanggal,
            'produk' => (string) $r->produk,
            'jumlah' => (int) $r->jumlah,
            'harga' => (int) $r->harga,
            'total' => (int) $r->total,
            'penjual' => (string) $r->penjual,
        ])->all();
    }
}
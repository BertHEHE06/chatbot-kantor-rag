<?php

namespace App\Support;

use App\Models\Sale;
use Carbon\CarbonInterface;
use InvalidArgumentException;

class PerbandinganSales
{
    private const BULAN = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
        'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7,
        'agu' => 8, 'agt' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'des' => 12,
    ];

    // Kata yang dimengerti jalur ini. Kata di luar daftar ditanyakan balik, supaya nama atau
    // syarat yang tidak dikenal tidak diam-diam diabaikan.
    private const KATA_BOLEH = 'bandingkan banding dibanding dibandingkan perbandingan vs versus dengan sama dan antara '
        . 'penjualan jual omzet total produk bulan bln bulannya ini lalu kemarin tahun kalau kalo coba tolong dong ya '
        . 'yang di pada untuk oleh milik saya aku tim sales berapa gimana bagaimana naik turun nya';

    public static function diminta(string $kalimat): bool
    {
        if (preg_match('/\b(bandingkan|banding|dibanding|dibandingkan|perbandingan|vs|versus)\b/iu', $kalimat) === 1) {
            return true;
        }

        // "Juli dengan Oktober": dua bulan sekaligus, jangan sampai hanya satu yang dijawab.
        $bulan = implode('|', array_keys(self::BULAN));
        $tahun = '(?:\s+(?:tahun\s+(?:ini|lalu|kemarin)|(?:tahun\s+)?20\d{2}))?';

        return preg_match("/\b(?:{$bulan})\b{$tahun}\s+(?:dan|dengan|sama)\s+(?:(?:bulan|bln)\s+)?(?:{$bulan})\b/iu", $kalimat) === 1;
    }

    /** Produk yang disebut: cukup salah satu kata namanya (minimal 4 huruf), misalnya "laptop". */
    public static function cariProduk(string $kalimat, array $daftarProduk): array
    {
        $kata = self::pecah($kalimat);

        return array_values(array_filter($daftarProduk, fn (string $produk) => array_intersect(
            array_filter(self::pecah($produk), fn (string $k) => mb_strlen($k) >= 4),
            $kata
        ) !== []));
    }

    public static function kataAsing(string $kalimat, array $daftarProduk, array $nama): array
    {
        $boleh = array_merge(explode(' ', self::KATA_BOLEH), array_keys(self::BULAN));
        foreach (array_merge($daftarProduk, $nama) as $teks) {
            $boleh = array_merge($boleh, self::pecah($teks));
        }

        return array_values(array_diff(self::pecah($kalimat), $boleh));
    }

    /**
     * Bulan yang disebut, tanpa kembar, urut dari yang lama.
     *
     * @throws InvalidArgumentException bila nomor bulan atau tahunnya tidak masuk akal
     */
    public static function bacaBulan(string $kalimat, CarbonInterface $hariIni): array
    {
        $pola = '/\b(?:(?:bulan|bln)\s+(ini|lalu|kemarin|\d{1,2})|(' . implode('|', array_keys(self::BULAN)) . ')'
            . '|(?:dan|vs|versus|dengan|sama)\s+(\d{1,2}))\b(?:\s+(?:tahun\s+(ini|lalu|kemarin)|(?:tahun\s+)?(20\d{2})))?/u';
        preg_match_all($pola, mb_strtolower($kalimat), $cocok, PREG_SET_ORDER);

        // Tahun tiap bulan: angka, "tahun ini", atau "tahun lalu"; 0 bila tidak disebut.
        $tahun = fn (array $c): int => match ($c[4] ?? '') {
            'ini' => $hariIni->year,
            'lalu', 'kemarin' => $hariIni->year - 1,
            default => (int) ($c[5] ?? 0),
        };

        // "Oktober dan November 2025": satu tahun berlaku untuk keduanya.
        $tahunDisebut = array_values(array_unique(array_filter(array_map($tahun, $cocok))));
        $tahunBersama = count($tahunDisebut) === 1 ? $tahunDisebut[0] : 0;

        $hasil = [];
        foreach ($cocok as $c) {
            $teks = ($c[1] ?? '') ?: (($c[2] ?? '') ?: ($c[3] ?? ''));
            $bulan = match (true) {
                $teks === 'ini' => $hariIni->month,
                $teks === 'lalu', $teks === 'kemarin' => $hariIni->month === 1 ? 12 : $hariIni->month - 1,
                default => self::BULAN[$teks] ?? (int) $teks,
            };
            // "bulan ini" dan "bulan lalu" tanpa keterangan tahun tetap dihitung dari hari ini.
            $filter = match (true) {
                $teks === 'ini' && $tahun($c) === 0 => ['periode' => 'bulan_ini'],
                ($teks === 'lalu' || $teks === 'kemarin') && $tahun($c) === 0 => ['periode' => 'bulan_lalu'],
                default => ['periode' => 'bulan_tertentu', 'bulan' => $bulan, 'tahun' => $tahun($c) ?: $tahunBersama],
            };
            $periode = PeriodeSales::hitung($filter, $hariIni);
            $hasil[$periode['mulai']->toDateString()] = $periode;
        }
        ksort($hasil);

        return array_values($hasil);
    }

    /** @return array{kalimat: string, tabel: ?array} */
    public static function buat(string $team, array $lama, array $baru, string $produk, ?int $penjualId, string $sebut): array
    {
        $omzet = fn (array $periode) => Sale::where('team', $team)
            ->when($produk !== '', fn ($q) => $q->where('product', $produk))
            ->when($penjualId !== null, fn ($q) => $q->where('user_id', $penjualId))
            ->whereDate('sale_date', '>=', $periode['mulai']->toDateString())
            ->whereDate('sale_date', '<=', $periode['akhir']->toDateString())
            ->groupBy('product')
            ->selectRaw('product, SUM(total) as omzet')
            ->get()
            ->pluck('omzet', 'product')
            ->map(fn ($nilai) => (int) round((float) $nilai))
            ->all();

        $a = $omzet($lama);
        $b = $omzet($baru);
        $apa = 'Omzet' . ($produk !== '' ? " {$produk}" : '') . ($sebut !== '' ? " {$sebut}" : '');

        if ($a === [] && $b === []) {
            return ['kalimat' => "Tidak ada data penjualan pada {$lama['label']} maupun {$baru['label']}.", 'tabel' => null];
        }

        $daftar = array_keys($a + $b);
        usort($daftar, fn ($x, $y) => [$b[$y] ?? 0, $a[$y] ?? 0] <=> [$b[$x] ?? 0, $a[$x] ?? 0]);

        $baris = array_map(fn (string $p) => self::baris($p, $a[$p] ?? 0, $b[$p] ?? 0), $daftar);
        $totalLama = array_sum($a);
        $totalBaru = array_sum($b);
        $baris[] = self::baris('Total', $totalLama, $totalBaru);

        $kalimat = "{$apa} {$baru['label']} " . LaporanSales::rupiah($totalBaru);
        if ($totalLama === 0) {
            $kalimat .= ", sedangkan {$lama['label']} belum ada penjualan.";
        } elseif ($totalBaru === $totalLama) {
            $kalimat .= ", sama dengan {$lama['label']}.";
        } else {
            $selisih = $totalBaru - $totalLama;
            $kalimat .= ', ' . ($selisih > 0 ? 'naik' : 'turun') . ' ' . self::persen($selisih, $totalLama)
                . ' (' . LaporanSales::rupiah(abs($selisih)) . ") dari {$lama['label']} "
                . LaporanSales::rupiah($totalLama) . '.';
        }

        return [
            'kalimat' => $kalimat,
            'tabel' => [
                'kolom' => ['Produk', $lama['label'], $baru['label'], 'Selisih', 'Naik/turun'],
                'baris' => $baris,
                'total_baris' => count($baris),
                // Angka asli tiap produk, dipakai untuk file Excel
                'angka' => array_map(fn (string $p) => [$p, $a[$p] ?? 0, $b[$p] ?? 0], $daftar),
            ],
        ];
    }

    private static function baris(string $nama, int $lama, int $baru): array
    {
        $selisih = $baru - $lama;
        $tanda = $selisih > 0 ? '+' : ($selisih < 0 ? '-' : '');

        return [
            $nama,
            LaporanSales::rupiah($lama),
            LaporanSales::rupiah($baru),
            $tanda . LaporanSales::rupiah(abs($selisih)),
            $lama === 0 ? ($baru > 0 ? 'baru' : '-') : $tanda . self::persen($selisih, $lama),
        ];
    }

    private static function persen(int $selisih, int $dasar): string
    {
        return number_format(abs($selisih) / $dasar * 100, 1, ',', '.') . '%';
    }

    private static function pecah(string $teks): array
    {
        return preg_split('/[^\p{L}]+/u', mb_strtolower($teks), -1, PREG_SPLIT_NO_EMPTY);
    }
}
<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ExcelSales
{
    private const FORMAT_RUPIAH = '"Rp" #,##0';
    private const FORMAT_ANGKA = '#,##0';
    private const FORMAT_TANGGAL = 'dd/mm/yyyy';

    /**
     * Susun file Excel tiga sheet (Rekap, Per Penjual, Detail) dari data MySQL lewat LaporanSales.
     * Semua baris ikut, tanpa batas tampil di chat.
     * $penjualId null = seluruh tim; berisi id user = hanya transaksi milik user itu.
     */
    public static function buat(
        string $team,
        ?CarbonInterface $mulai,
        ?CarbonInterface $akhir,
        string $label,
        string $produk = '',
        ?int $penjualId = null,
        ?string $namaPenjual = null,
    ): Spreadsheet {
        $x = new Spreadsheet();

        $rekap = LaporanSales::buat('total', $team, $mulai, $akhir, $label, $produk, 5, null, $penjualId, $namaPenjual);
        $perPenjual = LaporanSales::buat('per_penjual', $team, $mulai, $akhir, $label, $produk, 50, null, $penjualId, $namaPenjual);
        $detail = LaporanSales::buat('detail', $team, $mulai, $akhir, $label, $produk, 5, null, $penjualId, $namaPenjual);

        self::isiSheet($x->getActiveSheet(), 'Rekap', $rekap);
        self::isiSheet($x->createSheet(), 'Per Penjual', $perPenjual);
        self::isiSheet($x->createSheet(), 'Detail', $detail);
        $x->setActiveSheetIndex(0);

        return $x;
    }
    
    private static function isiSheet(Worksheet $sheet, string $judul, array $laporan): void
    {
        $sheet->setTitle($judul);
        $sheet->setCellValueExplicit('A1', $laporan['kalimat'], DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true);

        if (! $laporan['ada_data']) {
            return;
        }

        $tampil = LaporanSales::formatBaris($laporan);
        $barisAkhir = 3 + count($laporan['baris']);

        foreach ($laporan['kolom'] as $i => $kolom) {
            $huruf = Coordinate::stringFromColumnIndex($i + 1);

            // Judul kolom
            $sheet->setCellValueExplicit($huruf . '3', $kolom['judul'], DataType::TYPE_STRING);
            $sheet->getStyle($huruf . '3')->getFont()->setBold(true);

            // Isi kolom: angka disimpan sebagai angka, teks selalu sebagai teks (bukan rumus)
            foreach ($laporan['baris'] as $r => $baris) {
                $alamat = $huruf . ($r + 4);
                $nilai = $baris[$kolom['kunci']];

                match ($kolom['tipe']) {
                    'rupiah', 'angka' => $sheet->setCellValueExplicit($alamat, (int) $nilai, DataType::TYPE_NUMERIC),
                    'tanggal' => $sheet->setCellValueExplicit(
                        $alamat,
                        Date::PHPToExcel(CarbonImmutable::parse($nilai)),
                        DataType::TYPE_NUMERIC
                    ),
                    default => $sheet->setCellValueExplicit($alamat, (string) $nilai, DataType::TYPE_STRING),
                };
            }

            $format = match ($kolom['tipe']) {
                'rupiah' => self::FORMAT_RUPIAH,
                'angka' => self::FORMAT_ANGKA,
                'tanggal' => self::FORMAT_TANGGAL,
                default => null,
            };
            if ($format !== null) {
                $sheet->getStyle("{$huruf}4:{$huruf}{$barisAkhir}")->getNumberFormat()->setFormatCode($format);
            }

            // Lebar kolom dari judul dan teks tampilnya (kalimat di A1 sengaja tidak ikut)
            $lebar = mb_strlen($kolom['judul']);
            foreach ($tampil as $sel) {
                $lebar = max($lebar, mb_strlen($sel[$i]));
            }
            $sheet->getColumnDimension($huruf)->setWidth($lebar + 2);
        }

        $sheet->freezePane('A4');
    }
}
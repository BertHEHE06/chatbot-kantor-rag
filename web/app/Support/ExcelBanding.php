<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ExcelBanding
{
    private const FORMAT_RUPIAH = '"Rp" #,##0';
    private const FORMAT_SELISIH = '+"Rp" #,##0;-"Rp" #,##0;"Rp" 0';
    private const FORMAT_PERSEN = '+0.0%;-0.0%;0.0%';

    /**
     * File Excel satu sheet dari angka yang tersimpan bersama jawaban, jadi isinya sama dengan
     * yang tampil di chat walaupun data penjualan berubah sesudahnya.
     *
     * @param array $kolom judul kolom tabel di chat
     * @param array $angka baris [nama produk, omzet bulan lama, omzet bulan baru], tanpa Total
     */
    public static function buat(string $kalimat, array $kolom, array $angka): Spreadsheet
    {
        $x = new Spreadsheet();
        $sheet = $x->getActiveSheet();
        $sheet->setTitle('Perbandingan');
        $sheet->setCellValueExplicit('A1', str_replace("\n\n", ' ', $kalimat), DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true);

        foreach (array_values($kolom) as $i => $judul) {
            $huruf = chr(ord('A') + $i);
            $sheet->setCellValueExplicit($huruf . '3', $judul, DataType::TYPE_STRING);
            $sheet->getStyle($huruf . '3')->getFont()->setBold(true);
            $sheet->getColumnDimension($huruf)->setWidth(18);
        }

        $angka[] = ['Total', array_sum(array_column($angka, 1)), array_sum(array_column($angka, 2))];

        $r = 4;
        foreach ($angka as [$nama, $lama, $baru]) {
            // Teks selalu disimpan sebagai teks, bukan rumus
            $sheet->setCellValueExplicit("A{$r}", (string) $nama, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$r}", (int) $lama, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("C{$r}", (int) $baru, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("D{$r}", $baru - $lama, DataType::TYPE_NUMERIC);

            if ((int) $lama === 0) {
                $sheet->setCellValueExplicit("E{$r}", $baru > 0 ? 'baru' : '-', DataType::TYPE_STRING);
            } else {
                $sheet->setCellValueExplicit("E{$r}", ($baru - $lama) / $lama, DataType::TYPE_NUMERIC);
            }
            $r++;
        }

        $akhir = $r - 1;
        $sheet->getStyle("B4:C{$akhir}")->getNumberFormat()->setFormatCode(self::FORMAT_RUPIAH);
        $sheet->getStyle("D4:D{$akhir}")->getNumberFormat()->setFormatCode(self::FORMAT_SELISIH);
        $sheet->getStyle("E4:E{$akhir}")->getNumberFormat()->setFormatCode(self::FORMAT_PERSEN);
        $sheet->getStyle("E4:E{$akhir}")->getAlignment()->setHorizontal('right');
        $sheet->getStyle("A{$akhir}:E{$akhir}")->getFont()->setBold(true);
        $sheet->freezePane('A4');

        return $x;
    }
}
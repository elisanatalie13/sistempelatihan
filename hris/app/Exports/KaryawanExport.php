<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class KaryawanExport implements FromArray, WithStyles, WithEvents, WithColumnWidths
{
    private $data;
    private $date;

    // baris pertama tabel (header kolom) dihitung otomatis
    private $headerRow;

    public function __construct($data, $date = null)
    {
        $this->data = $data;
        $this->date = $date ?? date('d-m-Y H:i');
    }

    public function array(): array
    {
        $rows = [];

        // Baris 1: Nama perusahaan
        $rows[] = ['PT. Pipa Mas Putih', '', '', '', '', '', '', ''];

        // Baris 2: Subtitle
        $rows[] = ["Data Karyawan - Dicetak: {$this->date}", '', '', '', '', '', '', ''];

        // Baris 3: kosong (spacing sebelum tabel)
        $rows[] = ['', '', '', '', '', '', '', ''];

        // Baris 4: header tabel (manual, bukan WithHeadings, biar bisa full-border)
        $this->headerRow = count($rows) + 1;
        $rows[] = ['No', 'NIK', 'Nama Karyawan', 'Department', 'Seksi', 'Jabatan', 'Lok', 'Manager'];

        // Baris data
        foreach ($this->data as $item) {
            $rows[] = array_values((array) $item);
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 15,
            'C' => 28,
            'D' => 20,
            'E' => 15,
            'F' => 20,
            'G' => 10,
            'H' => 20,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            // Judul perusahaan
            1 => [
                'font' => ['bold' => true, 'size' => 14],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
            // Subtitle abu-abu, sesuai CSS color:#666
            2 => [
                'font' => ['size' => 10, 'color' => ['rgb' => '666666']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = $sheet->getHighestRow();
                $headerRow = $this->headerRow;

                // Merge judul & subtitle
                $sheet->mergeCells("A1:H1");
                $sheet->mergeCells("A2:H2");

                // Style header tabel: background abu-abu + bold, mirip <th>
                $sheet->getStyle("A{$headerRow}:H{$headerRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F0F0F0'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_LEFT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                // Border full ke seluruh tabel (header + data), mirip border:1px solid #333
                $sheet->getStyle("A{$headerRow}:H{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '333333'],
                        ],
                    ],
                ]);

                // Padding rapi: set row height & vertical align tiap baris data
                for ($row = $headerRow; $row <= $lastRow; $row++) {
                    $sheet->getRowDimension($row)->setRowHeight(18);
                    $sheet->getStyle("A{$row}:H{$row}")
                        ->getAlignment()
                        ->setVertical(Alignment::VERTICAL_CENTER);
                }

                // Freeze header biar enak scroll (opsional, bukan di PDF tapi enak buat Excel)
                $sheet->freezePane("A" . ($headerRow + 1));
            },
        ];
    }
}
<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AnnualPaymentsExport extends DefaultValueBinder implements FromArray, WithColumnFormatting, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison, WithStyles
{
    public function __construct(private int $year, private Collection $rows, private array $months) {}

    public function array(): array
    {
        return [
            ['DATA PEMBAYARAN'],
            ['NO', 'NAMA', 'LOK', 'SERVER', 'TGL', 'JML', "BULAN / {$this->year}", ...array_fill(0, 11, null), 'KET'],
            [...array_fill(0, 6, null), ...$this->months],
            ...$this->rows->map(fn (array $row) => [
                $row['number'], $row['name'], $row['location'], $row['server'], $row['day'], $row['fee'],
                ...array_map(function (int $month) use ($row): ?string {
                    $payment = $row['months'][$month];
                    if ($payment === null) {
                        return null;
                    }

                    $amount = $payment['amount'];
                    $formatted = number_format($amount, floor($amount) === $amount ? 0 : 2, ',', '.');

                    $status = $payment['partial'] ? ['Belum lunas'] : [];

                    return implode("\n", [$formatted, ...$status, ...$payment['details']]);
                }, $this->months),
                $row['notes'],
            ])->all(),
            [
                'Total', null, null, null, null, round($this->rows->sum('fee'), 2),
                ...array_map(fn (int $month) => round($this->rows->sum("months.$month.amount"), 2), $this->months),
            ],
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnWidths(): array
    {
        return ['A' => 7, 'B' => 30, 'C' => 16, 'D' => 14, 'E' => 8, 'F' => 14, 'S' => 25]
            + array_fill_keys(range('G', 'R'), 13);
    }

    public function columnFormats(): array
    {
        return array_fill_keys(range('F', 'R'), '#,##0.##');
    }

    public function styles(Worksheet $sheet): void
    {
        $sheet->mergeCells('A1:S1');
        $sheet->mergeCells('G2:R2');

        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'S'] as $column) {
            $sheet->mergeCells("{$column}2:{$column}3");
        }

        $sheet->freezePane('C4');
        $totalRow = $sheet->getHighestRow();
        $sheet->mergeCells("A{$totalRow}:E{$totalRow}");
        $sheet->getStyle("A{$totalRow}:S{$totalRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$totalRow}:S{$totalRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE8F5');
        $sheet->getStyle('A1:S'.$totalRow)->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'B8C6D7']]],
        ]);
        $sheet->getStyle('A1:S3')->getFont()->setBold(true);
        $sheet->getStyle('A2:S3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE8F5');
        $sheet->getStyle('G3:R3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('2F508C');
        $sheet->getStyle('G3:R3')->getFont()->getColor()->setRGB('FFFFFF');

        if ($totalRow > 4) {
            $lastDataRow = $totalRow - 1;
            $sheet->getStyle("G4:R{$lastDataRow}")->getAlignment()->setWrapText(true);
            foreach ($this->rows as $index => $row) {
                foreach ($this->months as $position => $month) {
                    $payment = $row['months'][$month];
                    if ($payment !== null) {
                        $sheet->getCellByColumnAndRow($position + 7, $index + 4)->getStyle()
                            ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()
                            ->setRGB($payment['partial'] ? 'FFF3CD' : 'D1E7DD');
                    }
                }
            }

            foreach (['B', 'S'] as $column) {
                $sheet->getStyle("{$column}4:{$column}{$lastDataRow}")
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
            }
        }
    }
}

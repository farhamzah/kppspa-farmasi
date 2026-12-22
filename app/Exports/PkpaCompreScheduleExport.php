<?php

namespace App\Exports;

use App\Services\PkpaCompreScheduleReport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class PkpaCompreScheduleExport extends StringValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithEvents, WithHeadings
{
    public function __construct(private readonly array $rows, private readonly array $metadata) {}

    public function headings(): array
    {
        return [
            [PkpaCompreScheduleReport::TITLE],
            [implode(' | ', array_map(fn ($key, $value) => $key.': '.$value, array_keys($this->metadata), $this->metadata))],
            PkpaCompreScheduleReport::HEADINGS,
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => static function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $sheet->mergeCells('A1:K1');
            $sheet->mergeCells('A2:K2');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A3:K3')->getFont()->setBold(true);
            $sheet->getStyle('A3:K3')->getFill()->setFillType('solid')->getStartColor()->setRGB('E7F0F2');
            $sheet->setAutoFilter('A3:K'.$sheet->getHighestRow());
            $sheet->freezePane('E4');
        }];
    }
}

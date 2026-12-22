<?php

namespace App\Exports;

use App\Services\PkpaPortfolioUploadReport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class PkpaPortfolioUploadExport extends StringValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithEvents, WithHeadings
{
    public function __construct(private readonly array $rows, private readonly array $columns, private readonly string $programCode) {}

    public function headings(): array
    {
        return [
            [PkpaPortfolioUploadReport::TITLE, $this->programCode],
            ['Terunggah = PDF tersedia. Sel kosong = belum ada PDF tersedia. Bukan status persetujuan.'],
            $this->columns,
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function registerEvents(): array
    {
        $lastColumn = Coordinate::stringFromColumnIndex(count($this->columns));

        return [AfterSheet::class => static function (AfterSheet $event) use ($lastColumn): void {
            $sheet = $event->sheet->getDelegate();
            $sheet->mergeCells('A2:'.$lastColumn.'2');
            $sheet->getStyle('A3:'.$lastColumn.'3')->getFont()->setBold(true);
            $sheet->setAutoFilter('A3:'.$lastColumn.$sheet->getHighestRow());
            $sheet->freezePane('C4');
        }];
    }
}

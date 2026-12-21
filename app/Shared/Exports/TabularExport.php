<?php

declare(strict_types=1);

namespace App\Shared\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Hoja de Excel genérica (encabezados + filas ya saneadas). */
class TabularExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /** @param list<string> $headings @param list<list<string|float>> $rows */
    public function __construct(private readonly string $title, private readonly array $headings, private readonly array $rows) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $this->title) ?? 'Hoja', 0, 31);
    }
}

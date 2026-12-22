<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class CandidatesExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithHeadings
{
    /** @param list<list<mixed>> $rows in the order of headings() */
    public function __construct(private array $rows) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return ['Name', 'Phone', 'Email', 'Title', 'Years', 'Score', 'Matched items', 'Missing items'];
    }

    /** All text is stored as text, so Excel never runs a cell taken from a CV as a formula. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return true;
        }
        $value = (string) $value;
        $isPhone = preg_match('/^\+?[\d\s().\-]+$/', $value) === 1;
        if (! $isPhone && preg_match('/^\s*[=+\-@\t\r]/', $value)) {
            $value = "'".$value;
        }
        $cell->setValueExplicit($value, DataType::TYPE_STRING);

        return true;
    }
}

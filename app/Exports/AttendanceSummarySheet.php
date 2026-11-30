<?php

namespace App\Exports;

use App\Services\ReportExportService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class AttendanceSummarySheet extends DefaultValueBinder implements FromArray, WithHeadings, WithTitle, WithCustomValueBinder
{
    public function __construct(private readonly array $summary)
    {
    }

    public function title(): string
    {
        return 'Ringkasan Rekapitulasi';
    }

    public function headings(): array
    {
        return [
            'NIP',
            'Nama Karyawan',
            'Departemen',
            'Jabatan',
            'Hari Kerja Efektif',
            'Hadir',
            'Terlambat',
            'Total Terlambat (Menit)',
            'Pulang Cepat',
            'Izin',
            'Sakit',
            'Cuti',
            'Alfa',
            'Total Jam Kerja',
        ];
    }

    public function array(): array
    {
        return array_map(fn (array $row) => [
            ReportExportService::sanitizeSpreadsheetCell($row['employee_code']),
            ReportExportService::sanitizeSpreadsheetCell($row['full_name']),
            ReportExportService::sanitizeSpreadsheetCell($row['department']),
            ReportExportService::sanitizeSpreadsheetCell($row['position']),
            $row['effective_work_days'],
            $row['present_count'],
            $row['late_count'],
            $row['total_late_minutes'],
            $row['early_leave_count'],
            $row['permit_count'],
            $row['sick_count'],
            $row['leave_count'],
            $row['absent_count'],
            $row['total_work_hours'],
        ], $this->summary);
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit(ReportExportService::sanitizeSpreadsheetCell($value), DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}

<?php

namespace App\Exports;

use App\Services\ReportExportService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class AttendanceDetailSheet extends DefaultValueBinder implements FromArray, WithHeadings, WithTitle, WithCustomValueBinder
{
    public function __construct(private readonly Collection $details)
    {
    }

    public function title(): string
    {
        return 'Log Detail Absensi';
    }

    public function headings(): array
    {
        return [
            'Tanggal',
            'NIP',
            'Nama Karyawan',
            'Departemen',
            'Shift',
            'Clock-In',
            'Clock-Out',
            'Status',
            'Terlambat (Menit)',
            'Durasi Kerja (Menit)',
            'Pulang Cepat',
            'Catatan Clock-In',
            'Catatan Clock-Out',
        ];
    }

    public function array(): array
    {
        return $this->details->map(fn ($att) => [
            $att->attendance_date?->format('Y-m-d') ?? '',
            ReportExportService::sanitizeSpreadsheetCell($att->employee?->employee_code),
            ReportExportService::sanitizeSpreadsheetCell($att->employee?->full_name),
            ReportExportService::sanitizeSpreadsheetCell($att->employee?->department?->name),
            ReportExportService::sanitizeSpreadsheetCell($att->shift?->name ?? '-'),
            $att->clock_in_at?->format('Y-m-d H:i:s') ?? '-',
            $att->clock_out_at?->format('Y-m-d H:i:s') ?? '-',
            $att->status,
            $att->late_minutes,
            $att->work_duration_minutes,
            $att->is_early_leave ? 'Ya' : 'Tidak',
            ReportExportService::sanitizeSpreadsheetCell($att->clock_in_notes),
            ReportExportService::sanitizeSpreadsheetCell($att->clock_out_notes),
        ])->all();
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

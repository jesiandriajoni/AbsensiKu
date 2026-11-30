<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AttendanceReportExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly array $summary,
        private readonly Collection $details,
    ) {
    }

    public function sheets(): array
    {
        return [
            new AttendanceSummarySheet($this->summary),
            new AttendanceDetailSheet($this->details),
        ];
    }
}

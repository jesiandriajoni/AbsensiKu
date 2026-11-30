<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Rekapitulasi Absensi</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
        .header h1 { margin: 0; font-size: 16px; color: #0f172a; }
        .header p { margin: 3px 0 0 0; font-size: 10px; color: #475569; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; }
        th { background-color: #f1f5f9; font-weight: bold; text-align: center; }
        td.num { text-align: right; }
        .footer { margin-top: 12px; font-size: 9px; color: #64748b; text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <h1>PT Nusantara Teknologi — Laporan Rekapitulasi Absensi Karyawan</h1>
        <p>Periode: {{ $startDate }} s.d. {{ $endDate }} &nbsp;|&nbsp; Dicetak pada: {{ $printedAt }}</p>
    </div>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>NIP</th>
                <th>Nama Karyawan</th>
                <th>Departemen</th>
                <th>Jabatan</th>
                <th>Hari Kerja</th>
                <th>Hadir</th>
                <th>Terlambat</th>
                <th>Menit Telat</th>
                <th>Pulang Cepat</th>
                <th>Izin</th>
                <th>Sakit</th>
                <th>Cuti</th>
                <th>Alfa</th>
                <th>Jam Kerja</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($summary as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td>{{ $row['employee_code'] }}</td>
                    <td>{{ $row['full_name'] }}</td>
                    <td>{{ $row['department'] }}</td>
                    <td>{{ $row['position'] }}</td>
                    <td class="num">{{ $row['effective_work_days'] }}</td>
                    <td class="num">{{ $row['present_count'] }}</td>
                    <td class="num">{{ $row['late_count'] }}</td>
                    <td class="num">{{ $row['total_late_minutes'] }}</td>
                    <td class="num">{{ $row['early_leave_count'] }}</td>
                    <td class="num">{{ $row['permit_count'] }}</td>
                    <td class="num">{{ $row['sick_count'] }}</td>
                    <td class="num">{{ $row['leave_count'] }}</td>
                    <td class="num">{{ $row['absent_count'] }}</td>
                    <td class="num">{{ number_format($row['total_work_hours'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="15" style="text-align: center;">Tidak ada data absensi pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Dokumen ini dihasilkan secara otomatis oleh Sistem Absensi Karyawan ({{ $printedAt }}).
    </div>
</body>
</html>
